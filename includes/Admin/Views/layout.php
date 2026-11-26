<?php
/**
 * Main Admin Layout Shell (Header, Health Pill, Navigation Tabs & Tab Router).
 *
 * @package AbdelhamedFunnel\Admin\Views
 * @var string               $tab
 * @var array<string, mixed> $settings
 * @var array<string, mixed> $whitelabel
 * @var array<string, mixed> $license
 * @var array<string, mixed> $health
 * @var bool                 $is_rtl
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use AbdelhamedFunnel\Agency\WhiteLabel;

( static function ( array $afhm_ctx ): void {
	$tab         = $afhm_ctx['tab'];
	$settings    = $afhm_ctx['settings'];
	$whitelabel  = $afhm_ctx['whitelabel'];
	$license     = $afhm_ctx['license'];
	$health      = $afhm_ctx['health'];
	$is_rtl      = $afhm_ctx['is_rtl'];
	$brand       = WhiteLabel::brand_name();
	$theme_class = ( 'dark' === ( $settings['general']['theme_mode'] ?? 'light' ) ) ? 'afhm-dark' : '';
	$dir_attr    = $is_rtl ? 'rtl' : 'ltr';
	$tabs        = array(
		'dashboard' => array( 'icon' => '📊', 'label' => afhm_t( 'Command Center' ) ),
		'incidents' => array( 'icon' => '🚨', 'label' => afhm_t( 'Incidents & Diagnostics' ) ),
		'monitors'  => array( 'icon' => '🛡️', 'label' => afhm_t( 'Monitors Hub' ) ),
		'alerts'    => array( 'icon' => '🔔', 'label' => afhm_t( 'Alerts & Automation' ) ),
		'reports'   => array( 'icon' => '📄', 'label' => afhm_t( 'Reports & SLA' ) ),
	);
	if ( WhiteLabel::is_agency_tab_visible() ) {
		$tabs['agency'] = array( 'icon' => '🏢', 'label' => afhm_t( 'Agency & License' ) );
	}
	$tabs['tools'] = array( 'icon' => '⚙️', 'label' => afhm_t( 'Tools & System' ) );
	?>
<div class="wrap afhm-app <?php echo esc_attr( $theme_class ); ?>" dir="<?php echo esc_attr( $dir_attr ); ?>">
	<header class="afhm-topbar">
		<div class="afhm-brand-wrap">
			<?php if ( ! empty( $whitelabel['enabled'] ) && ! empty( $whitelabel['logo_url'] ) ) : ?>
				<img src="<?php echo esc_url( (string) $whitelabel['logo_url'] ); ?>" alt="" class="afhm-brand-logo" />
			<?php else : ?>
				<div class="afhm-brand-icon">🛡️</div>
			<?php endif; ?>
			<div>
				<h1 class="afhm-brand-title"><?php echo esc_html( $brand ); ?> <span class="afhm-ver">v<?php echo esc_html( AFHM_VERSION ); ?></span></h1>
				<p class="afhm-brand-sub"><?php echo esc_html( afhm_t( 'Funnel, Checkout, Forms, Pixels/CAPI & Conversion Health Sentinel' ) ); ?></p>
			</div>
		</div>

		<div class="afhm-topbar-actions">
			<span class="afhm-pill" style="background: <?php echo esc_attr( (string) $health['color'] ); ?>18; color: <?php echo esc_attr( (string) $health['color'] ); ?>; border-color: <?php echo esc_attr( (string) $health['color'] ); ?>55;">
				<span class="afhm-dot" style="background:<?php echo esc_attr( (string) $health['color'] ); ?>;"></span>
				<?php echo esc_html( afhm_t( 'Health Score' ) ); ?>: <strong><?php echo esc_html( (string) $health['score'] ); ?>/100</strong>
			</span>

			<button type="button" class="afhm-btn afhm-btn-primary" id="afhm-btn-full-scan">
				⚡ <?php echo esc_html( afhm_t( 'Run Full Funnel Scan' ) ); ?>
			</button>
		</div>
	</header>

	<nav class="afhm-nav" aria-label="Abdelhamed Funnel Health Monitor Navigation">
		<?php foreach ( $tabs as $slug => $meta ) : ?>
			<a href="<?php echo esc_url( admin_url( 'admin.php?page=abdelhamed-funnel-health-monitor&tab=' . $slug ) ); ?>"
			   class="afhm-nav-item <?php echo $tab === $slug ? 'is-active' : ''; ?>">
				<span><?php echo esc_html( $meta['icon'] ); ?></span>
				<span><?php echo esc_html( $meta['label'] ); ?></span>
				<?php if ( 'incidents' === $slug && ! empty( $health['active_total'] ) ) : ?>
					<span class="afhm-nav-badge"><?php echo esc_html( (string) $health['active_total'] ); ?></span>
				<?php endif; ?>
			</a>
		<?php endforeach; ?>
	</nav>

	<div id="afhm-toast-area" class="afhm-toast-area"></div>
	<div id="afhm-scan-banner" class="afhm-card afhm-scan-banner" style="display:none;"></div>

	<main class="afhm-main">
		<?php
		$view_file = AFHM_DIR . 'includes/Admin/Views/tab-' . $tab . '.php';
		if ( is_readable( $view_file ) ) {
			require $view_file;
		}
		?>
	</main>

	<footer class="afhm-footer">
		<?php if ( ! empty( $whitelabel['enabled'] ) && ! empty( $whitelabel['footer_text'] ) ) : ?>
			<span><?php echo esc_html( (string) $whitelabel['footer_text'] ); ?></span>
		<?php else : ?>
			<span>
				<?php echo esc_html( $brand ); ?> ·
				<?php echo esc_html( afhm_t( 'Built by' ) ); ?>
				<a href="https://ahmed-abdelhamed.com/" target="_blank" rel="noopener noreferrer"><?php echo esc_html( $is_rtl ? 'أحمد عبدالحميد' : 'Ahmed Abdelhamed' ); ?></a>
			</span>
		<?php endif; ?>
		<?php if ( ! empty( $whitelabel['support_url'] ) ) : ?>
			<a href="<?php echo esc_url( (string) $whitelabel['support_url'] ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html( afhm_t( 'Support & Docs' ) ); ?></a>
		<?php endif; ?>
	</footer>
</div>
	<?php
} )( get_defined_vars() );
