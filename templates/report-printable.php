<?php
/**
 * Print-to-PDF / Branded Client SLA Executive Report Template (White-Label + RTL/LTR).
 *
 * @package AbdelhamedFunnel\Templates
 * @var array<string, mixed> $report
 * @var array<string, mixed> $wl
 * @var string               $brand
 * @var bool                 $is_rtl
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

( static function ( array $afhm_ctx ): void {
	$report = $afhm_ctx['report'];
	$wl     = $afhm_ctx['wl'];
	$brand  = $afhm_ctx['brand'];
	$is_rtl = $afhm_ctx['is_rtl'];

	$dir    = $is_rtl ? 'rtl' : 'ltr';
	$accent = ! empty( $wl['enabled'] ) && ! empty( $wl['primary_color'] ) ? (string) $wl['primary_color'] : '#4f46e5';
	$site   = (string) get_bloginfo( 'name' );
	?>
<!DOCTYPE html>
<html dir="<?php echo esc_attr( $dir ); ?>">
<head>
<meta charset="UTF-8">
<title><?php echo esc_html( $brand . ' — ' . $site . ' SLA Report' ); ?></title>
<style>
	body { font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Tahoma, sans-serif; color:#0f172a; background:#f8fafc; margin:0; padding:32px; direction:<?php echo esc_attr( $dir ); ?>; }
	.sheet { max-width:920px; margin:0 auto; background:#fff; border-radius:14px; border:1px solid #e2e8f0; padding:36px; }
	.top { display:flex; justify-content:space-between; align-items:center; border-bottom:3px solid <?php echo esc_attr( $accent ); ?>; padding-bottom:20px; margin-bottom:26px; }
	.brand { font-size:24px; font-weight:800; color:<?php echo esc_attr( $accent ); ?>; }
	.meta { color:#64748b; font-size:13px; }
	.kpis { display:grid; grid-template-columns:repeat(4, 1fr); gap:14px; margin-bottom:26px; }
	.kpi { background:#f8fafc; border:1px solid #e2e8f0; border-radius:10px; padding:16px; }
	.kpi-label { font-size:12px; color:#64748b; margin-bottom:6px; }
	.kpi-val { font-size:24px; font-weight:800; }
	h2 { font-size:16px; margin:24px 0 12px; color:#1e293b; }
	table { width:100%; border-collapse:collapse; font-size:13px; }
	th, td { padding:10px 12px; border-bottom:1px solid #e2e8f0; text-align:<?php echo $is_rtl ? 'right' : 'left'; ?>; }
	th { background:#f8fafc; color:#475569; font-weight:700; }
	.print-btn { background:<?php echo esc_attr( $accent ); ?>; color:#fff; border:none; padding:10px 18px; border-radius:8px; cursor:pointer; font-weight:600; }
	.foot { margin-top:30px; padding-top:16px; border-top:1px solid #e2e8f0; font-size:12px; color:#64748b; display:flex; justify-content:space-between; }
	@media print { body { background:#fff; padding:0; } .sheet { border:none; padding:10px; } .no-print { display:none !important; } }
</style>
</head>
<body>
<div class="sheet">
	<div class="top">
		<div>
			<?php if ( ! empty( $wl['enabled'] ) && ! empty( $wl['logo_url'] ) ) : ?>
				<img src="<?php echo esc_url( (string) $wl['logo_url'] ); ?>" alt="" style="max-height:42px;margin-bottom:8px;" />
			<?php endif; ?>
			<div class="brand"><?php echo esc_html( $brand ); ?></div>
			<div class="meta"><?php echo esc_html( $site ); ?> · <?php echo esc_html( home_url( '/' ) ); ?></div>
		</div>
		<div style="text-align:<?php echo $is_rtl ? 'left' : 'right'; ?>;">
			<div style="font-weight:700;"><?php echo esc_html( sprintf( '%d-Day Funnel Health & SLA Report', (int) $report['days'] ) ); ?></div>
			<div class="meta"><?php echo esc_html( $report['period_start'] . ' → ' . $report['period_end'] ); ?></div>
			<button class="print-btn no-print" style="margin-top:10px;" onclick="window.print()">🖨️ <?php echo esc_html( afhm_t( 'Print / Save PDF' ) ); ?></button>
		</div>
	</div>

	<div class="kpis">
		<div class="kpi">
			<div class="kpi-label"><?php echo esc_html( afhm_t( 'Current Health Score' ) ); ?></div>
			<div class="kpi-val" style="color:<?php echo esc_attr( (string) $report['health']['color'] ); ?>;"><?php echo esc_html( (string) $report['health']['score'] ); ?>/100</div>
		</div>
		<div class="kpi">
			<div class="kpi-label"><?php echo esc_html( afhm_t( 'Funnel Uptime SLA' ) ); ?></div>
			<div class="kpi-val" style="color:#10b981;"><?php echo esc_html( (string) $report['uptime_pct'] ); ?>%</div>
		</div>
		<div class="kpi">
			<div class="kpi-label"><?php echo esc_html( afhm_t( 'Incidents Caught' ) ); ?></div>
			<div class="kpi-val"><?php echo esc_html( (string) $report['incident_total'] ); ?></div>
		</div>
		<div class="kpi">
			<div class="kpi-label"><?php echo esc_html( afhm_t( 'Est. Revenue Protected' ) ); ?></div>
			<div class="kpi-val"><?php echo esc_html( sprintf( '%s %.2f', $report['currency'], (float) $report['revenue_at_risk'] ) ); ?></div>
		</div>
	</div>

	<h2><?php echo esc_html( afhm_t( 'Conversion Funnel Metrics Summary' ) ); ?></h2>
	<table>
		<thead>
			<tr>
				<th><?php echo esc_html( afhm_t( 'Paid Visits' ) ); ?></th>
				<th><?php echo esc_html( afhm_t( 'Funnel Views' ) ); ?></th>
				<th><?php echo esc_html( afhm_t( 'Add to Cart' ) ); ?></th>
				<th><?php echo esc_html( afhm_t( 'Checkout Views' ) ); ?></th>
				<th><?php echo esc_html( afhm_t( 'Orders Completed' ) ); ?></th>
				<th><?php echo esc_html( afhm_t( 'Leads Submitted' ) ); ?></th>
				<th><?php echo esc_html( afhm_t( 'Revenue Tracked' ) ); ?></th>
			</tr>
		</thead>
		<tbody>
			<tr>
				<td><?php echo esc_html( (string) (int) ( $report['metrics']['paid_visits'] ?? 0 ) ); ?></td>
				<td><?php echo esc_html( (string) (int) ( $report['metrics']['funnel_views'] ?? 0 ) ); ?></td>
				<td><?php echo esc_html( (string) (int) ( $report['metrics']['add_to_cart'] ?? 0 ) ); ?></td>
				<td><?php echo esc_html( (string) (int) ( $report['metrics']['checkout_views'] ?? 0 ) ); ?></td>
				<td><?php echo esc_html( (string) (int) ( $report['metrics']['orders_completed'] ?? 0 ) ); ?></td>
				<td><?php echo esc_html( (string) (int) ( $report['metrics']['leads_submitted'] ?? 0 ) ); ?></td>
				<td><strong><?php echo esc_html( sprintf( '%s %.2f', $report['currency'], (float) ( $report['metrics']['revenue'] ?? 0 ) ) ); ?></strong></td>
			</tr>
		</tbody>
	</table>

	<h2><?php echo esc_html( afhm_t( 'Incident History During Period' ) ); ?></h2>
	<table>
		<thead>
			<tr>
				<th><?php echo esc_html( afhm_t( 'Severity' ) ); ?></th>
				<th><?php echo esc_html( afhm_t( 'Incident' ) ); ?></th>
				<th><?php echo esc_html( afhm_t( 'Root Cause' ) ); ?></th>
				<th><?php echo esc_html( afhm_t( 'Status' ) ); ?></th>
				<th><?php echo esc_html( afhm_t( 'Opened' ) ); ?></th>
			</tr>
		</thead>
		<tbody>
			<?php if ( empty( $report['incidents'] ) ) : ?>
				<tr><td colspan="5"><?php echo esc_html( afhm_t( 'Zero funnel incidents during this reporting window.' ) ); ?></td></tr>
			<?php else : ?>
				<?php foreach ( $report['incidents'] as $inc ) : ?>
					<tr>
						<td><strong><?php echo esc_html( strtoupper( (string) $inc['severity'] ) ); ?></strong></td>
						<td><?php echo esc_html( (string) $inc['title'] ); ?></td>
						<td><?php echo esc_html( (string) ( $inc['root_cause_summary'] ?: '—' ) ); ?></td>
						<td><?php echo esc_html( strtoupper( (string) $inc['status'] ) ); ?></td>
						<td><?php echo esc_html( (string) $inc['opened_at'] ); ?></td>
					</tr>
				<?php endforeach; ?>
			<?php endif; ?>
		</tbody>
	</table>

	<div class="foot">
		<span><?php echo esc_html( ! empty( $wl['enabled'] ) && ! empty( $wl['footer_text'] ) ? (string) $wl['footer_text'] : $brand ); ?></span>
		<span><?php echo esc_html( afhm_t( 'Generated' ) . ': ' . (string) $report['generated_at'] ); ?></span>
	</div>
</div>
</body>
</html>
	<?php
} )( get_defined_vars() );
