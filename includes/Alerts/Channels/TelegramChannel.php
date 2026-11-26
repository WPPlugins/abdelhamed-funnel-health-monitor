<?php
/**
 * Telegram Bot Alert Channel (HTML Rich Formatting + Severity Icons + Root Cause + Revenue Risk).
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

class TelegramChannel implements ChannelInterface {

	public function id(): string {
		return 'telegram';
	}

	public function is_configured(): bool {
		$cfg = Settings::get( 'alerts.telegram', array() );
		return ! empty( $cfg['enabled'] ) && '' !== trim( (string) ( $cfg['bot_token'] ?? '' ) ) && '' !== trim( (string) ( $cfg['chat_id'] ?? '' ) );
	}

	/**
	 * Build formatted HTML message (unit-testable).
	 *
	 * @param array<string, mixed> $incident   Incident array.
	 * @param string               $event_name Event type.
	 */
	public static function format_message( array $incident, string $event_name ): string {
		$brand    = WhiteLabel::brand_name();
		$site     = function_exists( 'get_bloginfo' ) ? (string) get_bloginfo( 'name' ) : 'WordPress Site';
		$severity = strtoupper( (string) ( $incident['severity'] ?? 'HIGH' ) );
		$emoji    = self::event_emoji( $event_name, strtolower( $severity ) );
		$currency = (string) Settings::get( 'general.currency_code', 'USD' );

		$lines = array(
			sprintf( '%s <b>[%s] %s</b>', $emoji, esc_html( $brand ), esc_html( (string) ( $incident['title'] ?? 'Funnel Alert' ) ) ),
			sprintf( '<b>Site:</b> %s', esc_html( $site ) ),
			sprintf( '<b>Event:</b> %s | <b>Severity:</b> %s | <b>Module:</b> %s', esc_html( $event_name ), esc_html( $severity ), esc_html( (string) ( $incident['module'] ?? 'general' ) ) ),
		);

		if ( ! empty( $incident['affected_url'] ) ) {
			$lines[] = sprintf( '<b>URL:</b> %s', esc_html( (string) $incident['affected_url'] ) );
		}

		if ( ! empty( $incident['description'] ) ) {
			$lines[] = "\n" . esc_html( substr( (string) $incident['description'], 0, 1200 ) );
		}

		if ( ! empty( $incident['root_cause_summary'] ) ) {
			$lines[] = sprintf( "\n🔎 <b>Suspected Root Cause:</b> %s", esc_html( (string) $incident['root_cause_summary'] ) );
		}

		$loss = (float) ( $incident['estimated_lost_revenue'] ?? 0 );
		if ( $loss > 0 ) {
			$lines[] = sprintf( '💸 <b>Est. Revenue at Risk:</b> %s %.2f', esc_html( $currency ), $loss );
		}

		if ( function_exists( 'admin_url' ) ) {
			$lines[] = sprintf( "\n<a href=\"%s\">Open Dashboard</a>", esc_url( admin_url( 'admin.php?page=abdelhamed-funnel-health-monitor&tab=incidents' ) ) );
		}

		return implode( "\n", $lines );
	}

	public function send( array $incident, string $event_name ): array {
		$cfg   = Settings::get( 'alerts.telegram', array() );
		$token = trim( (string) ( $cfg['bot_token'] ?? '' ) );
		$chats = array_filter( array_map( 'trim', explode( ',', (string) ( $cfg['chat_id'] ?? '' ) ) ) );

		// Add escalation chat ID on escalation events.
		if ( 'incident.escalated' === $event_name ) {
			$esc_chat = trim( (string) Settings::get( 'alerts.escalation_telegram_chat', '' ) );
			if ( '' !== $esc_chat ) {
				$chats[] = $esc_chat;
			}
		}

		$chats = array_values( array_unique( $chats ) );
		if ( '' === $token || empty( $chats ) ) {
			return array( 'ok' => false, 'http_code' => 0, 'response' => 'Telegram not configured' );
		}

		$text      = self::format_message( $incident, $event_name );
		$url       = "https://api.telegram.org/bot{$token}/sendMessage";
		$last_code = 0;
		$last_body = '';
		$all_ok    = true;

		foreach ( $chats as $chat_id ) {
			$res = wp_remote_post(
				$url,
				array(
					'timeout' => 12,
					'headers' => array( 'Content-Type' => 'application/json' ),
					'body'    => wp_json_encode(
						array(
							'chat_id'                  => $chat_id,
							'text'                     => $text,
							'parse_mode'               => 'HTML',
							'disable_web_page_preview' => true,
						)
					),
				)
			);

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

	private static function event_emoji( string $event_name, string $severity ): string {
		if ( 'incident.resolved' === $event_name ) {
			return '✅';
		}
		if ( 'incident.escalated' === $event_name ) {
			return '🚨⬆️';
		}
		if ( 'test' === $event_name ) {
			return '🧪';
		}
		return match ( $severity ) {
			'critical' => '🚨',
			'high'     => '🔴',
			'warning'  => '⚠️',
			default    => 'ℹ️',
		};
	}
}
