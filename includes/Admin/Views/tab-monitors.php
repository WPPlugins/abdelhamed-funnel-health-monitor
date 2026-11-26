<?php
/**
 * Tab 3: Complete Monitors Hub (All 6 Monitoring Engines + Failed Email Recovery Vault).
 *
 * @package AbdelhamedFunnel\Admin\Views
 * @var array<string, mixed> $settings
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use AbdelhamedFunnel\Core\Database;
use AbdelhamedFunnel\Monitors\FormsMonitor;

( static function ( array $afhm_ctx ): void {
	$settings = $afhm_ctx['settings'];
	$env      = FormsMonitor::detect_environment();
	global $wpdb;
	$t_emails      = Database::table( 'failed_emails' );
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	$failed_emails = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i ORDER BY created_at DESC LIMIT 20', $t_emails ), ARRAY_A ) ?: array();
	?>

<form class="afhm-settings-form" data-save-section="monitors">
	<!-- 1. Real-User Telemetry (RUM) -->
	<div class="afhm-card">
		<div class="afhm-card-header">
			<h2>1. <?php echo esc_html( afhm_t( 'Real-User Funnel Telemetry (RUM < 3KB)' ) ); ?></h2>
			<label class="afhm-switch">
				<input type="checkbox" name="telemetry[enabled]" <?php checked( ! empty( $settings['telemetry']['enabled'] ) ); ?> />
				<span><?php echo esc_html( afhm_t( 'Enabled' ) ); ?></span>
			</label>
		</div>
		<div class="afhm-form-grid">
			<label><input type="checkbox" name="telemetry[track_js_errors]" <?php checked( ! empty( $settings['telemetry']['track_js_errors'] ) ); ?> /> <?php echo esc_html( afhm_t( 'Capture JavaScript & Promise Errors + Extract Plugin Slug' ) ); ?></label>
			<label><input type="checkbox" name="telemetry[track_ajax_errors]" <?php checked( ! empty( $settings['telemetry']['track_ajax_errors'] ) ); ?> /> <?php echo esc_html( afhm_t( 'Intercept WooCommerce AJAX & Store API Failures' ) ); ?></label>
			<label><input type="checkbox" name="telemetry[track_dead_clicks]" <?php checked( ! empty( $settings['telemetry']['track_dead_clicks'] ) ); ?> /> <?php echo esc_html( afhm_t( 'Detect Dead Submit Buttons (Rage Clicks)' ) ); ?></label>
			<label><input type="checkbox" name="telemetry[track_stuck_spinner]" <?php checked( ! empty( $settings['telemetry']['track_stuck_spinner'] ) ); ?> /> <?php echo esc_html( afhm_t( 'Detect Infinite Checkout Loading Spinners' ) ); ?></label>
			<label><input type="checkbox" name="telemetry[track_payment_dom]" <?php checked( ! empty( $settings['telemetry']['track_payment_dom'] ) ); ?> /> <?php echo esc_html( afhm_t( 'Verify Payment Gateway DOM Fields Rendered' ) ); ?></label>
			<label><input type="checkbox" name="telemetry[load_on_all_pages]" <?php checked( ! empty( $settings['telemetry']['load_on_all_pages'] ) ); ?> /> <?php echo esc_html( afhm_t( 'Load Telemetry on All Frontend Pages (not just Checkout/Forms/UTM)' ) ); ?></label>

			<div class="afhm-field">
				<label><?php echo esc_html( afhm_t( 'Unique Sessions Required Before Alert' ) ); ?></label>
				<input type="number" min="1" max="50" name="telemetry[min_sessions_for_alert]" value="<?php echo esc_attr( (string) $settings['telemetry']['min_sessions_for_alert'] ); ?>" />
			</div>
			<div class="afhm-field">
				<label><?php echo esc_html( afhm_t( 'Rolling Detection Window (Minutes)' ) ); ?></label>
				<input type="number" min="5" max="120" name="telemetry[session_window_minutes]" value="<?php echo esc_attr( (string) $settings['telemetry']['session_window_minutes'] ); ?>" />
			</div>
			<div class="afhm-field">
				<label><?php echo esc_html( afhm_t( 'Stuck Spinner Threshold (Seconds)' ) ); ?></label>
				<input type="number" min="5" max="60" name="telemetry[stuck_spinner_seconds]" value="<?php echo esc_attr( (string) $settings['telemetry']['stuck_spinner_seconds'] ); ?>" />
			</div>
			<div class="afhm-field">
				<label><?php echo esc_html( afhm_t( 'Traffic Sampling Rate (%)' ) ); ?></label>
				<input type="number" min="10" max="100" name="telemetry[sampling_rate]" value="<?php echo esc_attr( (string) $settings['telemetry']['sampling_rate'] ); ?>" />
			</div>
			<div class="afhm-field afhm-span-2">
				<label><?php echo esc_html( afhm_t( 'Custom Monitored URL Paths (one per line, e.g. /offer/)' ) ); ?></label>
				<textarea rows="2" name="telemetry[custom_monitored_urls]"><?php echo esc_textarea( (string) $settings['telemetry']['custom_monitored_urls'] ); ?></textarea>
			</div>
			<div class="afhm-field afhm-span-2">
				<label><?php echo esc_html( afhm_t( 'Ignored JS Error Patterns (one per line)' ) ); ?></label>
				<textarea rows="2" name="telemetry[ignored_error_patterns]"><?php echo esc_textarea( (string) $settings['telemetry']['ignored_error_patterns'] ); ?></textarea>
			</div>
		</div>
	</div>

	<!-- 2. WooCommerce Deep Checkout Engine -->
	<div class="afhm-card">
		<div class="afhm-card-header">
			<h2>2. <?php echo esc_html( afhm_t( 'WooCommerce & Ghost Checkout Sentinel' ) ); ?></h2>
			<label class="afhm-switch">
				<input type="checkbox" name="woocommerce[enabled]" <?php checked( ! empty( $settings['woocommerce']['enabled'] ) ); ?> />
				<span><?php echo esc_html( afhm_t( 'Enabled' ) ); ?></span>
			</label>
		</div>
		<div class="afhm-form-grid">
			<label><input type="checkbox" name="woocommerce[ghost_checkout_enabled]" <?php checked( ! empty( $settings['woocommerce']['ghost_checkout_enabled'] ) ); ?> /> <?php echo esc_html( afhm_t( 'Enable Safe HPOS Ghost Checkout Synthetic Runner (auto-purged)' ) ); ?></label>
			<label><input type="checkbox" name="woocommerce[check_cache_nonce]" <?php checked( ! empty( $settings['woocommerce']['check_cache_nonce'] ) ); ?> /> <?php echo esc_html( afhm_t( 'Detect Accidental Cart/Checkout Caching & Stale Nonces' ) ); ?></label>
			<label><input type="checkbox" name="woocommerce[check_gateways]" <?php checked( ! empty( $settings['woocommerce']['check_gateways'] ) ); ?> /> <?php echo esc_html( afhm_t( 'Verify Active Payment Gateways & Shipping Zones' ) ); ?></label>
			<label><input type="checkbox" name="woocommerce[check_action_scheduler]" <?php checked( ! empty( $settings['woocommerce']['check_action_scheduler'] ) ); ?> /> <?php echo esc_html( afhm_t( 'Monitor Action Scheduler Overdue & Failed Queue' ) ); ?></label>
			<label><input type="checkbox" name="woocommerce[scan_wc_logs]" <?php checked( ! empty( $settings['woocommerce']['scan_wc_logs'] ) ); ?> /> <?php echo esc_html( afhm_t( 'Scan wc-logs for Payment Gateway Critical Errors (Stripe, PayPal, Paymob, Moyasar, Tap...)' ) ); ?></label>

			<div class="afhm-field">
				<label><?php echo esc_html( afhm_t( 'Ghost Checkout Schedule' ) ); ?></label>
				<select name="woocommerce[ghost_interval]">
					<option value="15min" <?php selected( $settings['woocommerce']['ghost_interval'], '15min' ); ?>>Every 15 Minutes</option>
					<option value="hourly" <?php selected( $settings['woocommerce']['ghost_interval'], 'hourly' ); ?>>Hourly (Recommended)</option>
					<option value="6hours" <?php selected( $settings['woocommerce']['ghost_interval'], '6hours' ); ?>>Every 6 Hours</option>
					<option value="daily" <?php selected( $settings['woocommerce']['ghost_interval'], 'daily' ); ?>>Daily</option>
				</select>
			</div>
			<div class="afhm-field">
				<label><?php echo esc_html( afhm_t( 'Consecutive Failed Orders Alert Threshold' ) ); ?></label>
				<input type="number" min="2" max="30" name="woocommerce[failed_order_spike_count]" value="<?php echo esc_attr( (string) $settings['woocommerce']['failed_order_spike_count'] ); ?>" />
			</div>
			<div class="afhm-field">
				<label><?php echo esc_html( afhm_t( 'Failed Order Ratio Alert (%)' ) ); ?></label>
				<input type="number" min="10" max="90" name="woocommerce[failed_order_ratio_pct]" value="<?php echo esc_attr( (string) $settings['woocommerce']['failed_order_ratio_pct'] ); ?>" />
			</div>
			<div class="afhm-field">
				<label><?php echo esc_html( afhm_t( 'Max Checkout TTFB (ms)' ) ); ?></label>
				<input type="number" min="500" max="15000" name="woocommerce[checkout_ttfb_max_ms]" value="<?php echo esc_attr( (string) $settings['woocommerce']['checkout_ttfb_max_ms'] ); ?>" />
			</div>
			<div class="afhm-field">
				<label><?php echo esc_html( afhm_t( 'Action Scheduler Overdue Limit' ) ); ?></label>
				<input type="number" min="5" max="500" name="woocommerce[as_overdue_threshold]" value="<?php echo esc_attr( (string) $settings['woocommerce']['as_overdue_threshold'] ); ?>" />
			</div>
		</div>
	</div>

	<!-- 3. Forms & Lead-Gen Sentinel -->
	<div class="afhm-card">
		<div class="afhm-card-header">
			<h2>3. <?php echo esc_html( afhm_t( 'Universal Forms Sentinel & Email Delivery Guard' ) ); ?></h2>
			<label class="afhm-switch">
				<input type="checkbox" name="forms[enabled]" <?php checked( ! empty( $settings['forms']['enabled'] ) ); ?> />
				<span><?php echo esc_html( afhm_t( 'Enabled' ) ); ?></span>
			</label>
		</div>
		<div class="afhm-env-strip">
			<strong><?php echo esc_html( afhm_t( 'Detected Form Plugins:' ) ); ?></strong>
			<?php foreach ( $env['forms'] as $finfo ) : ?>
				<span class="afhm-badge <?php echo ! empty( $finfo['active'] ) ? 'afhm-badge-ok' : ''; ?>">
					<?php echo esc_html( $finfo['name'] ); ?> <?php echo ! empty( $finfo['active'] ) ? '✓' : ''; ?>
				</span>
			<?php endforeach; ?>
			<span class="afhm-badge <?php echo ! empty( $env['has_smtp'] ) ? 'afhm-badge-ok' : 'afhm-badge-warn'; ?>">
				SMTP: <?php echo esc_html( ! empty( $env['has_smtp'] ) ? implode( ', ', $env['smtp_active'] ) : afhm_t( 'Not Detected (Risky)' ) ); ?>
			</span>
		</div>

		<div class="afhm-form-grid">
			<label><input type="checkbox" name="forms[capture_failed_emails]" <?php checked( ! empty( $settings['forms']['capture_failed_emails'] ) ); ?> /> <?php echo esc_html( afhm_t( 'Capture All wp_mail_failed Emails into Recovery Vault' ) ); ?></label>
			<label><input type="checkbox" name="forms[alert_on_email_fail]" <?php checked( ! empty( $settings['forms']['alert_on_email_fail'] ) ); ?> /> <?php echo esc_html( afhm_t( 'Alert Immediately When Any Lead/Order Email Fails' ) ); ?></label>
			<label><input type="checkbox" name="forms[check_smtp_configured]" <?php checked( ! empty( $settings['forms']['check_smtp_configured'] ) ); ?> /> <?php echo esc_html( afhm_t( 'Warn if Dedicated SMTP Plugin is Missing' ) ); ?></label>
			<div class="afhm-field">
				<label><?php echo esc_html( afhm_t( 'Zero-Leads Alert Window (Hours, 0 = off)' ) ); ?></label>
				<input type="number" min="0" max="168" name="forms[zero_leads_hours]" value="<?php echo esc_attr( (string) $settings['forms']['zero_leads_hours'] ); ?>" />
			</div>
			<div class="afhm-field">
				<label><?php echo esc_html( afhm_t( 'CAPTCHA / Spam Spike Alert Threshold (30m)' ) ); ?></label>
				<input type="number" min="3" max="100" name="forms[captcha_fail_threshold]" value="<?php echo esc_attr( (string) $settings['forms']['captcha_fail_threshold'] ); ?>" />
			</div>
			<div class="afhm-field afhm-span-2">
				<label><?php echo esc_html( afhm_t( 'Form Page URLs for Automated Smoke Checks (one full URL per line)' ) ); ?></label>
				<textarea rows="2" name="forms[smoke_test_urls]" placeholder="https://yoursite.com/contact/"><?php echo esc_textarea( (string) $settings['forms']['smoke_test_urls'] ); ?></textarea>
			</div>
			<div class="afhm-field afhm-span-2">
				<label><?php echo esc_html( afhm_t( 'Custom HTML Form CSS Selectors (comma or line separated)' ) ); ?></label>
				<textarea rows="2" name="forms[custom_form_selectors]" placeholder="#lead-form, .custom-optin-form"><?php echo esc_textarea( (string) $settings['forms']['custom_form_selectors'] ); ?></textarea>
			</div>
		</div>
	</div>

	<!-- 4. Silent Conversion Drop & Anomaly Detection -->
	<div class="afhm-card">
		<div class="afhm-card-header">
			<h2>4. <?php echo esc_html( afhm_t( 'Silent Conversion Drop & Anomaly Detection' ) ); ?></h2>
			<label class="afhm-switch">
				<input type="checkbox" name="anomaly[enabled]" <?php checked( ! empty( $settings['anomaly']['enabled'] ) ); ?> />
				<span><?php echo esc_html( afhm_t( 'Enabled' ) ); ?></span>
			</label>
		</div>
		<div class="afhm-form-grid">
			<label><input type="checkbox" name="anomaly[use_smart_baseline]" <?php checked( ! empty( $settings['anomaly']['use_smart_baseline'] ) ); ?> /> <?php echo esc_html( afhm_t( 'Use Smart 28-Day Hourly Baseline Comparison' ) ); ?></label>
			<label><input type="checkbox" name="anomaly[require_active_traffic]" <?php checked( ! empty( $settings['anomaly']['require_active_traffic'] ) ); ?> /> <?php echo esc_html( afhm_t( 'Correlate with Active Funnel / Paid UTM Traffic (Avoid False Alarms)' ) ); ?></label>
			<label><input type="checkbox" name="anomaly[funnel_leak_detection]" <?php checked( ! empty( $settings['anomaly']['funnel_leak_detection'] ) ); ?> /> <?php echo esc_html( afhm_t( 'Detect Stage-Specific Funnel Leaks (Active Checkout Views -> 0 Orders)' ) ); ?></label>
			<label><input type="checkbox" name="anomaly[quiet_hours_enabled]" <?php checked( ! empty( $settings['anomaly']['quiet_hours_enabled'] ) ); ?> /> <?php echo esc_html( afhm_t( 'Enable Quiet Hours (Ignored in High-Season Mode)' ) ); ?></label>

			<div class="afhm-field">
				<label><?php echo esc_html( afhm_t( 'Drop Threshold (% below baseline)' ) ); ?></label>
				<input type="number" min="30" max="99" name="anomaly[drop_threshold_pct]" value="<?php echo esc_attr( (string) $settings['anomaly']['drop_threshold_pct'] ); ?>" />
			</div>
			<div class="afhm-field">
				<label><?php echo esc_html( afhm_t( 'Minimum Active Visits in Window' ) ); ?></label>
				<input type="number" min="1" max="500" name="anomaly[min_hourly_visits]" value="<?php echo esc_attr( (string) $settings['anomaly']['min_hourly_visits'] ); ?>" />
			</div>
			<div class="afhm-field">
				<label><?php echo esc_html( afhm_t( 'Manual Zero-Orders Fallback (Hours, 0 = off)' ) ); ?></label>
				<input type="number" min="0" max="72" name="anomaly[manual_zero_order_hours]" value="<?php echo esc_attr( (string) $settings['anomaly']['manual_zero_order_hours'] ); ?>" />
			</div>
			<div class="afhm-field">
				<label><?php echo esc_html( afhm_t( 'Quiet Hours Range (HH:MM - HH:MM)' ) ); ?></label>
				<div class="afhm-inline-pair">
					<input type="time" name="anomaly[quiet_hours_start]" value="<?php echo esc_attr( (string) $settings['anomaly']['quiet_hours_start'] ); ?>" />
					<input type="time" name="anomaly[quiet_hours_end]" value="<?php echo esc_attr( (string) $settings['anomaly']['quiet_hours_end'] ); ?>" />
				</div>
			</div>
		</div>
	</div>

	<!-- 5. Marketing Pixels, Server-Side CAPI & Paid Landing Pages -->
	<div class="afhm-card">
		<div class="afhm-card-header">
			<h2>5. <?php echo esc_html( afhm_t( 'Marketing Pixels, Server-Side CAPI & Landing Pages Guard' ) ); ?></h2>
			<label class="afhm-switch">
				<input type="checkbox" name="marketing[enabled]" <?php checked( ! empty( $settings['marketing']['enabled'] ) ); ?> />
				<span><?php echo esc_html( afhm_t( 'Enabled' ) ); ?></span>
			</label>
		</div>
		<div class="afhm-form-grid">
			<label><input type="checkbox" name="marketing[monitor_meta_pixel]" <?php checked( ! empty( $settings['marketing']['monitor_meta_pixel'] ) ); ?> /> Meta Pixel (<code>fbq</code>)</label>
			<label><input type="checkbox" name="marketing[monitor_ga4_gtm]" <?php checked( ! empty( $settings['marketing']['monitor_ga4_gtm'] ) ); ?> /> GA4 / Google Tag Manager (<code>gtag</code>/<code>dataLayer</code>)</label>
			<label><input type="checkbox" name="marketing[monitor_tiktok_pixel]" <?php checked( ! empty( $settings['marketing']['monitor_tiktok_pixel'] ) ); ?> /> TikTok Pixel (<code>ttq</code>)</label>
			<label><input type="checkbox" name="marketing[monitor_snap_pixel]" <?php checked( ! empty( $settings['marketing']['monitor_snap_pixel'] ) ); ?> /> Snapchat Pixel (<code>snaptr</code>)</label>
			<label><input type="checkbox" name="marketing[monitor_server_capi]" <?php checked( ! empty( $settings['marketing']['monitor_server_capi'] ) ); ?> /> <?php echo esc_html( afhm_t( 'Watch Outbound Server-Side CAPI & Webhook Failures (Expired Tokens / 4xx / 5xx)' ) ); ?></label>
			<label><input type="checkbox" name="marketing[check_utm_preservation]" <?php checked( ! empty( $settings['marketing']['check_utm_preservation'] ) ); ?> /> <?php echo esc_html( afhm_t( 'Verify Redirects Do Not Strip UTM Parameters' ) ); ?></label>

			<div class="afhm-field">
				<label><?php echo esc_html( afhm_t( 'Pixel Failure Rate Alert Threshold (%)' ) ); ?></label>
				<input type="number" min="35" max="95" name="marketing[pixel_drop_threshold_pct]" value="<?php echo esc_attr( (string) $settings['marketing']['pixel_drop_threshold_pct'] ); ?>" />
			</div>
			<div class="afhm-field">
				<label><?php echo esc_html( afhm_t( 'SSL Expiry Warning (Days Remaining)' ) ); ?></label>
				<input type="number" min="3" max="60" name="marketing[check_ssl_days_warning]" value="<?php echo esc_attr( (string) $settings['marketing']['check_ssl_days_warning'] ); ?>" />
			</div>
			<div class="afhm-field afhm-span-2">
				<label><?php echo esc_html( afhm_t( 'Monitored Server-Side CAPI & Custom Webhook Hosts (one per line)' ) ); ?></label>
				<textarea rows="3" name="marketing[monitored_capi_hosts]"><?php echo esc_textarea( (string) $settings['marketing']['monitored_capi_hosts'] ); ?></textarea>
			</div>
			<div class="afhm-field">
				<label><?php echo esc_html( afhm_t( 'Extra Custom Webhook / CRM Hosts to Watch' ) ); ?></label>
				<textarea rows="2" name="marketing[custom_webhook_hosts]" placeholder="hooks.zapier.com&#10;n8n.yourdomain.com"><?php echo esc_textarea( (string) $settings['marketing']['custom_webhook_hosts'] ); ?></textarea>
			</div>
			<div class="afhm-field">
				<label><?php echo esc_html( afhm_t( 'Custom JS Pixel Global Variables (comma-separated)' ) ); ?></label>
				<textarea rows="2" name="marketing[custom_pixel_globals]" placeholder="clarity, pintrk, twq"><?php echo esc_textarea( (string) $settings['marketing']['custom_pixel_globals'] ); ?></textarea>
			</div>
			<div class="afhm-field afhm-span-2">
				<label><?php echo esc_html( afhm_t( 'Paid Ad Landing Pages to Audit (HTTP 200, TTFB & UTM Retention — one URL per line)' ) ); ?></label>
				<textarea rows="3" name="marketing[landing_pages_list]" placeholder="https://yoursite.com/special-offer/"><?php echo esc_textarea( (string) $settings['marketing']['landing_pages_list'] ); ?></textarea>
			</div>
		</div>
	</div>

	<!-- 6. Post-Update Guard & Fatal Error Catcher -->
	<div class="afhm-card">
		<div class="afhm-card-header">
			<h2>6. <?php echo esc_html( afhm_t( 'Post-Update Guard, Root-Cause Blame & PHP Fatal Catcher' ) ); ?></h2>
			<label class="afhm-switch">
				<input type="checkbox" name="guard[enabled]" <?php checked( ! empty( $settings['guard']['enabled'] ) ); ?> />
				<span><?php echo esc_html( afhm_t( 'Enabled' ) ); ?></span>
			</label>
		</div>
		<div class="afhm-form-grid">
			<label><input type="checkbox" name="guard[log_site_changes]" <?php checked( ! empty( $settings['guard']['log_site_changes'] ) ); ?> /> <?php echo esc_html( afhm_t( 'Log Plugin/Theme/Gateway Updates for Root-Cause Attribution' ) ); ?></label>
			<label><input type="checkbox" name="guard[post_update_smoke_test]" <?php checked( ! empty( $settings['guard']['post_update_smoke_test'] ) ); ?> /> <?php echo esc_html( afhm_t( 'Auto-Run Funnel Smoke Test After Every Plugin/Theme Update' ) ); ?></label>
			<label><input type="checkbox" name="guard[capture_fatal_errors]" <?php checked( ! empty( $settings['guard']['capture_fatal_errors'] ) ); ?> /> <?php echo esc_html( afhm_t( 'Capture PHP Fatal Errors on Shutdown & Identify Culprit Plugin' ) ); ?></label>
			<div class="afhm-field">
				<label><?php echo esc_html( afhm_t( 'Root-Cause Correlation Window (Hours)' ) ); ?></label>
				<input type="number" min="1" max="168" name="guard[blame_window_hours]" value="<?php echo esc_attr( (string) $settings['guard']['blame_window_hours'] ); ?>" />
			</div>
		</div>
	</div>

	<div class="afhm-sticky-save">
		<button type="submit" class="afhm-btn afhm-btn-primary">💾 <?php echo esc_html( afhm_t( 'Save All Monitor Settings' ) ); ?></button>
	</div>
</form>

<!-- Failed Email Recovery Vault -->
<div class="afhm-card" id="afhm-email-vault">
	<div class="afhm-card-header">
		<h2>📬 <?php echo esc_html( afhm_t( 'Failed Email Recovery Vault (Never Lose a Lead)' ) ); ?></h2>
	</div>
	<div class="afhm-table-wrap">
		<table class="afhm-table">
			<thead>
				<tr>
					<th><?php echo esc_html( afhm_t( 'To' ) ); ?></th>
					<th><?php echo esc_html( afhm_t( 'Subject & Source' ) ); ?></th>
					<th><?php echo esc_html( afhm_t( 'Error' ) ); ?></th>
					<th><?php echo esc_html( afhm_t( 'Status' ) ); ?></th>
					<th><?php echo esc_html( afhm_t( 'Action' ) ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php if ( empty( $failed_emails ) ) : ?>
					<tr><td colspan="5" class="afhm-muted"><?php echo esc_html( afhm_t( 'No failed emails captured. Your mail pipeline has zero dropped leads!' ) ); ?></td></tr>
				<?php else : ?>
					<?php foreach ( $failed_emails as $em ) : ?>
						<tr>
							<td><?php echo esc_html( (string) $em['to_email'] ); ?></td>
							<td><strong><?php echo esc_html( (string) $em['subject'] ); ?></strong><br><small><?php echo esc_html( (string) $em['source_hint'] ); ?> · <?php echo esc_html( (string) $em['created_at'] ); ?></small></td>
							<td class="afhm-small-desc"><?php echo esc_html( (string) $em['error_message'] ); ?></td>
							<td><span class="afhm-status-pill afhm-st-<?php echo esc_attr( (string) $em['status'] ); ?>"><?php echo esc_html( strtoupper( (string) $em['status'] ) ); ?></span></td>
							<td><button type="button" class="afhm-btn afhm-btn-xs afhm-btn-primary" data-resend-email="<?php echo esc_attr( (string) $em['id'] ); ?>">↻ <?php echo esc_html( afhm_t( '1-Click Resend' ) ); ?></button></td>
						</tr>
					<?php endforeach; ?>
				<?php endif; ?>
			</tbody>
		</table>
	</div>
</div>
	<?php
} )( get_defined_vars() );
