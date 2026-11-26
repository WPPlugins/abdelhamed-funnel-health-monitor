<?php
/**
 * Slack Incoming Webhook Channel (Rich Color Attachments & Fields).
 *
 * @package AbdelhamedFunnel\Alerts\Channels
 */

declare(strict_types=1);

namespace AbdelhamedFunnel\Alerts\Channels;

use AbdelhamedFunnel\Agency\WhiteLabel;
use AbdelhamedFunnel\Core\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SlackChannel implements ChannelInterface {

	public function id(): string {
		return 'slack';
	}

	public function is_configured(): bool {
		$cfg = Settings::get( 'alerts.slack', array() );
		return ! empty( $cfg['enabled'] ) && '' !== trim( (string) ( $cfg['webhook_url'] ?? '' ) );
	}

	/**
	 * Build Slack JSON payload.
	 *
	 * @param array<string, mixed> $incident   Incident data.
	 * @param string               $event_name Event name.
	 * @return array<string, mixed>
	 */
	public static function build_payload( array $incident, string $event_name ): array {
		$brand    = WhiteLabel::brand_name();
		$site     = function_exists( 'get_bloginfo' ) ? (string) get_bloginfo( 'name' ) : 'Site';
		$severity = strtolower( (string) ( $incident['severity'] ?? 'high' ) );
		$color    = ( 'incident.resolved' === $event_name ) ? '#10b981' : match ( $severity ) {
			'critical' => '#dc2626',
			'high'     => '#ea580c',
			'warning'  => '#f59e0b',
			default    => '#3b82f6',
		};

		$fields = array(
			array( 'title' => 'Site', 'value' => $site, 'short' => true ),
			array( 'title' => 'Severity / Event', 'value' => strtoupper( $severity ) . ' · ' . $event_name, 'short' => true ),
			array( 'title' => 'Module', 'value' => (string) ( $incident['module'] ?? 'general' ), 'short' => true ),
		);

		$loss = (float) ( $incident['estimated_lost_revenue'] ?? 0 );
		if ( $loss > 0 ) {
			$fields[] = array(
				'title' => 'Est. Revenue at Risk',
				'value' => sprintf( '%s %.2f', (string) Settings::get( 'general.currency_code', 'USD' ), $loss ),
				'short' => true,
			);
		}
		if ( ! empty( $incident['affected_url'] ) ) {
			$fields[] = array( 'title' => 'Affected URL', 'value' => (string) $incident['affected_url'], 'short' => false );
		}
		if ( ! empty( $incident['root_cause_summary'] ) ) {
			$fields[] = array( 'title' => 'Suspected Root Cause', 'value' => (string) $incident['root_cause_summary'], 'short' => false );
		}

		return array(
			'text'        => sprintf( '[%s] %s', $brand, (string) ( $incident['title'] ?? 'Funnel Alert' ) ),
			'attachments' => array(
				array(
					'color'      => $color,
					'title'      => (string) ( $incident['title'] ?? 'Funnel Alert' ),
					'title_link' => function_exists( 'admin_url' ) ? admin_url( 'admin.php?page=abdelhamed-funnel-health-monitor&tab=incidents' ) : '',
					'text'       => substr( (string) ( $incident['description'] ?? '' ), 0, 1500 ),
					'fields'     => $fields,
					'footer'     => $brand,
					'ts'         => time(),
				),
			),
		);
	}

	public function send( array $incident, string $event_name ): array {
		$url = trim( (string) Settings::get( 'alerts.slack.webhook_url', '' ) );
		if ( '' === $url ) {
			return array( 'ok' => false, 'http_code' => 0, 'response' => 'Slack webhook missing' );
		}

		$res = wp_remote_post(
			$url,
			array(
				'timeout' => 12,
				'headers' => array( 'Content-Type' => 'application/json' ),
				'body'    => wp_json_encode( self::build_payload( $incident, $event_name ) ),
			)
		);

		if ( is_wp_error( $res ) ) {
			return array( 'ok' => false, 'http_code' => 0, 'response' => $res->get_error_message() );
		}

		$code = (int) wp_remote_retrieve_response_code( $res );
		return array(
			'ok'        => ( $code >= 200 && $code < 300 ),
			'http_code' => $code,
			'response'  => substr( (string) wp_remote_retrieve_body( $res ), 0, 300 ),
		);
	}
}
