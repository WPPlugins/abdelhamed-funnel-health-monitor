<?php
/**
 * Tab 4: Multi-Channel Alerting, Escalation Ladder, Ad-Spend Emergency Brake (n8n/Make) & Outgoing Heartbeat.
 *
 * @package AbdelhamedFunnel\Admin\Views
 * @var array<string, mixed> $settings
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use AbdelhamedFunnel\Core\Database;

( static function ( array $afhm_ctx ): void {
	$settings  = $afhm_ctx['settings'];
	$alerts    = $settings['alerts'];
	$marketing = $settings['marketing'];
	$dl_nonce  = wp_create_nonce( 'afhm_download_nonce' );

	global $wpdb;
	$t_alog     = Database::table( 'alert_log' );
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	$alert_logs = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i ORDER BY sent_at DESC LIMIT 20', $t_alog ), ARRAY_A ) ?: array();
	?>

<form class="afhm-settings-form" data-save-section="alerts">
	<div class="afhm-grid afhm-grid-2">
		<!-- Telegram -->
		<div class="afhm-card">
			<div class="afhm-card-header">
				<h2>✈️ Telegram Bot</h2>
				<div class="afhm-inline-actions">
					<button type="button" class="afhm-btn afhm-btn-xs" data-afhm-action="test_alert" data-channel="telegram"><?php echo esc_html( afhm_t( 'Test' ) ); ?></button>
					<label class="afhm-switch"><input type="checkbox" name="alerts[telegram][enabled]" <?php checked( ! empty( $alerts['telegram']['enabled'] ) ); ?> /><span><?php echo esc_html( afhm_t( 'On' ) ); ?></span></label>
				</div>
			</div>
			<div class="afhm-field">
				<label><?php echo esc_html( afhm_t( 'Bot Token (from @BotFather)' ) ); ?></label>
				<input type="password" autocomplete="off" name="alerts[telegram][bot_token]" value="<?php echo esc_attr( (string) $alerts['telegram']['bot_token'] ); ?>" placeholder="123456:ABC-DEF..." />
			</div>
			<div class="afhm-field">
				<label><?php echo esc_html( afhm_t( 'Chat ID(s) (comma-separated for groups/team)' ) ); ?></label>
				<input type="text" name="alerts[telegram][chat_id]" value="<?php echo esc_attr( (string) $alerts['telegram']['chat_id'] ); ?>" placeholder="-1001234567890" />
			</div>
		</div>

		<!-- WhatsApp Multi-Driver -->
		<div class="afhm-card">
			<div class="afhm-card-header">
				<h2>💬 WhatsApp (5 Drivers)</h2>
				<div class="afhm-inline-actions">
					<button type="button" class="afhm-btn afhm-btn-xs" data-afhm-action="test_alert" data-channel="whatsapp"><?php echo esc_html( afhm_t( 'Test' ) ); ?></button>
					<label class="afhm-switch"><input type="checkbox" name="alerts[whatsapp][enabled]" <?php checked( ! empty( $alerts['whatsapp']['enabled'] ) ); ?> /><span><?php echo esc_html( afhm_t( 'On' ) ); ?></span></label>
				</div>
			</div>
			<div class="afhm-form-grid">
				<div class="afhm-field">
					<label><?php echo esc_html( afhm_t( 'WhatsApp Provider Driver' ) ); ?></label>
					<select name="alerts[whatsapp][driver]">
						<option value="meta_cloud" <?php selected( $alerts['whatsapp']['driver'], 'meta_cloud' ); ?>>Meta WhatsApp Cloud API</option>
						<option value="evolution" <?php selected( $alerts['whatsapp']['driver'], 'evolution' ); ?>>Evolution API (Self-Hosted)</option>
						<option value="ultramsg" <?php selected( $alerts['whatsapp']['driver'], 'ultramsg' ); ?>>UltraMsg</option>
						<option value="twilio" <?php selected( $alerts['whatsapp']['driver'], 'twilio' ); ?>>Twilio WhatsApp</option>
						<option value="custom" <?php selected( $alerts['whatsapp']['driver'], 'custom' ); ?>>Custom HTTP Gateway</option>
					</select>
				</div>
				<div class="afhm-field">
					<label><?php echo esc_html( afhm_t( 'Recipient Phone(s) E.164' ) ); ?></label>
					<input type="text" name="alerts[whatsapp][to_numbers]" value="<?php echo esc_attr( (string) $alerts['whatsapp']['to_numbers'] ); ?>" placeholder="201001234567, 966501234567" />
				</div>
				<div class="afhm-field">
					<label><?php echo esc_html( afhm_t( 'API Token / Auth Secret' ) ); ?></label>
					<input type="password" autocomplete="off" name="alerts[whatsapp][api_token]" value="<?php echo esc_attr( (string) $alerts['whatsapp']['api_token'] ); ?>" />
				</div>
				<div class="afhm-field">
					<label><?php echo esc_html( afhm_t( 'Phone Number ID (Meta) / Instance ID (Evolution/UltraMsg)' ) ); ?></label>
					<input type="text" name="alerts[whatsapp][phone_number_id]" value="<?php echo esc_attr( (string) $alerts['whatsapp']['phone_number_id'] ); ?>" placeholder="Phone Number ID" />
				</div>
				<div class="afhm-field">
					<label><?php echo esc_html( afhm_t( 'Instance ID / Account SID' ) ); ?></label>
					<input type="text" name="alerts[whatsapp][instance_id]" value="<?php echo esc_attr( (string) $alerts['whatsapp']['instance_id'] ); ?>" />
				</div>
				<div class="afhm-field">
					<label><?php echo esc_html( afhm_t( 'Twilio Account SID (if using Twilio)' ) ); ?></label>
					<input type="text" name="alerts[whatsapp][account_sid]" value="<?php echo esc_attr( (string) $alerts['whatsapp']['account_sid'] ); ?>" />
				</div>
				<div class="afhm-field">
					<label><?php echo esc_html( afhm_t( 'Twilio From Number (if using Twilio)' ) ); ?></label>
					<input type="text" name="alerts[whatsapp][from_number]" value="<?php echo esc_attr( (string) $alerts['whatsapp']['from_number'] ); ?>" placeholder="+14155238886" />
				</div>
				<div class="afhm-field afhm-span-2">
					<label><?php echo esc_html( afhm_t( 'API Base URL (Evolution / Custom)' ) ); ?></label>
					<input type="url" name="alerts[whatsapp][api_url]" value="<?php echo esc_attr( (string) $alerts['whatsapp']['api_url'] ); ?>" placeholder="https://wa.yourdomain.com" />
				</div>
			</div>
		</div>

		<!-- Slack -->
		<div class="afhm-card">
			<div class="afhm-card-header">
				<h2>#️⃣ Slack</h2>
				<div class="afhm-inline-actions">
					<button type="button" class="afhm-btn afhm-btn-xs" data-afhm-action="test_alert" data-channel="slack"><?php echo esc_html( afhm_t( 'Test' ) ); ?></button>
					<label class="afhm-switch"><input type="checkbox" name="alerts[slack][enabled]" <?php checked( ! empty( $alerts['slack']['enabled'] ) ); ?> /><span><?php echo esc_html( afhm_t( 'On' ) ); ?></span></label>
				</div>
			</div>
			<div class="afhm-field">
				<label><?php echo esc_html( afhm_t( 'Incoming Webhook URL' ) ); ?></label>
				<input type="url" name="alerts[slack][webhook_url]" value="<?php echo esc_attr( (string) $alerts['slack']['webhook_url'] ); ?>" placeholder="https://hooks.slack.com/services/..." />
			</div>
		</div>

		<!-- Discord -->
		<div class="afhm-card">
			<div class="afhm-card-header">
				<h2>🎮 Discord</h2>
				<div class="afhm-inline-actions">
					<button type="button" class="afhm-btn afhm-btn-xs" data-afhm-action="test_alert" data-channel="discord"><?php echo esc_html( afhm_t( 'Test' ) ); ?></button>
					<label class="afhm-switch"><input type="checkbox" name="alerts[discord][enabled]" <?php checked( ! empty( $alerts['discord']['enabled'] ) ); ?> /><span><?php echo esc_html( afhm_t( 'On' ) ); ?></span></label>
				</div>
			</div>
			<div class="afhm-field">
				<label><?php echo esc_html( afhm_t( 'Discord Webhook URL' ) ); ?></label>
				<input type="url" name="alerts[discord][webhook_url]" value="<?php echo esc_attr( (string) $alerts['discord']['webhook_url'] ); ?>" placeholder="https://discord.com/api/webhooks/..." />
			</div>
		</div>

		<!-- Email -->
		<div class="afhm-card">
			<div class="afhm-card-header">
				<h2>📧 <?php echo esc_html( afhm_t( 'Email Alerts' ) ); ?></h2>
				<div class="afhm-inline-actions">
					<button type="button" class="afhm-btn afhm-btn-xs" data-afhm-action="test_alert" data-channel="email"><?php echo esc_html( afhm_t( 'Test' ) ); ?></button>
					<label class="afhm-switch"><input type="checkbox" name="alerts[email][enabled]" <?php checked( ! empty( $alerts['email']['enabled'] ) ); ?> /><span><?php echo esc_html( afhm_t( 'On' ) ); ?></span></label>
				</div>
			</div>
			<div class="afhm-field">
				<label><?php echo esc_html( afhm_t( 'Recipient Emails (comma or line separated)' ) ); ?></label>
				<textarea rows="2" name="alerts[email][recipients]"><?php echo esc_textarea( (string) $alerts['email']['recipients'] ); ?></textarea>
			</div>
		</div>

		<!-- Custom Webhook (n8n / Make / Zapier) -->
		<div class="afhm-card">
			<div class="afhm-card-header">
				<h2>🔗 <?php echo esc_html( afhm_t( 'Custom Webhook (n8n / Make / Zapier)' ) ); ?></h2>
				<div class="afhm-inline-actions">
					<button type="button" class="afhm-btn afhm-btn-xs" data-afhm-action="test_alert" data-channel="webhook"><?php echo esc_html( afhm_t( 'Test' ) ); ?></button>
					<label class="afhm-switch"><input type="checkbox" name="alerts[webhook][enabled]" <?php checked( ! empty( $alerts['webhook']['enabled'] ) ); ?> /><span><?php echo esc_html( afhm_t( 'On' ) ); ?></span></label>
				</div>
			</div>
			<div class="afhm-field">
				<label><?php echo esc_html( afhm_t( 'Webhook Endpoint URL' ) ); ?></label>
				<input type="url" name="alerts[webhook][url]" value="<?php echo esc_attr( (string) $alerts['webhook']['url'] ); ?>" placeholder="https://n8n.yourdomain.com/webhook/..." />
			</div>
			<div class="afhm-field">
				<label><?php echo esc_html( afhm_t( 'HMAC-SHA256 Signing Secret (optional)' ) ); ?></label>
				<input type="password" autocomplete="off" name="alerts[webhook][secret]" value="<?php echo esc_attr( (string) $alerts['webhook']['secret'] ); ?>" />
			</div>
			<div class="afhm-field">
				<label><?php echo esc_html( afhm_t( 'Custom HTTP Headers (Header: Value per line)' ) ); ?></label>
				<textarea rows="2" name="alerts[webhook][custom_headers]" placeholder="Authorization: Bearer ..."><?php echo esc_textarea( (string) $alerts['webhook']['custom_headers'] ); ?></textarea>
			</div>
		</div>
	</div>

	<!-- Severity Routing Matrix -->
	<div class="afhm-card">
		<div class="afhm-card-header">
			<h2>🔀 <?php echo esc_html( afhm_t( 'Severity Routing Matrix' ) ); ?></h2>
		</div>
		<p class="afhm-muted"><?php echo esc_html( afhm_t( 'Choose exactly which channels get notified for each severity level (e.g., route Warning to Slack/Email and Critical to WhatsApp + Telegram + Webhook).' ) ); ?></p>
		<div class="afhm-table-wrap">
			<table class="afhm-table">
				<thead>
					<tr>
						<th><?php echo esc_html( afhm_t( 'Severity' ) ); ?></th>
						<th>Telegram</th>
						<th>WhatsApp</th>
						<th>Slack</th>
						<th>Discord</th>
						<th>Email</th>
						<th>Webhook</th>
					</tr>
				</thead>
				<tbody>
					<?php
					$routing     = is_array( $alerts['routing'] ?? null ) ? $alerts['routing'] : array();
					$all_ch_cols = array( 'telegram', 'whatsapp', 'slack', 'discord', 'email', 'webhook' );
					foreach ( array( 'critical', 'high', 'warning', 'info' ) as $sev_key ) :
						$selected_chs = is_array( $routing[ $sev_key ] ?? null ) ? $routing[ $sev_key ] : array();
						?>
						<tr>
							<td><span class="afhm-sev afhm-sev-<?php echo esc_attr( $sev_key ); ?>"><?php echo esc_html( strtoupper( $sev_key ) ); ?></span></td>
							<?php foreach ( $all_ch_cols as $ch_col ) : ?>
								<td>
									<input type="checkbox" name="alerts[routing][<?php echo esc_attr( $sev_key ); ?>][]" value="<?php echo esc_attr( $ch_col ); ?>" <?php checked( in_array( $ch_col, $selected_chs, true ) ); ?> />
								</td>
							<?php endforeach; ?>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>
	</div>

	<!-- Ad-Spend Emergency Brake -->
	<div class="afhm-card afhm-card-accent">
		<div class="afhm-card-header">
			<h2>🛑 <?php echo esc_html( afhm_t( 'Ad-Spend Emergency Brake (Auto-Pause Meta / Google / TikTok Ads)' ) ); ?></h2>
			<div class="afhm-inline-actions">
				<a class="afhm-btn afhm-btn-xs" href="<?php echo esc_url( admin_url( 'admin.php?page=abdelhamed-funnel-health-monitor&afhm_download=n8n_workflow&_wpnonce=' . $dl_nonce ) ); ?>">⬇️ <?php echo esc_html( afhm_t( 'Download n8n Workflow JSON' ) ); ?></a>
				<button type="button" class="afhm-btn afhm-btn-xs" data-afhm-action="test_alert" data-channel="ad_brake"><?php echo esc_html( afhm_t( 'Test Brake' ) ); ?></button>
				<label class="afhm-switch"><input type="checkbox" name="marketing[ad_brake_enabled]" <?php checked( ! empty( $marketing['ad_brake_enabled'] ) ); ?> /><span><?php echo esc_html( afhm_t( 'Enabled' ) ); ?></span></label>
			</div>
		</div>
		<p class="afhm-muted"><?php echo esc_html( afhm_t( 'Automatically fires an HMAC-signed pause webhook (action_hint: PAUSE_AD_CAMPAIGNS) to n8n/Make if a Critical checkout/funnel outage persists beyond the delay window, and fires RESUME_AD_CAMPAIGNS once resolved.' ) ); ?></p>
		<div class="afhm-form-grid">
			<div class="afhm-field">
				<label><?php echo esc_html( afhm_t( 'n8n / Make Emergency Webhook URL' ) ); ?></label>
				<input type="url" name="marketing[ad_brake_webhook_url]" value="<?php echo esc_attr( (string) $marketing['ad_brake_webhook_url'] ); ?>" />
			</div>
			<div class="afhm-field">
				<label><?php echo esc_html( afhm_t( 'HMAC Secret' ) ); ?></label>
				<input type="password" autocomplete="off" name="marketing[ad_brake_secret]" value="<?php echo esc_attr( (string) $marketing['ad_brake_secret'] ); ?>" />
			</div>
			<div class="afhm-field">
				<label><?php echo esc_html( afhm_t( 'Sustained Critical Outage Delay (Minutes)' ) ); ?></label>
				<input type="number" min="1" max="120" name="marketing[ad_brake_delay_minutes]" value="<?php echo esc_attr( (string) $marketing['ad_brake_delay_minutes'] ); ?>" />
			</div>
			<label><input type="checkbox" name="marketing[ad_brake_auto_resume]" <?php checked( ! empty( $marketing['ad_brake_auto_resume'] ) ); ?> /> <?php echo esc_html( afhm_t( 'Send Auto-Resume Webhook When Critical Incidents Resolve' ) ); ?></label>
		</div>
	</div>

	<!-- Escalation, Cooldown & Outgoing Dead-Man's-Switch Heartbeat -->
	<div class="afhm-grid afhm-grid-2">
		<div class="afhm-card">
			<div class="afhm-card-header">
				<h2>⏱️ <?php echo esc_html( afhm_t( 'Cooldown, Recovery & Escalation Ladder' ) ); ?></h2>
			</div>
			<div class="afhm-form-grid">
				<div class="afhm-field">
					<label><?php echo esc_html( afhm_t( 'Alert Cooldown (Minutes)' ) ); ?></label>
					<input type="number" min="5" max="720" name="alerts[cooldown_minutes]" value="<?php echo esc_attr( (string) $alerts['cooldown_minutes'] ); ?>" />
				</div>
				<label><input type="checkbox" name="alerts[send_recovery_alerts]" <?php checked( ! empty( $alerts['send_recovery_alerts'] ) ); ?> /> <?php echo esc_html( afhm_t( 'Send RESOLVED Recovery Notifications' ) ); ?></label>
				<label><input type="checkbox" name="alerts[escalation_enabled]" <?php checked( ! empty( $alerts['escalation_enabled'] ) ); ?> /> <?php echo esc_html( afhm_t( 'Escalate Unacknowledged Critical/High Incidents' ) ); ?></label>
				<div class="afhm-field">
					<label><?php echo esc_html( afhm_t( 'Escalate After (Minutes)' ) ); ?></label>
					<input type="number" min="5" max="180" name="alerts[escalation_minutes]" value="<?php echo esc_attr( (string) $alerts['escalation_minutes'] ); ?>" />
				</div>
				<div class="afhm-field">
					<label><?php echo esc_html( afhm_t( 'Secondary Escalation Email' ) ); ?></label>
					<input type="email" name="alerts[escalation_email]" value="<?php echo esc_attr( (string) $alerts['escalation_email'] ); ?>" />
				</div>
				<div class="afhm-field">
					<label><?php echo esc_html( afhm_t( 'Secondary Escalation Telegram Chat ID' ) ); ?></label>
					<input type="text" name="alerts[escalation_telegram_chat]" value="<?php echo esc_attr( (string) $alerts['escalation_telegram_chat'] ); ?>" />
				</div>
			</div>
		</div>

		<div class="afhm-card">
			<div class="afhm-card-header">
				<h2>💓 <?php echo esc_html( afhm_t( 'Outgoing Heartbeat Ping (Dead-Man\'s-Switch)' ) ); ?></h2>
				<label class="afhm-switch"><input type="checkbox" name="alerts[heartbeat][enabled]" <?php checked( ! empty( $alerts['heartbeat']['enabled'] ) ); ?> /><span><?php echo esc_html( afhm_t( 'On' ) ); ?></span></label>
			</div>
			<p class="afhm-muted"><?php echo esc_html( afhm_t( '100% Standalone Server-Crash Protection: paste any free Healthchecks.io, UptimeRobot Heartbeat, or Better Stack ping URL. Pings stop automatically if your server crashes or Health Score drops below minimum.' ) ); ?></p>
			<div class="afhm-field">
				<label><?php echo esc_html( afhm_t( 'Healthy Heartbeat Ping URL (called every 5 mins)' ) ); ?></label>
				<input type="url" name="alerts[heartbeat][ping_url]" value="<?php echo esc_attr( (string) $alerts['heartbeat']['ping_url'] ); ?>" placeholder="https://hc-ping.com/your-uuid" />
			</div>
			<div class="afhm-field">
				<label><?php echo esc_html( afhm_t( 'Optional Fail Ping URL (e.g. /fail)' ) ); ?></label>
				<input type="url" name="alerts[heartbeat][fail_url]" value="<?php echo esc_attr( (string) $alerts['heartbeat']['fail_url'] ); ?>" />
			</div>
			<div class="afhm-field">
				<label><?php echo esc_html( afhm_t( 'Minimum Health Score to Ping Healthy' ) ); ?></label>
				<input type="number" min="10" max="100" name="alerts[heartbeat][min_health_score]" value="<?php echo esc_attr( (string) $alerts['heartbeat']['min_health_score'] ); ?>" />
			</div>
		</div>
	</div>

	<div class="afhm-sticky-save">
		<button type="submit" class="afhm-btn afhm-btn-primary">💾 <?php echo esc_html( afhm_t( 'Save Alert & Automation Settings' ) ); ?></button>
	</div>
</form>

<!-- Delivery Audit Log -->
<div class="afhm-card">
	<div class="afhm-card-header">
		<h2><?php echo esc_html( afhm_t( 'Alert Delivery Audit Log' ) ); ?></h2>
	</div>
	<div class="afhm-table-wrap">
		<table class="afhm-table">
			<thead>
				<tr>
					<th><?php echo esc_html( afhm_t( 'Channel' ) ); ?></th>
					<th><?php echo esc_html( afhm_t( 'Event' ) ); ?></th>
					<th><?php echo esc_html( afhm_t( 'Status' ) ); ?></th>
					<th>HTTP</th>
					<th><?php echo esc_html( afhm_t( 'Response' ) ); ?></th>
					<th><?php echo esc_html( afhm_t( 'Sent At (UTC)' ) ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php if ( empty( $alert_logs ) ) : ?>
					<tr><td colspan="6" class="afhm-muted"><?php echo esc_html( afhm_t( 'No alerts dispatched yet.' ) ); ?></td></tr>
				<?php else : ?>
					<?php foreach ( $alert_logs as $al ) : ?>
						<tr>
							<td><code><?php echo esc_html( (string) $al['channel'] ); ?></code></td>
							<td><?php echo esc_html( (string) $al['event_name'] ); ?></td>
							<td><span class="afhm-status-pill afhm-st-<?php echo esc_attr( (string) $al['status'] ); ?>"><?php echo esc_html( strtoupper( (string) $al['status'] ) ); ?></span></td>
							<td><?php echo esc_html( (string) $al['http_code'] ); ?></td>
							<td class="afhm-small-desc"><?php echo esc_html( substr( (string) $al['response_excerpt'], 0, 120 ) ); ?></td>
							<td><?php echo esc_html( (string) $al['sent_at'] ); ?></td>
						</tr>
					<?php endforeach; ?>
				<?php endif; ?>
			</tbody>
		</table>
	</div>
</div>
	<?php
} )( get_defined_vars() );
