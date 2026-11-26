<?php
/**
 * Central Plugin Orchestrator — Wires all 8 Monitoring, Alerting, Reporting, White-Label, Licensing & CLI Modules.
 *
 * @package AbdelhamedFunnel\Core
 */

declare(strict_types=1);

namespace AbdelhamedFunnel\Core;

use AbdelhamedFunnel\Admin\AdminController;
use AbdelhamedFunnel\Admin\ReportGenerator;
use AbdelhamedFunnel\Alerts\HeartbeatPinger;
use AbdelhamedFunnel\CLI\CliCommands;
use AbdelhamedFunnel\Monitors\AnomalyDetector;
use AbdelhamedFunnel\Monitors\CacheNonceChecker;
use AbdelhamedFunnel\Monitors\FormsMonitor;
use AbdelhamedFunnel\Monitors\GhostCheckoutRunner;
use AbdelhamedFunnel\Monitors\MarketingStackMonitor;
use AbdelhamedFunnel\Monitors\PostUpdateGuard;
use AbdelhamedFunnel\Monitors\TelemetryCollector;
use AbdelhamedFunnel\Monitors\WooCommerceMonitor;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Plugin {

	private static ?self $instance = null;

	public static function instance(): self {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Boot every module cleanly.
	 */
	public function boot(): void {
		I18n::init();
		Database::maybe_upgrade();
		Settings::ensure_defaults();
		Scheduler::init();

		// Core Monitors.
		TelemetryCollector::init();
		GhostCheckoutRunner::init();
		WooCommerceMonitor::init();
		FormsMonitor::init();
		MarketingStackMonitor::init();
		PostUpdateGuard::init();

		// Cron Workers.
		add_action( 'afhm_cron_five_minutes', array( $this, 'cron_five_minutes' ) );
		add_action( 'afhm_cron_fifteen_minutes', array( $this, 'cron_fifteen_minutes' ) );
		add_action( 'afhm_cron_hourly', array( $this, 'cron_hourly' ) );
		add_action( 'afhm_cron_daily', array( $this, 'cron_daily' ) );
		add_action( 'afhm_cron_weekly_report', array( $this, 'cron_scheduled_report' ) );

		// Admin Dashboard, AJAX/REST, Dashboard Widget & Admin Bar.
		if ( is_admin() || is_user_logged_in() ) {
			AdminController::init();
		}

		// WP-CLI support.
		CliCommands::register();
	}

	/**
	 * Every 5 minutes: escalation checks, Ad-Spend Emergency Brake & Outgoing Heartbeat Ping.
	 */
	public function cron_five_minutes(): void {
		if ( ! Settings::get( 'general.enabled', true ) ) {
			return;
		}
		IncidentManager::process_escalations_and_ad_brake();
		HeartbeatPinger::ping();
	}

	/**
	 * Every 15 minutes: Cache/Nonce check + optional 15m Ghost Checkout + WooCommerce Queue/Logs audit.
	 */
	public function cron_fifteen_minutes(): void {
		if ( ! Settings::get( 'general.enabled', true ) || Settings::is_in_maintenance() ) {
			return;
		}

		if ( Settings::get( 'woocommerce.enabled', true ) ) {
			if ( Settings::get( 'woocommerce.check_cache_nonce', true ) ) {
				CacheNonceChecker::run( 'cron' );
			}
			if ( Settings::get( 'woocommerce.ghost_checkout_enabled', true ) && '15min' === Settings::get( 'woocommerce.ghost_interval', 'hourly' ) ) {
				GhostCheckoutRunner::run( 'cron' );
			}
			WooCommerceMonitor::run_health_audit( 'cron' );
		}
	}

	/**
	 * Hourly: Ghost Checkout (default cadence), Anomaly Detection, Marketing Stack Audit & Forms Smoke Tests.
	 */
	public function cron_hourly(): void {
		if ( ! Settings::get( 'general.enabled', true ) || Settings::is_in_maintenance() ) {
			return;
		}

		$ghost_interval = (string) Settings::get( 'woocommerce.ghost_interval', 'hourly' );
		if ( Settings::get( 'woocommerce.enabled', true ) && Settings::get( 'woocommerce.ghost_checkout_enabled', true ) ) {
			if ( in_array( $ghost_interval, array( '30min', 'hourly' ), true ) ) {
				GhostCheckoutRunner::run( 'cron' );
			} elseif ( '6hours' === $ghost_interval && 0 === ( (int) gmdate( 'G' ) % 6 ) ) {
				GhostCheckoutRunner::run( 'cron' );
			}
		}

		AnomalyDetector::run( 'cron' );
		MarketingStackMonitor::run_audit( 'cron' );
		FormsMonitor::run_smoke_tests( 'cron' );
		HealthScore::get_live_snapshot();
	}

	/**
	 * Daily: database retention pruning & daily Ghost Checkout (if configured daily).
	 */
	public function cron_daily(): void {
		Database::prune_old_data();

		if ( Settings::get( 'woocommerce.enabled', true ) && Settings::get( 'woocommerce.ghost_checkout_enabled', true ) && 'daily' === Settings::get( 'woocommerce.ghost_interval', 'hourly' ) ) {
			GhostCheckoutRunner::run( 'cron' );
		}

		// Monthly report check on day 1 of month.
		if ( Settings::get( 'reports.scheduled_enabled', false ) && 'monthly' === Settings::get( 'reports.frequency', 'weekly' ) && '01' === gmdate( 'd' ) ) {
			ReportGenerator::send_scheduled_email( 30 );
		}
	}

	/**
	 * Weekly SLA Report email dispatch.
	 */
	public function cron_scheduled_report(): void {
		if ( Settings::get( 'reports.scheduled_enabled', false ) && 'weekly' === Settings::get( 'reports.frequency', 'weekly' ) ) {
			ReportGenerator::send_scheduled_email( 7 );
		}
	}

	/**
	 * Execute a full synchronous diagnostic scan across all enabled modules.
	 *
	 * @param string $trigger 'manual' | 'cli' | 'post_update'.
	 * @return array<string, array<string, mixed>>
	 */
	public function run_full_scan( string $trigger = 'manual' ): array {
		$results = array(
			'cache_nonce'       => CacheNonceChecker::run( $trigger ),
			'ghost_checkout'    => GhostCheckoutRunner::run( $trigger ),
			'woocommerce_audit' => WooCommerceMonitor::run_health_audit( $trigger ),
			'forms_smoke'       => FormsMonitor::run_smoke_tests( $trigger ),
			'anomaly_detection' => AnomalyDetector::run( $trigger ),
			'marketing_stack'   => MarketingStackMonitor::run_audit( $trigger ),
		);

		HealthScore::get_live_snapshot();
		return $results;
	}
}
