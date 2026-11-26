<?php
/**
 * Outgoing Heartbeat / Dead-Man's-Switch Pinger (100% Standalone).
 *
 * Pings any user-supplied external ping URL (Healthchecks.io, UptimeRobot Heartbeat,
 * Better Stack, Cronitor, or n8n) ONLY while Funnel Health Score >= threshold.
 * If the entire WordPress server crashes (500 / DB Down), the heartbeat stops and the
 * external service fires an outage alert automatically — with zero cloud infra from us!
 *
 * @package AbdelhamedFunnel\Alerts
 */

declare(strict_types=1);

namespace AbdelhamedFunnel\Alerts;

use AbdelhamedFunnel\Core\HealthScore;
use AbdelhamedFunnel\Core\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class HeartbeatPinger {

	/**
	 * Evaluate health score and send success or fail heartbeat ping.
	 *
	 * @return array{sent: bool, healthy: bool, score: int, http_code: int}
	 */
	public static function ping(): array {
		$cfg = Settings::get( 'alerts.heartbeat', array() );
		if ( empty( $cfg['enabled'] ) ) {
			return array( 'sent' => false, 'healthy' => true, 'score' => 100, 'http_code' => 0 );
		}

		$ping_url = trim( (string) ( $cfg['ping_url'] ?? '' ) );
		$fail_url = trim( (string) ( $cfg['fail_url'] ?? '' ) );
		$min_sc   = max( 10, min( 100, (int) ( $cfg['min_health_score'] ?? 60 ) ) );

		if ( '' === $ping_url ) {
			return array( 'sent' => false, 'healthy' => true, 'score' => 100, 'http_code' => 0 );
		}

		$snapshot   = HealthScore::get_live_snapshot();
		$score      = (int) ( $snapshot['score'] ?? 100 );
		$is_healthy = $score >= $min_sc && 'critical' !== ( $snapshot['status'] ?? 'healthy' );

		$target = $is_healthy ? $ping_url : $fail_url;
		if ( '' === $target ) {
			// Intentionally skip ping when unhealthy so Dead-Man's-Switch triggers externally.
			return array( 'sent' => false, 'healthy' => false, 'score' => $score, 'http_code' => 0 );
		}

		$res = wp_remote_post(
			$target,
			array(
				'timeout' => 8,
				'headers' => array( 'Content-Type' => 'application/json' ),
				'body'    => wp_json_encode(
					array(
						'plugin'  => 'abdelhamed-funnel-health-monitor',
						'site'    => home_url( '/' ),
						'score'   => $score,
						'status'  => (string) ( $snapshot['status'] ?? 'healthy' ),
						'active'  => (int) ( $snapshot['active_total'] ?? 0 ),
						'checked' => gmdate( 'c' ),
					)
				),
			)
		);

		$code = is_wp_error( $res ) ? 0 : (int) wp_remote_retrieve_response_code( $res );

		return array(
			'sent'      => ! is_wp_error( $res ),
			'healthy'   => $is_healthy,
			'score'     => $score,
			'http_code' => $code,
		);
	}
}
