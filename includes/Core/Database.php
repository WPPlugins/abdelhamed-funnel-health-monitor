<?php
/**
 * Custom Normalized Database Schema & Retention Manager (7 Tables).
 *
 * @package AbdelhamedFunnel\Core
 */

declare(strict_types=1);

namespace AbdelhamedFunnel\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Database {

	/**
	 * Return prefixed full table name.
	 */
	public static function table( string $slug ): string {
		global $wpdb;

		$allowed = array(
			'events'         => 'afhm_events',
			'incidents'      => 'afhm_incidents',
			'checks'         => 'afhm_checks',
			'metrics_hourly' => 'afhm_metrics_hourly',
			'changes_log'    => 'afhm_changes_log',
			'alert_log'      => 'afhm_alert_log',
			'failed_emails'  => 'afhm_failed_emails',
		);

		$suffix = $allowed[ $slug ] ?? 'afhm_' . sanitize_key( $slug );
		return $wpdb->prefix . $suffix;
	}

	/**
	 * Create or upgrade all Abdelhamed Funnel Health Monitor database tables using dbDelta.
	 */
	public static function install(): void {
		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset_collate = $wpdb->get_charset_collate();
		$schemas         = self::get_table_schemas( $charset_collate );

		foreach ( $schemas as $sql ) {
			dbDelta( $sql );
		}

		update_option( 'afhm_db_version', AFHM_DB_VERSION, false );
	}

	/**
	 * Return SQL CREATE TABLE statements (also verifiable in standalone tests).
	 *
	 * @return array<string, string>
	 */
	public static function get_table_schemas( string $charset_collate = 'DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci' ): array {
		$t_events    = self::table( 'events' );
		$t_incidents = self::table( 'incidents' );
		$t_checks    = self::table( 'checks' );
		$t_metrics   = self::table( 'metrics_hourly' );
		$t_changes   = self::table( 'changes_log' );
		$t_alerts    = self::table( 'alert_log' );
		$t_emails    = self::table( 'failed_emails' );

		return array(
			'events'         => "CREATE TABLE {$t_events} (
				id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
				event_hash CHAR(32) NOT NULL,
				event_type VARCHAR(50) NOT NULL,
				module VARCHAR(40) NOT NULL DEFAULT 'telemetry',
				severity VARCHAR(20) NOT NULL DEFAULT 'warning',
				page_url TEXT NOT NULL,
				funnel_stage VARCHAR(40) NOT NULL DEFAULT 'unknown',
				message TEXT NOT NULL,
				plugin_slug VARCHAR(120) NOT NULL DEFAULT '',
				stack_trace LONGTEXT NULL,
				meta_json LONGTEXT NULL,
				session_hash VARCHAR(64) NOT NULL DEFAULT '',
				occurrences INT UNSIGNED NOT NULL DEFAULT 1,
				unique_sessions INT UNSIGNED NOT NULL DEFAULT 1,
				first_seen DATETIME NOT NULL,
				last_seen DATETIME NOT NULL,
				PRIMARY KEY (id),
				KEY idx_event_hash (event_hash),
				KEY idx_type_last_seen (event_type, last_seen),
				KEY idx_module (module)
			) {$charset_collate};",

			'incidents'      => "CREATE TABLE {$t_incidents} (
				id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
				incident_key VARCHAR(120) NOT NULL,
				title VARCHAR(255) NOT NULL,
				description LONGTEXT NOT NULL,
				module VARCHAR(50) NOT NULL,
				severity VARCHAR(20) NOT NULL DEFAULT 'high',
				status VARCHAR(20) NOT NULL DEFAULT 'open',
				affected_url TEXT NULL,
				plugin_slug VARCHAR(120) NOT NULL DEFAULT '',
				root_cause_change_id BIGINT UNSIGNED NULL,
				root_cause_summary TEXT NULL,
				estimated_lost_revenue DECIMAL(12,2) NOT NULL DEFAULT 0.00,
				occurrences INT UNSIGNED NOT NULL DEFAULT 1,
				alert_count INT UNSIGNED NOT NULL DEFAULT 0,
				escalated TINYINT(1) NOT NULL DEFAULT 0,
				meta_json LONGTEXT NULL,
				acknowledged_by BIGINT UNSIGNED NULL,
				acknowledged_at DATETIME NULL,
				muted_until DATETIME NULL,
				opened_at DATETIME NOT NULL,
				last_seen_at DATETIME NOT NULL,
				last_alerted_at DATETIME NULL,
				resolved_at DATETIME NULL,
				PRIMARY KEY (id),
				KEY idx_incident_key_status (incident_key, status),
				KEY idx_status_severity (status, severity),
				KEY idx_opened_at (opened_at)
			) {$charset_collate};",

