<?php
/**
 * Cron & Action Scheduler Orchestration.
 *
 * @package AbdelhamedFunnel\Core
 */

declare(strict_types=1);

namespace AbdelhamedFunnel\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Scheduler {

	/**
	 * Register custom cron intervals.
	 */
	public static function init(): void {
		add_filter( 'cron_schedules', array( __CLASS__, 'register_intervals' ) );
	}

	/**
	 * Add 5-minute, 15-minute, 30-minute, 6-hour, and weekly schedules.
	 *
	 * @param array<string, array<string, mixed>> $schedules Existing schedules.
	 * @return array<string, array<string, mixed>>
	 */
	public static function register_intervals( array $schedules ): array {
		$schedules['afhm_5min']   = array(
			'interval' => 5 * MINUTE_IN_SECONDS,
			'display'  => 'Every 5 Minutes (Abdelhamed Funnel Health Monitor)',
		);
		$schedules['afhm_15min']  = array(
			'interval' => 15 * MINUTE_IN_SECONDS,
			'display'  => 'Every 15 Minutes (Abdelhamed Funnel Health Monitor)',
		);
		$schedules['afhm_30min']  = array(
			'interval' => 30 * MINUTE_IN_SECONDS,
			'display'  => 'Every 30 Minutes (Abdelhamed Funnel Health Monitor)',
		);
		$schedules['afhm_6hours'] = array(
			'interval' => 6 * HOUR_IN_SECONDS,
			'display'  => 'Every 6 Hours (Abdelhamed Funnel Health Monitor)',
		);
		$schedules['afhm_weekly'] = array(
			'interval' => WEEK_IN_SECONDS,
			'display'  => 'Weekly (Abdelhamed Funnel Health Monitor)',
		);

		return $schedules;
	}

	/**
	 * Ensure all recurring monitoring events are scheduled.
	 */
	public static function schedule_all(): void {
		// Custom intervals must be registered before scheduling (activation runs before plugins_loaded boot).
		if ( ! has_filter( 'cron_schedules', array( __CLASS__, 'register_intervals' ) ) ) {
			self::init();
		}

		$events = array(
			'afhm_cron_five_minutes'    => 'afhm_5min',
			'afhm_cron_fifteen_minutes' => 'afhm_15min',
			'afhm_cron_hourly'          => 'hourly',
			'afhm_cron_daily'           => 'daily',
			'afhm_cron_weekly_report'   => 'afhm_weekly',
		);

		foreach ( $events as $hook => $recurrence ) {
			if ( ! wp_next_scheduled( $hook ) ) {
				wp_schedule_event( time() + 60, $recurrence, $hook );
			}
		}
	}

	/**
	 * Remove all scheduled hooks on deactivation.
	 */
	public static function unschedule_all(): void {
		$hooks = array(
			'afhm_cron_five_minutes',
			'afhm_cron_fifteen_minutes',
			'afhm_cron_hourly',
			'afhm_cron_daily',
			'afhm_cron_weekly_report',
			'afhm_cron_post_update_smoke',
		);

		foreach ( $hooks as $hook ) {
			wp_clear_scheduled_hook( $hook );
		}
	}
}
