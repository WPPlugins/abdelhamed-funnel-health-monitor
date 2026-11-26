<?php
/**
 * Deep WooCommerce Operations Monitor: Real Orders, Failed-Order Spikes, Gateway Logs & Action Scheduler.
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

class WooCommerceMonitor {

	/**
	 * Attach real-time WooCommerce hooks.
	 */
	public static function init(): void {
		if ( ! class_exists( 'WooCommerce' ) || ! Settings::get( 'woocommerce.enabled', true ) ) {
			return;
		}

		add_action( 'woocommerce_add_to_cart', array( __CLASS__, 'on_add_to_cart' ), 20 );
		add_action( 'woocommerce_order_status_changed', array( __CLASS__, 'on_order_status_changed' ), 20, 4 );
		add_action( 'woocommerce_checkout_order_created', array( __CLASS__, 'on_order_created' ), 20, 1 );
	}

	/**
	 * Track Add-to-Cart events into hourly funnel metrics.
	 */
	public static function on_add_to_cart(): void {
		Database::increment_metric( 'add_to_cart', 1 );
	}

	/**
	 * Track newly created real orders (ignoring Ghost test orders).
	 *
	 * @param \WC_Order $order Order object.
	 */
	public static function on_order_created( $order ): void {
		if ( ! is_object( $order ) || ! method_exists( $order, 'get_meta' ) ) {
			return;
		}
		if ( 'yes' === $order->get_meta( '_afhm_is_ghost_test' ) ) {
			return;
		}
		// COD or on-hold orders count toward completed checkout intent immediately.
		if ( in_array( $order->get_payment_method(), array( 'cod', 'bacs', 'cheque' ), true ) ) {
			self::record_completed_order( $order );
		}
	}

	/**
	 * Monitor order status transitions for revenue tracking & payment failure spikes.
	 *
	 * @param int       $order_id   Order ID.
	 * @param string    $old_status Previous status.
	 * @param string    $new_status New status.
	 * @param \WC_Order $order      Order object.
	 */
	public static function on_order_status_changed( int $order_id, string $old_status, string $new_status, $order ): void {
		if ( ! is_object( $order ) || 'yes' === $order->get_meta( '_afhm_is_ghost_test' ) ) {
			return;
		}

		if ( in_array( $new_status, array( 'processing', 'completed' ), true ) && ! in_array( $old_status, array( 'processing', 'completed' ), true ) ) {
			self::record_completed_order( $order );
			// Reset consecutive failure streak.
			delete_transient( 'afhm_consec_failed_orders' );
			IncidentManager::resolve_by_key( 'wc_payment_failure_spike', 'Successful order #' . $order_id . ' received.' );
			return;
		}

		if ( 'failed' === $new_status ) {
			Database::increment_metric( 'orders_failed', 1 );
			self::evaluate_failed_order_spike( $order );
		}
	}

	/**
	 * Increment completed order & revenue metrics once per order.
	 *
	 * @param \WC_Order $order Order object.
	 */
	private static function record_completed_order( $order ): void {
		if ( 'yes' === $order->get_meta( '_afhm_metric_counted' ) ) {
			return;
		}
		$order->update_meta_data( '_afhm_metric_counted', 'yes' );
		$order->save_meta_data();

		Database::increment_metric( 'orders_completed', 1 );
		$total = (float) $order->get_total();
		if ( $total > 0 ) {
			Database::increment_metric( 'revenue', $total );
		}
	}

	/**
	 * Detect consecutive failed orders or abnormal failed-order ratios (gateway/webhook breakage).
	 *
	 * @param \WC_Order $order Failed order.
	 */
	private static function evaluate_failed_order_spike( $order ): void {
		$window_mins = max( 5, (int) Settings::get( 'woocommerce.failed_order_window_mins', 30 ) );
		$threshold   = max( 2, (int) Settings::get( 'woocommerce.failed_order_spike_count', 3 ) );

		$streak = get_transient( 'afhm_consec_failed_orders' );
		$streak = is_array( $streak ) ? $streak : array();

		$cutoff = time() - ( $window_mins * MINUTE_IN_SECONDS );
		$streak = array_values(
			array_filter(
				$streak,
				static fn( $item ): bool => is_array( $item ) && ( (int) ( $item['ts'] ?? 0 ) ) >= $cutoff
			)
		);

		$gateway = (string) $order->get_payment_method();
		$streak[] = array(
			'ts'       => time(),
			'order_id' => (int) $order->get_id(),
			'gateway'  => $gateway,
			'total'    => (float) $order->get_total(),
		);
		set_transient( 'afhm_consec_failed_orders', $streak, $window_mins * MINUTE_IN_SECONDS + 60 );

		if ( count( $streak ) >= $threshold ) {
			$gw_counts = array_count_values( array_column( $streak, 'gateway' ) );
			arsort( $gw_counts );
			$top_gw = (string) array_key_first( $gw_counts );

			IncidentManager::report(
				array(
					'key'          => 'wc_payment_failure_spike',
					'title'        => sprintf( 'Payment Failure Spike: %d Failed Orders in %d Min', count( $streak ), $window_mins ),
					'description'  => sprintf(
						'%d consecutive WooCommerce orders failed within %d minutes. Primary affected payment gateway: %s. Check gateway API keys, webhooks, and WooCommerce logs immediately.',
						count( $streak ),
						$window_mins,
						$top_gw ?: 'unknown'
					),
					'module'       => 'woocommerce',
					'severity'     => 'critical',
					'affected_url' => function_exists( 'wc_get_checkout_url' ) ? wc_get_checkout_url() : home_url( '/' ),
					'plugin_slug'  => sanitize_key( $top_gw ),
					'meta'         => array(
						'failed_orders' => $streak,
						'top_gateway'   => $top_gw,
					),
				)
			);
		}
	}

	/**
	 * Scheduled deep audit: Action Scheduler health + wc-logs gateway errors + failed/completed ratio.
	 *
	 * @param string $trigger_source Trigger source.
	 * @return array<string, mixed>
	 */
	public static function run_health_audit( string $trigger_source = 'cron' ): array {
		$start = microtime( true );
		if ( ! class_exists( 'WooCommerce' ) || ! Settings::get( 'woocommerce.enabled', true ) ) {
			return array( 'status' => 'skipped', 'summary' => 'WooCommerce disabled' );
		}

		$findings = array();
		$details  = array();

		// 1. Action Scheduler Queue Health Check.
		if ( Settings::get( 'woocommerce.check_action_scheduler', true ) ) {
			$as = self::check_action_scheduler();
			$details['action_scheduler'] = $as;
			if ( ! empty( $as['issue'] ) ) {
				$findings[] = $as['issue'];
			}
		}

		// 2. Recent WooCommerce Payment Gateway Critical Log Scanner.
		if ( Settings::get( 'woocommerce.scan_wc_logs', true ) ) {
			$log_hits = self::scan_recent_gateway_logs();
			$details['gateway_log_errors'] = $log_hits;
			if ( ! empty( $log_hits ) ) {
				$findings[] = sprintf( '%d critical payment/gateway log error(s) detected', count( $log_hits ) );
			}
		}

		// 3. Check last-2-hours failed order ratio.
		$ratio = self::check_failed_ratio();
		$details['failed_ratio'] = $ratio;
		if ( ! empty( $ratio['alert'] ) ) {
			$findings[] = $ratio['alert'];
		}

		$duration_ms = (int) round( ( microtime( true ) - $start ) * 1000 );
		$status      = empty( $findings ) ? 'pass' : 'fail';
		$summary     = empty( $findings ) ? 'WooCommerce queues, gateways & logs healthy.' : implode( ' | ', $findings );

		CacheNonceChecker::log_check( 'woocommerce_audit', $trigger_source, $status, $duration_ms, $summary, $details );

		return array(
			'status'      => $status,
			'duration_ms' => $duration_ms,
			'summary'     => $summary,
			'details'     => $details,
		);
	}

	/**
	 * Inspect wp_actionscheduler_actions for overdue pending or spiked failed tasks.
	 *
	 * @return array<string, mixed>
	 */
	private static function check_action_scheduler(): array {
		global $wpdb;
		$table = $wpdb->prefix . 'actionscheduler_actions';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$exists = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) );
		if ( $exists !== $table ) {
			return array( 'available' => false, 'issue' => '' );
		}

		$overdue_cutoff = gmdate( 'Y-m-d H:i:s', time() - ( 15 * MINUTE_IN_SECONDS ) );
		$recent_cutoff  = gmdate( 'Y-m-d H:i:s', time() - HOUR_IN_SECONDS );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$overdue = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM %i WHERE status = 'pending' AND scheduled_date_gmt < %s",
				$table,
				$overdue_cutoff
			)
		);
		$failed = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM %i WHERE status = 'failed' AND last_attempt_gmt >= %s",
				$table,
				$recent_cutoff
			)
		);
		// phpcs:enable

		$max_overdue = max( 5, (int) Settings::get( 'woocommerce.as_overdue_threshold', 25 ) );
		$max_failed  = max( 3, (int) Settings::get( 'woocommerce.as_failed_threshold', 10 ) );
		$issue       = '';

		if ( $overdue >= $max_overdue || $failed >= $max_failed ) {
			$issue = sprintf( 'Action Scheduler degraded: %d overdue pending, %d failed in last hour.', $overdue, $failed );
			IncidentManager::report(
				array(
					'key'          => 'wc_action_scheduler_jammed',
					'title'        => 'WooCommerce Action Scheduler Queue Backed Up',
					'description'  => $issue . ' This can silently break payment webhooks, order emails, and subscription renewals.',
					'module'       => 'woocommerce',
					'severity'     => 'high',
					'affected_url' => admin_url( 'admin.php?page=wc-status&tab=action-scheduler' ),
				)
			);
		} else {
			IncidentManager::resolve_by_key( 'wc_action_scheduler_jammed', 'Action Scheduler queue back to healthy levels.' );
		}

		return array(
			'available' => true,
			'overdue'   => $overdue,
			'failed_1h' => $failed,
			'issue'     => $issue,
		);
	}

	/**
	 * Scan recent WooCommerce log files for critical errors from payment gateways.
	 *
	 * @return array<int, array<string, string>>
	 */
	private static function scan_recent_gateway_logs(): array {
		if ( defined( 'WC_LOG_DIR' ) ) {
			$log_dir = WC_LOG_DIR;
		} else {
			$uploads = wp_upload_dir( null, false );
			$log_dir = trailingslashit( (string) ( $uploads['basedir'] ?? '' ) ) . 'wc-logs/';
		}
		if ( ! is_dir( $log_dir ) || ! is_readable( $log_dir ) ) {
			return array();
		}

		$gateway_keywords = array( 'stripe', 'paypal', 'paymob', 'moyasar', 'tap', 'hyperpay', 'tabby', 'tamara', 'fawry', 'kashier', 'myfatoorah', 'checkout', 'fatal-errors', 'woocommerce-payments' );
		$files            = glob( trailingslashit( $log_dir ) . '*.log' ) ?: array();
		$cutoff           = time() - ( 2 * HOUR_IN_SECONDS );
		$hits             = array();

		foreach ( $files as $file ) {
			if ( @filemtime( $file ) < $cutoff ) {
				continue;
			}
			$base  = strtolower( basename( $file ) );
			$match = false;
			foreach ( $gateway_keywords as $kw ) {
				if ( str_contains( $base, $kw ) ) {
					$match = true;
					break;
				}
			}
			if ( ! $match ) {
				continue;
			}

			// Read log safely via WP_Filesystem (last 32KB) to satisfy WP.org Plugin Check.
			$chunk = self::read_log_tail( $file, 32768 );
			if ( '' === $chunk ) {
				continue;
			}

			$lines = explode( "\n", $chunk );
			foreach ( array_reverse( $lines ) as $line ) {
				if ( preg_match( '/\b(CRITICAL|EMERGENCY|ALERT|Uncaught Error|Invalid API Key|AuthenticationException|Webhook signature)\b/i', $line ) ) {
					$hits[] = array(
						'file'    => basename( $file ),
						'excerpt' => substr( trim( $line ), 0, 320 ),
					);
					break;
				}
			}
			if ( count( $hits ) >= 5 ) {
				break;
			}
		}

		if ( ! empty( $hits ) ) {
			$first = $hits[0];
			IncidentManager::report(
				array(
					'key'          => 'wc_gateway_log_' . md5( $first['file'] ),
					'title'        => 'Critical Error in WooCommerce Log: ' . $first['file'],
					'description'  => $first['excerpt'],
					'module'       => 'woocommerce',
					'severity'     => 'high',
					'affected_url' => admin_url( 'admin.php?page=wc-status&tab=logs' ),
					'meta'         => array( 'logs' => $hits ),
				)
			);
		}

		return $hits;
	}

	/**
	 * Check if failed order ratio in the last 2 hours exceeds configured percentage.
	 *
	 * @return array<string, mixed>
	 */
	private static function check_failed_ratio(): array {
		global $wpdb;
		$table = Database::table( 'metrics_hourly' );
		$since = gmdate( 'Y-m-d H:i:s', time() - ( 2 * HOUR_IN_SECONDS ) );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$row = $wpdb->get_row(
			$wpdb->prepare(
				'SELECT COALESCE(SUM(orders_completed),0) AS ok_cnt, COALESCE(SUM(orders_failed),0) AS fail_cnt FROM %i WHERE bucket_hour >= %s',
				$table,
				$since
			),
			ARRAY_A
		);

		$ok    = (int) ( $row['ok_cnt'] ?? 0 );
		$fail  = (int) ( $row['fail_cnt'] ?? 0 );
		$total = $ok + $fail;
		$ratio = $total > 0 ? round( ( $fail / $total ) * 100, 1 ) : 0.0;
		$max_r = max( 10, (int) Settings::get( 'woocommerce.failed_order_ratio_pct', 35 ) );
		$alert = '';

		if ( $fail >= 3 && $ratio >= $max_r ) {
			$alert = sprintf( 'High payment failure ratio: %.1f%% (%d failed / %d total in 2h)', $ratio, $fail, $total );
			IncidentManager::report(
				array(
					'key'          => 'wc_failed_order_ratio',
					'title'        => sprintf( 'Abnormal Payment Failure Ratio (%.1f%%)', $ratio ),
					'description'  => $alert,
					'module'       => 'woocommerce',
					'severity'     => 'high',
					'affected_url' => admin_url( 'edit.php?post_type=shop_order' ),
				)
			);
		} elseif ( $ok >= 2 && $ratio < $max_r ) {
			IncidentManager::resolve_by_key( 'wc_failed_order_ratio' );
		}

		return array(
			'ok'    => $ok,
			'fail'  => $fail,
			'ratio' => $ratio,
			'alert' => $alert,
		);
	}

	/**
	 * Read the tail of a local WooCommerce log file using WP_Filesystem.
	 */
	private static function read_log_tail( string $file, int $max_bytes = 32768 ): string {
		if ( ! function_exists( 'WP_Filesystem' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}
		global $wp_filesystem;
		if ( ! $wp_filesystem ) {
			WP_Filesystem();
		}
		if ( ! $wp_filesystem || ! $wp_filesystem->is_readable( $file ) ) {
			return '';
		}
		$content = (string) $wp_filesystem->get_contents( $file );
		if ( strlen( $content ) > $max_bytes ) {
			return substr( $content, -$max_bytes );
		}
		return $content;
	}
}
