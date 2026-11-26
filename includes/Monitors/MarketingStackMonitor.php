<?php
/**
 * Marketing Stack Sentinel:
 * - Client-Side Pixel Health (Meta, GA4/GTM, TikTok, Snap, Custom)
 * - Server-Side CAPI & Outbound Marketing Webhook Watchdog (Expired Tokens / 4xx / 5xx)
 * - Paid Landing Pages HTTP / TTFB / SSL Expiry / UTM Preservation Monitor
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

class MarketingStackMonitor {

	/**
	 * Hook into outbound HTTP responses selectively for Server-Side CAPI / Webhook monitoring.
	 */
	public static function init(): void {
		if ( ! Settings::get( 'marketing.enabled', true ) ) {
			return;
		}

		if ( Settings::get( 'marketing.monitor_server_capi', true ) ) {
			add_action( 'http_api_debug', array( __CLASS__, 'inspect_outbound_http' ), 10, 5 );
		}
	}

	/**
	 * Lightweight outbound HTTP watchdog for Meta CAPI, TikTok Events API, Snap CAPI, GA4 MP & custom webhooks.
	 *
	 * @param mixed  $response Response array or WP_Error.
	 * @param string $context  Context ('response').
	 * @param string $class    HTTP transport class.
	 * @param array  $parsed   Request args.
	 * @param string $url      Target URL.
	 */
	public static function inspect_outbound_http( $response, string $context, string $class, array $parsed, string $url ): void {
		if ( 'response' !== $context || '' === $url ) {
			return;
		}

		$host = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
		if ( '' === $host ) {
			return;
		}

		$watched = self::get_watched_capi_hosts();
		if ( ! self::host_matches( $host, $watched ) ) {
			return;
		}

		if ( is_wp_error( $response ) ) {
			Database::increment_metric( 'capi_failed', 1 );
			self::record_capi_failure( $host, 0, $response->get_error_message(), $url );
			return;
		}

		$code = (int) wp_remote_retrieve_response_code( $response );
		if ( $code >= 200 && $code < 300 ) {
			Database::increment_metric( 'capi_sent', 1 );
			IncidentManager::resolve_by_key( 'capi_err_' . md5( $host ), "Server-side tracking to {$host} returned HTTP {$code}." );
			return;
		}

		Database::increment_metric( 'capi_failed', 1 );
		$body    = substr( (string) wp_remote_retrieve_body( $response ), 0, 350 );
		$is_auth = in_array( $code, array( 400, 401, 403 ), true ) || str_contains( $body, 'OAuthException' ) || str_contains( $body, '190' );
		self::record_capi_failure( $host, $code, $body, $url, $is_auth );
	}

	/**
	 * Track CAPI failure threshold and raise alert on expired tokens or repeated errors.
	 */
	private static function record_capi_failure( string $host, int $code, string $excerpt, string $url, bool $is_auth = false ): void {
		$key   = 'afhm_capi_fail_' . md5( $host );
		$count = (int) get_transient( $key ) + 1;
		set_transient( $key, $count, 30 * MINUTE_IN_SECONDS );

		$limit = max( 1, (int) Settings::get( 'marketing.capi_error_threshold', 3 ) );
		if ( $is_auth || $count >= $limit ) {
			$title = $is_auth
				? sprintf( 'Server-Side CAPI Token / Auth Error (%s — HTTP %d)', $host, $code )
				: sprintf( 'Server-Side CAPI / Webhook Failing (%s — HTTP %d)', $host, $code );

			IncidentManager::report(
				array(
					'key'          => 'capi_err_' . md5( $host ),
					'title'        => $title,
					'description'  => sprintf(
						"Outbound tracking call to %s failed %d time(s) (HTTP %d).\nResponse excerpt: %s\nYour ad platforms are not receiving server-side conversion events!",
						$host,
						$count,
						$code,
						$excerpt ?: 'No response body'
					),
					'module'       => 'marketing',
					'severity'     => $is_auth ? 'critical' : 'high',
					'affected_url' => $url,
					'meta'         => array( 'host' => $host, 'http_code' => $code, 'count' => $count ),
				)
			);
		}
	}

	/**
	 * Scheduled audit: Pixel Firing Rate drop check + Paid Landing Pages (HTTP, TTFB, SSL, UTM retention).
	 *
	 * @param string $trigger_source Trigger source.
	 * @return array<string, mixed>
	 */
	public static function run_audit( string $trigger_source = 'cron' ): array {
		$start = microtime( true );
		if ( ! Settings::get( 'marketing.enabled', true ) ) {
			return array( 'status' => 'skipped', 'summary' => 'Marketing monitor disabled.' );
		}

		$issues  = array();
		$details = array();

		// 1. Evaluate client-side pixel firing health (tolerant of normal ad-blocker rate).
		$px = self::audit_pixel_firing_rate();
		$details['pixels'] = $px;
		if ( ! empty( $px['issue'] ) ) {
			$issues[] = $px['issue'];
		}

		// 2. Audit configured paid Landing Pages (HTTP 200, UTM preservation, SSL expiry).
		$lps = self::audit_landing_pages();
		$details['landing_pages'] = $lps;
		foreach ( $lps as $lp ) {
			if ( ! empty( $lp['issues'] ) ) {
				$issues[] = $lp['url'] . ': ' . implode( '; ', $lp['issues'] );
			}
		}

		// 3. Check root site SSL certificate expiry.
		$ssl = self::check_ssl_expiry( home_url( '/' ) );
		$details['ssl'] = $ssl;
		if ( ! empty( $ssl['issue'] ) ) {
			$issues[] = $ssl['issue'];
		}

		$duration_ms = (int) round( ( microtime( true ) - $start ) * 1000 );
		$status      = empty( $issues ) ? 'pass' : 'fail';
		$summary     = empty( $issues )
			? sprintf( 'Tracking, SSL (%s days left), and %d landing page(s) healthy.', $ssl['days_remaining'] ?? 'N/A', count( $lps ) )
			: implode( ' | ', $issues );

		CacheNonceChecker::log_check( 'marketing_stack', $trigger_source, $status, $duration_ms, $summary, $details );

		return array(
			'status'      => $status,
			'duration_ms' => $duration_ms,
			'summary'     => $summary,
			'details'     => $details,
		);
	}

	/**
	 * Compare client-side pixel failure rate over last 2 hours to detect broken tracking scripts.
	 *
	 * @return array<string, mixed>
	 */
	private static function audit_pixel_firing_rate(): array {
		global $wpdb;
		$table = Database::table( 'metrics_hourly' );
		$since = gmdate( 'Y-m-d H:00:00', time() - ( 2 * HOUR_IN_SECONDS ) );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$row = $wpdb->get_row(
			$wpdb->prepare(
				'SELECT COALESCE(SUM(pixel_loads),0) AS ok_cnt, COALESCE(SUM(pixel_failures),0) AS fail_cnt FROM %i WHERE bucket_hour >= %s',
				$table,
				$since
			),
			ARRAY_A
		);

		$ok    = (int) ( $row['ok_cnt'] ?? 0 );
		$fail  = (int) ( $row['fail_cnt'] ?? 0 );
		$total = $ok + $fail;
		$rate  = $total > 0 ? round( ( $fail / $total ) * 100, 1 ) : 0.0;
		$limit = max( 35, min( 95, (int) Settings::get( 'marketing.pixel_drop_threshold_pct', 55 ) ) );
		$issue = '';

		if ( $total >= 10 && $rate >= $limit ) {
			$issue = sprintf( 'Tracking Pixel Failure Rate Spiked to %.1f%% (%d failed / %d checks in 2h). Check cache/minification or cookie consent rules!', $rate, $fail, $total );
			IncidentManager::report(
				array(
					'key'          => 'marketing_pixel_drop',
					'title'        => sprintf( 'Ad Tracking Pixel Not Firing (%.1f%% Failure Rate)', $rate ),
					'description'  => $issue,
					'module'       => 'marketing',
					'severity'     => 'high',
					'affected_url' => home_url( '/' ),
					'meta'         => array( 'ok' => $ok, 'fail' => $fail, 'rate' => $rate ),
				)
			);
		} elseif ( $total >= 5 && $rate < $limit ) {
			IncidentManager::resolve_by_key( 'marketing_pixel_drop', 'Pixel firing rate recovered.' );
		}

		return array( 'ok' => $ok, 'fail' => $fail, 'failure_rate_pct' => $rate, 'issue' => $issue );
	}

	/**
	 * Audit paid landing page URLs for HTTP status, TTFB, and UTM query-string preservation on redirects.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private static function audit_landing_pages(): array {
		$raw  = (string) Settings::get( 'marketing.landing_pages_list', '' );
		$urls = array_values( array_filter( array_map( 'trim', preg_split( '/[\r\n]+/', $raw ) ?: array() ) ) );
		$out  = array();

		$check_utm = (bool) Settings::get( 'marketing.check_utm_preservation', true );

		foreach ( array_slice( $urls, 0, 15 ) as $url ) {
			$url = esc_url_raw( $url );
			if ( '' === $url ) {
				continue;
			}
			$test_url = $check_utm ? add_query_arg( array( 'utm_source' => 'afhm_probe', 'utm_campaign' => 'health' ), $url ) : $url;
			$t0       = microtime( true );
			$res      = wp_remote_get(
				$test_url,
				array(
					'timeout'     => 12,
					'redirection' => 0, // Inspect initial redirect for UTM stripping!
					'sslverify'   => (bool) apply_filters( 'afhm_http_sslverify', true ),
					'headers'     => array( 'User-Agent' => 'AbdelhamedFunnel-LPGuard/1.0' ),
				)
			);
			$ttfb   = (int) round( ( microtime( true ) - $t0 ) * 1000 );
			$issues = array();
			$code   = 0;

			if ( is_wp_error( $res ) ) {
				$issues[] = 'Unreachable: ' . $res->get_error_message();
			} else {
				$code = (int) wp_remote_retrieve_response_code( $res );
				if ( $code >= 400 ) {
					$issues[] = "HTTP {$code}";
				} elseif ( $code >= 300 && $code < 400 ) {
					$location = (string) wp_remote_retrieve_header( $res, 'location' );
					if ( $check_utm && '' !== $location && ! str_contains( $location, 'utm_source=afhm_probe' ) ) {
						$issues[] = 'Redirect strips UTM parameters! (' . $location . ')';
					}
				}
			}

			if ( ! empty( $issues ) ) {
				IncidentManager::report(
					array(
						'key'          => 'lp_health_' . md5( $url ),
						'title'        => 'Paid Landing Page Issue Detected',
						'description'  => $url . ' -> ' . implode( '; ', $issues ),
						'module'       => 'marketing',
						'severity'     => ( $code >= 400 || 0 === $code ) ? 'critical' : 'high',
						'affected_url' => $url,
					)
				);
			} else {
				IncidentManager::resolve_by_key( 'lp_health_' . md5( $url ) );
			}

			$out[] = array(
				'url'     => $url,
				'code'    => $code,
				'ttfb_ms' => $ttfb,
				'issues'  => $issues,
			);
		}

		return $out;
	}

	/**
	 * Inspect TLS/SSL certificate remaining validity days using PHP OpenSSL stream context.
	 *
	 * @return array<string, mixed>
	 */
	public static function check_ssl_expiry( string $url ): array {
		$host = (string) wp_parse_url( $url, PHP_URL_HOST );
		if ( '' === $host || in_array( $host, array( 'localhost', '127.0.0.1' ), true ) || ! function_exists( 'stream_socket_client' ) || ! function_exists( 'openssl_x509_parse' ) ) {
			return array( 'checked' => false, 'days_remaining' => null, 'issue' => '' );
		}

		$ctx = stream_context_create(
			array(
				'ssl' => array(
					'capture_peer_cert' => true,
					'verify_peer'       => false,
					'verify_peer_name'  => false,
				),
			)
		);

		$errno  = 0;
		$errstr = '';
		$client = @stream_socket_client( "ssl://{$host}:443", $errno, $errstr, 6, STREAM_CLIENT_CONNECT, $ctx );
		if ( ! $client ) {
			return array( 'checked' => false, 'days_remaining' => null, 'issue' => '' );
		}

		$params = stream_context_get_params( $client );
		stream_socket_shutdown( $client, STREAM_SHUT_RDWR );
		unset( $client );

		if ( empty( $params['options']['ssl']['peer_certificate'] ) ) {
			return array( 'checked' => false, 'days_remaining' => null, 'issue' => '' );
		}

		$cert = openssl_x509_parse( $params['options']['ssl']['peer_certificate'] );
		if ( ! is_array( $cert ) || empty( $cert['validTo_time_t'] ) ) {
			return array( 'checked' => false, 'days_remaining' => null, 'issue' => '' );
		}

		$days_left = (int) floor( ( (int) $cert['validTo_time_t'] - time() ) / DAY_IN_SECONDS );
		$warn_days = max( 3, (int) Settings::get( 'marketing.check_ssl_days_warning', 14 ) );
		$issue     = '';

		if ( $days_left <= $warn_days ) {
			$issue = sprintf( 'SSL certificate for %s expires in %d day(s)!', $host, $days_left );
			IncidentManager::report(
				array(
					'key'          => 'ssl_expiry_' . md5( $host ),
					'title'        => sprintf( 'SSL Certificate Expiring Soon (%d Days Left)', $days_left ),
					'description'  => $issue,
					'module'       => 'marketing',
					'severity'     => $days_left <= 3 ? 'critical' : 'high',
					'affected_url' => $url,
				)
			);
		} else {
			IncidentManager::resolve_by_key( 'ssl_expiry_' . md5( $host ) );
		}

		return array(
			'checked'        => true,
			'host'           => $host,
			'days_remaining' => $days_left,
			'valid_to'       => gmdate( 'Y-m-d', (int) $cert['validTo_time_t'] ),
			'issue'          => $issue,
		);
	}

	/**
	 * Build combined list of monitored CAPI & custom webhook hosts.
	 *
	 * @return array<int, string>
	 */
	public static function get_watched_capi_hosts(): array {
		$raw1 = (string) Settings::get( 'marketing.monitored_capi_hosts', '' );
		$raw2 = (string) Settings::get( 'marketing.custom_webhook_hosts', '' );
		$all  = preg_split( '/[\r\n,]+/', $raw1 . "\n" . $raw2 ) ?: array();

		return array_values( array_unique( array_filter( array_map( static fn( $h ) => strtolower( trim( $h ) ), $all ) ) ) );
	}

	/**
	 * Match exact host or subdomain.
	 *
	 * @param array<int, string> $watched List of watched hosts.
	 */
	public static function host_matches( string $host, array $watched ): bool {
		foreach ( $watched as $w ) {
			if ( $host === $w || str_ends_with( $host, '.' . $w ) ) {
				return true;
			}
		}
		return false;
	}
}
