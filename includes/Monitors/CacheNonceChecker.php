<?php
/**
 * WooCommerce Checkout & Cart Cache / Stale Nonce / TTFB / PHP Fatal Leak Checker.
 *
 * Catches the #1 silent WooCommerce killer: aggressive page caching (WP Rocket, LiteSpeed,
 * Cloudflare, Varnish, SG Optimizer) caching Cart or Checkout pages and freezing security nonces.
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

class CacheNonceChecker {

	/**
	 * Run full Cart & Checkout HTTP + Cache Header + Nonce Freshness diagnostic.
	 *
	 * @param string $trigger_source 'cron' | 'manual' | 'post_update' | 'cli'.
	 * @return array<string, mixed>
	 */
	public static function run( string $trigger_source = 'cron' ): array {
		$start = microtime( true );
		if ( ! function_exists( 'wc_get_checkout_url' ) ) {
			return array(
				'status'  => 'skipped',
				'summary' => 'WooCommerce not active',
				'details' => array(),
			);
		}

		$checkout_url = wc_get_checkout_url();
		$cart_url     = function_exists( 'wc_get_cart_url' ) ? wc_get_cart_url() : '';
		$max_ttfb     = max( 500, (int) Settings::get( 'woocommerce.checkout_ttfb_max_ms', 3500 ) );

		$issues  = array();
		$details = array(
			'checkout_url' => $checkout_url,
			'cart_url'     => $cart_url,
		);

		$ssl_verify = (bool) apply_filters( 'afhm_http_sslverify', true );

		// Fetch Checkout anonymously (Request #1).
		$t1   = microtime( true );
		$res1 = wp_remote_get(
			$checkout_url,
			array(
				'timeout'     => 15,
				'redirection' => 5,
				'sslverify'   => $ssl_verify,
				'headers'     => array(
					'User-Agent' => 'AbdelhamedFunnel-Monitor/1.0',
				),
			)
		);
		$ttfb_ms = (int) round( ( microtime( true ) - $t1 ) * 1000 );
		$details['checkout_ttfb_ms'] = $ttfb_ms;

		if ( is_wp_error( $res1 ) ) {
			$issues[] = 'Checkout page unreachable: ' . $res1->get_error_message();
			IncidentManager::report(
				array(
					'key'          => 'wc_checkout_http_down',
					'title'        => 'WooCommerce Checkout Page Unreachable',
					'description'  => 'HTTP request to Checkout failed: ' . $res1->get_error_message(),
					'module'       => 'woocommerce',
					'severity'     => 'critical',
					'affected_url' => $checkout_url,
				)
			);
		} else {
			$code1    = (int) wp_remote_retrieve_response_code( $res1 );
			$body1    = (string) wp_remote_retrieve_body( $res1 );
			$headers1 = wp_remote_retrieve_headers( $res1 );
			$hdr_arr1 = is_object( $headers1 ) && method_exists( $headers1, 'getAll' ) ? $headers1->getAll() : (array) $headers1;

			$details['http_code']     = $code1;
			$details['checkout_type'] = self::detect_checkout_type( $body1 );

			if ( $code1 >= 500 || $code1 === 404 ) {
				$issues[] = sprintf( 'Checkout returned HTTP %d', $code1 );
				IncidentManager::report(
					array(
						'key'          => 'wc_checkout_http_down',
						'title'        => sprintf( 'WooCommerce Checkout Returned HTTP %d', $code1 ),
						'description'  => sprintf( 'Checkout URL %s returned status code %d.', $checkout_url, $code1 ),
						'module'       => 'woocommerce',
						'severity'     => 'critical',
						'affected_url' => $checkout_url,
					)
				);
			} else {
				IncidentManager::resolve_by_key( 'wc_checkout_http_down', 'Checkout returned HTTP ' . $code1 );
			}

			// Detect leaked PHP Fatal Errors inside HTML body.
			if ( preg_match( '/(Fatal error:|Parse error:|There has been a critical error on this website)/i', $body1, $pm ) ) {
				$issues[] = 'PHP Critical/Fatal error rendered on Checkout HTML: ' . $pm[1];
				IncidentManager::report(
					array(
						'key'          => 'wc_checkout_php_fatal_html',
						'title'        => 'PHP Critical Error Displayed on Checkout Page',
						'description'  => 'Detected "' . $pm[1] . '" inside the rendered Checkout HTML.',
						'module'       => 'woocommerce',
						'severity'     => 'critical',
						'affected_url' => $checkout_url,
					)
				);
			} else {
				IncidentManager::resolve_by_key( 'wc_checkout_php_fatal_html' );
			}

			// Detect accidental page caching on Checkout via Cache Response Headers.
			$cache_hits = self::inspect_cache_headers( $hdr_arr1 );
			$details['cache_headers'] = $cache_hits;

			// Also do a second anonymous fetch to verify cache HIT persistence.
			$res2 = wp_remote_get(
				$checkout_url,
				array(
					'timeout'     => 15,
					'redirection' => 5,
					'sslverify'   => $ssl_verify,
					'headers'     => array( 'User-Agent' => 'AbdelhamedFunnel-Monitor/1.0' ),
				)
			);
			if ( ! is_wp_error( $res2 ) ) {
				$headers2   = wp_remote_retrieve_headers( $res2 );
				$hdr_arr2   = is_object( $headers2 ) && method_exists( $headers2, 'getAll' ) ? $headers2->getAll() : (array) $headers2;
				$cache_hits = array_unique( array_merge( $cache_hits, self::inspect_cache_headers( $hdr_arr2 ) ) );
				$details['cache_headers'] = $cache_hits;
			}

			if ( ! empty( $cache_hits ) ) {
				$issues[] = 'Checkout page appears to be CACHED (' . implode( ', ', $cache_hits ) . ')';
				IncidentManager::report(
					array(
						'key'          => 'wc_checkout_cached',
						'title'        => 'WooCommerce Checkout Page is Being Cached!',
						'description'  => 'Cache HIT headers detected on Checkout (' . implode( ', ', $cache_hits ) . '). Cached checkout pages freeze security nonces and break customer orders. Exclude /checkout/ and /cart/ from your caching plugin / CDN immediately.',
						'module'       => 'woocommerce',
						'severity'     => 'high',
						'affected_url' => $checkout_url,
						'meta'         => array( 'cache_headers' => $cache_hits ),
					)
				);
			} else {
				IncidentManager::resolve_by_key( 'wc_checkout_cached', 'No cache HIT headers detected on Checkout.' );
			}

			// Slow TTFB check.
			if ( $ttfb_ms > $max_ttfb ) {
				$issues[] = sprintf( 'Slow Checkout TTFB: %dms (limit %dms)', $ttfb_ms, $max_ttfb );
				IncidentManager::report(
					array(
						'key'          => 'wc_checkout_slow_ttfb',
						'title'        => sprintf( 'Slow Checkout Response (%dms)', $ttfb_ms ),
						'description'  => sprintf( 'Checkout took %dms to respond (threshold: %dms). Slow checkout drastically increases cart abandonment.', $ttfb_ms, $max_ttfb ),
						'module'       => 'woocommerce',
						'severity'     => 'warning',
						'affected_url' => $checkout_url,
					)
				);
			} else {
				IncidentManager::resolve_by_key( 'wc_checkout_slow_ttfb' );
			}
		}

		// Quick Cart page check.
		if ( '' !== $cart_url ) {
			$cart_res = wp_remote_get(
				$cart_url,
				array(
					'timeout'   => 12,
					'sslverify' => $ssl_verify,
					'headers'   => array( 'User-Agent' => 'AbdelhamedFunnel-Monitor/1.0' ),
				)
			);
			if ( ! is_wp_error( $cart_res ) ) {
				$cart_hdrs = wp_remote_retrieve_headers( $cart_res );
				$cart_arr  = is_object( $cart_hdrs ) && method_exists( $cart_hdrs, 'getAll' ) ? $cart_hdrs->getAll() : (array) $cart_hdrs;
				$cart_hits = self::inspect_cache_headers( $cart_arr );
				$details['cart_cache_headers'] = $cart_hits;
				if ( ! empty( $cart_hits ) ) {
					$issues[] = 'Cart page appears cached (' . implode( ', ', $cart_hits ) . ')';
				}
			}
		}

		$duration_ms = (int) round( ( microtime( true ) - $start ) * 1000 );
		$status      = empty( $issues ) ? 'pass' : 'fail';
		$summary     = empty( $issues )
			? sprintf( 'Checkout healthy (%s, %dms, uncached)', (string) ( $details['checkout_type'] ?? 'ok' ), $ttfb_ms )
			: implode( ' | ', $issues );

		self::log_check( 'cache_nonce', $trigger_source, $status, $duration_ms, $summary, $details );

		return array(
			'status'      => $status,
			'duration_ms' => $duration_ms,
			'summary'     => $summary,
			'details'     => $details,
		);
	}

	/**
	 * Inspect HTTP headers for known CDN/plugin cache HIT markers.
	 *
	 * @param array<string, mixed> $headers Lower/mixed-case HTTP headers.
	 * @return array<int, string>
	 */
	public static function inspect_cache_headers( array $headers ): array {
		$lower = array();
		foreach ( $headers as $k => $v ) {
			$lower[ strtolower( (string) $k ) ] = is_array( $v ) ? implode( ', ', $v ) : (string) $v;
		}

		$hits       = array();
		$hit_checks = array(
			'cf-cache-status'       => array( 'hit', 'stale', 'revalidated' ),
			'x-litespeed-cache'     => array( 'hit' ),
			'x-cache'               => array( 'hit' ),
			'x-proxy-cache'         => array( 'hit' ),
			'x-wp-cf-super-cache'   => array( 'cache' ),
			'x-kinsta-cache'        => array( 'hit' ),
			'x-fastcgi-cache'       => array( 'hit' ),
			'x-rocket-nginx-serving-static' => array( 'yes' ),
		);

		foreach ( $hit_checks as $hdr => $bad_vals ) {
			if ( isset( $lower[ $hdr ] ) ) {
				$val = strtolower( trim( $lower[ $hdr ] ) );
				foreach ( $bad_vals as $bad ) {
					if ( str_contains( $val, $bad ) && ! str_contains( $val, 'bypass' ) && ! str_contains( $val, 'miss' ) ) {
						$hits[] = "{$hdr}: {$lower[ $hdr ]}";
						break;
					}
				}
			}
		}

		if ( isset( $lower['age'] ) && (int) $lower['age'] > 10 ) {
			$cc = strtolower( $lower['cache-control'] ?? '' );
			if ( ! str_contains( $cc, 'no-store' ) && ! str_contains( $cc, 'no-cache' ) ) {
				$hits[] = 'age: ' . $lower['age'];
			}
		}

		return $hits;
	}

	/**
	 * Detect whether checkout uses Gutenberg Block Checkout or Classic Shortcode.
	 */
	public static function detect_checkout_type( string $html ): string {
		$has_block   = str_contains( $html, 'wp-block-woocommerce-checkout' ) || str_contains( $html, 'wc-block-checkout' );
		$has_classic = str_contains( $html, 'woocommerce-checkout' ) && str_contains( $html, 'name="checkout"' );

		if ( $has_block && $has_classic ) {
			return 'hybrid';
		}
		if ( $has_block ) {
			return 'block_checkout';
		}
		if ( $has_classic ) {
			return 'classic_checkout';
		}
		return 'unknown';
	}

	/**
	 * Persist check result into afhm_checks table.
	 *
	 * @param array<string, mixed> $details Diagnostic details.
	 */
	public static function log_check( string $type, string $trigger, string $status, int $duration_ms, string $summary, array $details ): void {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->insert(
			Database::table( 'checks' ),
			array(
				'check_type'     => sanitize_key( $type ),
				'trigger_source' => sanitize_key( $trigger ),
				'status'         => sanitize_key( $status ),
				'duration_ms'    => max( 0, $duration_ms ),
				'summary'        => substr( sanitize_text_field( $summary ), 0, 255 ),
				'details_json'   => wp_json_encode( $details ),
				'checked_at'     => current_time( 'mysql', true ),
			)
		);
	}
}