			'checks'         => "CREATE TABLE {$t_checks} (
				id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
				check_type VARCHAR(60) NOT NULL,
				trigger_source VARCHAR(30) NOT NULL DEFAULT 'cron',
				status VARCHAR(20) NOT NULL DEFAULT 'pass',
				duration_ms INT UNSIGNED NOT NULL DEFAULT 0,
				summary VARCHAR(255) NOT NULL DEFAULT '',
				details_json LONGTEXT NULL,
				checked_at DATETIME NOT NULL,
				PRIMARY KEY (id),
				KEY idx_type_checked (check_type, checked_at),
				KEY idx_status (status)
			) {$charset_collate};",

			'metrics_hourly' => "CREATE TABLE {$t_metrics} (
				id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
				bucket_hour DATETIME NOT NULL,
				day_of_week TINYINT UNSIGNED NOT NULL,
				hour_of_day TINYINT UNSIGNED NOT NULL,
				paid_visits INT UNSIGNED NOT NULL DEFAULT 0,
				funnel_views INT UNSIGNED NOT NULL DEFAULT 0,
				add_to_cart INT UNSIGNED NOT NULL DEFAULT 0,
				checkout_views INT UNSIGNED NOT NULL DEFAULT 0,
				orders_completed INT UNSIGNED NOT NULL DEFAULT 0,
				orders_failed INT UNSIGNED NOT NULL DEFAULT 0,
				leads_submitted INT UNSIGNED NOT NULL DEFAULT 0,
				leads_failed INT UNSIGNED NOT NULL DEFAULT 0,
				js_errors INT UNSIGNED NOT NULL DEFAULT 0,
				pixel_loads INT UNSIGNED NOT NULL DEFAULT 0,
				pixel_failures INT UNSIGNED NOT NULL DEFAULT 0,
				capi_sent INT UNSIGNED NOT NULL DEFAULT 0,
				capi_failed INT UNSIGNED NOT NULL DEFAULT 0,
				revenue DECIMAL(14,2) NOT NULL DEFAULT 0.00,
				PRIMARY KEY (id),
				UNIQUE KEY uq_bucket_hour (bucket_hour),
				KEY idx_dow_hour (day_of_week, hour_of_day)
			) {$charset_collate};",

			'changes_log'    => "CREATE TABLE {$t_changes} (
				id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
				change_type VARCHAR(50) NOT NULL,
				item_slug VARCHAR(150) NOT NULL,
				item_name VARCHAR(255) NOT NULL,
				old_version VARCHAR(50) NOT NULL DEFAULT '',
				new_version VARCHAR(50) NOT NULL DEFAULT '',
				actor_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
				details_json LONGTEXT NULL,
				changed_at DATETIME NOT NULL,
				PRIMARY KEY (id),
				KEY idx_changed_at (changed_at),
				KEY idx_slug (item_slug)
			) {$charset_collate};",

			'alert_log'      => "CREATE TABLE {$t_alerts} (
				id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
				incident_id BIGINT UNSIGNED NULL,
				channel VARCHAR(40) NOT NULL,
				event_name VARCHAR(50) NOT NULL DEFAULT 'incident.opened',
				status VARCHAR(20) NOT NULL DEFAULT 'sent',
				http_code SMALLINT UNSIGNED NOT NULL DEFAULT 0,
				response_excerpt TEXT NULL,
				sent_at DATETIME NOT NULL,
				PRIMARY KEY (id),
				KEY idx_incident_channel (incident_id, channel),
				KEY idx_sent_at (sent_at)
			) {$charset_collate};",

			'failed_emails'  => "CREATE TABLE {$t_emails} (
				id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
				to_email TEXT NOT NULL,
				subject VARCHAR(255) NOT NULL DEFAULT '',
				message LONGTEXT NOT NULL,
				headers LONGTEXT NULL,
				attachments LONGTEXT NULL,
				error_message TEXT NOT NULL,
				source_hint VARCHAR(120) NOT NULL DEFAULT 'wp_mail',
				status VARCHAR(20) NOT NULL DEFAULT 'failed',
				resent_count SMALLINT UNSIGNED NOT NULL DEFAULT 0,
				created_at DATETIME NOT NULL,
				resent_at DATETIME NULL,
				PRIMARY KEY (id),
				KEY idx_status_created (status, created_at)
			) {$charset_collate};",
		);
	}

	/**
	 * Ensure tables exist if plugin was updated without reactivation.
	 */
	public static function maybe_upgrade(): void {
		if ( get_option( 'afhm_db_version' ) !== AFHM_DB_VERSION ) {
			self::install();
		}
	}

	/**
	 * Increment an hourly metric counter atomically.
	 *
	 * @param string $column Allowed metric column name.
	 * @param float  $amount Increment value (int or decimal for revenue).
	 */
	public static function increment_metric( string $column, float $amount = 1.0 ): void {
		global $wpdb;

		$allowed = array(
			'paid_visits',
			'funnel_views',
			'add_to_cart',
			'checkout_views',
			'orders_completed',
			'orders_failed',
			'leads_submitted',
			'leads_failed',
			'js_errors',
			'pixel_loads',
			'pixel_failures',
			'capi_sent',
			'capi_failed',
			'revenue',
		);

		if ( ! in_array( $column, $allowed, true ) ) {
			return;
		}

		$now         = current_time( 'mysql', true );
		$ts          = strtotime( $now ) ?: time();
		$bucket_hour = gmdate( 'Y-m-d H:00:00', $ts );
		$dow         = (int) gmdate( 'w', $ts );
		$hod         = (int) gmdate( 'G', $ts );
		$table       = self::table( 'metrics_hourly' );

		if ( 'revenue' === $column ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->query(
				$wpdb->prepare(
					'INSERT INTO %i (bucket_hour, day_of_week, hour_of_day, revenue)
					 VALUES (%s, %d, %d, %f)
					 ON DUPLICATE KEY UPDATE revenue = revenue + VALUES(revenue)',
					$table,
					$bucket_hour,
					$dow,
					$hod,
					$amount
				)
			);
			return;
		}

		$int_amount = max( 1, (int) round( $amount ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query(
			$wpdb->prepare(
				'INSERT INTO %i (bucket_hour, day_of_week, hour_of_day, %i)
				 VALUES (%s, %d, %d, %d)
				 ON DUPLICATE KEY UPDATE %i = %i + VALUES(%i)',
				$table,
				$column,
				$bucket_hour,
				$dow,
				$hod,
				$int_amount,
				$column,
				$column,
				$column
			)
		);
	}

	/**
	 * Prune old rows based on retention policy to prevent DB bloat.
	 */
	public static function prune_old_data(): void {
		global $wpdb;

		$days   = max( 7, (int) Settings::get( 'general.retention_days', 30 ) );
		$cutoff = gmdate( 'Y-m-d H:i:s', time() - ( $days * DAY_IN_SECONDS ) );

		$t_events    = self::table( 'events' );
		$t_checks    = self::table( 'checks' );
		$t_alerts    = self::table( 'alert_log' );
		$t_changes   = self::table( 'changes_log' );
		$t_incidents = self::table( 'incidents' );
		$t_emails    = self::table( 'failed_emails' );
		$t_metrics   = self::table( 'metrics_hourly' );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE last_seen < %s', $t_events, $cutoff ) );
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE checked_at < %s', $t_checks, $cutoff ) );
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE sent_at < %s', $t_alerts, $cutoff ) );
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE changed_at < %s', $t_changes, $cutoff ) );
		$wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE status = 'resolved' AND resolved_at < %s", $t_incidents, $cutoff ) );
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE created_at < %s', $t_emails, $cutoff ) );

		// Keep at least 60 days of hourly metrics for 28-day baseline accuracy.
		$metrics_cutoff = gmdate( 'Y-m-d H:i:s', time() - ( max( 60, $days ) * DAY_IN_SECONDS ) );
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE bucket_hour < %s', $t_metrics, $metrics_cutoff ) );
		// phpcs:enable
	}
}
