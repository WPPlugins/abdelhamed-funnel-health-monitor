<?php
/**
 * Custom Webhook / n8n / Make / Zapier Channel + HMAC-SHA256 Signing & Ad-Spend Emergency Brake.
 *
 * @package AbdelhamedFunnel\Alerts\Channels
 */

declare(strict_types=1);

namespace AbdelhamedFunnel\Alerts\Channels;

use AbdelhamedFunnel\Core\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WebhookChannel implements ChannelInterface {

	public function id(): string {
		return 'webhook';
	}

	public function is_configured(): bool {
		$cfg = Settings::get( 'alerts.webhook', array() );
		return ! empty( $cfg['enabled'] ) && '' !== trim( (string) ( $cfg['url'] ?? '' ) );
	}

	/**
	 * Compute HMAC-SHA256 signature for webhook payload verification in n8n / Make / custom servers.
	 */
	public static function sign_payload( string $json_body, string $secret ): string {
		return 'sha256=' . hash_hmac( 'sha256', $json_body, $secret );
	}

	/**
	 * Build standardized JSON event envelope.
	 *
	 * @param array<string, mixed> $incident   Incident data.
	 * @param string               $event_name Event name.
	 * @return array<string, mixed>
	 */
	public static function build_envelope( array $incident, string $event_name ): array {
		return array(
			'event'        => $event_name,
			'timestamp'    => gmdate( 'c' ),
			'plugin'       => 'abdelhamed-funnel-health-monitor',
			'version'      => AFHM_VERSION,
			'site_url'     => function_exists( 'home_url' ) ? home_url( '/' ) : '',
			'site_name'    => function_exists( 'get_bloginfo' ) ? (string) get_bloginfo( 'name' ) : '',
			'currency'     => (string) Settings::get( 'general.currency_code', 'USD' ),
			'action_hint'  => match ( $event_name ) {
				'ad_brake.pause'  => 'PAUSE_AD_CAMPAIGNS',
				'ad_brake.resume' => 'RESUME_AD_CAMPAIGNS',
				default           => 'NOTIFY_TEAM',
			},
			'incident'     => array(
				'id'                     => (int) ( $incident['id'] ?? 0 ),
				'key'                    => (string) ( $incident['incident_key'] ?? '' ),
				'title'                  => (string) ( $incident['title'] ?? '' ),
				'description'            => (string) ( $incident['description'] ?? '' ),
				'module'                 => (string) ( $incident['module'] ?? '' ),
				'severity'               => (string) ( $incident['severity'] ?? 'high' ),
				'status'                 => (string) ( $incident['status'] ?? 'open' ),
				'affected_url'           => (string) ( $incident['affected_url'] ?? '' ),
				'plugin_slug'            => (string) ( $incident['plugin_slug'] ?? '' ),
				'root_cause_summary'     => (string) ( $incident['root_cause_summary'] ?? '' ),
				'estimated_lost_revenue' => (float) ( $incident['estimated_lost_revenue'] ?? 0 ),
				'opened_at'              => (string) ( $incident['opened_at'] ?? gmdate( 'Y-m-d H:i:s' ) ),
				'resolved_at'            => (string) ( $incident['resolved_at'] ?? '' ),
			),
		);
	}

	public function send( array $incident, string $event_name ): array {
		$cfg = Settings::get( 'alerts.webhook', array() );
		return self::post_to_url(
			trim( (string) ( $cfg['url'] ?? '' ) ),
			trim( (string) ( $cfg['secret'] ?? '' ) ),
			(string) ( $cfg['custom_headers'] ?? '' ),
			$incident,
			$event_name
		);
	}

	/**
	 * Send signed payload to any specific webhook URL (also used by Ad-Spend Emergency Brake).
	 *
	 * @param array<string, mixed> $incident   Incident data.
	 * @param string               $event_name Event name.
	 * @return array{ok: bool, http_code: int, response: string}
	 */
	public static function post_to_url(
		string $url,
		string $secret,
		string $raw_headers,
		array $incident,
		string $event_name
	): array {
		if ( '' === $url ) {
			return array( 'ok' => false, 'http_code' => 0, 'response' => 'Webhook URL is empty' );
		}

		$json_body = (string) wp_json_encode( self::build_envelope( $incident, $event_name ), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		$headers   = array(
			'Content-Type'     => 'application/json',
			'X-Afhm-Event'   => $event_name,
			'X-Afhm-Version' => AFHM_VERSION,
		);

		if ( '' !== $secret ) {
			$headers['X-Afhm-Signature'] = self::sign_payload( $json_body, $secret );
		}

		// Parse optional custom headers ("Header-Name: Value" per line).
		foreach ( preg_split( '/[\r\n]+/', $raw_headers ) ?: array() as $line ) {
			if ( str_contains( $line, ':' ) ) {
				list( $hk, $hv ) = explode( ':', $line, 2 );
				$hk = trim( $hk );
				$hv = trim( $hv );
				if ( '' !== $hk && '' !== $hv ) {
					$headers[ $hk ] = $hv;
				}
			}
		}

		$res = wp_remote_post(
			$url,
			array(
				'timeout' => 15,
				'headers' => $headers,
				'body'    => $json_body,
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
