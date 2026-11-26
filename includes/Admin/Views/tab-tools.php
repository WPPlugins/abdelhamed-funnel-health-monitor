<?php
/**
 * Tab 7: General Preferences (Language EN/AR RTL, Dark Mode, Monitoring Mode), Import/Export JSON & System Tools.
 *
 * @package AbdelhamedFunnel\Admin\Views
 * @var array<string, mixed> $settings
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

( static function ( array $afhm_ctx ): void {
	$settings = $afhm_ctx['settings'];
	$gen      = $settings['general'];
	$dl_nonce = wp_create_nonce( 'afhm_download_nonce' );
	?>

<div class="afhm-grid afhm-grid-2">
	<!-- General Preferences -->
	<form class="afhm-card afhm-settings-form" data-save-section="general">
		<div class="afhm-card-header">
			<h2>⚙️ <?php echo esc_html( afhm_t( 'General & Interface Preferences' ) ); ?></h2>
			<label class="afhm-switch">
				<input type="checkbox" name="general[enabled]" <?php checked( ! empty( $gen['enabled'] ) ); ?> />
				<span><?php echo esc_html( afhm_t( 'Master Switch' ) ); ?></span>
			</label>
		</div>

		<div class="afhm-form-grid">
			<div class="afhm-field">
				<label><?php echo esc_html( afhm_t( 'Plugin UI Language' ) ); ?></label>
				<select name="general[ui_language]">
					<option value="auto" <?php selected( $gen['ui_language'], 'auto' ); ?>><?php echo esc_html( afhm_t( 'Auto (Follow WordPress Locale)' ) ); ?></option>
					<option value="en" <?php selected( $gen['ui_language'], 'en' ); ?>>English (LTR)</option>
					<option value="ar" <?php selected( $gen['ui_language'], 'ar' ); ?>>العربية (RTL)</option>
				</select>
			</div>

			<div class="afhm-field">
				<label><?php echo esc_html( afhm_t( 'Dashboard Theme' ) ); ?></label>
				<select name="general[theme_mode]">
					<option value="light" <?php selected( $gen['theme_mode'], 'light' ); ?>><?php echo esc_html( afhm_t( 'Light Mode' ) ); ?></option>
					<option value="dark" <?php selected( $gen['theme_mode'], 'dark' ); ?>><?php echo esc_html( afhm_t( 'Dark Mode' ) ); ?></option>
				</select>
			</div>

			<div class="afhm-field">
				<label><?php echo esc_html( afhm_t( 'Monitoring Sensitivity Mode' ) ); ?></label>
				<select name="general[monitoring_mode]">
					<option value="normal" <?php selected( $gen['monitoring_mode'], 'normal' ); ?>><?php echo esc_html( afhm_t( 'Normal' ) ); ?></option>
					<option value="high_season" <?php selected( $gen['monitoring_mode'], 'high_season' ); ?>><?php echo esc_html( afhm_t( 'High-Season / Flash Sale (24/7 High Sensitivity)' ) ); ?></option>
					<option value="maintenance" <?php selected( $gen['monitoring_mode'], 'maintenance' ); ?>><?php echo esc_html( afhm_t( 'Maintenance Window (Mute New Alerts)' ) ); ?></option>
				</select>
			</div>

			<div class="afhm-field">
				<label><?php echo esc_html( afhm_t( 'Currency Code (for Est. Lost Revenue)' ) ); ?></label>
				<input type="text" name="general[currency_code]" value="<?php echo esc_attr( (string) $gen['currency_code'] ); ?>" placeholder="USD / EGP / SAR" />
			</div>

			<div class="afhm-field">
				<label><?php echo esc_html( afhm_t( 'Log Data Retention (Days)' ) ); ?></label>
				<input type="number" min="7" max="365" name="general[retention_days]" value="<?php echo esc_attr( (string) $gen['retention_days'] ); ?>" />
			</div>

			<div class="afhm-field">
				<label><?php echo esc_html( afhm_t( 'Maintenance Auto-End (optional YYYY-MM-DD HH:MM)' ) ); ?></label>
				<input type="text" name="general[maintenance_until]" value="<?php echo esc_attr( (string) $gen['maintenance_until'] ); ?>" placeholder="2026-12-01 06:00" />
			</div>
		</div>

		<div class="afhm-check-stack">
			<label><input type="checkbox" name="general[show_admin_bar]" <?php checked( ! empty( $gen['show_admin_bar'] ) ); ?> /> <?php echo esc_html( afhm_t( 'Show Live Health Pill in WordPress Admin Bar' ) ); ?></label>
			<label><input type="checkbox" name="general[show_dashboard_widget]" <?php checked( ! empty( $gen['show_dashboard_widget'] ) ); ?> /> <?php echo esc_html( afhm_t( 'Show Funnel Health Widget on WordPress Home Dashboard' ) ); ?></label>
			<label><input type="checkbox" name="general[delete_data_on_uninstall]" <?php checked( ! empty( $gen['delete_data_on_uninstall'] ) ); ?> /> <?php echo esc_html( afhm_t( 'Delete All Database Tables & Settings on Plugin Uninstall' ) ); ?></label>
		</div>

		<button type="submit" class="afhm-btn afhm-btn-primary">💾 <?php echo esc_html( afhm_t( 'Save General Settings' ) ); ?></button>
	</form>

	<!-- Import / Export & Maintenance Tools -->
	<div class="afhm-card">
		<div class="afhm-card-header">
			<h2>🔄 <?php echo esc_html( afhm_t( 'Agency Config Clone (Import / Export JSON)' ) ); ?></h2>
		</div>
		<p class="afhm-muted"><?php echo esc_html( afhm_t( 'Export all monitors, alert channels, and White-Label settings as JSON to clone across client stores in seconds.' ) ); ?></p>
		<div class="afhm-btn-row">
			<a class="afhm-btn afhm-btn-primary" href="<?php echo esc_url( admin_url( 'admin.php?page=abdelhamed-funnel-health-monitor&afhm_download=settings_json&_wpnonce=' . $dl_nonce ) ); ?>">
				⬇️ <?php echo esc_html( afhm_t( 'Export Settings JSON' ) ); ?>
			</a>
		</div>
		<div class="afhm-field" style="margin-top:14px;">
			<label><?php echo esc_html( afhm_t( 'Paste Exported JSON to Import' ) ); ?></label>
			<textarea rows="4" id="afhm-import-json" placeholder='{"plugin":"abdelhamed-funnel-health-monitor",...}'></textarea>
		</div>
		<button type="button" class="afhm-btn" id="afhm-btn-import-json">⬆️ <?php echo esc_html( afhm_t( 'Import Configuration' ) ); ?></button>

		<hr class="afhm-hr" />
		<h3>🧹 <?php echo esc_html( afhm_t( 'Database Maintenance & WP-CLI' ) ); ?></h3>
		<div class="afhm-btn-row">
			<button type="button" class="afhm-btn" data-purge-scope="prune"><?php echo esc_html( afhm_t( 'Prune Expired Logs Now' ) ); ?></button>
			<button type="button" class="afhm-btn afhm-btn-danger" data-purge-scope="all"><?php echo esc_html( afhm_t( 'Clear All Telemetry & Check Logs' ) ); ?></button>
		</div>
		<pre class="afhm-cli-box">wp afhm status
wp afhm scan
wp afhm test-checkout
wp afhm test-alert --channel=all
wp afhm incidents</pre>
	</div>
</div>
	<?php
} )( get_defined_vars() );
