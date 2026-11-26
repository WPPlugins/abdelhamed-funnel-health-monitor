<?php
/**
 * Tab 6: White-Label Agency Mode & Modular Licensing Layer.
 *
 * @package AbdelhamedFunnel\Admin\Views
 * @var array<string, mixed> $whitelabel
 * @var array<string, mixed> $license
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use AbdelhamedFunnel\Licensing\LicenseManager;

( static function ( array $afhm_ctx ): void {
	$whitelabel  = $afhm_ctx['whitelabel'];
	$license     = $afhm_ctx['license'];
	$enforcement = LicenseManager::is_enforcement_enabled();
	?>

<div class="afhm-grid afhm-grid-2">
	<!-- White-Label Agency Mode -->
	<form class="afhm-card" id="afhm-whitelabel-form">
		<div class="afhm-card-header">
			<h2>🏢 <?php echo esc_html( afhm_t( 'White-Label Agency Mode' ) ); ?></h2>
			<label class="afhm-switch">
				<input type="checkbox" name="enabled" <?php checked( ! empty( $whitelabel['enabled'] ) ); ?> />
				<span><?php echo esc_html( afhm_t( 'Enabled' ) ); ?></span>
			</label>
		</div>
		<p class="afhm-muted"><?php echo esc_html( afhm_t( 'Rebrand the entire plugin UI, Admin Bar, HTML/PDF reports, and email alerts under your agency identity.' ) ); ?></p>

		<div class="afhm-field">
			<label><?php echo esc_html( afhm_t( 'Custom Plugin Name (English)' ) ); ?></label>
			<input type="text" name="brand_name" value="<?php echo esc_attr( (string) $whitelabel['brand_name'] ); ?>" />
		</div>
		<div class="afhm-field">
			<label><?php echo esc_html( afhm_t( 'Custom Plugin Name (Arabic RTL)' ) ); ?></label>
			<input type="text" name="brand_name_ar" value="<?php echo esc_attr( (string) $whitelabel['brand_name_ar'] ); ?>" />
		</div>
		<div class="afhm-field">
			<label><?php echo esc_html( afhm_t( 'Agency / Author Name' ) ); ?></label>
			<input type="text" name="agency_name" value="<?php echo esc_attr( (string) $whitelabel['agency_name'] ); ?>" />
		</div>
		<div class="afhm-field">
			<label><?php echo esc_html( afhm_t( 'Custom Brand Logo URL' ) ); ?></label>
			<input type="url" name="logo_url" value="<?php echo esc_attr( (string) $whitelabel['logo_url'] ); ?>" placeholder="https://youragency.com/logo.png" />
		</div>
		<div class="afhm-field">
			<label><?php echo esc_html( afhm_t( 'Primary Accent Color' ) ); ?></label>
			<input type="color" name="primary_color" value="<?php echo esc_attr( (string) $whitelabel['primary_color'] ); ?>" />
		</div>
		<div class="afhm-field">
			<label><?php echo esc_html( afhm_t( 'Agency Support URL' ) ); ?></label>
			<input type="url" name="support_url" value="<?php echo esc_attr( (string) $whitelabel['support_url'] ); ?>" />
		</div>
		<div class="afhm-field">
			<label><?php echo esc_html( afhm_t( 'Custom Footer & Report Tagline' ) ); ?></label>
			<input type="text" name="footer_text" value="<?php echo esc_attr( (string) $whitelabel['footer_text'] ); ?>" />
		</div>
		<div class="afhm-check-stack">
			<label><input type="checkbox" name="hide_agency_tab" <?php checked( ! empty( $whitelabel['hide_agency_tab'] ) ); ?> /> <?php echo esc_html( afhm_t( 'Hide This Agency Tab From Clients (Restore anytime via ?afhm_unlock_agency=1)' ) ); ?></label>
		</div>

		<button type="submit" class="afhm-btn afhm-btn-primary">💾 <?php echo esc_html( afhm_t( 'Save White-Label Branding' ) ); ?></button>
	</form>

	<!-- Modular Licensing Layer -->
	<form class="afhm-card" id="afhm-license-form">
		<div class="afhm-card-header">
			<h2>🔑 <?php echo esc_html( afhm_t( 'Modular Licensing Layer' ) ); ?></h2>
			<span class="afhm-badge afhm-badge-ok">
				<?php echo esc_html( $enforcement ? strtoupper( (string) $license['status'] ) : afhm_t( 'ALL FEATURES UNLOCKED' ) ); ?>
			</span>
		</div>

		<div class="afhm-alert-box afhm-alert-info">
			<?php if ( ! $enforcement ) : ?>
				<strong><?php echo esc_html( afhm_t( 'Open Pro Mode Active:' ) ); ?></strong>
				<?php echo esc_html( afhm_t( 'All 8 modules and White-Label agency tools are 100% unlocked out of the box. When you are ready to sell Pro/Agency tiers, simply set define(\'AFHM_LICENSING_ENABLED\', true); or filter afhm_licensing_enabled.' ) ); ?>
			<?php else : ?>
				<strong><?php echo esc_html( afhm_t( 'License Enforcement Active:' ) ); ?></strong>
				<?php echo esc_html( sprintf( 'Tier: %s | Status: %s', strtoupper( (string) $license['tier'] ), strtoupper( (string) $license['status'] ) ) ); ?>
			<?php endif; ?>
		</div>

		<div class="afhm-field">
			<label><?php echo esc_html( afhm_t( 'License Provider Adapter' ) ); ?></label>
			<select name="provider">
				<option value="custom_api" <?php selected( $license['provider'], 'custom_api' ); ?>>Custom REST License API</option>
				<option value="surecart" <?php selected( $license['provider'], 'surecart' ); ?>>SureCart Licensing</option>
				<option value="edd" <?php selected( $license['provider'], 'edd' ); ?>>Easy Digital Downloads (EDD)</option>
				<option value="woocommerce" <?php selected( $license['provider'], 'woocommerce' ); ?>>WooCommerce License Manager</option>
			</select>
		</div>
		<div class="afhm-field">
			<label><?php echo esc_html( afhm_t( 'Remote Validation API URL (optional)' ) ); ?></label>
			<input type="url" name="api_url" value="<?php echo esc_attr( (string) $license['api_url'] ); ?>" placeholder="https://ahmed-abdelhamed.com/wp-json/afhm/v1/validate" />
		</div>
		<div class="afhm-field">
			<label><?php echo esc_html( afhm_t( 'License Key' ) ); ?></label>
			<input type="text" name="license_key" value="<?php echo esc_attr( (string) $license['license_key'] ); ?>" placeholder="AFHM-XXXX-XXXX-XXXX" />
		</div>

		<div class="afhm-btn-row">
			<button type="submit" class="afhm-btn afhm-btn-primary" data-lic-do="activate">✅ <?php echo esc_html( afhm_t( 'Save / Activate License' ) ); ?></button>
			<button type="button" class="afhm-btn afhm-btn-danger" id="afhm-btn-deactivate-license"><?php echo esc_html( afhm_t( 'Deactivate' ) ); ?></button>
		</div>
	</form>
</div>
	<?php
} )( get_defined_vars() );
