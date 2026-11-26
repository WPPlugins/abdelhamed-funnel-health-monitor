<?php
/**
 * Executive SLA Reports Generator (Print-to-PDF Branded HTML, Scheduled Email Reports, CSV Exports).
 *
 * @package AbdelhamedFunnel\Admin
 */

declare(strict_types=1);

namespace AbdelhamedFunnel\Admin;

use AbdelhamedFunnel\Agency\WhiteLabel;
use AbdelhamedFunnel\Alerts\Channels\EmailChannel;
use AbdelhamedFunnel\Core\Database;
use AbdelhamedFunnel\Core\HealthScore;
use AbdelhamedFunnel\Core\I18n;
use AbdelhamedFunnel\Core\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class ReportGenerator {

	/**
	 * Build comprehensive SLA & Conversion Protection dataset for N days.
	 *
	 * @return array<string, mixed>
	 */
	public static function build_summary( int $days = 30 ): array {
		global $wpdb;
		$days  = max( 1, min( 90, $days ) );
		$since = gmdate( 'Y-m-d H:i:s', time() - ( $days * DAY_IN_SECONDS ) );

		$t_incidents = Database::table( 'incidents' );
		$t_checks    = Database::table( 'checks' );
		$t_metrics   = Database::table( 'metrics_hourly' );
		$t_changes   = Database::table( 'changes_log' );
		$t_emails    = Database::table( 'failed_emails' );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$incidents = $wpdb->get_results(
			$wpdb->prepare( 'SELECT * FROM %i WHERE opened_at >= %s ORDER BY opened_at DESC LIMIT 100', $t_incidents, $since ),
			ARRAY_A
		) ?: array();

		$check_stats = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT COUNT(*) AS total,
				        SUM(CASE WHEN status = 'pass' THEN 1 ELSE 0 END) AS passed,
				        SUM(CASE WHEN status = 'fail' THEN 1 ELSE 0 END) AS failed,
				        COALESCE(AVG(duration_ms), 0) AS avg_ms
				 FROM %i WHERE checked_at >= %s",
				$t_checks,
				$since
			),
			ARRAY_A
		) ?: array();

		$metrics = $wpdb->get_row(
			$wpdb->prepare(
				'SELECT COALESCE(SUM(paid_visits),0) AS paid_visits,
				        COALESCE(SUM(funnel_views),0) AS funnel_views,
				        COALESCE(SUM(add_to_cart),0) AS add_to_cart,
				        COALESCE(SUM(checkout_views),0) AS checkout_views,
				        COALESCE(SUM(orders_completed),0) AS orders_completed,
				        COALESCE(SUM(orders_failed),0) AS orders_failed,
				        COALESCE(SUM(leads_submitted),0) AS leads_submitted,
				        COALESCE(SUM(leads_failed),0) AS leads_failed,
				        COALESCE(SUM(js_errors),0) AS js_errors,
				        COALESCE(SUM(revenue),0) AS revenue
				 FROM %i WHERE bucket_hour >= %s',
				$t_metrics,
				$since
			),
			ARRAY_A
		) ?: array();

		$changes = $wpdb->get_results(
			$wpdb->prepare( 'SELECT * FROM %i WHERE changed_at >= %s ORDER BY changed_at DESC LIMIT 30', $t_changes, $since ),
			ARRAY_A
		) ?: array();

		$saved_emails = (int) $wpdb->get_var(
			$wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE created_at >= %s', $t_emails, $since )
		);
		// phpcs:enable

		$total_checks = max( 0, (int) ( $check_stats['total'] ?? 0 ) );
		$passed_chk   = max( 0, (int) ( $check_stats['passed'] ?? 0 ) );
		$uptime_pct   = $total_checks > 0 ? round( ( $passed_chk / $total_checks ) * 100.0, 2 ) : 100.0;

		$revenue_at_risk = 0.0;
		$critical_count  = 0;
		$resolved_count  = 0;
		foreach ( $incidents as $inc ) {
			$revenue_at_risk += (float) ( $inc['estimated_lost_revenue'] ?? 0 );
			if ( 'critical' === ( $inc['severity'] ?? '' ) ) {
				++$critical_count;
			}
			if ( 'resolved' === ( $inc['status'] ?? '' ) ) {
				++$resolved_count;
			}
		}

		return array(
			'days'            => $days,
			'period_start'    => gmdate( 'Y-m-d', time() - ( $days * DAY_IN_SECONDS ) ),
			'period_end'      => gmdate( 'Y-m-d' ),
			'generated_at'    => current_time( 'mysql' ),
			'health'          => HealthScore::get_live_snapshot(),
			'uptime_pct'      => $uptime_pct,
			'checks'          => array(
				'total'  => $total_checks,
				'passed' => $passed_chk,
				'failed' => (int) ( $check_stats['failed'] ?? 0 ),
				'avg_ms' => (int) round( (float) ( $check_stats['avg_ms'] ?? 0 ) ),
			),
			'metrics'         => $metrics,
			'incidents'       => $incidents,
			'incident_total'  => count( $incidents ),
			'critical_count'  => $critical_count,
			'resolved_count'  => $resolved_count,
			'revenue_at_risk' => round( $revenue_at_risk, 2 ),
			'saved_emails'    => $saved_emails,
			'changes'         => $changes,
			'currency'        => (string) Settings::get( 'general.currency_code', 'USD' ),
		);
	}

	/**
	 * Render standalone branded Print-to-PDF HTML report.
	 */
	public static function render_printable_html( int $days = 30 ): string {
		$report = self::build_summary( $days );
		$wl     = WhiteLabel::get_all();
		$brand  = WhiteLabel::brand_name();
		$is_rtl = I18n::is_rtl();

		ob_start();
		require AFHM_DIR . 'templates/report-printable.php';
		return (string) ob_get_clean();
	}

	/**
	 * Dispatch scheduled weekly/monthly SLA report email.
	 */
	public static function send_scheduled_email( int $days = 7 ): bool {
		$recipients = EmailChannel::parse_emails( (string) Settings::get( 'reports.recipients', '' ) );
		if ( empty( $recipients ) ) {
			return false;
		}

		$brand   = WhiteLabel::brand_name();
		$site    = (string) get_bloginfo( 'name' );
		$subject = sprintf( '[%s] %s — %d-Day Funnel Health & SLA Report', $brand, $site, $days );
		$html    = self::render_printable_html( $days );

		return (bool) wp_mail( $recipients, $subject, $html, array( 'Content-Type: text/html; charset=UTF-8' ) );
	}

	/**
	 * Stream incidents CSV download (pure string builder — zero direct filesystem fopen/fwrite/fclose calls).
	 */
	public static function stream_incidents_csv(): void {
		global $wpdb;
		$table = Database::table( 'incidents' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows  = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT id, severity, module, status, title, affected_url, plugin_slug, root_cause_summary, estimated_lost_revenue, occurrences, opened_at, resolved_at FROM %i ORDER BY opened_at DESC LIMIT 1000',
				$table
			),
			ARRAY_A
		) ?: array();

		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="abdelhamed-funnel-health-monitor-incidents-' . gmdate( 'Y-m-d' ) . '.csv"' );

		$lines   = array();
		$lines[] = self::encode_csv_row(
			array( 'ID', 'Severity', 'Module', 'Status', 'Title', 'Affected URL', 'Plugin Slug', 'Root Cause', 'Est. Revenue at Risk', 'Occurrences', 'Opened At', 'Resolved At' )
		);

		foreach ( $rows as $row ) {
			$lines[] = self::encode_csv_row( array_values( $row ) );
		}

		// UTF-8 BOM for clean Excel Arabic display.
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo "\xEF\xBB\xBF" . implode( "\r\n", $lines ) . "\r\n";
	}

	/**
	 * RFC-4180 compliant CSV line encoder (prevents formula injection & avoids direct stream calls).
	 *
	 * @param array<int, mixed> $fields Row values.
	 */
	private static function encode_csv_row( array $fields ): string {
		$escaped = array();
		foreach ( $fields as $val ) {
			$str = (string) ( $val ?? '' );
			// Mitigate CSV spreadsheet formula injection.
			if ( '' !== $str && in_array( $str[0], array( '=', '+', '-', '@' ), true ) ) {
				$str = "'" . $str;
			}
			$escaped[] = '"' . str_replace( '"', '""', $str ) . '"';
		}
		return implode( ',', $escaped );
	}
}
