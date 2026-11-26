<?php
/**
 * WP-CLI Commands for Agency Automation & Server DevOps:
 *   wp afhm status
 *   wp afhm scan
 *   wp afhm test-checkout
 *   wp afhm test-alert [--channel=all]
 *   wp afhm incidents
 *
 * @package AbdelhamedFunnel\CLI
 */

declare(strict_types=1);

namespace AbdelhamedFunnel\CLI;

use AbdelhamedFunnel\Alerts\AlertDispatcher;
use AbdelhamedFunnel\Core\HealthScore;
use AbdelhamedFunnel\Core\IncidentManager;
use AbdelhamedFunnel\Core\Plugin;
use AbdelhamedFunnel\Monitors\GhostCheckoutRunner;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class CliCommands {

	/**
	 * Register WP-CLI command namespace if WP-CLI is running.
	 */
	public static function register(): void {
		if ( defined( 'WP_CLI' ) && WP_CLI && class_exists( '\WP_CLI' ) ) {
			\WP_CLI::add_command( 'afhm', __CLASS__ );
		}
	}

	/**
	 * Display current Funnel Health Score and active incident summary.
	 *
	 * ## EXAMPLES
	 *     wp afhm status
	 */
	public function status(): void {
		$snap = HealthScore::get_live_snapshot();
		\WP_CLI::line( sprintf( 'Abdelhamed Funnel Health Monitor v%s — Health Score: %d/100 (%s)', AFHM_VERSION, $snap['score'], strtoupper( $snap['status'] ) ) );
		\WP_CLI::line(
			sprintf(
				'Active Incidents: %d (Critical: %d, High: %d, Warning: %d) | Failed Emails 24h: %d',
				$snap['active_total'],
				$snap['active_counts']['critical'],
				$snap['active_counts']['high'],
				$snap['active_counts']['warning'],
				$snap['failed_emails']
			)
		);
	}

	/**
	 * Run a complete funnel diagnostic scan across all enabled modules.
	 *
	 * ## EXAMPLES
	 *     wp afhm scan
	 */
	public function scan(): void {
		\WP_CLI::line( 'Running full Abdelhamed Funnel Health Monitor diagnostic scan...' );
		$results = Plugin::instance()->run_full_scan( 'cli' );
		foreach ( $results as $name => $res ) {
			$status = strtoupper( (string) ( $res['status'] ?? 'ok' ) );
			\WP_CLI::line( sprintf( '  [%s] %s: %s', $status, $name, (string) ( $res['summary'] ?? '' ) ) );
		}
		\WP_CLI::success( 'Full funnel scan complete.' );
	}

	/**
	 * Run an immediate HPOS-safe Ghost Checkout synthetic test.
	 *
	 * ## EXAMPLES
	 *     wp afhm test-checkout
	 */
	public function test_checkout(): void {
		$res = GhostCheckoutRunner::run( 'cli' );
		if ( 'pass' === ( $res['status'] ?? '' ) ) {
			\WP_CLI::success( (string) $res['summary'] );
		} elseif ( 'skipped' === ( $res['status'] ?? '' ) ) {
			\WP_CLI::warning( (string) $res['summary'] );
		} else {
			\WP_CLI::error( (string) $res['summary'] );
		}
	}

	/**
	 * Send a live test alert to configured channels.
	 *
	 * ## OPTIONS
	 * [--channel=<channel>]
	 * : Specific channel (telegram, whatsapp, slack, discord, email, webhook, all). Default: all.
	 *
	 * ## EXAMPLES
	 *     wp afhm test-alert --channel=telegram
	 *
	 * @param array<int, string>   $args       Positional args.
	 * @param array<string, mixed> $assoc_args Named options.
	 */
	public function test_alert( array $args, array $assoc_args ): void {
		$ch  = sanitize_key( (string) ( $assoc_args['channel'] ?? 'all' ) );
		$res = AlertDispatcher::send_test( $ch );
		if ( empty( $res ) ) {
			\WP_CLI::warning( 'No configured channels matched.' );
			return;
		}
		foreach ( $res as $cid => $r ) {
			$mark = ! empty( $r['ok'] ) ? 'OK' : 'FAIL';
			\WP_CLI::line( sprintf( '  [%s] %s (HTTP %d): %s', $mark, $cid, $r['http_code'], $r['response'] ) );
		}
	}

	/**
	 * List active funnel incidents.
	 *
	 * ## EXAMPLES
	 *     wp afhm incidents
	 */
	public function incidents(): void {
		$rows = IncidentManager::query( array( 'status' => 'active', 'limit' => 25 ) );
		if ( empty( $rows ) ) {
			\WP_CLI::success( 'No active incidents. Funnel is healthy!' );
			return;
		}
		\WP_CLI\Utils\format_items( 'table', $rows, array( 'id', 'severity', 'module', 'status', 'title', 'opened_at' ) );
	}
}
