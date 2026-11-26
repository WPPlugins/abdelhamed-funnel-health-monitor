<?php
/**
 * Central Settings Repository with Schema Defaults, Sanitization, Import/Export.
 *
 * @package AbdelhamedFunnel\Core
 */

declare(strict_types=1);

namespace AbdelhamedFunnel\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Settings {

	public const OPTION_KEY = 'afhm_settings';

	/**
	 * In-memory cache.
	 *
	 * @var array<string, mixed>|null
	 */
	private static ?array $cache = null;

	/**
	 * Full default configuration covering all 8 plugin modules.
	 *
	 * @return array<string, mixed>
	 */
	public static function defaults(): array {
		$admin_email = function_exists( 'get_option' ) ? (string) get_option( 'admin_email', '' ) : '';
		$currency    = function_exists( 'get_woocommerce_currency' ) ? (string) get_woocommerce_currency() : 'USD';

		return array(
			'general'     => array(
				'enabled'                  => true,
				'ui_language'              => 'auto', // auto | en | ar
				'theme_mode'               => 'light', // light | dark
				'show_admin_bar'           => true,
				'show_dashboard_widget'    => true,
				'retention_days'           => 30,
				'currency_code'            => $currency,
				'delete_data_on_uninstall' => false,
				'monitoring_mode'          => 'normal', // normal | high_season | maintenance
				'maintenance_until'        => '',
			),
			'telemetry'   => array(
				'enabled'                  => true,
				'load_on_all_pages'        => false,
				'custom_monitored_urls'    => '',
				'sampling_rate'            => 100, // 10 - 100%
				'track_js_errors'          => true,
				'track_ajax_errors'        => true,
				'track_dead_clicks'        => true,
				'dead_click_threshold'     => 3,
				'track_stuck_spinner'      => true,
				'stuck_spinner_seconds'    => 15,
				'track_payment_dom'        => true,
				'min_sessions_for_alert'   => 3,
				'session_window_minutes'   => 15,
				'ignored_error_patterns'   => "ResizeObserver loop\nScript error.\nfb_xd_fragment",
			),
			'woocommerce' => array(
				'enabled'                   => true,
				'ghost_checkout_enabled'    => true,
				'ghost_interval'            => 'hourly', // 15min | 30min | hourly | 6hours | daily
				'check_cache_nonce'         => true,
				'check_gateways'            => true,
				'check_shipping_methods'    => true,
				'check_action_scheduler'    => true,
				'as_overdue_threshold'      => 25,
				'as_failed_threshold'       => 10,
				'failed_order_spike_count'  => 3,
				'failed_order_window_mins'  => 30,
				'failed_order_ratio_pct'    => 35,
				'scan_wc_logs'              => true,
				'checkout_ttfb_max_ms'      => 3500,
			),
			'forms'       => array(
				'enabled'                  => true,
				'monitor_cf7'              => true,
				'monitor_wpforms'          => true,
				'monitor_elementor'        => true,
				'monitor_fluentforms'      => true,
				'monitor_gravityforms'     => true,
				'monitor_ninjaforms'       => true,
				'monitor_formidable'       => true,
				'monitor_wsform'           => true,
				'custom_form_selectors'    => '',
				'capture_failed_emails'    => true,
				'alert_on_email_fail'      => true,
				'check_smtp_configured'    => true,
				'captcha_fail_threshold'   => 5,
				'smoke_test_urls'          => '',
				'zero_leads_hours'         => 24,
			),
			'anomaly'     => array(
				'enabled'                   => true,
				'use_smart_baseline'        => true,
				'baseline_days'             => 28,
				'drop_threshold_pct'        => 75,
				'require_active_traffic'    => true,
				'min_hourly_visits'         => 15,
				'manual_zero_order_hours'   => 6,
				'quiet_hours_enabled'       => true,
				'quiet_hours_start'         => '01:00',
				'quiet_hours_end'           => '08:00',
				'track_utm_traffic'         => true,
				'funnel_leak_detection'     => true,
			),
			'marketing'   => array(
				'enabled'                  => true,
				'monitor_meta_pixel'       => true,
				'monitor_ga4_gtm'          => true,
				'monitor_tiktok_pixel'     => false,
				'monitor_snap_pixel'       => false,
				'custom_pixel_globals'     => '',
				'pixel_drop_threshold_pct' => 55,
				'monitor_server_capi'      => true,
				'monitored_capi_hosts'     => "graph.facebook.com\nbusiness-api.tiktok.com\ntr.snapchat.com\nwww.google-analytics.com",
				'custom_webhook_hosts'     => '',
				'capi_error_threshold'     => 3,
				'landing_pages_list'       => '',
				'check_ssl_days_warning'   => 14,
				'check_utm_preservation'   => true,
				'ad_brake_enabled'         => false,
				'ad_brake_webhook_url'     => '',
				'ad_brake_secret'          => '',
				'ad_brake_delay_minutes'   => 15,
				'ad_brake_auto_resume'     => true,
			),
			'guard'       => array(
				'enabled'                     => true,
				'log_site_changes'            => true,
				'post_update_smoke_test'      => true,
				'post_update_delay_seconds'   => 30,
				'blame_window_hours'          => 24,
				'capture_fatal_errors'        => true,
				'fatal_paths_only'            => false,
			),
			'alerts'      => array(
				'cooldown_minutes'           => 30,
				'send_recovery_alerts'       => true,
				'escalation_enabled'         => false,
				'escalation_minutes'         => 15,
				'escalation_email'           => '',
				'escalation_telegram_chat'   => '',
				'routing'                    => array(
					'critical' => array( 'telegram', 'whatsapp', 'slack', 'discord', 'email', 'webhook' ),
					'high'     => array( 'telegram', 'whatsapp', 'slack', 'discord', 'email', 'webhook' ),
					'warning'  => array( 'slack', 'email', 'telegram' ),
					'info'     => array( 'email' ),
				),
				'telegram'                   => array(
					'enabled'   => false,
					'bot_token' => '',
					'chat_id'   => '',
				),
				'whatsapp'                   => array(
					'enabled'         => false,
					'driver'          => 'meta_cloud', // meta_cloud | evolution | ultramsg | twilio | custom
					'api_url'         => '',
					'api_token'       => '',
					'phone_number_id' => '',
					'instance_id'     => '',
					'account_sid'     => '',
					'from_number'     => '',
					'to_numbers'      => '',
				),
				'slack'                      => array(
					'enabled'     => false,
					'webhook_url' => '',
				),
				'discord'                    => array(
					'enabled'     => false,
					'webhook_url' => '',
				),
				'email'                      => array(
					'enabled'    => true,
					'recipients' => $admin_email,
				),
				'webhook'                    => array(
					'enabled'        => false,
					'url'            => '',
					'secret'         => '',
					'custom_headers' => '',
				),
				'heartbeat'                  => array(
					'enabled'           => false,
					'ping_url'          => '',
					'fail_url'          => '',
					'min_health_score'  => 60,
				),
			),
			'reports'     => array(
				'scheduled_enabled' => false,
				'frequency'         => 'weekly', // weekly | monthly
				'recipients'        => $admin_email,
				'include_revenue'   => true,
				'include_changes'   => true,
			),
		);
	}

