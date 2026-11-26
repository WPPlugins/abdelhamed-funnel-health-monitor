<?php
/**
 * Discord Webhook Alert Channel (Color-Coded Rich Embeds).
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

class DiscordChannel implements ChannelInterface {

	public function id(): string {
		return 'discord';
	}

	public function is_configured(): bool {
		$cfg = Settings::get( 'alerts.discord', array() );
		return ! empty( $cfg['enabled'] ) && '' !== trim( (string) ( $cfg['webhook_url'] ?? '' ) );
	}

	/**
	 * Build Discord Rich Embed payload.
	 *
	 * @param array<string, mixed> $incident   Incident data.
	 * @param string               $event_name Event name.
	 * @return array<string, mixed>
	 */
	public static function build_payload( array $incident, string $event_name ): array {
		$brand    = WhiteLabel::brand_name();
		$site     = function_exists( 'get_bloginfo' ) ? (string) get_bloginfo( 'name' ) : 'Site';
		$severity = strtolower( (string) ( $incident['severity'] ?? 'high' ) );
		$color    = ( 'incident.resolved' === $event_name ) ? 1096065 : match ( $severity ) {
			'critical' => 14427686,
			'high'     => 15357964,
			'warning'  => 16096779,
			default    => 3899894,
		};

		$fields = array(
			array( 'name' => 'Site', 'value' => $site, 'inline' => true ),
			array( 'name' => 'Severity', 'value' => strtoupper( $severity ), 'inline' => true ),
			array( 'name' => 'Module', 'value' => (string) ( $incident['module'] ?? 'general' ), 'inline' => true ),
		);

		if ( ! empty( $incident['affected_url'] ) ) {
			$fields[] = array( 'name' => 'Affected URL', 'value' => (string) $incident['affected_url'], 'inline' => false );
		}
		if ( ! empty( $incident['root_cause_summary'] ) ) {
			$fields[] = array( 'name' => 'Suspected Root Cause', 'value' => (string) $incident['root_cause_summary'], 'inline' => false );
		}
		$loss = (float) ( $incident['estimated_lost_revenue'] ?? 0 );
		if ( $loss > 0 ) {
			$fields[] = array(
				'name'   => 'Est. Revenue at Risk',
				'value'  => sprintf( '%s %.2f', (string) Settings::get( 'general.currency_code', 'USD' ), $loss ),
				'inline' => true,
			);
		}

		return array(
			'username' => $brand,
			'embeds'   => array(
				array(
					'title'       => sprintf( '[%s] %s', strtoupper( $event_name ), (string) ( $incident['title'] ?? 'Funnel Alert' ) ),
					'description' => substr( (string) ( $incident['description'] ?? '' ), 0, 1800 ),
					'color'       => $color,
					'fields'      => $fields,
					'timestamp'   => gmdate( 'c' ),
					'footer'      => array( 'text' => $brand ),
				),
			),
		);
	}

	public function send( array $incident, string $event_name ): array {
		$url = trim( (string) Settings::get( 'alerts.discord.webhook_url', '' ) );
		if ( '' === $url ) {
			return array( 'ok' => false, 'http_code' => 0, 'response' => 'Discord webhook missing' );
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
