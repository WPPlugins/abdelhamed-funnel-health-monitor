<?php
/**
 * Real-User Funnel Telemetry (RUM) Collector & Conditional Frontend Loader.
 *
 * Uses a cache-safe rolling HMAC token (valid 48h) + IP rate-limiting so even aggressively
 * cached landing/checkout pages report JS/AJAX/Dead-Click/Spinner/Pixel failures reliably.
 *
 * @package AbdelhamedFunnel\Monitors
 */

declare(strict_types=1);

namespace AbdelhamedFunnel\Monitors;

use AbdelhamedFunnel\Core\Database;
use AbdelhamedFunnel\Core\IncidentManager;
use AbdelhamedFunnel\Core\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class TelemetryCollector {

	/**
	 * Register frontend & REST hooks.
	 */
	public static function init(): void {
		add_action( 'rest_api_init', array( __CLASS__, 'register_routes' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'maybe_enqueue_script' ), 99 );
	}

	/**
	 * Register public cache-safe telemetry ingestion REST route.
	 */
	public static function register_routes(): void {
		register_rest_route(
			'abdelhamed-funnel-health-monitor/v1',
			'/collect',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'handle_collect' ),
				'permission_callback' => '__return_true',
			)
		);
	}

	/**
	 * Generate daily rolling HMAC token (accepted for current & previous UTC day = 48h cache-safe).
	 */
	public static function generate_token( ?string $day = null ): string {
		$day    = $day ?? gmdate( 'Y-m-d' );
		$secret = (string) get_option( 'afhm_hmac_secret', '' );
		if ( '' === $secret ) {
			// Plugin-owned random secret; never derived from WordPress auth keys/salts.
			$secret = wp_generate_password( 48, true, true );
			update_option( 'afhm_hmac_secret', $secret, false );
		}
		return substr( hash_hmac( 'sha256', 'afhm-rum|' . $day, $secret ), 0, 24 );
	}

	/**
	 * Validate rolling 48h HMAC token.
	 */
	public static function verify_token( string $token ): bool {
		if ( '' === $token ) {
			return false;
		}
		$today     = self::generate_token( gmdate( 'Y-m-d' ) );
		$yesterday = self::generate_token( gmdate( 'Y-m-d', time() - DAY_IN_SECONDS ) );

		return hash_equals( $today, $token ) || hash_equals( $yesterday, $token );
	}

	/**
	 * Extract WordPress plugin or theme slug from a JS URL or stack trace.
	 */
	public static function extract_plugin_slug( string $text ): string {
		if ( preg_match( '#/wp-content/plugins/([a-zA-Z0-9_-]+)/#', $text, $m ) ) {
			return sanitize_key( $m[1] );
		}
		if ( preg_match( '#/wp-content/themes/([a-zA-Z0-9_-]+)/#', $text, $m ) ) {
			return 'theme:' . sanitize_key( $m[1] );
		}
		return '';
	}

	/**
	 * Enqueue the <3KB RUM telemetry script ONLY on monitored funnel/form/checkout pages.
	 */
	public static function maybe_enqueue_script(): void {
		if ( is_admin() || ! Settings::get( 'general.enabled', true ) || ! Settings::get( 'telemetry.enabled', true ) ) {
			return;
		}

		$stage = self::detect_funnel_stage();
		if ( '' === $stage && ! Settings::get( 'telemetry.load_on_all_pages', false ) && ! self::matches_custom_url() ) {
			return;
		}

		if ( '' === $stage ) {
			$stage = 'landing';
		}

		wp_enqueue_script(
			'afhm-telemetry',
			AFHM_URL . 'assets/js/afhm-telemetry.js',
			array(),
			AFHM_VERSION,
			true
		);

		$marketing = Settings::get( 'marketing', array() );
		$telemetry = Settings::get( 'telemetry', array() );

		$custom_globals = array_values(
			array_filter(
				array_map( 'trim', preg_split( '/[\r\n,]+/', (string) ( $marketing['custom_pixel_globals'] ?? '' ) ) ?: array() )
			)
		);
		$ignored        = array_values(
			array_filter(
				array_map( 'trim', preg_split( '/[\r\n]+/', (string) ( $telemetry['ignored_error_patterns'] ?? '' ) ) ?: array() )
			)
		);
		$custom_forms   = array_values(
			array_filter(
				array_map( 'trim', preg_split( '/[\r\n,]+/', (string) Settings::get( 'forms.custom_form_selectors', '' ) ) ?: array() )
			)
		);

		$config = array(
			'ep'          => esc_url_raw( rest_url( 'abdelhamed-funnel-health-monitor/v1/collect' ) ),
			'tk'          => self::generate_token(),
			'stage'       => $stage,
			'sample'      => max( 10, min( 100, (int) ( $telemetry['sampling_rate'] ?? 100 ) ) ),
			'js'          => ! empty( $telemetry['track_js_errors'] ),
			'ajax'        => ! empty( $telemetry['track_ajax_errors'] ),
			'dead'        => ! empty( $telemetry['track_dead_clicks'] ),
			'deadN'       => max( 2, (int) ( $telemetry['dead_click_threshold'] ?? 3 ) ),
			'spin'        => ! empty( $telemetry['track_stuck_spinner'] ),
			'spinSec'     => max( 5, (int) ( $telemetry['stuck_spinner_seconds'] ?? 15 ) ),
			'payDom'      => ! empty( $telemetry['track_payment_dom'] ) && 'checkout' === $stage,
			'ign'         => $ignored,
			'forms'       => $custom_forms,
			'pixels'      => array(
				'meta'   => ! empty( $marketing['enabled'] ) && ! empty( $marketing['monitor_meta_pixel'] ),
				'ga4'    => ! empty( $marketing['enabled'] ) && ! empty( $marketing['monitor_ga4_gtm'] ),
				'tiktok' => ! empty( $marketing['enabled'] ) && ! empty( $marketing['monitor_tiktok_pixel'] ),
				'snap'   => ! empty( $marketing['enabled'] ) && ! empty( $marketing['monitor_snap_pixel'] ),
				'custom' => $custom_globals,
			),
		);

		wp_add_inline_script( 'afhm-telemetry', 'window.AFHM_CFG=' . wp_json_encode( $config ) . ';', 'before' );
	}

	/**
	 * Handle incoming beacon batch from frontend RUM script.
	 *
	 * @param \WP_REST_Request $request REST request.
	 * @return \WP_REST_Response
	 */
	public static function handle_collect( \WP_REST_Request $request ): \WP_REST_Response {
		$raw_body = $request->get_body();
		$payload  = json_decode( $raw_body, true );
		if ( ! is_array( $payload ) ) {
			$payload = $request->get_json_params();
		}

		if ( ! is_array( $payload ) ) {
			return new \WP_REST_Response( array( 'ok' => false, 'err' => 'invalid_json' ), 400 );
		}

		$token = sanitize_text_field( (string) ( $payload['tk'] ?? '' ) );
		if ( ! self::verify_token( $token ) ) {
			return new \WP_REST_Response( array( 'ok' => false, 'err' => 'invalid_token' ), 403 );
		}

		// Per-IP rate limit: max 60 batches per 5 minutes.
		$ip       = self::get_client_ip();
		$rl_key   = 'afhm_rl_' . md5( $ip );
		$rl_count = (int) get_transient( $rl_key );
		if ( $rl_count > 60 ) {
			return new \WP_REST_Response( array( 'ok' => false, 'err' => 'rate_limited' ), 429 );
		}
		set_transient( $rl_key, $rl_count + 1, 5 * MINUTE_IN_SECONDS );

		$events = $payload['events'] ?? array();
		if ( ! is_array( $events ) || empty( $events ) ) {
			return new \WP_REST_Response( array( 'ok' => true, 'ingested' => 0 ), 200 );
		}

		// A visitor session is identified server-side (IP + user agent) so a client cannot forge extra sessions.
		$user_agent   = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( (string) $_SERVER['HTTP_USER_AGENT'] ) ) : '';
		$session_hash = hash( 'sha256', $ip . '|' . $user_agent );
		$page_url     = esc_url_raw( (string) ( $payload['url'] ?? home_url( '/' ) ) );
		$stage        = sanitize_key( (string) ( $payload['stage'] ?? 'unknown' ) );
		$ingested     = 0;

		foreach ( array_slice( $events, 0, 20 ) as $ev ) {
			if ( ! is_array( $ev ) ) {
				continue;
			}
			self::process_single_event( $ev, $page_url, $stage, $session_hash );
			++$ingested;
		}

		return new \WP_REST_Response( array( 'ok' => true, 'ingested' => $ingested ), 200 );
	}

	/**
	 * Process, deduplicate, record metrics, and threshold-alert a single RUM event.
	 *
	 * @param array<string, mixed> $ev           Event payload.
	 * @param string               $page_url     Page URL.
	 * @param string               $stage        Funnel stage.
	 * @param string               $session_hash Anonymized session hash.
	 */
	private static function process_single_event( array $ev, string $page_url, string $stage, string $session_hash ): void {
		$type    = sanitize_key( (string) ( $ev['type'] ?? '' ) );
		$allowed = array( 'page_view', 'pixel_ok', 'pixel_missing', 'js_error', 'promise_error', 'ajax_error', 'dead_click', 'stuck_spinner', 'payment_dom_empty', 'form_error' );
		if ( '' === $type || ! in_array( $type, $allowed, true ) ) {
			return;
		}
		$stage_ok = array( 'checkout', 'cart', 'product', 'thankyou', 'lead_form', 'landing', 'unknown' );
		if ( ! in_array( $stage, $stage_ok, true ) ) {
			$stage = 'unknown';
		}

		// Metric-only heartbeat events (funnel views, paid UTM visits, pixel OK).
		if ( 'page_view' === $type ) {
			Database::increment_metric( 'funnel_views', 1 );
			if ( ! empty( $ev['paid'] ) ) {
				Database::increment_metric( 'paid_visits', 1 );
			}
			if ( 'checkout' === $stage ) {
				Database::increment_metric( 'checkout_views', 1 );
			}
			return;
		}

		if ( 'pixel_ok' === $type ) {
			Database::increment_metric( 'pixel_loads', 1 );
			return;
		}

		if ( 'pixel_missing' === $type ) {
			Database::increment_metric( 'pixel_failures', 1 );
		} elseif ( in_array( $type, array( 'js_error', 'promise_error', 'ajax_error', 'dead_click', 'stuck_spinner', 'payment_dom_empty' ), true ) ) {
			Database::increment_metric( 'js_errors', 1 );
		}

		$message     = sanitize_text_field( substr( (string) ( $ev['msg'] ?? $type ), 0, 500 ) );
		$source      = sanitize_text_field( substr( (string) ( $ev['src'] ?? '' ), 0, 500 ) );
		$stack       = sanitize_textarea_field( substr( (string) ( $ev['stack'] ?? '' ), 0, 3000 ) );
		$plugin_slug = self::extract_plugin_slug( $source . ' ' . $stack );

		$module   = ( 'pixel_missing' === $type ) ? 'marketing' : ( ( 'form_error' === $type ) ? 'forms' : 'telemetry' );
		$severity = self::classify_severity( $type, $stage );
		$hash     = md5( $type . '|' . $stage . '|' . $plugin_slug . '|' . substr( $message, 0, 140 ) );

		global $wpdb;
		$table = Database::table( 'events' );
		$now   = current_time( 'mysql', true );
		$win   = max( 5, (int) Settings::get( 'telemetry.session_window_minutes', 15 ) );
		$since = gmdate( 'Y-m-d H:i:s', time() - ( $win * MINUTE_IN_SECONDS ) );

		// Track unique session set in transient for clean rolling-window threshold evaluation.
		$sess_key = 'afhm_evsess_' . $hash;
		$sessions = get_transient( $sess_key );
		$sessions = is_array( $sessions ) ? $sessions : array();
		$is_new_s = ! isset( $sessions[ $session_hash ] );
		$sessions[ $session_hash ] = time();

		// Evict expired sessions from window.
		$cutoff_ts = time() - ( $win * MINUTE_IN_SECONDS );
		foreach ( $sessions as $sh => $ts ) {
			if ( $ts < $cutoff_ts ) {
				unset( $sessions[ $sh ] );
			}
		}
		set_transient( $sess_key, $sessions, $win * MINUTE_IN_SECONDS + 60 );
		$unique_count = count( $sessions );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$existing = $wpdb->get_row(
			$wpdb->prepare(
				'SELECT id, occurrences, unique_sessions FROM %i WHERE event_hash = %s AND last_seen >= %s ORDER BY id DESC LIMIT 1',
				$table,
				$hash,
				$since
			),
			ARRAY_A
		);

		$meta = array(
			'source'   => $source,
			'endpoint' => sanitize_text_field( (string) ( $ev['endpoint'] ?? '' ) ),
			'status'   => (int) ( $ev['status'] ?? 0 ),
			'selector' => sanitize_text_field( (string) ( $ev['selector'] ?? '' ) ),
			'pixel'    => sanitize_key( (string) ( $ev['pixel'] ?? '' ) ),
		);

		if ( $existing ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->update(
				$table,
				array(
					'occurrences'     => (int) $existing['occurrences'] + 1,
					'unique_sessions' => max( (int) $existing['unique_sessions'] + ( $is_new_s ? 1 : 0 ), $unique_count ),
					'last_seen'       => $now,
					'meta_json'       => wp_json_encode( $meta ),
				),
				array( 'id' => (int) $existing['id'] )
			);
		} else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->insert(
				$table,
				array(
					'event_hash'      => $hash,
					'event_type'      => $type,
					'module'          => $module,
					'severity'        => $severity,
					'page_url'        => $page_url,
					'funnel_stage'    => $stage,
					'message'         => $message,
					'plugin_slug'     => $plugin_slug,
					'stack_trace'     => $stack,
					'meta_json'       => wp_json_encode( $meta ),
					'session_hash'    => $session_hash,
					'occurrences'     => 1,
					'unique_sessions' => $unique_count,
					'first_seen'      => $now,
					'last_seen'       => $now,
				)
			);
		}

		// Pixel drop alerts are evaluated statistically by MarketingStackMonitor (to ignore ad-blockers).
		if ( 'pixel_missing' === $type ) {
			return;
		}

		// Threshold check: only trigger incident once N unique real sessions hit the same error.
		$min_sessions = max( 1, (int) Settings::get( 'telemetry.min_sessions_for_alert', 3 ) );
		if ( 'high_season' === Settings::get( 'general.monitoring_mode', 'normal' ) ) {
			$min_sessions = max( 1, $min_sessions - 1 );
		}

		if ( $unique_count >= $min_sessions ) {
			$titles = array(
				'js_error'          => sprintf( 'JavaScript Error on %s Page', ucfirst( $stage ) ),
				'promise_error'     => sprintf( 'Unhandled Promise Error on %s Page', ucfirst( $stage ) ),
				'ajax_error'        => sprintf( 'Checkout / Funnel AJAX Failure (%d)', (int) ( $ev['status'] ?? 500 ) ),
				'dead_click'        => sprintf( 'Dead Submit / Rage-Click Detected on %s', ucfirst( $stage ) ),
				'stuck_spinner'     => 'Infinite Checkout Loading Spinner Detected',
				'payment_dom_empty' => 'Payment Gateway Fields Failed to Render on Checkout',
				'form_error'        => 'Lead Form Submission Error on Live Page',
			);

			$title = $titles[ $type ] ?? sprintf( 'Funnel Telemetry Error: %s', $type );
			$desc  = sprintf(
				"%s\nAffected sessions: %d unique visitors in last %d min.\nSource: %s%s",
				$message,
				$unique_count,
				$win,
				$source ?: $page_url,
				$plugin_slug ? "\nSuspected plugin/theme: {$plugin_slug}" : ''
			);

			IncidentManager::report(
				array(
					'key'          => 'rum_' . $type . '_' . substr( $hash, 0, 12 ),
					'title'        => $title,
					'description'  => $desc,
					'module'       => $module,
					'severity'     => $severity,
					'affected_url' => $page_url,
					'plugin_slug'  => $plugin_slug,
					'meta'         => array_merge( $meta, array( 'unique_sessions' => $unique_count, 'stack' => $stack ) ),
				)
			);
		}
	}

	/**
	 * Classify severity by failure type & funnel stage.
	 */
	private static function classify_severity( string $type, string $stage ): string {
		if ( 'checkout' === $stage && in_array( $type, array( 'ajax_error', 'dead_click', 'stuck_spinner', 'payment_dom_empty' ), true ) ) {
			return 'critical';
		}
		if ( in_array( $type, array( 'ajax_error', 'dead_click', 'form_error', 'payment_dom_empty' ), true ) ) {
			return 'high';
		}
		return 'warning';
	}

	/**
	 * Identify current WordPress/WooCommerce funnel stage.
	 */
	private static function detect_funnel_stage(): string {
		if ( function_exists( 'is_checkout' ) && is_checkout() ) {
			if ( function_exists( 'is_order_received_page' ) && is_order_received_page() ) {
				return 'thankyou';
			}
			return 'checkout';
		}
		if ( function_exists( 'is_cart' ) && is_cart() ) {
			return 'cart';
		}
		if ( function_exists( 'is_product' ) && is_product() ) {
			return 'product';
		}

		// Detect common form shortcodes/blocks in current post content.
		global $post;
		if ( $post instanceof \WP_Post && is_string( $post->post_content ) ) {
			$content = $post->post_content;
			$markers = array(
				'[contact-form-7',
				'[wpforms',
				'[fluentform',
				'[gravityform',
				'[ninja_form',
				'[formidable',
				'[ws_form',
				'wp:contact-form-7/',
				'wp:wpforms/',
				'wp:fluentfom/',
				'wp:gravityforms/',
				'elementor-form',
			);
			foreach ( $markers as $m ) {
				if ( stripos( $content, $m ) !== false ) {
					return 'lead_form';
				}
			}
		}

		// Also monitor paid UTM landing visits automatically.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( isset( $_GET['utm_source'] ) || isset( $_GET['fbclid'] ) || isset( $_GET['gclid'] ) || isset( $_GET['ttclid'] ) ) {
			return 'landing';
		}

		return '';
	}

	/**
	 * Check if current request URI matches any custom monitored URL path.
	 */
	private static function matches_custom_url(): bool {
		$raw = (string) Settings::get( 'telemetry.custom_monitored_urls', '' );
		if ( '' === trim( $raw ) ) {
			return false;
		}
		$current = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( (string) $_SERVER['REQUEST_URI'] ) ) : '/';
		$lines   = preg_split( '/[\r\n]+/', $raw ) ?: array();
		foreach ( $lines as $line ) {
			$line = trim( $line );
			if ( '' !== $line && stripos( $current, $line ) !== false ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Client IP for rate-limiting & session hashing (never stored raw).
	 *
	 * Uses REMOTE_ADDR only. Forwarding headers are client-controlled and spoofable, so they are
	 * honoured solely when a site owner declares a trusted proxy header via the
	 * 'afhm_trusted_proxy_header' filter (e.g. 'HTTP_CF_CONNECTING_IP').
	 */
	private static function get_client_ip(): string {
		$header = (string) apply_filters( 'afhm_trusted_proxy_header', '' );
		if ( '' !== $header && ! empty( $_SERVER[ $header ] ) ) {
			$parts = explode( ',', sanitize_text_field( wp_unslash( (string) $_SERVER[ $header ] ) ) );
			$ip    = trim( $parts[0] );
			if ( filter_var( $ip, FILTER_VALIDATE_IP ) ) {
				return $ip;
			}
		}

		$remote = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( (string) $_SERVER['REMOTE_ADDR'] ) ) : '';
		return filter_var( $remote, FILTER_VALIDATE_IP ) ? $remote : '127.0.0.1';
	}
}
