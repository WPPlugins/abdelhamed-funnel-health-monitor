<?php
/**
 * Funnel Health Score Engine (0-100) & Estimated Revenue-at-Risk Calculator.
 *
 * @package AbdelhamedFunnel\Core
 */

declare(strict_types=1);

namespace AbdelhamedFunnel\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class HealthScore {

	/**
	 * Pure calculation of Funnel Health Score (0-100) from summary inputs.
	 *
	 * @param array<string, int|float> $stats Keys: critical, high, warning, info, failed_checks_24h, failed_emails_24h, js_error_rate_pct.
	 * @return array{score: int, status: string, label: string, color: string, deductions: array<int, string>}
	 */
	public static function compute_from_stats( array $stats ): array {
		$score      = 100;
		$deductions = array();

		$critical = max( 0, (int) ( $stats['critical'] ?? 0 ) );
		$high     = max( 0, (int) ( $stats['high'] ?? 0 ) );
		$warning  = max( 0, (int) ( $stats['warning'] ?? 0 ) );
		$checks   = max( 0, (int) ( $stats['failed_checks_24h'] ?? 0 ) );
		$emails   = max( 0, (int) ( $stats['failed_emails_24h'] ?? 0 ) );
		$js_rate  = max( 0.0, (float) ( $stats['js_error_rate_pct'] ?? 0.0 ) );

		if ( $critical > 0 ) {
			$pen   = min( 60, $critical * 35 );
			$score -= $pen;
			$deductions[] = sprintf( '-%d (%d critical incident(s))', $pen, $critical );
		}

		if ( $high > 0 ) {
			$pen   = min( 35, $high * 18 );
			$score -= $pen;
			$deductions[] = sprintf( '-%d (%d high incident(s))', $pen, $high );
		}

		if ( $warning > 0 ) {
			$pen   = min( 20, $warning * 7 );
			$score -= $pen;
			$deductions[] = sprintf( '-%d (%d warning incident(s))', $pen, $warning );
		}

		if ( $checks > 0 ) {
			$pen   = min( 15, $checks * 5 );
			$score -= $pen;
			$deductions[] = sprintf( '-%d (%d failed synthetic check(s) in 24h)', $pen, $checks );
		}

		if ( $emails > 0 ) {
			$pen   = min( 10, $emails * 2 );
			$score -= $pen;
			$deductions[] = sprintf( '-%d (%d failed email(s) in 24h)', $pen, $emails );
		}

		if ( $js_rate > 2.0 ) {
			$pen   = min( 15, (int) round( $js_rate ) );
			$score -= $pen;
			$deductions[] = sprintf( '-%d (%.1f%% funnel JS error rate)', $pen, $js_rate );
		}

		$score = max( 0, min( 100, $score ) );

		if ( $score >= 85 && 0 === $critical ) {
			$status = 'healthy';
			$label  = afhm_t( 'Healthy' );
			$color  = '#10b981';
		} elseif ( $score >= 55 && 0 === $critical ) {
			$status = 'degraded';
			$label  = afhm_t( 'Degraded' );
			$color  = '#f59e0b';
		} else {
			$status = 'critical';
			$label  = afhm_t( 'Critical' );
			$color  = '#ef4444';
		}

		return array(
			'score'      => $score,
			'status'     => $status,
			'label'      => $label,
			'color'      => $color,
			'deductions' => $deductions,
		);
	}

	/**
	 * Calculate live site Funnel Health Score from database tables.
	 *
	 * @return array<string, mixed>
	 */
	public static function get_live_snapshot(): array {
		global $wpdb;

		$t_incidents = Database::table( 'incidents' );
		$t_checks    = Database::table( 'checks' );
		$t_emails    = Database::table( 'failed_emails' );
		$t_metrics   = Database::table( 'metrics_hourly' );
		$since_24h   = gmdate( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$counts = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT severity, COUNT(*) AS cnt FROM %i WHERE status IN ('open', 'acknowledged') GROUP BY severity",
				$t_incidents
			),
			ARRAY_A
		);

		$sev = array(
			'critical' => 0,
			'high'     => 0,
			'warning'  => 0,
			'info'     => 0,
		);
		if ( is_array( $counts ) ) {
			foreach ( $counts as $row ) {
				$s = (string) $row['severity'];
				if ( isset( $sev[ $s ] ) ) {
					$sev[ $s ] = (int) $row['cnt'];
				}
			}
		}

