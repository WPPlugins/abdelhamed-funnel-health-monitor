<?php
/**
 * Branded Responsive HTML Email Alert Template (Supports RTL/LTR & White-Label).
 *
 * @package AbdelhamedFunnel\Templates
 * @var array<string, mixed> $incident
 * @var string               $event_name
 * @var array<string, mixed> $wl
 * @var bool                 $is_rtl
 * @var string               $brand
 * @var string               $currency
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

( static function ( array $afhm_ctx ): void {
	$incident   = $afhm_ctx['incident'];
	$event_name = $afhm_ctx['event_name'];
	$wl         = $afhm_ctx['wl'];
	$is_rtl     = $afhm_ctx['is_rtl'];
	$brand      = $afhm_ctx['brand'];
	$currency   = $afhm_ctx['currency'];

	$dir      = $is_rtl ? 'rtl' : 'ltr';
	$align    = $is_rtl ? 'right' : 'left';
	$severity = strtolower( (string) ( $incident['severity'] ?? 'high' ) );
	$accent   = ( 'incident.resolved' === $event_name ) ? '#10b981' : match ( $severity ) {
		'critical' => '#dc2626',
		'high'     => '#ea580c',
		'warning'  => '#f59e0b',
		default    => (string) ( $wl['primary_color'] ?? '#4f46e5' ),
	};
	$site     = function_exists( 'get_bloginfo' ) ? (string) get_bloginfo( 'name' ) : 'WordPress Site';
	$dash_url = function_exists( 'admin_url' ) ? admin_url( 'admin.php?page=abdelhamed-funnel-health-monitor&tab=incidents' ) : '';
	?>
<!DOCTYPE html>
<html dir="<?php echo esc_attr( $dir ); ?>">
<head><meta charset="UTF-8"><title><?php echo esc_html( $brand ); ?></title></head>
<body style="margin:0;padding:24px;background:#f1f5f9;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Tahoma,sans-serif;direction:<?php echo esc_attr( $dir ); ?>;text-align:<?php echo esc_attr( $align ); ?>;">
	<div style="max-width:620px;margin:0 auto;background:#ffffff;border-radius:12px;overflow:hidden;border:1px solid #e2e8f0;">
		<div style="background:<?php echo esc_attr( $accent ); ?>;color:#ffffff;padding:20px 24px;">
			<div style="font-size:12px;opacity:.9;text-transform:uppercase;letter-spacing:.5px;"><?php echo esc_html( $brand ); ?> · <?php echo esc_html( strtoupper( $event_name ) ); ?></div>
			<h1 style="margin:6px 0 0;font-size:20px;line-height:1.35;color:#ffffff;"><?php echo esc_html( (string) ( $incident['title'] ?? 'Funnel Alert' ) ); ?></h1>
		</div>

		<div style="padding:24px;color:#0f172a;font-size:14px;line-height:1.65;">
			<table style="width:100%;border-collapse:collapse;margin-bottom:16px;">
				<tr>
					<td style="padding:6px 0;color:#64748b;width:140px;"><?php echo esc_html( afhm_t( 'Website' ) ); ?></td>
					<td style="padding:6px 0;font-weight:600;"><?php echo esc_html( $site ); ?></td>
				</tr>
				<tr>
					<td style="padding:6px 0;color:#64748b;"><?php echo esc_html( afhm_t( 'Severity' ) ); ?></td>
					<td style="padding:6px 0;font-weight:700;color:<?php echo esc_attr( $accent ); ?>;"><?php echo esc_html( strtoupper( $severity ) ); ?></td>
				</tr>
				<tr>
					<td style="padding:6px 0;color:#64748b;"><?php echo esc_html( afhm_t( 'Module' ) ); ?></td>
					<td style="padding:6px 0;"><code><?php echo esc_html( (string) ( $incident['module'] ?? 'general' ) ); ?></code></td>
				</tr>
				<?php if ( ! empty( $incident['affected_url'] ) ) : ?>
				<tr>
					<td style="padding:6px 0;color:#64748b;"><?php echo esc_html( afhm_t( 'Affected URL' ) ); ?></td>
					<td style="padding:6px 0;"><a href="<?php echo esc_url( (string) $incident['affected_url'] ); ?>"><?php echo esc_html( (string) $incident['affected_url'] ); ?></a></td>
				</tr>
				<?php endif; ?>
				<?php if ( (float) ( $incident['estimated_lost_revenue'] ?? 0 ) > 0 ) : ?>
				<tr>
					<td style="padding:6px 0;color:#64748b;"><?php echo esc_html( afhm_t( 'Est. Revenue at Risk' ) ); ?></td>
					<td style="padding:6px 0;font-weight:700;color:#dc2626;"><?php echo esc_html( sprintf( '%s %.2f', $currency, (float) $incident['estimated_lost_revenue'] ) ); ?></td>
				</tr>
				<?php endif; ?>
			</table>

			<div style="background:#f8fafc;border:1px solid #e2e8f0;border-radius:8px;padding:14px;margin-bottom:16px;">
				<?php echo nl2br( esc_html( (string) ( $incident['description'] ?? '' ) ) ); ?>
			</div>

			<?php if ( ! empty( $incident['root_cause_summary'] ) ) : ?>
				<div style="background:#fef3c7;border:1px solid #fde68a;border-radius:8px;padding:12px 14px;margin-bottom:16px;color:#92400e;">
					<strong>🔎 <?php echo esc_html( afhm_t( 'Suspected Root Cause' ) ); ?>:</strong>
					<?php echo esc_html( (string) $incident['root_cause_summary'] ); ?>
				</div>
			<?php endif; ?>

			<?php if ( '' !== $dash_url ) : ?>
				<p style="margin:20px 0 0;">
					<a href="<?php echo esc_url( $dash_url ); ?>" style="display:inline-block;background:<?php echo esc_attr( $accent ); ?>;color:#ffffff;text-decoration:none;padding:11px 20px;border-radius:8px;font-weight:600;">
						<?php echo esc_html( afhm_t( 'Open Command Center' ) ); ?>
					</a>
				</p>
			<?php endif; ?>
		</div>

		<div style="padding:14px 24px;background:#f8fafc;border-top:1px solid #e2e8f0;font-size:12px;color:#64748b;">
			<?php echo esc_html( ! empty( $wl['enabled'] ) && ! empty( $wl['footer_text'] ) ? (string) $wl['footer_text'] : $brand ); ?>
		</div>
	</div>
</body>
</html>
	<?php
} )( get_defined_vars() );
