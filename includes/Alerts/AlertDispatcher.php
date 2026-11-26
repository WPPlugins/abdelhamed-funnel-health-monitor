<?php
/**
 * Central Alert Dispatcher: Severity Routing, Audit Logging, Ad-Spend Emergency Brake & n8n Template Exporter.
 *
 * @package AbdelhamedFunnel\Alerts
 */

declare(strict_types=1);

namespace AbdelhamedFunnel\Alerts;

use AbdelhamedFunnel\Alerts\Channels\ChannelInterface;
use AbdelhamedFunnel\Alerts\Channels\DiscordChannel;
use AbdelhamedFunnel\Alerts\Channels\EmailChannel;
use AbdelhamedFunnel\Alerts\Channels\SlackChannel;
use AbdelhamedFunnel\Alerts\Channels\TelegramChannel;
use AbdelhamedFunnel\Alerts\Channels\WebhookChannel;
use AbdelhamedFunnel\Alerts\Channels\WhatsAppChannel;
use AbdelhamedFunnel\Core\Database;
use AbdelhamedFunnel\Core\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class AlertDispatcher {

	/**
	 * Instantiate all registered alert channels.
	 *
	 * @return array<string, ChannelInterface>
	 */
	public static function channels(): array {
		return array(
			'telegram' => new TelegramChannel(),
			'whatsapp' => new WhatsAppChannel(),
			'slack'    => new SlackChannel(),
			'discord'  => new DiscordChannel(),
			'email'    => new EmailChannel(),
			'webhook'  => new WebhookChannel(),
		);
	}

	/**
	 * Dispatch an incident event across all routed & configured channels.
	 *
	 * @param array<string, mixed> $incident   Incident data.
	 * @param string               $event_name Event name (incident.opened, incident.reminder, incident.escalated, incident.resolved).
	 * @return array<string, array{ok: bool, http_code: int, response: string}>
	 */
	public static function dispatch( array $incident, string $event_name = 'incident.opened' ): array {
		$severity = strtolower( (string) ( $incident['severity'] ?? 'high' ) );
		$routing  = Settings::get( 'alerts.routing', array() );
		$targets  = isset( $routing[ $severity ] ) && is_array( $routing[ $severity ] )
			? $routing[ $severity ]
			: array( 'telegram', 'whatsapp', 'slack', 'discord', 'email', 'webhook' );

		$channels = self::channels();
		$results  = array();
		$any_sent = false;

		foreach ( $targets as $channel_id ) {
			if ( ! isset( $channels[ $channel_id ] ) ) {
				continue;
			}
			$channel = $channels[ $channel_id ];
			if ( ! $channel->is_configured() ) {
				continue;
			}

			$res                    = $channel->send( $incident, $event_name );
			$results[ $channel_id ] = $res;
			self::log_delivery( (int) ( $incident['id'] ?? 0 ), $channel_id, $event_name, $res );

			if ( ! empty( $res['ok'] ) ) {
				$any_sent = true;
			}
		}

		// Update incident alert timestamp & count.
		$inc_id = (int) ( $incident['id'] ?? 0 );
		if ( $any_sent && $inc_id > 0 ) {
			global $wpdb;
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->update(
				Database::table( 'incidents' ),
				array(
					'alert_count'     => (int) ( $incident['alert_count'] ?? 0 ) + 1,
					'last_alerted_at' => current_time( 'mysql', true ),
				),
				array( 'id' => $inc_id )
			);
		}

		return $results;
	}

	/**
	 * Fire Ad-Spend Emergency Brake webhook (ad_brake.pause / ad_brake.resume).
	 *
	 * @param array<string, mixed> $incident   Triggering incident.
	 * @param string               $event_name 'ad_brake.pause' | 'ad_brake.resume'.
	 * @return array{ok: bool, http_code: int, response: string}
	 */
	public static function trigger_ad_brake( array $incident, string $event_name = 'ad_brake.pause' ): array {
		$url    = trim( (string) Settings::get( 'marketing.ad_brake_webhook_url', '' ) );
		$secret = trim( (string) Settings::get( 'marketing.ad_brake_secret', '' ) );

		$res = WebhookChannel::post_to_url( $url, $secret, '', $incident, $event_name );
		self::log_delivery( (int) ( $incident['id'] ?? 0 ), 'ad_brake', $event_name, $res );

		return $res;
	}

	/**
	 * Send a live test alert to a specific channel (or 'all' configured channels).
	 *
	 * @param string $channel_id Channel slug or 'all'.
	 * @return array<string, array{ok: bool, http_code: int, response: string}>
	 */
	public static function send_test( string $channel_id = 'all' ): array {
		$sample = array(
			'id'                     => 0,
			'incident_key'           => 'afhm_test_alert',
			'title'                  => 'Abdelhamed Funnel Health Monitor — Live Connection Test Alert',
			'description'            => 'This is a verification alert confirming that your channel is properly connected and ready to protect your store and ad spend.',
			'module'                 => 'system',
			'severity'               => 'warning',
			'status'                 => 'open',
			'affected_url'           => home_url( '/' ),
			'root_cause_summary'     => 'Triggered manually via 1-Click Test Alert.',
			'estimated_lost_revenue' => 0.0,
			'opened_at'              => current_time( 'mysql', true ),
		);

		$channels = self::channels();
		$results  = array();

		if ( 'ad_brake' === $channel_id ) {
			$results['ad_brake'] = self::trigger_ad_brake( $sample, 'ad_brake.test' );
			return $results;
		}

		$list = ( 'all' === $channel_id ) ? array_keys( $channels ) : array( $channel_id );
		foreach ( $list as $cid ) {
			if ( ! isset( $channels[ $cid ] ) ) {
				continue;
			}
			$ch = $channels[ $cid ];
			if ( 'all' === $channel_id && ! $ch->is_configured() ) {
				continue;
			}
			$res             = $ch->send( $sample, 'test' );
			$results[ $cid ] = $res;
			self::log_delivery( 0, $cid, 'test', $res );
		}

		return $results;
	}

	/**
	 * Generate a ready-to-import n8n workflow JSON for the Ad-Spend Emergency Brake.
	 */
	public static function generate_n8n_template_json(): string {
		$verify_js = <<<'JS'
const crypto = require('crypto');
// Paste the same HMAC Secret you saved in the plugin (Alerts & Automation -> Ad-Spend Emergency Brake).
const secret = 'PASTE_YOUR_HMAC_SECRET_HERE';
const item = $input.first();
const raw = await this.helpers.getBinaryDataBuffer(0, 'data');
const sent = String((item.json.headers || {})['x-afhm-signature'] || '');
const expected = 'sha256=' + crypto.createHmac('sha256', secret).update(raw).digest('hex');
const a = Buffer.from(sent);
const b = Buffer.from(expected);
if (secret === 'PASTE_YOUR_HMAC_SECRET_HERE' || a.length !== b.length || !crypto.timingSafeEqual(a, b)) {
  throw new Error('Invalid or missing HMAC signature - request rejected.');
}
return [{ json: { body: JSON.parse(raw.toString('utf8')) } }];
JS;

		$workflow = array(
			'name'        => 'Abdelhamed Funnel Health Monitor — Ad-Spend Emergency Brake (Meta & Google Ads)',
			'nodes'       => array(
				array(
					'parameters'  => array(
						'httpMethod'   => 'POST',
						'path'         => 'abdelhamed-funnel-health-monitor-ad-brake',
						'responseMode' => 'onReceived',
						'options'      => array( 'rawBody' => true ),
					),
					'name'        => 'Abdelhamed Funnel Health Monitor Webhook',
					'type'        => 'n8n-nodes-base.webhook',
					'typeVersion' => 2,
					'position'    => array( 240, 300 ),
				),
				array(
					'parameters'  => array(
						'jsCode' => $verify_js,
					),
					'name'        => 'Verify HMAC Signature',
					'type'        => 'n8n-nodes-base.code',
					'typeVersion' => 2,
					'position'    => array( 360, 300 ),
				),
				array(
					'parameters'  => array(
						'rules' => array(
							'values' => array(
								array(
									'conditions' => array(
										'string' => array(
											array(
												'value1'    => '={{$json.body.action_hint}}',
												'operation' => 'equals',
												'value2'    => 'PAUSE_AD_CAMPAIGNS',
											),
										),
									),
								),
								array(
									'conditions' => array(
										'string' => array(
											array(
												'value1'    => '={{$json.body.action_hint}}',
												'operation' => 'equals',
												'value2'    => 'RESUME_AD_CAMPAIGNS',
											),
										),
									),
								),
							),
						),
					),
					'name'        => 'Route Pause vs Resume',
					'type'        => 'n8n-nodes-base.switch',
					'typeVersion' => 3,
					'position'    => array( 560, 300 ),
				),
				array(
					'parameters'  => array(
						'method'  => 'POST',
						'url'     => 'https://graph.facebook.com/v21.0/YOUR_CAMPAIGN_ID',
						'sendBody'=> true,
						'bodyParameters' => array(
							'parameters' => array(
								array( 'name' => 'status', 'value' => 'PAUSED' ),
								array( 'name' => 'access_token', 'value' => 'YOUR_META_ACCESS_TOKEN' ),
							),
						),
					),
					'name'        => 'Pause Meta Campaign',
					'type'        => 'n8n-nodes-base.httpRequest',
					'typeVersion' => 4.2,
					'position'    => array( 760, 200 ),
				),
				array(
					'parameters'  => array(
						'method'  => 'POST',
						'url'     => 'https://graph.facebook.com/v21.0/YOUR_CAMPAIGN_ID',
						'sendBody'=> true,
						'bodyParameters' => array(
							'parameters' => array(
								array( 'name' => 'status', 'value' => 'ACTIVE' ),
								array( 'name' => 'access_token', 'value' => 'YOUR_META_ACCESS_TOKEN' ),
							),
						),
					),
					'name'        => 'Resume Meta Campaign',
					'type'        => 'n8n-nodes-base.httpRequest',
					'typeVersion' => 4.2,
					'position'    => array( 760, 420 ),
				),
			),
			'connections' => array(
				'Abdelhamed Funnel Health Monitor Webhook' => array(
					'main' => array(
						array( array( 'node' => 'Verify HMAC Signature', 'type' => 'main', 'index' => 0 ) ),
					),
				),
				'Verify HMAC Signature' => array(
					'main' => array(
						array( array( 'node' => 'Route Pause vs Resume', 'type' => 'main', 'index' => 0 ) ),
					),
				),
				'Route Pause vs Resume' => array(
					'main' => array(
						array( array( 'node' => 'Pause Meta Campaign', 'type' => 'main', 'index' => 0 ) ),
						array( array( 'node' => 'Resume Meta Campaign', 'type' => 'main', 'index' => 0 ) ),
					),
				),
			),
		);

		return (string) wp_json_encode( $workflow, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES );
	}

	/**
	 * Record delivery attempt into afhm_alert_log.
	 *
	 * @param array{ok: bool, http_code: int, response: string} $result Delivery result.
	 */
	private static function log_delivery( int $incident_id, string $channel, string $event_name, array $result ): void {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->insert(
			Database::table( 'alert_log' ),
			array(
				'incident_id'      => $incident_id ?: null,
				'channel'          => sanitize_key( $channel ),
				'event_name'       => sanitize_text_field( $event_name ),
				'status'           => ! empty( $result['ok'] ) ? 'sent' : 'failed',
				'http_code'        => (int) ( $result['http_code'] ?? 0 ),
				'response_excerpt' => substr( sanitize_text_field( (string) ( $result['response'] ?? '' ) ), 0, 500 ),
				'sent_at'          => current_time( 'mysql', true ),
			)
		);
	}
}
