<?php
/**
 * Alert Channel Contract.
 *
 * @package AbdelhamedFunnel\Alerts\Channels
 */

declare(strict_types=1);

namespace AbdelhamedFunnel\Alerts\Channels;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

interface ChannelInterface {

	/**
	 * Unique channel slug (telegram, whatsapp, slack, discord, email, webhook).
	 */
	public function id(): string;

	/**
	 * Whether this channel is enabled and has minimum credentials configured.
	 */
	public function is_configured(): bool;

	/**
	 * Deliver an alert payload for an incident.
	 *
	 * @param array<string, mixed> $incident   Incident data.
	 * @param string               $event_name Event name (incident.opened, incident.escalated, incident.resolved, test).
	 * @return array{ok: bool, http_code: int, response: string}
	 */
	public function send( array $incident, string $event_name ): array;
}
