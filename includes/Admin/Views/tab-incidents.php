<?php
/**
 * Tab 2: Incidents & Live Diagnostics Center (Filterable Incidents + RUM Events + Site Changes Timeline).
 *
 * @package AbdelhamedFunnel\Admin\Views
 * @var array<string, mixed> $settings
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use AbdelhamedFunnel\Core\Database;
use AbdelhamedFunnel\Core\IncidentManager;

( static function ( array $afhm_ctx ): void {
	$settings = $afhm_ctx['settings'];

	// phpcs:disable WordPress.Security.NonceVerification.Recommended
	$status_f   = isset( $_GET['status'] ) ? sanitize_key( wp_unslash( (string) $_GET['status'] ) ) : 'all';
	$severity_f = isset( $_GET['severity'] ) ? sanitize_key( wp_unslash( (string) $_GET['severity'] ) ) : 'all';
	$module_f   = isset( $_GET['module'] ) ? sanitize_key( wp_unslash( (string) $_GET['module'] ) ) : 'all';
	// phpcs:enable

	$incidents = IncidentManager::query(
		array(
			'status'   => $status_f,
			'severity' => $severity_f,
			'module'   => $module_f,
			'limit'    => 100,
		)
	);

	global $wpdb;
	$t_events  = Database::table( 'events' );
	$t_changes = Database::table( 'changes_log' );
	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	$recent_events  = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i ORDER BY last_seen DESC LIMIT 25', $t_events ), ARRAY_A ) ?: array();
	$recent_changes = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i ORDER BY changed_at DESC LIMIT 20', $t_changes ), ARRAY_A ) ?: array();
	// phpcs:enable

	$currency = (string) ( $settings['general']['currency_code'] ?? 'USD' );
	?>

<div class="afhm-card">
	<div class="afhm-card-header">
		<h2><?php echo esc_html( afhm_t( 'Incident History & Root-Cause Attribution' ) ); ?></h2>
		<form method="get" class="afhm-filter-bar">
			<input type="hidden" name="page" value="abdelhamed-funnel-health-monitor" />
			<input type="hidden" name="tab" value="incidents" />
			<select name="status">
				<option value="all" <?php selected( $status_f, 'all' ); ?>><?php echo esc_html( afhm_t( 'All Statuses' ) ); ?></option>
				<option value="active" <?php selected( $status_f, 'active' ); ?>><?php echo esc_html( afhm_t( 'Active Only' ) ); ?></option>
				<option value="open" <?php selected( $status_f, 'open' ); ?>><?php echo esc_html( afhm_t( 'Open' ) ); ?></option>
				<option value="acknowledged" <?php selected( $status_f, 'acknowledged' ); ?>><?php echo esc_html( afhm_t( 'Acknowledged' ) ); ?></option>
				<option value="muted" <?php selected( $status_f, 'muted' ); ?>><?php echo esc_html( afhm_t( 'Muted' ) ); ?></option>
				<option value="resolved" <?php selected( $status_f, 'resolved' ); ?>><?php echo esc_html( afhm_t( 'Resolved' ) ); ?></option>
			</select>
			<select name="severity">
				<option value="all" <?php selected( $severity_f, 'all' ); ?>><?php echo esc_html( afhm_t( 'All Severities' ) ); ?></option>
				<option value="critical" <?php selected( $severity_f, 'critical' ); ?>>Critical</option>
				<option value="high" <?php selected( $severity_f, 'high' ); ?>>High</option>
				<option value="warning" <?php selected( $severity_f, 'warning' ); ?>>Warning</option>
				<option value="info" <?php selected( $severity_f, 'info' ); ?>>Info</option>
			</select>
			<select name="module">
				<option value="all" <?php selected( $module_f, 'all' ); ?>><?php echo esc_html( afhm_t( 'All Modules' ) ); ?></option>
				<option value="woocommerce" <?php selected( $module_f, 'woocommerce' ); ?>>WooCommerce</option>
				<option value="telemetry" <?php selected( $module_f, 'telemetry' ); ?>>RUM Telemetry</option>
				<option value="forms" <?php selected( $module_f, 'forms' ); ?>>Forms & Mail</option>
				<option value="anomaly" <?php selected( $module_f, 'anomaly' ); ?>>Anomaly</option>
				<option value="marketing" <?php selected( $module_f, 'marketing' ); ?>>Pixels / CAPI</option>
				<option value="guard" <?php selected( $module_f, 'guard' ); ?>>Post-Update Guard</option>
			</select>
			<button type="submit" class="afhm-btn afhm-btn-sm"><?php echo esc_html( afhm_t( 'Filter' ) ); ?></button>
		</form>
	</div>

	<div class="afhm-table-wrap">
		<table class="afhm-table">
			<thead>
				<tr>
					<th><?php echo esc_html( afhm_t( 'Severity' ) ); ?></th>
					<th><?php echo esc_html( afhm_t( 'Incident & Root Cause' ) ); ?></th>
					<th><?php echo esc_html( afhm_t( 'Module' ) ); ?></th>
					<th><?php echo esc_html( afhm_t( 'Status' ) ); ?></th>
					<th><?php echo esc_html( afhm_t( 'Est. Risk' ) ); ?></th>
					<th><?php echo esc_html( afhm_t( 'Actions' ) ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php if ( empty( $incidents ) ) : ?>
					<tr><td colspan="6" class="afhm-muted"><?php echo esc_html( afhm_t( 'No incidents match your current filter.' ) ); ?></td></tr>
				<?php else : ?>
					<?php foreach ( $incidents as $inc ) : ?>
						<tr>
							<td><span class="afhm-sev afhm-sev-<?php echo esc_attr( (string) $inc['severity'] ); ?>"><?php echo esc_html( strtoupper( (string) $inc['severity'] ) ); ?></span></td>
							<td>
								<strong><?php echo esc_html( (string) $inc['title'] ); ?></strong>
								<div class="afhm-small-desc"><?php echo nl2br( esc_html( (string) $inc['description'] ) ); ?></div>
								<?php if ( ! empty( $inc['affected_url'] ) ) : ?>
									<div class="afhm-muted">URL: <a href="<?php echo esc_url( (string) $inc['affected_url'] ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html( (string) $inc['affected_url'] ); ?></a></div>
								<?php endif; ?>
								<?php if ( ! empty( $inc['root_cause_summary'] ) ) : ?>
									<div class="afhm-root-cause">🔎 <?php echo esc_html( (string) $inc['root_cause_summary'] ); ?></div>
								<?php endif; ?>
							</td>
							<td><code><?php echo esc_html( (string) $inc['module'] ); ?></code></td>
							<td><span class="afhm-status-pill afhm-st-<?php echo esc_attr( (string) $inc['status'] ); ?>"><?php echo esc_html( strtoupper( (string) $inc['status'] ) ); ?></span></td>
							<td><?php echo esc_html( sprintf( '%s %.2f', $currency, (float) $inc['estimated_lost_revenue'] ) ); ?></td>
							<td class="afhm-action-cell">
								<?php if ( 'resolved' !== $inc['status'] ) : ?>
									<button type="button" class="afhm-btn afhm-btn-xs" data-inc-do="acknowledge" data-id="<?php echo esc_attr( (string) $inc['id'] ); ?>"><?php echo esc_html( afhm_t( 'Ack' ) ); ?></button>
									<button type="button" class="afhm-btn afhm-btn-xs" data-inc-do="mute" data-id="<?php echo esc_attr( (string) $inc['id'] ); ?>"><?php echo esc_html( afhm_t( 'Mute 24h' ) ); ?></button>
									<button type="button" class="afhm-btn afhm-btn-xs afhm-btn-success" data-inc-do="resolve" data-id="<?php echo esc_attr( (string) $inc['id'] ); ?>"><?php echo esc_html( afhm_t( 'Resolve' ) ); ?></button>
								<?php else : ?>
									<button type="button" class="afhm-btn afhm-btn-xs afhm-btn-danger" data-inc-do="delete" data-id="<?php echo esc_attr( (string) $inc['id'] ); ?>"><?php echo esc_html( afhm_t( 'Delete' ) ); ?></button>
								<?php endif; ?>
							</td>
						</tr>
					<?php endforeach; ?>
				<?php endif; ?>
			</tbody>
		</table>
	</div>
</div>

<div class="afhm-grid afhm-grid-2">
	<div class="afhm-card">
		<div class="afhm-card-header">
			<h2><?php echo esc_html( afhm_t( 'Real-User Telemetry Events (RUM)' ) ); ?></h2>
		</div>
		<div class="afhm-table-wrap">
			<table class="afhm-table">
				<thead>
					<tr>
						<th><?php echo esc_html( afhm_t( 'Type' ) ); ?></th>
						<th><?php echo esc_html( afhm_t( 'Message & Plugin' ) ); ?></th>
						<th><?php echo esc_html( afhm_t( 'Sessions / Hits' ) ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php if ( empty( $recent_events ) ) : ?>
						<tr><td colspan="3" class="afhm-muted"><?php echo esc_html( afhm_t( 'No frontend errors captured yet.' ) ); ?></td></tr>
					<?php else : ?>
						<?php foreach ( $recent_events as $ev ) : ?>
							<tr>
								<td><code><?php echo esc_html( (string) $ev['event_type'] ); ?></code><br><small><?php echo esc_html( (string) $ev['funnel_stage'] ); ?></small></td>
								<td>
									<?php echo esc_html( substr( (string) $ev['message'], 0, 140 ) ); ?>
									<?php if ( ! empty( $ev['plugin_slug'] ) ) : ?>
										<div><span class="afhm-badge">Plugin: <?php echo esc_html( (string) $ev['plugin_slug'] ); ?></span></div>
									<?php endif; ?>
								</td>
								<td><?php echo esc_html( (string) $ev['unique_sessions'] ); ?> / <?php echo esc_html( (string) $ev['occurrences'] ); ?></td>
							</tr>
						<?php endforeach; ?>
					<?php endif; ?>
				</tbody>
			</table>
		</div>
	</div>

	<div class="afhm-card">
		<div class="afhm-card-header">
			<h2><?php echo esc_html( afhm_t( 'Site Changes Audit Log (Root-Cause Timeline)' ) ); ?></h2>
		</div>
		<div class="afhm-table-wrap">
			<table class="afhm-table">
				<thead>
					<tr>
						<th><?php echo esc_html( afhm_t( 'Change' ) ); ?></th>
						<th><?php echo esc_html( afhm_t( 'Item' ) ); ?></th>
						<th><?php echo esc_html( afhm_t( 'When (UTC)' ) ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php if ( empty( $recent_changes ) ) : ?>
						<tr><td colspan="3" class="afhm-muted"><?php echo esc_html( afhm_t( 'No plugin/theme/setting changes logged yet.' ) ); ?></td></tr>
					<?php else : ?>
						<?php foreach ( $recent_changes as $ch ) : ?>
							<tr>
								<td><code><?php echo esc_html( (string) $ch['change_type'] ); ?></code></td>
								<td>
									<strong><?php echo esc_html( (string) $ch['item_name'] ); ?></strong>
									<?php if ( ! empty( $ch['new_version'] ) ) : ?>
										<small>(<?php echo esc_html( trim( $ch['old_version'] . ' -> ' . $ch['new_version'], ' ->' ) ); ?>)</small>
									<?php endif; ?>
								</td>
								<td><?php echo esc_html( (string) $ch['changed_at'] ); ?></td>
							</tr>
						<?php endforeach; ?>
					<?php endif; ?>
				</tbody>
			</table>
		</div>
	</div>
</div>
	<?php
} )( get_defined_vars() );