	/**
	 * Ensure default option exists on activation.
	 */
	public static function ensure_defaults(): void {
		$existing = get_option( self::OPTION_KEY, null );
		if ( ! is_array( $existing ) ) {
			add_option( self::OPTION_KEY, self::defaults(), '', false );
		} else {
			update_option( self::OPTION_KEY, self::recursive_merge( self::defaults(), $existing ), false );
		}

		if ( ! get_option( 'afhm_hmac_secret' ) ) {
			add_option( 'afhm_hmac_secret', wp_generate_password( 48, true, true ), '', false );
		}

		self::$cache = null;
	}

	/**
	 * Retrieve merged settings.
	 *
	 * @return array<string, mixed>
	 */
	public static function get_all(): array {
		if ( null === self::$cache ) {
			$saved       = function_exists( 'get_option' ) ? get_option( self::OPTION_KEY, array() ) : array();
			$saved       = is_array( $saved ) ? $saved : array();
			self::$cache = self::recursive_merge( self::defaults(), $saved );
		}

		return self::$cache;
	}

	/**
	 * Get a nested setting using dot notation (e.g., 'alerts.telegram.enabled').
	 *
	 * @param string $path    Dot-separated path.
	 * @param mixed  $default Fallback value.
	 * @return mixed
	 */
	public static function get( string $path, $default = null ) {
		$data = self::get_all();
		$keys = explode( '.', $path );

		foreach ( $keys as $key ) {
			if ( ! is_array( $data ) || ! array_key_exists( $key, $data ) ) {
				return $default;
			}
			$data = $data[ $key ];
		}

		return $data;
	}

	/**
	 * Save partial or full settings safely.
	 *
	 * @param array<string, mixed> $input Raw settings array.
	 * @return array<string, mixed>
	 */
	public static function update( array $input ): array {
		$current   = self::get_all();
		$defaults  = self::defaults();
		$sanitized = self::sanitize_recursive( $defaults, $current, $input );

		update_option( self::OPTION_KEY, $sanitized, false );
		self::$cache = $sanitized;

		return $sanitized;
	}

	/**
	 * Reset in-memory cache.
	 */
	public static function reset_cache(): void {
		self::$cache = null;
	}

