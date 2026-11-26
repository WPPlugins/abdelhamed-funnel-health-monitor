<?php
/**
 * Branded HTML Email Alert Channel (Supports RTL/LTR & White-Label + Escalation Recipients).
 *
 * @package AbdelhamedFunnel\Alerts\Channels
 */

declare(strict_types=1);

namespace AbdelhamedFunnel\Alerts\Channels;

use AbdelhamedFunnel\Agency\WhiteLabel;
use AbdelhamedFunnel\Core\I18n;
use AbdelhamedFunnel\Core\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class EmailChannel implements ChannelInterface {

	public function id(): string {
		return 'email';
	}

	public function is_configured(): bool {
		$cfg = Settings::get( 'alerts.email', array() );
		return ! empty( $cfg['enabled'] ) && ! empty( self::parse_emails( (string) ( $cfg['recipients'] ?? '' ) ) );
	}

	public function send( array $incident, string $event_name ): array {
		$raw = (string) Settings::get( 'alerts.email.recipients', '' );
		if ( 'incident.escalated' === $event_name ) {
			$esc = (string) Settings::get( 'alerts.escalation_email', '' );
			if ( '' !== trim( $esc ) ) {
				$raw .= ',' . $esc;
			}
		}

		$recipients = self::parse_emails( $raw );
		if ( empty( $recipients ) ) {
			return array( 'ok' => false, 'http_code' => 0, 'response' => 'No valid recipient emails' );
		}

		$brand    = WhiteLabel::brand_name();
		$severity = strtoupper( (string) ( $incident['severity'] ?? 'HIGH' ) );
		$prefix   = ( 'incident.resolved' === $event_name ) ? 'RESOLVED' : $severity;
		$subject  = sprintf( '[%s] [%s] %s', $brand, $prefix, (string) ( $incident['title'] ?? 'Funnel Alert' ) );
		$html     = self::render_html( $incident, $event_name );
		$headers  = array( 'Content-Type: text/html; charset=UTF-8' );

		$sent = wp_mail( $recipients, $subject, $html, $headers );

		return array(
			'ok'        => (bool) $sent,
			'http_code' => $sent ? 200 : 500,
			'response'  => $sent ? 'Dispatched to ' . implode( ', ', $recipients ) : 'wp_mail returned false',
		);
	}

	/**
	 * Render HTML email body via template.
	 *
	 * @param array<string, mixed> $incident   Incident data.
	 * @param string               $event_name Event name.
	 */
	public static function render_html( array $incident, string $event_name ): string {
		$template = AFHM_DIR . 'templates/email-alert.php';
		$wl       = WhiteLabel::get_all();
		$is_rtl   = I18n::is_rtl();
		$brand    = WhiteLabel::brand_name();
		$currency = (string) Settings::get( 'general.currency_code', 'USD' );

		if ( is_readable( $template ) ) {
			ob_start();
			require $template;
			return (string) ob_get_clean();
		}

		return '<p>' . esc_html( (string) ( $incident['title'] ?? 'Alert' ) ) . '</p><p>' . nl2br( esc_html( (string) ( $incident['description'] ?? '' ) ) ) . '</p>';
	}

	/**
	 * Parse comma/newline-separated valid emails.
	 *
	 * @return array<int, string>
	 */
	public static function parse_emails( string $raw ): array {
		$parts = preg_split( '/[\r\n,;]+/', $raw ) ?: array();
		$valid = array();
		foreach ( $parts as $p ) {
			$e = sanitize_email( trim( $p ) );
			if ( '' !== $e && is_email( $e ) ) {
				$valid[] = $e;
			}
		}
		return array_values( array_unique( $valid ) );
	}
}