		$failed_checks = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM %i WHERE status = 'fail' AND checked_at >= %s",
				$t_checks,
				$since_24h
			)
		);

		$failed_emails = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM %i WHERE status = 'failed' AND created_at >= %s",
				$t_emails,
				$since_24h
			)
		);

		$m24 = $wpdb->get_row(
			$wpdb->prepare(
				'SELECT COALESCE(SUM(funnel_views),0) AS views, COALESCE(SUM(js_errors),0) AS errs FROM %i WHERE bucket_hour >= %s',
				$t_metrics,
				$since_24h
			),
			ARRAY_A
		);
		// phpcs:enable

		$views   = (int) ( $m24['views'] ?? 0 );
		$errs    = (int) ( $m24['errs'] ?? 0 );
		$js_rate = $views > 0 ? ( $errs / $views ) * 100.0 : 0.0;

		$result                   = self::compute_from_stats(
			array(
				'critical'          => $sev['critical'],
				'high'              => $sev['high'],
				'warning'           => $sev['warning'],
				'info'              => $sev['info'],
				'failed_checks_24h' => $failed_checks,
				'failed_emails_24h' => $failed_emails,
				'js_error_rate_pct' => $js_rate,
			)
		);
		$result['active_counts']  = $sev;
		$result['active_total']   = array_sum( $sev );
		$result['failed_checks']  = $failed_checks;
		$result['failed_emails']  = $failed_emails;
		$result['js_error_rate']  = round( $js_rate, 2 );
		$result['calculated_at']  = current_time( 'mysql', true );

		update_option( 'afhm_last_health_snapshot', $result, false );

		return $result;
	}

	/**
	 * Estimate revenue at risk for a given outage duration in seconds, based on trailing 30-day average.
	 */
	public static function estimate_revenue_at_risk( int $duration_seconds ): float {
		if ( $duration_seconds <= 0 ) {
			return 0.0;
		}

		$hourly_avg = self::get_average_hourly_revenue();
		if ( $hourly_avg <= 0 ) {
			return 0.0;
		}

		return round( $hourly_avg * ( $duration_seconds / 3600.0 ), 2 );
	}

	/**
	 * Compute trailing 30-day average hourly revenue from metrics table (with WooCommerce fallback).
	 */
	public static function get_average_hourly_revenue(): float {
		$cached = get_transient( 'afhm_avg_hourly_revenue' );
		if ( false !== $cached && is_numeric( $cached ) ) {
			return (float) $cached;
		}

		global $wpdb;
		$table = Database::table( 'metrics_hourly' );
		$since = gmdate( 'Y-m-d H:i:s', time() - ( 30 * DAY_IN_SECONDS ) );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$row = $wpdb->get_row(
			$wpdb->prepare(
				'SELECT COALESCE(SUM(revenue), 0) AS total_rev, COUNT(*) AS hours_cnt FROM %i WHERE bucket_hour >= %s',
				$table,
				$since
			),
			ARRAY_A
		);

		$total_rev = (float) ( $row['total_rev'] ?? 0 );
		$hours_cnt = max( 1, (int) ( $row['hours_cnt'] ?? 0 ) );

		// Fallback to WooCommerce orders over last 30 days if metrics table is newly installed.
		if ( $total_rev <= 0 && function_exists( 'wc_get_orders' ) ) {
			$orders = wc_get_orders(
				array(
					'status'       => array( 'wc-processing', 'wc-completed' ),
					'date_created' => '>' . ( time() - ( 30 * DAY_IN_SECONDS ) ),
					'limit'        => 300,
					'return'       => 'objects',
				)
			);
			foreach ( $orders as $order ) {
				if ( is_object( $order ) && method_exists( $order, 'get_total' ) ) {
					$total_rev += (float) $order->get_total();
				}
			}
			$hours_cnt = 30 * 24;
		}

		$avg = $total_rev > 0 ? round( $total_rev / max( 24, $hours_cnt ), 2 ) : 0.0;
		set_transient( 'afhm_avg_hourly_revenue', $avg, HOUR_IN_SECONDS );

		return $avg;
	}
}
