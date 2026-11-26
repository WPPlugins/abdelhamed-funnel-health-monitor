<?php
/**
 * Tab 1: Command Center Dashboard (Health Gauge, 24h Conversion Funnel Strip, Chart, Active Incidents, Quick Tests).
 *
 * @package AbdelhamedFunnel\Admin\Views
 * @var array<string, mixed> $settings
 * @var array<string, mixed> $health
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use AbdelhamedFunnel\Core\Database;
use AbdelhamedFunnel\Core\IncidentManager;

( static function ( array $afhm_ctx ): void {
	$settings = $afhm_ctx['settings'];
	$health   = $afhm_ctx['health'];

	global $wpdb;
	$t_metrics = Database::table( 'metrics_hourly' );
	$t_checks  = Database::table( 'checks' );
	$since_24h = gmdate( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS );

	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	$m24 = $wpdb->get_row(
		$wpdb->prepare(
			'SELECT COALESCE(SUM(paid_visits),0) AS paid_visits,
			        COALESCE(SUM(funnel_views),0) AS funnel_views,
			        COALESCE(SUM(add_to_cart),0) AS add_to_cart,
			        COALESCE(SUM(checkout_views),0) AS checkout_views,
			        COALESCE(SUM(orders_completed),0) AS orders_completed,
			        COALESCE(SUM(orders_failed),0) AS orders_failed,
			        COALESCE(SUM(leads_submitted),0) AS leads_submitted,
			        COALESCE(SUM(js_errors),0) AS js_errors,
			        COALESCE(SUM(capi_sent),0) AS capi_sent,
			        COALESCE(SUM(capi_failed),0) AS capi_failed,
			        COALESCE(SUM(revenue),0) AS revenue
			 FROM %i WHERE bucket_hour >= %s',
			$t_metrics,
			$since_24h
		),
		ARRAY_A
	) ?: array();

	$hourly_series = $wpdb->get_results(
		$wpdb->prepare(
			'SELECT bucket_hour, funnel_views, orders_completed, leads_submitted, js_errors, orders_failed
			 FROM %i WHERE bucket_hour >= %s ORDER BY bucket_hour ASC',
			$t_metrics,
			$since_24h
		),
		ARRAY_A
	) ?: array();

	$recent_checks = $wpdb->get_results(
		$wpdb->prepare( 'SELECT * FROM %i ORDER BY checked_at DESC LIMIT 8', $t_checks ),
		ARRAY_A
	) ?: array();
	// phpcs:enable

	$active_incidents = IncidentManager::query( array( 'status' => 'active', 'limit' => 8 ) );
	$currency         = (string) ( $settings['general']['currency_code'] ?? 'USD' );
	$ad_brake_state   = get_option( 'afhm_ad_brake_state', array( 'paused' => false ) );
	?>

<div class="afhm-grid afhm-grid-4">
	<div class="afhm-card afhm-kpi-card">
		<div class="afhm-kpi-head"><?php echo esc_html( afhm_t( 'Funnel Health Score' ) ); ?></div>
		<div class="afhm-gauge-wrap">
			<div class="afhm-gauge-score" style="color:<?php echo esc_attr( (string) $health['color'] ); ?>;">
				<?php echo esc_html( (string) $health['score'] ); ?><span>/100</span>
			</div>
			<span class="afhm-badge" style="background:<?php echo esc_attr( (string) $health['color'] ); ?>20;color:<?php echo esc_attr( (string) $health['color'] ); ?>;">
				<?php echo esc_html( (string) $health['label'] ); ?>
			</span>
		</div>
		<div class="afhm-kpi-foot">
			<?php echo esc_html( sprintf( '%s: %d | %s: %d', afhm_t( 'Critical' ), (int) $health['active_counts']['critical'], afhm_t( 'High' ), (int) $health['active_counts']['high'] ) ); ?>
		</div>
	</div>

	<div class="afhm-card afhm-kpi-card">
		<div class="afhm-kpi-head"><?php echo esc_html( afhm_t( '24h Completed Orders & Revenue' ) ); ?></div>
		<div class="afhm-kpi-num"><?php echo esc_html( (string) ( (int) ( $m24['orders_completed'] ?? 0 ) ) ); ?></div>
		<div class="afhm-kpi-foot">
			<?php echo esc_html( sprintf( '%s %.2f · %s: %d', $currency, (float) ( $m24['revenue'] ?? 0 ), afhm_t( 'Failed' ), (int) ( $m24['orders_failed'] ?? 0 ) ) ); ?>
		</div>
	</div>

	<div class="afhm-card afhm-kpi-card">
		<div class="afhm-kpi-head"><?php echo esc_html( afhm_t( '24h Form Leads & Email Vault' ) ); ?></div>
		<div class="afhm-kpi-num"><?php echo esc_html( (string) ( (int) ( $m24['leads_submitted'] ?? 0 ) ) ); ?></div>
		<div class="afhm-kpi-foot">
			<?php echo esc_html( sprintf( '%s: %d', afhm_t( 'Failed Emails Captured (24h)' ), (int) ( $health['failed_emails'] ?? 0 ) ) ); ?>
		</div>
	</div>

	<div class="afhm-card afhm-kpi-card">
		<div class="afhm-kpi-head"><?php echo esc_html( afhm_t( '24h RUM JS Errors & CAPI Health' ) ); ?></div>
		<div class="afhm-kpi-num"><?php echo esc_html( (string) ( (int) ( $m24['js_errors'] ?? 0 ) ) ); ?></div>
		<div class="afhm-kpi-foot">
			<?php echo esc_html( sprintf( 'CAPI OK: %d · %s: %d', (int) ( $m24['capi_sent'] ?? 0 ), afhm_t( 'Failed' ), (int) ( $m24['capi_failed'] ?? 0 ) ) ); ?>
		</div>
	</div>
</div>

<!-- Live 24h Funnel Pipeline Strip -->
<div class="afhm-card">
	<div class="afhm-card-header">
		<h2><?php echo esc_html( afhm_t( '24-Hour Live Conversion Pipeline' ) ); ?></h2>
		<div class="afhm-quick-actions">
			<button type="button" class="afhm-btn afhm-btn-sm" data-afhm-action="ghost_checkout">🛒 <?php echo esc_html( afhm_t( 'Run Ghost Checkout Test' ) ); ?></button>
			<button type="button" class="afhm-btn afhm-btn-sm" data-afhm-action="cache_check">⚡ <?php echo esc_html( afhm_t( 'Check Checkout Cache & Nonce' ) ); ?></button>
			<button type="button" class="afhm-btn afhm-btn-sm" data-afhm-action="test_alert" data-channel="all">🔔 <?php echo esc_html( afhm_t( 'Test Alert Channels' ) ); ?></button>
		</div>
	</div>

	<div class="afhm-pipeline">
		<div class="afhm-pipe-step">
			<div class="afhm-pipe-label"><?php echo esc_html( afhm_t( 'Paid / UTM Visits' ) ); ?></div>
			<div class="afhm-pipe-val"><?php echo esc_html( (string) ( (int) ( $m24['paid_visits'] ?? 0 ) ) ); ?></div>
		</div>
		<div class="afhm-pipe-arrow">→</div>
		<div class="afhm-pipe-step">
			<div class="afhm-pipe-label"><?php echo esc_html( afhm_t( 'Funnel Views' ) ); ?></div>
			<div class="afhm-pipe-val"><?php echo esc_html( (string) ( (int) ( $m24['funnel_views'] ?? 0 ) ) ); ?></div>
		</div>
		<div class="afhm-pipe-arrow">→</div>
		<div class="afhm-pipe-step">
			<div class="afhm-pipe-label"><?php echo esc_html( afhm_t( 'Add to Cart' ) ); ?></div>
			<div class="afhm-pipe-val"><?php echo esc_html( (string) ( (int) ( $m24['add_to_cart'] ?? 0 ) ) ); ?></div>
		</div>
		<div class="afhm-pipe-arrow">→</div>
		<div class="afhm-pipe-step">
			<div class="afhm-pipe-label"><?php echo esc_html( afhm_t( 'Checkout Views' ) ); ?></div>
			<div class="afhm-pipe-val"><?php echo esc_html( (string) ( (int) ( $m24['checkout_views'] ?? 0 ) ) ); ?></div>
		</div>
		<div class="afhm-pipe-arrow">→</div>
		<div class="afhm-pipe-step afhm-pipe-success">
			<div class="afhm-pipe-label"><?php echo esc_html( afhm_t( 'Orders + Leads' ) ); ?></div>
			<div class="afhm-pipe-val"><?php echo esc_html( (string) ( (int) ( $m24['orders_completed'] ?? 0 ) + (int) ( $m24['leads_submitted'] ?? 0 ) ) ); ?></div>
		</div>
	</div>

	<?php if ( ! empty( $ad_brake_state['paused'] ) ) : ?>
		<div class="afhm-alert-box afhm-alert-danger">
			🛑 <strong><?php echo esc_html( afhm_t( 'Ad-Spend Emergency Brake Active' ) ); ?></strong> —
			<?php echo esc_html( afhm_t( 'An emergency pause webhook was triggered for sustained critical funnel failure. It will auto-resume once critical incidents are resolved.' ) ); ?>
		</div>
	<?php endif; ?>
</div>

<div class="afhm-grid afhm-grid-2">
	<!-- Interactive 24h Timeline Chart -->
	<div class="afhm-card">
		<div class="afhm-card-header">
			<h2><?php echo esc_html( afhm_t( '24h Conversions vs Errors Timeline' ) ); ?></h2>
		</div>
		<canvas id="afhm-timeline-chart" height="210" data-series="<?php echo esc_attr( (string) wp_json_encode( $hourly_series ) ); ?>"></canvas>
	</div>

	<!-- Active Incidents -->
	<div class="afhm-card">
		<div class="afhm-card-header">
			<h2><?php echo esc_html( afhm_t( 'Active Incidents' ) ); ?></h2>
			<a href="<?php echo esc_url( admin_url( 'admin.php?page=abdelhamed-funnel-health-monitor&tab=incidents' ) ); ?>" class="afhm-link"><?php echo esc_html( afhm_t( 'View All' ) ); ?> →</a>
		</div>

		<?php if ( empty( $active_incidents ) ) : ?>
			<div class="afhm-empty-ok">
				<div class="afhm-empty-icon">✅</div>
				<strong><?php echo esc_html( afhm_t( 'Zero Active Incidents' ) ); ?></strong>
				<p><?php echo esc_html( afhm_t( 'Your checkout, forms, pixels, and server-side tracking are operating normally.' ) ); ?></p>
			</div>
		<?php else : ?>
			<div class="afhm-list">
				<?php foreach ( $active_incidents as $inc ) : ?>
					<div class="afhm-incident-row" data-incident-id="<?php echo esc_attr( (string) $inc['id'] ); ?>">
						<div class="afhm-inc-top">
							<span class="afhm-sev afhm-sev-<?php echo esc_attr( (string) $inc['severity'] ); ?>"><?php echo esc_html( strtoupper( (string) $inc['severity'] ) ); ?></span>
							<strong><?php echo esc_html( (string) $inc['title'] ); ?></strong>
						</div>
						<?php if ( ! empty( $inc['root_cause_summary'] ) ) : ?>
							<div class="afhm-root-cause">🔎 <?php echo esc_html( (string) $inc['root_cause_summary'] ); ?></div>
						<?php endif; ?>
						<div class="afhm-inc-actions">
							<span class="afhm-muted"><?php echo esc_html( (string) $inc['opened_at'] ); ?> · <?php echo esc_html( (string) $inc['module'] ); ?></span>
							<div>
								<button type="button" class="afhm-btn afhm-btn-xs" data-inc-do="acknowledge" data-id="<?php echo esc_attr( (string) $inc['id'] ); ?>"><?php echo esc_html( afhm_t( 'Acknowledge' ) ); ?></button>
								<button type="button" class="afhm-btn afhm-btn-xs afhm-btn-success" data-inc-do="resolve" data-id="<?php echo esc_attr( (string) $inc['id'] ); ?>"><?php echo esc_html( afhm_t( 'Resolve' ) ); ?></button>
							</div>
						</div>
					</div>
				<?php endforeach; ?>
			</div>
		<?php endif; ?>
	</div>
</div>

<!-- Recent Diagnostic Checks -->
<div class="afhm-card">
	<div class="afhm-card-header">
		<h2><?php echo esc_html( afhm_t( 'Recent Synthetic & Automated Checks' ) ); ?></h2>
	</div>
	<div class="afhm-table-wrap">
		<table class="afhm-table">
			<thead>
				<tr>
					<th><?php echo esc_html( afhm_t( 'Check' ) ); ?></th>
					<th><?php echo esc_html( afhm_t( 'Trigger' ) ); ?></th>
					<th><?php echo esc_html( afhm_t( 'Status' ) ); ?></th>
					<th><?php echo esc_html( afhm_t( 'Latency' ) ); ?></th>
					<th><?php echo esc_html( afhm_t( 'Summary' ) ); ?></th>
					<th><?php echo esc_html( afhm_t( 'Checked At (UTC)' ) ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php if ( empty( $recent_checks ) ) : ?>
					<tr><td colspan="6" class="afhm-muted"><?php echo esc_html( afhm_t( 'No diagnostic runs recorded yet. Click "Run Full Funnel Scan" above to run your first scan.' ) ); ?></td></tr>
				<?php else : ?>
					<?php foreach ( $recent_checks as $chk ) : ?>
						<tr>
							<td><code><?php echo esc_html( (string) $chk['check_type'] ); ?></code></td>
							<td><?php echo esc_html( (string) $chk['trigger_source'] ); ?></td>
							<td><span class="afhm-status-pill afhm-st-<?php echo esc_attr( (string) $chk['status'] ); ?>"><?php echo esc_html( strtoupper( (string) $chk['status'] ) ); ?></span></td>
							<td><?php echo esc_html( (string) $chk['duration_ms'] ); ?> ms</td>
							<td><?php echo esc_html( (string) $chk['summary'] ); ?></td>
							<td><?php echo esc_html( (string) $chk['checked_at'] ); ?></td>
						</tr>
					<?php endforeach; ?>
				<?php endif; ?>
			</tbody>
		</table>
	</div>
</div>
	<?php
} )( get_defined_vars() );