	/**
	 * Export all settings + White-Label config as JSON string.
	 */
	public static function export_json(): string {
		$payload = array(
			'plugin'      => 'abdelhamed-funnel-health-monitor',
			'version'     => AFHM_VERSION,
			'exported_at' => gmdate( 'c' ),
			'settings'    => self::get_all(),
			'whitelabel'  => \AbdelhamedFunnel\Agency\WhiteLabel::get_all(),
		);

		return (string) wp_json_encode( $payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
	}

	/**
	 * Import settings from JSON string.
	 *
	 * @return array{ok: bool, message: string}
	 */
	public static function import_json( string $json ): array {
		$decoded = json_decode( $json, true );
		if ( ! is_array( $decoded ) || ( $decoded['plugin'] ?? '' ) !== 'abdelhamed-funnel-health-monitor' || ! isset( $decoded['settings'] ) || ! is_array( $decoded['settings'] ) ) {
			return array(
				'ok'      => false,
				'message' => afhm_t( 'Invalid Abdelhamed Funnel Health Monitor configuration JSON.' ),
			);
		}

		self::update( $decoded['settings'] );

		if ( isset( $decoded['whitelabel'] ) && is_array( $decoded['whitelabel'] ) ) {
			\AbdelhamedFunnel\Agency\WhiteLabel::update( $decoded['whitelabel'] );
		}

		return array(
			'ok'      => true,
			'message' => afhm_t( 'Configuration imported successfully.' ),
		);
	}

	/**
	 * Check if plugin is currently in maintenance mode.
	 */
	public static function is_in_maintenance(): bool {
		$mode = (string) self::get( 'general.monitoring_mode', 'normal' );
		if ( 'maintenance' !== $mode ) {
			return false;
		}

		$until = (string) self::get( 'general.maintenance_until', '' );
		if ( '' === $until ) {
			return true;
		}

		$ts = strtotime( $until );
		return false !== $ts && time() < $ts;
	}

	/**
	 * Deep-merge saved array onto defaults.
	 *
	 * @param array<string, mixed> $defaults Base schema.
	 * @param array<string, mixed> $saved    Saved values.
	 * @return array<string, mixed>
	 */
	private static function recursive_merge( array $defaults, array $saved ): array {
		$result = $defaults;

		foreach ( $saved as $key => $value ) {
			if ( array_key_exists( $key, $defaults ) && is_array( $defaults[ $key ] ) && is_array( $value ) && ! self::is_list_array( $defaults[ $key ] ) ) {
				$result[ $key ] = self::recursive_merge( $defaults[ $key ], $value );
			} elseif ( array_key_exists( $key, $defaults ) ) {
				$result[ $key ] = $value;
			}
		}

		return $result;
	}

	/**
	 * Type-aware recursive sanitizer against defaults schema.
	 *
	 * @param array<string, mixed> $schema  Default schema.
	 * @param array<string, mixed> $current Current stored data.
	 * @param array<string, mixed> $input   Incoming user data.
	 * @return array<string, mixed>
	 */
	private static function sanitize_recursive( array $schema, array $current, array $input ): array {
		$out = $current;

		foreach ( $schema as $key => $default_val ) {
			if ( ! array_key_exists( $key, $input ) ) {
				continue;
			}

			$raw = $input[ $key ];

			if ( is_bool( $default_val ) ) {
				$out[ $key ] = filter_var( $raw, FILTER_VALIDATE_BOOLEAN );
			} elseif ( is_int( $default_val ) ) {
				$out[ $key ] = max( 0, (int) $raw );
			} elseif ( is_array( $default_val ) ) {
				if ( self::is_list_array( $default_val ) ) {
					$out[ $key ] = is_array( $raw ) ? array_values( array_map( 'sanitize_key', $raw ) ) : array();
				} elseif ( is_array( $raw ) ) {
					$cur_sub     = isset( $current[ $key ] ) && is_array( $current[ $key ] ) ? $current[ $key ] : $default_val;
					$out[ $key ] = self::sanitize_recursive( $default_val, $cur_sub, $raw );
				}
			} elseif ( is_string( $default_val ) ) {
				if ( str_contains( (string) $key, 'url' ) ) {
					$out[ $key ] = esc_url_raw( trim( (string) $raw ) );
				} elseif ( in_array( $key, array( 'ignored_error_patterns', 'custom_monitored_urls', 'monitored_capi_hosts', 'custom_webhook_hosts', 'landing_pages_list', 'custom_headers', 'custom_form_selectors', 'custom_pixel_globals', 'smoke_test_urls', 'to_numbers', 'recipients' ), true ) ) {
					$out[ $key ] = sanitize_textarea_field( (string) $raw );
				} else {
					$out[ $key ] = sanitize_text_field( (string) $raw );
				}
			}
		}

		return $out;
	}

	/**
	 * Determine if an array is a sequential list.
	 *
	 * @param array<mixed> $arr Input array.
	 */
	private static function is_list_array( array $arr ): bool {
		if ( empty( $arr ) ) {
			return false;
		}
		return array_keys( $arr ) === range( 0, count( $arr ) - 1 );
	}
}
