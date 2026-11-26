<?php
/**
 * Silent Conversion Drop & Funnel Stage Leak Anomaly Detector.
 *
 * Uses a 28-day hour-of-day / day-of-week statistical baseline correlated with active
 * paid/UTM traffic, plus configurable manual zero-order rules, quiet hours, and peak-season mode.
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

class AnomalyDetector {

	/**
	 * Pure anomaly math helper (directly unit-testable).
	 *
	 * @param float $baseline_avg     Historical average for this hour/day bucket.
	 * @param float $current_val      Observed value in evaluation window.
	 * @param int   $active_visits    Active funnel/paid visits in evaluation window.
	 * @param int   $min_visits       Minimum visits required to confirm traffic is alive.
	 * @param int   $drop_pct_trigger Drop percentage threshold (e.g., 75 means >=75% drop).
	 * @return array{is_anomaly: bool, drop_pct: float, reason: string}
	 */
	public static function evaluate_drop(
		float $baseline_avg,
		float $current_val,
		int $active_visits,
		int $min_visits = 15,
		int $drop_pct_trigger = 75
	): array {
		if ( $baseline_avg < 1.0 ) {
			return array( 'is_anomaly' => false, 'drop_pct' => 0.0, 'reason' => 'insufficient_baseline' );
		}

		if ( $min_visits > 0 && $active_visits < $min_visits ) {
			return array( 'is_anomaly' => false, 'drop_pct' => 0.0, 'reason' => 'low_traffic' );
		}

		$drop_pct = ( ( $baseline_avg - $current_val ) / $baseline_avg ) * 100.0;
		$drop_pct = round( max( 0.0, $drop_pct ), 1 );

		if ( $drop_pct >= $drop_pct_trigger ) {
			return array(
				'is_anomaly' => true,
				'drop_pct'   => $drop_pct,
				'reason'     => sprintf( 'Drop of %.1f%% (observed %.1f vs baseline %.1f with %d active visits)', $drop_pct, $current_val, $baseline_avg, $active_visits ),
			);
		}

		return array( 'is_anomaly' => false, 'drop_pct' => $drop_pct, 'reason' => 'within_normal_range' );
	}

	/**
	 * Check whether current site time falls inside configured Quiet Hours.
	 */
	public static function is_quiet_hours( ?string $now_hhmm = null ): bool {
		if ( ! Settings::get( 'anomaly.quiet_hours_enabled', true ) ) {
			return false;
		}
		if ( 'high_season' === Settings::get( 'general.monitoring_mode', 'normal' ) ) {
			return false; // High-season mode monitors 24/7.
		}

		$start = (string) Settings::get( 'anomaly.quiet_hours_start', '01:00' );
		$end   = (string) Settings::get( 'anomaly.quiet_hours_end', '08:00' );
		$now   = $now_hhmm ?? current_time( 'H:i' );

		if ( $start === $end ) {
			return false;
		}

		if ( $start < $end ) {
			return ( $now >= $start && $now < $end );
		}

		// Wraps midnight (e.g., 23:00 -> 07:00).
		return ( $now >= $start || $now < $end );
	}

	/**
	 * Run full hourly anomaly evaluation (Smart Baseline + Funnel Stage Leak + Manual Zero-Orders/Zero-Leads).
	 *
	 * @param string $trigger_source Trigger source.
	 * @return array<string, mixed>
	 */
	public static function run( string $trigger_source = 'cron' ): array {
		$start = microtime( true );
		if ( ! Settings::get( 'anomaly.enabled', true ) ) {
			return array( 'status' => 'skipped', 'summary' => 'Anomaly detection disabled.' );
		}

		if ( self::is_quiet_hours() ) {
			return array( 'status' => 'skipped', 'summary' => 'Skipped during Quiet Hours.' );
		}

		$issues  = array();
		$details = array();

		$min_visits = Settings::get( 'anomaly.require_active_traffic', true )
			? max( 1, (int) Settings::get( 'anomaly.min_hourly_visits', 15 ) )
			: 0;

		$drop_pct = max( 30, min( 99, (int) Settings::get( 'anomaly.drop_threshold_pct', 75 ) ) );
		if ( 'high_season' === Settings::get( 'general.monitoring_mode', 'normal' ) ) {
			$drop_pct = max( 35, $drop_pct - 20 );
		}

		// 1. Smart 28-day hourly baseline comparison (evaluates last 2 completed/current hours).
		if ( Settings::get( 'anomaly.use_smart_baseline', true ) ) {
			$baseline_result = self::check_smart_baseline( $min_visits, $drop_pct );
			$details['baseline'] = $baseline_result;
			if ( ! empty( $baseline_result['issue'] ) ) {
				$issues[] = $baseline_result['issue'];
			}
		}

		// 2. Funnel Stage Leak detection (e.g. Healthy Add-to-Cart & Checkout Views -> 0 Completed Orders).
		if ( Settings::get( 'anomaly.funnel_leak_detection', true ) ) {
			$leak = self::check_funnel_stage_leak();
			$details['funnel_leak'] = $leak;
			if ( ! empty( $leak['issue'] ) ) {
				$issues[] = $leak['issue'];
			}
		}

		// 3. Manual Fallback: Zero Orders in last X hours (ideal for new stores before 28-day baseline matures).
		$manual_hours = (int) Settings::get( 'anomaly.manual_zero_order_hours', 6 );
		if ( $manual_hours > 0 && class_exists( 'WooCommerce' ) ) {
			$zero = self::check_manual_zero_orders( $manual_hours, $min_visits );
			$details['manual_zero_orders'] = $zero;
			if ( ! empty( $zero['issue'] ) ) {
				$issues[] = $zero['issue'];
			}
		}

		// 4. Zero Leads check (for lead-gen sites with historical leads).
		$zero_lead_hours = (int) Settings::get( 'forms.zero_leads_hours', 24 );
		if ( $zero_lead_hours > 0 ) {
			$zl = self::check_zero_leads( $zero_lead_hours, $min_visits );
			$details['zero_leads'] = $zl;
			if ( ! empty( $zl['issue'] ) ) {
				$issues[] = $zl['issue'];
			}
		}

		$duration_ms = (int) round( ( microtime( true ) - $start ) * 1000 );
		$status      = empty( $issues ) ? 'pass' : 'fail';
		$summary     = empty( $issues ) ? 'Conversion rates tracking within normal baseline.' : implode( ' | ', $issues );

		CacheNonceChecker::log_check( 'anomaly_detection', $trigger_source, $status, $duration_ms, $summary, $details );

		return array(
			'status'      => $status,
			'duration_ms' => $duration_ms,
			'summary'     => $summary,
			'details'     => $details,
		);
	}

	/**
	 * Compare last 2 hours of orders against trailing 28-day average for the same hour-of-day.
	 *
	 * @return array<string, mixed>
	 */
	private static function check_smart_baseline( int $min_visits, int $drop_pct ): array {
		global $wpdb;
		$table         = Database::table( 'metrics_hourly' );
		$baseline_days = max( 7, (int) Settings::get( 'anomaly.baseline_days', 28 ) );

		$now_ts      = time();
		$recent_from = gmdate( 'Y-m-d H:00:00', $now_ts - ( 2 * HOUR_IN_SECONDS ) );
		$base_from   = gmdate( 'Y-m-d H:00:00', $now_ts - ( $baseline_days * DAY_IN_SECONDS ) );
		$h1          = (int) gmdate( 'G', $now_ts - HOUR_IN_SECONDS );
		$h2          = (int) gmdate( 'G', $now_ts );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$recent = $wpdb->get_row(
			$wpdb->prepare(
				'SELECT COALESCE(SUM(orders_completed),0) AS orders,
				        COALESCE(SUM(funnel_views),0) AS views,
				        COALESCE(SUM(paid_visits),0) AS paid
				 FROM %i WHERE bucket_hour >= %s',
				$table,
				$recent_from
			),
			ARRAY_A
		);

		$base = $wpdb->get_row(
			$wpdb->prepare(
				'SELECT COALESCE(AVG(orders_completed),0) * 2 AS expected_orders, COUNT(*) AS sample_cnt
				 FROM %i
				 WHERE bucket_hour >= %s AND bucket_hour < %s AND hour_of_day IN (%d, %d)',
				$table,
				$base_from,
				$recent_from,
				$h1,
				$h2
			),
			ARRAY_A
		);
		// phpcs:enable

		$expected = (float) ( $base['expected_orders'] ?? 0 );
		$samples  = (int) ( $base['sample_cnt'] ?? 0 );
		$observed = (float) ( $recent['orders'] ?? 0 );
		$visits   = (int) ( $recent['views'] ?? 0 );
		$paid     = (int) ( $recent['paid'] ?? 0 );

		if ( $samples < 6 ) {
			return array( 'ready' => false, 'samples' => $samples, 'issue' => '' );
		}

		$eval  = self::evaluate_drop( $expected, $observed, $visits, $min_visits, $drop_pct );
		$issue = '';

		if ( $eval['is_anomaly'] ) {
			$issue = sprintf(
				'Silent Order Drop Detected: %.0f orders in last 2h vs %.1f expected (-%.1f%%) while %d funnel visits (%d paid/UTM) arrived!',
				$observed,
				$expected,
				$eval['drop_pct'],
				$visits,
				$paid
			);
			IncidentManager::report(
				array(
					'key'          => 'anomaly_order_drop',
					'title'        => sprintf( 'Silent Conversion Drop: -%.0f%% Orders Despite Active Traffic', $eval['drop_pct'] ),
					'description'  => $issue,
					'module'       => 'anomaly',
					'severity'     => ( $observed <= 0 && $paid >= 5 ) ? 'critical' : 'high',
					'affected_url' => function_exists( 'wc_get_checkout_url' ) ? wc_get_checkout_url() : home_url( '/' ),
					'meta'         => array(
						'observed' => $observed,
						'expected' => $expected,
						'visits'   => $visits,
						'paid'     => $paid,
					),
				)
			);
		} else {
			IncidentManager::resolve_by_key( 'anomaly_order_drop', 'Order volume returned to baseline.' );
		}

		return array(
			'ready'    => true,
			'observed' => $observed,
			'expected' => round( $expected, 2 ),
			'visits'   => $visits,
			'paid'     => $paid,
			'drop_pct' => $eval['drop_pct'],
			'issue'    => $issue,
		);
	}

	/**
	 * Detect stage-specific leak: active Add-to-Cart & Checkout Views yet 0 Completed Orders.
	 *
	 * @return array<string, mixed>
	 */
	private static function check_funnel_stage_leak(): array {
		global $wpdb;
		$table = Database::table( 'metrics_hourly' );
		$since = gmdate( 'Y-m-d H:00:00', time() - ( 3 * HOUR_IN_SECONDS ) );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$row = $wpdb->get_row(
			$wpdb->prepare(
				'SELECT COALESCE(SUM(add_to_cart),0) AS atc,
				        COALESCE(SUM(checkout_views),0) AS chk,
				        COALESCE(SUM(orders_completed),0) AS ord
				 FROM %i WHERE bucket_hour >= %s',
				$table,
				$since
			),
			ARRAY_A
		);

		$atc   = (int) ( $row['atc'] ?? 0 );
		$chk   = (int) ( $row['chk'] ?? 0 );
		$ord   = (int) ( $row['ord'] ?? 0 );
		$issue = '';

		if ( $chk >= 12 && 0 === $ord ) {
			$issue = sprintf( 'Checkout Funnel Leak: %d Checkout views & %d Add-to-Carts in last 3h resulted in 0 completed orders!', $chk, $atc );
			IncidentManager::report(
				array(
					'key'          => 'anomaly_checkout_stage_leak',
					'title'        => 'Checkout Stage Leak: Visitors Reaching Checkout but 0 Orders Completing',
					'description'  => $issue,
					'module'       => 'anomaly',
					'severity'     => 'critical',
					'affected_url' => function_exists( 'wc_get_checkout_url' ) ? wc_get_checkout_url() : home_url( '/' ),
					'meta'         => array( 'atc' => $atc, 'checkout_views' => $chk, 'orders' => $ord ),
				)
			);
		} elseif ( $ord > 0 ) {
			IncidentManager::resolve_by_key( 'anomaly_checkout_stage_leak' );
		}

		return array( 'atc' => $atc, 'checkout_views' => $chk, 'orders' => $ord, 'issue' => $issue );
	}

	/**
	 * Manual zero-order fallback check for active stores.
	 *
	 * @return array<string, mixed>
	 */
	private static function check_manual_zero_orders( int $hours, int $min_visits ): array {
		if ( ! function_exists( 'wc_get_orders' ) ) {
			return array( 'issue' => '' );
		}

		// Ensure the store actually gets orders historically (at least 3 orders in last 14 days).
		$hist_orders = wc_get_orders(
			array(
				'status'       => array( 'wc-processing', 'wc-completed', 'wc-on-hold' ),
				'date_created' => '>' . ( time() - ( 14 * DAY_IN_SECONDS ) ),
				'limit'        => 3,
				'return'       => 'ids',
			)
		);
		if ( count( $hist_orders ) < 3 ) {
			return array( 'skipped' => true, 'reason' => 'store_below_min_volume', 'issue' => '' );
		}

		$recent_orders = wc_get_orders(
			array(
				'status'       => array( 'wc-processing', 'wc-completed', 'wc-on-hold' ),
				'date_created' => '>' . ( time() - ( $hours * HOUR_IN_SECONDS ) ),
				'limit'        => 1,
				'return'       => 'ids',
			)
		);

		global $wpdb;
		$table  = Database::table( 'metrics_hourly' );
		$since  = gmdate( 'Y-m-d H:00:00', time() - ( $hours * HOUR_IN_SECONDS ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$visits = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COALESCE(SUM(funnel_views),0) FROM %i WHERE bucket_hour >= %s', $table, $since ) );

		$issue = '';
		if ( empty( $recent_orders ) && ( 0 === $min_visits || $visits >= $min_visits ) ) {
			$issue = sprintf( 'Zero WooCommerce orders received in the last %d hours (Funnel visits: %d).', $hours, $visits );
			IncidentManager::report(
				array(
					'key'          => 'anomaly_manual_zero_orders',
					'title'        => sprintf( 'Zero Orders in Last %d Hours', $hours ),
					'description'  => $issue,
					'module'       => 'anomaly',
					'severity'     => 'high',
					'affected_url' => function_exists( 'wc_get_checkout_url' ) ? wc_get_checkout_url() : home_url( '/' ),
				)
			);
		} elseif ( ! empty( $recent_orders ) ) {
			IncidentManager::resolve_by_key( 'anomaly_manual_zero_orders', 'New order received.' );
		}

		return array( 'recent_count' => count( $recent_orders ), 'visits' => $visits, 'issue' => $issue );
	}

	/**
	 * Zero-leads fallback check for lead-generation websites.
	 *
	 * @return array<string, mixed>
	 */
	private static function check_zero_leads( int $hours, int $min_visits ): array {
		global $wpdb;
		$table   = Database::table( 'metrics_hourly' );
		$hist_14 = gmdate( 'Y-m-d H:00:00', time() - ( 14 * DAY_IN_SECONDS ) );
		$since   = gmdate( 'Y-m-d H:00:00', time() - ( $hours * HOUR_IN_SECONDS ) );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$hist_leads = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COALESCE(SUM(leads_submitted),0) FROM %i WHERE bucket_hour >= %s', $table, $hist_14 ) );
		if ( $hist_leads < 5 ) {
			return array( 'skipped' => true, 'issue' => '' );
		}
		$row = $wpdb->get_row(
			$wpdb->prepare(
				'SELECT COALESCE(SUM(leads_submitted),0) AS leads, COALESCE(SUM(funnel_views),0) AS views FROM %i WHERE bucket_hour >= %s',
				$table,
				$since
			),
			ARRAY_A
		);
		// phpcs:enable

		$leads = (int) ( $row['leads'] ?? 0 );
		$views = (int) ( $row['views'] ?? 0 );
		$issue = '';

		if ( 0 === $leads && ( 0 === $min_visits || $views >= $min_visits ) ) {
			$issue = sprintf( 'Zero form leads received in the last %d hours despite %d page visits.', $hours, $views );
			IncidentManager::report(
				array(
					'key'          => 'forms_zero_leads',
					'title'        => sprintf( 'Zero Lead Submissions in Last %d Hours', $hours ),
					'description'  => $issue,
					'module'       => 'forms',
					'severity'     => 'high',
					'affected_url' => home_url( '/' ),
				)
			);
		}

		return array( 'leads' => $leads, 'views' => $views, 'issue' => $issue );
	}
}
