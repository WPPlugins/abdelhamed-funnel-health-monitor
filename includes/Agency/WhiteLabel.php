<?php
/**
 * White-Label Agency Mode: Custom Branding, Accent Color, Support Links & Client Tab Hiding.
 *
 * @package AbdelhamedFunnel\Agency
 */

declare(strict_types=1);

namespace AbdelhamedFunnel\Agency;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WhiteLabel {

	public const OPTION_KEY = 'afhm_whitelabel';

	/**
	 * Cached white-label config.
	 *
	 * @var array<string, mixed>|null
	 */
	private static ?array $cache = null;

	/**
	 * Default white-label settings.
	 *
	 * @return array<string, mixed>
	 */
	public static function defaults(): array {
		return array(
			'enabled'            => false,
			'brand_name'         => 'Abdelhamed Funnel Health Monitor',
			'brand_name_ar'      => 'مراقب صحة التحويل',
			'agency_name'        => 'Ahmed Abdelhamed (أحمد عبدالحميد)',
			'logo_url'           => '',
			'primary_color'      => '#4f46e5',
			'support_url'        => 'https://ahmed-abdelhamed.com/funnel-health-monitor',
			'footer_text'        => 'Abdelhamed Funnel Health Monitor — Developed by Ahmed Abdelhamed',
			'hide_agency_tab'    => false,
			'hide_license_tab'   => false,
		);
	}

	/**
	 * Get merged white-label configuration.
	 *
	 * @return array<string, mixed>
	 */
	public static function get_all(): array {
		if ( null === self::$cache ) {
			$saved       = function_exists( 'get_option' ) ? get_option( self::OPTION_KEY, array() ) : array();
			$saved       = is_array( $saved ) ? $saved : array();
			self::$cache = array_merge( self::defaults(), $saved );
		}

		return self::$cache;
	}

	/**
	 * Update white-label settings cleanly.
	 *
	 * @param array<string, mixed> $input Raw form values.
	 * @return array<string, mixed>
	 */
	public static function update( array $input ): array {
		$current = self::get_all();
		$clean   = array(
			'enabled'            => filter_var( $input['enabled'] ?? $current['enabled'], FILTER_VALIDATE_BOOLEAN ),
			'brand_name'         => sanitize_text_field( (string) ( $input['brand_name'] ?? $current['brand_name'] ) ) ?: 'Abdelhamed Funnel Health Monitor',
			'brand_name_ar'      => sanitize_text_field( (string) ( $input['brand_name_ar'] ?? $current['brand_name_ar'] ) ) ?: 'مراقب صحة التحويل',
			'agency_name'        => sanitize_text_field( (string) ( $input['agency_name'] ?? $current['agency_name'] ) ),
			'logo_url'           => esc_url_raw( (string) ( $input['logo_url'] ?? $current['logo_url'] ) ),
			'primary_color'      => sanitize_hex_color( (string) ( $input['primary_color'] ?? $current['primary_color'] ) ) ?: '#4f46e5',
			'support_url'        => esc_url_raw( (string) ( $input['support_url'] ?? $current['support_url'] ) ),
			'footer_text'        => sanitize_text_field( (string) ( $input['footer_text'] ?? $current['footer_text'] ) ),
			'hide_agency_tab'    => filter_var( $input['hide_agency_tab'] ?? $current['hide_agency_tab'], FILTER_VALIDATE_BOOLEAN ),
			'hide_license_tab'   => filter_var( $input['hide_license_tab'] ?? $current['hide_license_tab'], FILTER_VALIDATE_BOOLEAN ),
		);

		update_option( self::OPTION_KEY, $clean, false );
		self::$cache = $clean;

		return $clean;
	}

	/**
	 * Get active display name respecting locale and white-label state.
	 */
	public static function brand_name(): string {
		$wl = self::get_all();
		if ( ! empty( $wl['enabled'] ) ) {
			return \AbdelhamedFunnel\Core\I18n::is_rtl() && ! empty( $wl['brand_name_ar'] )
				? (string) $wl['brand_name_ar']
				: (string) $wl['brand_name'];
		}

		return \AbdelhamedFunnel\Core\I18n::is_rtl() ? 'مراقب صحة التحويل' : 'Abdelhamed Funnel Health Monitor';
	}

	/**
	 * Whether the White-Label / Agency settings tab should be visible.
	 * Can always be force-revealed by defining AFHM_SHOW_AGENCY_TAB or ?afhm_unlock_agency=1.
	 */
	public static function is_agency_tab_visible(): bool {
		if ( defined( 'AFHM_SHOW_AGENCY_TAB' ) && AFHM_SHOW_AGENCY_TAB ) {
			return true;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( isset( $_GET['afhm_unlock_agency'] ) && '1' === sanitize_text_field( wp_unslash( (string) $_GET['afhm_unlock_agency'] ) ) ) {
			return true;
		}

		$wl = self::get_all();
		return empty( $wl['enabled'] ) || empty( $wl['hide_agency_tab'] );
	}
}
