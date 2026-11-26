<?php
/**
 * Multi-Driver WhatsApp Alert Channel:
 * Supports Meta WhatsApp Cloud API, Evolution API, UltraMsg, Twilio, and Custom HTTP Gateway.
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

class WhatsAppChannel implements ChannelInterface {

	public function id(): string {
		return 'whatsapp';
	}

	public function is_configured(): bool {
		$cfg = Settings::get( 'alerts.whatsapp', array() );
		if ( empty( $cfg['enabled'] ) ) {
			return false;
		}
		$numbers = self::parse_numbers( (string) ( $cfg['to_numbers'] ?? '' ) );
		if ( empty( $numbers ) ) {
			return false;
		}

		$driver = (string) ( $cfg['driver'] ?? 'meta_cloud' );
		return match ( $driver ) {
			'meta_cloud' => '' !== trim( (string) ( $cfg['api_token'] ?? '' ) ) && '' !== trim( (string) ( $cfg['phone_number_id'] ?? '' ) ),
			'evolution'  => '' !== trim( (string) ( $cfg['api_url'] ?? '' ) ) && '' !== trim( (string) ( $cfg['api_token'] ?? '' ) ) && '' !== trim( (string) ( $cfg['instance_id'] ?? '' ) ),
			'ultramsg'   => '' !== trim( (string) ( $cfg['instance_id'] ?? '' ) ) && '' !== trim( (string) ( $cfg['api_token'] ?? '' ) ),
			'twilio'     => '' !== trim( (string) ( $cfg['account_sid'] ?? '' ) ) && '' !== trim( (string) ( $cfg['api_token'] ?? '' ) ) && '' !== trim( (string) ( $cfg['from_number'] ?? '' ) ),
			'custom'     => '' !== trim( (string) ( $cfg['api_url'] ?? '' ) ),
			default      => false,
		};
	}

	/**
	 * Build plain WhatsApp markdown-formatted text message.
	 *
	 * @param array<string, mixed> $incident   Incident array.
	 * @param string               $event_name Event name.
	 */
	public static function format_message( array $incident, string $event_name ): string {
		$brand    = WhiteLabel::brand_name();
		$site     = function_exists( 'get_bloginfo' ) ? (string) get_bloginfo( 'name' ) : 'Site';
		$severity = strtoupper( (string) ( $incident['severity'] ?? 'HIGH' ) );
		$icon     = ( 'incident.resolved' === $event_name ) ? '✅' : ( 'critical' === strtolower( $severity ) ? '🚨' : '⚠️' );
		$currency = (string) Settings::get( 'general.currency_code', 'USD' );

		$lines = array(
			"{$icon} *[{$brand}] " . (string) ( $incident['title'] ?? 'Funnel Alert' ) . '*',
			"*Site:* {$site}",
			"*Event:* {$event_name} | *Severity:* {$severity}",
		);

		if ( ! empty( $incident['affected_url'] ) ) {
			$lines[] = '*URL:* ' . (string) $incident['affected_url'];
		}
		if ( ! empty( $incident['description'] ) ) {
			$lines[] = "\n" . substr( (string) $incident['description'], 0, 1000 );
		}
		if ( ! empty( $incident['root_cause_summary'] ) ) {
			$lines[] = "\n🔎 *Root Cause:* " . (string) $incident['root_cause_summary'];
		}
		$loss = (float) ( $incident['estimated_lost_revenue'] ?? 0 );
		if ( $loss > 0 ) {
			$lines[] = sprintf( '💸 *Est. Revenue at Risk:* %s %.2f', $currency, $loss );
		}

		return implode( "\n", $lines );
	}

	public function send( array $incident, string $event_name ): array {
		if ( ! $this->is_configured() ) {
			return array( 'ok' => false, 'http_code' => 0, 'response' => 'WhatsApp channel not configured' );
		}

		$cfg     = Settings::get( 'alerts.whatsapp', array() );
		$driver  = (string) ( $cfg['driver'] ?? 'meta_cloud' );
		$numbers = self::parse_numbers( (string) ( $cfg['to_numbers'] ?? '' ) );
		$text    = self::format_message( $incident, $event_name );

		$all_ok    = true;
		$last_code = 0;
		$last_body = '';

		foreach ( $numbers as $phone ) {
			$req = self::build_driver_request( $driver, $cfg, $phone, $text, $incident, $event_name );
			$res = wp_remote_post( $req['url'], $req['args'] );

			if ( is_wp_error( $res ) ) {
				$all_ok    = false;
				$last_body = $res->get_error_message();
			} else {
				$last_code = (int) wp_remote_retrieve_response_code( $res );
				$last_body = substr( (string) wp_remote_retrieve_body( $res ), 0, 300 );
				if ( $last_code < 200 || $last_code >= 300 ) {
					$all_ok = false;
				}
			}
		}

		return array(
			'ok'        => $all_ok,
			'http_code' => $last_code,
			'response'  => $last_body,
		);
	}

	/**
	 * Build HTTP request specification per WhatsApp driver (clean & unit-testable).
	 *
	 * @param string               $driver     Driver name.
	 * @param array<string, mixed> $cfg        Channel config.
	 * @param string               $phone      Sanitized E.164 digits.
	 * @param string               $text       Message body.
	 * @param array<string, mixed> $incident   Incident data.
	 * @param string               $event_name Event name.
	 * @return array{url: string, args: array<string, mixed>}
	 */
	public static function build_driver_request( string $driver, array $cfg, string $phone, string $text, array $incident, string $event_name ): array {
		$token = trim( (string) ( $cfg['api_token'] ?? '' ) );

		switch ( $driver ) {
			case 'evolution':
				$base     = rtrim( (string) ( $cfg['api_url'] ?? '' ), '/' );
				$instance = rawurlencode( trim( (string) ( $cfg['instance_id'] ?? '' ) ) );
				return array(
					'url'  => "{$base}/message/sendText/{$instance}",
					'args' => array(
						'timeout' => 15,
						'headers' => array(
							'Content-Type' => 'application/json',
							'apikey'       => $token,
						),
						'body'    => wp_json_encode(
							array(
								'number' => $phone,
								'text'   => $text,
							)
						),
					),
				);

			case 'ultramsg':
				$instance = rawurlencode( trim( (string) ( $cfg['instance_id'] ?? '' ) ) );
				return array(
					'url'  => "https://api.ultramsg.com/{$instance}/messages/chat",
					'args' => array(
						'timeout' => 15,
						'headers' => array( 'Content-Type' => 'application/x-www-form-urlencoded' ),
						'body'    => array(
							'token' => $token,
							'to'    => '+' . ltrim( $phone, '+' ),
							'body'  => $text,
						),
					),
				);

			case 'twilio':
				$sid  = rawurlencode( trim( (string) ( $cfg['account_sid'] ?? '' ) ) );
				$from = ltrim( preg_replace( '/[^0-9+]/', '', (string) ( $cfg['from_number'] ?? '' ) ), '+' );
				return array(
					'url'  => "https://api.twilio.com/2010-04-01/Accounts/{$sid}/Messages.json",
					'args' => array(
						'timeout' => 15,
						'headers' => array(
							// Standard HTTP Basic Auth encoding required by Twilio REST API.
							'Authorization' => 'Basic ' . base64_encode( trim( (string) ( $cfg['account_sid'] ?? '' ) ) . ':' . $token ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
						),
						'body'    => array(
							'From' => 'whatsapp:+' . $from,
							'To'   => 'whatsapp:+' . ltrim( $phone, '+' ),
							'Body' => $text,
						),
					),
				);

			case 'custom':
				$headers = array( 'Content-Type' => 'application/json' );
				if ( '' !== $token ) {
					$headers['Authorization'] = 'Bearer ' . $token;
				}
				return array(
					'url'  => (string) ( $cfg['api_url'] ?? '' ),
					'args' => array(
						'timeout' => 15,
						'headers' => $headers,
						'body'    => wp_json_encode(
							array(
								'to'       => $phone,
								'message'  => $text,
								'event'    => $event_name,
								'incident' => $incident,
							)
						),
					),
				);

			case 'meta_cloud':
			default:
				$phone_id = rawurlencode( trim( (string) ( $cfg['phone_number_id'] ?? '' ) ) );
				return array(
					'url'  => "https://graph.facebook.com/v21.0/{$phone_id}/messages",
					'args' => array(
						'timeout' => 15,
						'headers' => array(
							'Content-Type'  => 'application/json',
							'Authorization' => 'Bearer ' . $token,
						),
						'body'    => wp_json_encode(
							array(
								'messaging_product' => 'whatsapp',
								'to'                => ltrim( $phone, '+' ),
								'type'              => 'text',
								'text'              => array(
									'preview_url' => false,
									'body'        => $text,
								),
							)
						),
					),
				);
		}
	}

	/**
	 * Parse comma or newline separated E.164 phone numbers.
	 *
	 * @return array<int, string>
	 */
	public static function parse_numbers( string $raw ): array {
		$parts = preg_split( '/[\r\n,]+/', $raw ) ?: array();
		$out   = array();
		foreach ( $parts as $p ) {
			$digits = preg_replace( '/[^0-9]/', '', trim( $p ) );
			if ( is_string( $digits ) && strlen( $digits ) >= 8 ) {
				$out[] = $digits;
			}
		}
		return array_values( array_unique( $out ) );
	}
}
