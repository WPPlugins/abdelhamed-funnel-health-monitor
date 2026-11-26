<?php
/**
 * Modular Licensing Layer (All Features Unlocked by Default when AFHM_LICENSING_ENABLED = false).
 *
 * Ready to connect to SureCart, Easy Digital Downloads (EDD), WooCommerce License Manager,
 * Freemius, or a custom license verification REST endpoint when you decide to monetize tiers.
 *
 * @package AbdelhamedFunnel\Licensing
 */

declare(strict_types=1);

namespace AbdelhamedFunnel\Licensing;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class LicenseManager {

	public const OPTION_KEY = 'afhm_license_data';

	/**
	 * Check whether license enforcement is enabled.
	 */
	public static function is_enforcement_enabled(): bool {
		return (bool) apply_filters( 'afhm_licensing_enabled', ( defined( 'AFHM_LICENSING_ENABLED' ) && AFHM_LICENSING_ENABLED ) );
	}

	/**
	 * Get stored license state.
	 *
	 * @return array<string, mixed>
	 */
	public static function get_data(): array {
		$defaults = array(
			'license_key' => '',
			'status'      => self::is_enforcement_enabled() ? 'inactive' : 'unlocked',
			'tier'        => 'agency', // free | pro | agency
			'provider'    => 'custom_api', // custom_api | edd | surecart | woocommerce
			'api_url'     => '',
			'expires_at'  => '',
			'site_limit'  => 100,
			'last_check'  => '',
		);

		$saved = function_exists( 'get_option' ) ? get_option( self::OPTION_KEY, array() ) : array();
		return array_merge( $defaults, is_array( $saved ) ? $saved : array() );
	}

	/**
	 * Check if a given feature tier is unlocked.
	 *
	 * @param string $feature Feature slug (e.g. 'whitelabel', 'ad_brake', 'whatsapp', 'anomaly').
	 */
	public static function can_use( string $feature ): bool {
		if ( ! self::is_enforcement_enabled() ) {
			return true;
		}

		$data = self::get_data();
		if ( ! in_array( $data['status'], array( 'active', 'unlocked', 'grace' ), true ) ) {
			return in_array( $feature, self::free_features(), true );
		}

		$tier = (string) ( $data['tier'] ?? 'free' );
		if ( 'agency' === $tier ) {
			return true;
		}

		if ( 'pro' === $tier ) {
			return 'whitelabel' !== $feature;
		}

		return in_array( $feature, self::free_features(), true );
	}

	/**
	 * Feature slugs included in the Free tier when licensing enforcement is turned on.
	 *
	 * @return array<int, string>
	 */
	public static function free_features(): array {
		return array(
			'basic_telemetry',
			'cache_nonce_check',
			'email_failure_vault',
			'email_alerts',
			'manual_zero_orders',
			'basic_dashboard',
		);
	}

	/**
	 * Activate a license key against configured provider endpoint (or local validation hook).
	 *
	 * @param string $key      License key.
	 * @param string $provider Provider slug.
	 * @param string $api_url  Optional verification server URL.
	 * @return array{ok: bool, message: string, data: array<string, mixed>}
	 */
	public static function activate( string $key, string $provider = 'custom_api', string $api_url = '' ): array {
		$key      = sanitize_text_field( trim( $key ) );
		$provider = sanitize_key( $provider );
		$api_url  = esc_url_raw( trim( $api_url ) );

		if ( '' === $key ) {
			return array(
				'ok'      => false,
				'message' => afhm_t( 'Please enter a valid license key.' ),
				'data'    => self::get_data(),
			);
		}

		// Allow third-party adapter override via filter.
		$custom_result = apply_filters( 'afhm_activate_license', null, $key, $provider, $api_url );
		if ( is_array( $custom_result ) ) {
			if ( ! empty( $custom_result['ok'] ) && is_array( $custom_result['data'] ?? null ) ) {
				update_option( self::OPTION_KEY, $custom_result['data'], false );
			}
			return $custom_result;
		}

		// If remote API URL is configured, validate via REST POST.
		if ( '' !== $api_url ) {
			$response = wp_remote_post(
				$api_url,
				array(
					'timeout' => 15,
					'headers' => array( 'Content-Type' => 'application/json' ),
					'body'    => wp_json_encode(
						array(
							'action'      => 'activate',
							'provider'    => $provider,
							'license_key' => $key,
							'site_url'    => home_url( '/' ),
							'plugin'      => 'abdelhamed-funnel-health-monitor',
							'version'     => AFHM_VERSION,
						)
					),
				)
			);

			if ( is_wp_error( $response ) ) {
				return array(
					'ok'      => false,
					'message' => $response->get_error_message(),
					'data'    => self::get_data(),
				);
			}

			$code = (int) wp_remote_retrieve_response_code( $response );
			$body = json_decode( (string) wp_remote_retrieve_body( $response ), true );

			if ( $code >= 200 && $code < 300 && is_array( $body ) && ! empty( $body['valid'] ) ) {
				$new_data = array(
					'license_key' => $key,
					'status'      => 'active',
					'tier'        => sanitize_key( (string) ( $body['tier'] ?? 'pro' ) ),
					'provider'    => $provider,
					'api_url'     => $api_url,
					'expires_at'  => sanitize_text_field( (string) ( $body['expires_at'] ?? '' ) ),
					'site_limit'  => max( 1, (int) ( $body['site_limit'] ?? 1 ) ),
					'last_check'  => current_time( 'mysql', true ),
				);
				update_option( self::OPTION_KEY, $new_data, false );
				return array(
					'ok'      => true,
					'message' => afhm_t( 'License activated successfully.' ),
					'data'    => $new_data,
				);
			}

			return array(
				'ok'      => false,
				'message' => is_array( $body ) && ! empty( $body['message'] ) ? sanitize_text_field( (string) $body['message'] ) : afhm_t( 'License validation failed.' ),
				'data'    => self::get_data(),
			);
		}

		// Local format activation when enforcement is off or no remote API URL is bound yet.
		$new_data = array(
			'license_key' => $key,
			'status'      => self::is_enforcement_enabled() ? 'inactive' : 'unlocked',
			'tier'        => 'agency',
			'provider'    => $provider,
			'api_url'     => $api_url,
			'expires_at'  => '',
			'site_limit'  => 100,
			'last_check'  => current_time( 'mysql', true ),
		);
		update_option( self::OPTION_KEY, $new_data, false );

		return array(
			'ok'      => true,
			'message' => self::is_enforcement_enabled()
				? afhm_t( 'Configure a License Server API URL to validate remotely.' )
				: afhm_t( 'License key saved. Licensing enforcement is currently disabled — all features are unlocked.' ),
			'data'    => $new_data,
		);
	}

	/**
	 * Deactivate stored license.
	 */
	public static function deactivate(): void {
		$data                = self::get_data();
		$data['license_key'] = '';
		$data['status']      = self::is_enforcement_enabled() ? 'inactive' : 'unlocked';
		$data['last_check']  = current_time( 'mysql', true );
		update_option( self::OPTION_KEY, $data, false );
	}
}
