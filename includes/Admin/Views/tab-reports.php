<?php
/**
 * Tab 5: Executive SLA Reports, Print-to-PDF Export, Scheduled Email Reports & CSV Exports.
 *
 * @package AbdelhamedFunnel\Admin\Views
 * @var array<string, mixed> $settings
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use AbdelhamedFunnel\Admin\ReportGenerator;

( static function ( array $afhm_ctx ): void {
	$settings = $afhm_ctx['settings'];
	$summary  = ReportGenerator::build_summary( 30 );
	$dl_nonce = wp_create_nonce( 'afhm_download_nonce' );
	$reports  = $settings['reports'];
	?>

<div class="afhm-grid afhm-grid-4">
	<div class="afhm-card afhm-kpi-card">
		<div class="afhm-kpi-head"><?php echo esc_html( afhm_t( '30-Day Funnel Uptime SLA' ) ); ?></div>
		<div class="afhm-kpi-num" style="color:#10b981;"><?php echo esc_html( (string) $summary['uptime_pct'] ); ?>%</div>
		<div class="afhm-kpi-foot"><?php echo esc_html( sprintf( '%d / %d %s', $summary['checks']['passed'], $summary['checks']['total'], afhm_t( 'Checks Passed' ) ) ); ?></div>
	</div>
	<div class="afhm-card afhm-kpi-card">
		<div class="afhm-kpi-head"><?php echo esc_html( afhm_t( '30-Day Incidents Caught' ) ); ?></div>
		<div class="afhm-kpi-num"><?php echo esc_html( (string) $summary['incident_total'] ); ?></div>
		<div class="afhm-kpi-foot"><?php echo esc_html( sprintf( '%s: %d · %s: %d', afhm_t( 'Critical' ), $summary['critical_count'], afhm_t( 'Resolved' ), $summary['resolved_count'] ) ); ?></div>
	</div>
	<div class="afhm-card afhm-kpi-card">
		<div class="afhm-kpi-head"><?php echo esc_html( afhm_t( 'Est. Revenue Protected' ) ); ?></div>
		<div class="afhm-kpi-num"><?php echo esc_html( sprintf( '%s %.2f', $summary['currency'], $summary['revenue_at_risk'] ) ); ?></div>
		<div class="afhm-kpi-foot"><?php echo esc_html( afhm_t( 'Based on trailing 30d revenue run-rate' ) ); ?></div>
	</div>
	<div class="afhm-card afhm-kpi-card">
		<div class="afhm-kpi-head"><?php echo esc_html( afhm_t( 'Leads Saved in Email Vault' ) ); ?></div>
		<div class="afhm-kpi-num"><?php echo esc_html( (string) $summary['saved_emails'] ); ?></div>
		<div class="afhm-kpi-foot"><?php echo esc_html( sprintf( '%s: %d ms', afhm_t( 'Avg Check Latency' ), $summary['checks']['avg_ms'] ) ); ?></div>
	</div>
</div>

<div class="afhm-grid afhm-grid-2">
	<div class="afhm-card">
		<div class="afhm-card-header">
			<h2>📄 <?php echo esc_html( afhm_t( 'Generate Branded Client / Executive Reports' ) ); ?></h2>
		</div>
		<p class="afhm-muted"><?php echo esc_html( afhm_t( 'Exports automatically inherit your White-Label agency brand, logo, accent color, and active language (English LTR or Arabic RTL).' ) ); ?></p>
		<div class="afhm-btn-row">
			<a target="_blank" rel="noopener noreferrer" class="afhm-btn afhm-btn-primary" href="<?php echo esc_url( admin_url( 'admin.php?page=abdelhamed-funnel-health-monitor&afhm_download=printable_report&days=7&_wpnonce=' . $dl_nonce ) ); ?>">
				🖨️ <?php echo esc_html( afhm_t( '7-Day Print / PDF Report' ) ); ?>
			</a>
			<a target="_blank" rel="noopener noreferrer" class="afhm-btn afhm-btn-primary" href="<?php echo esc_url( admin_url( 'admin.php?page=abdelhamed-funnel-health-monitor&afhm_download=printable_report&days=30&_wpnonce=' . $dl_nonce ) ); ?>">
				🖨️ <?php echo esc_html( afhm_t( '30-Day Print / PDF Report' ) ); ?>
			</a>
			<a class="afhm-btn" href="<?php echo esc_url( admin_url( 'admin.php?page=abdelhamed-funnel-health-monitor&afhm_download=incidents_csv&_wpnonce=' . $dl_nonce ) ); ?>">
				📊 <?php echo esc_html( afhm_t( 'Export Incidents CSV' ) ); ?>
			</a>
			<button type="button" class="afhm-btn" id="afhm-btn-email-report">
				✉️ <?php echo esc_html( afhm_t( 'Email 7-Day Report Now' ) ); ?>
			</button>
		</div>
	</div>

	<form class="afhm-card afhm-settings-form" data-save-section="reports">
		<div class="afhm-card-header">
			<h2>📅 <?php echo esc_html( afhm_t( 'Scheduled Automatic Email Reports' ) ); ?></h2>
			<label class="afhm-switch">
				<input type="checkbox" name="reports[scheduled_enabled]" <?php checked( ! empty( $reports['scheduled_enabled'] ) ); ?> />
				<span><?php echo esc_html( afhm_t( 'Enabled' ) ); ?></span>
			</label>
		</div>
		<div class="afhm-field">
			<label><?php echo esc_html( afhm_t( 'Frequency' ) ); ?></label>
			<select name="reports[frequency]">
				<option value="weekly" <?php selected( $reports['frequency'], 'weekly' ); ?>><?php echo esc_html( afhm_t( 'Weekly' ) ); ?></option>
				<option value="monthly" <?php selected( $reports['frequency'], 'monthly' ); ?>><?php echo esc_html( afhm_t( 'Monthly (1st of Month)' ) ); ?></option>
			</select>
		</div>
		<div class="afhm-field">
			<label><?php echo esc_html( afhm_t( 'Report Recipients (Client / Agency Emails)' ) ); ?></label>
			<textarea rows="2" name="reports[recipients]"><?php echo esc_textarea( (string) $reports['recipients'] ); ?></textarea>
		</div>
		<button type="submit" class="afhm-btn afhm-btn-primary">💾 <?php echo esc_html( afhm_t( 'Save Report Schedule' ) ); ?></button>
	</form>
</div>
	<?php
} )( get_defined_vars() );
