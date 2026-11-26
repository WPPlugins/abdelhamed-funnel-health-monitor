<?php
/**
 * Fired when Abdelhamed Funnel Health Monitor is uninstalled.
 *
 * Only purges database tables and options when the administrator explicitly enabled
 * "Delete All Data on Uninstall" in Abdelhamed Funnel Health Monitor -> Tools & System settings.
 *
 * @package AbdelhamedFunnel
 */

declare(strict_types=1);

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

( static function (): void {
	$settings = get_option( 'afhm_settings', array() );
	if ( ! is_array( $settings ) || empty( $settings['general']['delete_data_on_uninstall'] ) ) {
		return;
	}

	global $wpdb;

	$tables = array(
		'afhm_events',
		'afhm_incidents',
		'afhm_checks',
		'afhm_metrics_hourly',
		'afhm_changes_log',
		'afhm_alert_log',
		'afhm_failed_emails',
	);

	foreach ( $tables as $table ) {
		$full_name = $wpdb->prefix . $table;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange
		$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $full_name ) );
	}

	$options = array(
		'afhm_settings',
		'afhm_db_version',
		'afhm_license_data',
		'afhm_whitelabel',
		'afhm_hmac_secret',
		'afhm_ghost_product_id',
		'afhm_last_health_snapshot',
		'afhm_ad_brake_state',
		'afhm_known_plugins_snapshot',
	);

	foreach ( $options as $opt ) {
		delete_option( $opt );
	}

	$hooks = array(
		'afhm_cron_five_minutes',
		'afhm_cron_fifteen_minutes',
		'afhm_cron_hourly',
		'afhm_cron_daily',
		'afhm_cron_weekly_report',
		'afhm_cron_post_update_smoke',
		'afhm_cron_escalation_check',
	);
	foreach ( $hooks as $hook ) {
		wp_clear_scheduled_hook( $hook );
	}
} )();
