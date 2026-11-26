<?php
/**
 * Plugin Name:       Abdelhamed Funnel Health Monitor
 * Plugin URI:        https://ahmed-abdelhamed.com/funnel-health-monitor
 * Description:       100% standalone WooCommerce checkout, lead form, pixel/CAPI, and conversion drop monitor with real-user telemetry, Ghost Checkout tests, Failed Email Vault, and instant multi-channel alerts.
 * Version:           1.0.0
 * Requires at least: 6.4
 * Requires PHP:      8.0
 * Author:            Ahmed Abdelhamed
 * Author URI:        https://ahmed-abdelhamed.com/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       abdelhamed-funnel-health-monitor
 * WC requires at least: 8.0
 * WC tested up to:   9.8
 *
 * @package AbdelhamedFunnel
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'AFHM_VERSION', '1.0.0' );
define( 'AFHM_DB_VERSION', '1.0.0' );
define( 'AFHM_FILE', __FILE__ );
define( 'AFHM_DIR', plugin_dir_path( __FILE__ ) );
define( 'AFHM_URL', plugin_dir_url( __FILE__ ) );
define( 'AFHM_BASENAME', plugin_basename( __FILE__ ) );
define( 'AFHM_TEXT_DOMAIN', 'abdelhamed-funnel-health-monitor' );

if ( ! defined( 'AFHM_LICENSING_ENABLED' ) ) {
	define( 'AFHM_LICENSING_ENABLED', false );
}

/**
 * PSR-4 Autoloader for AbdelhamedFunnel namespace.
 */
spl_autoload_register(
	static function ( string $class ): void {
		$prefix = 'AbdelhamedFunnel\\';
		$len    = strlen( $prefix );

		if ( strncmp( $prefix, $class, $len ) !== 0 ) {
			return;
		}

		$relative = substr( $class, $len );
		$file     = AFHM_DIR . 'includes/' . str_replace( '\\', '/', $relative ) . '.php';

		if ( is_readable( $file ) ) {
			require_once $file;
		}
	}
);

/**
 * Global bilingual translation helper (English default + built-in Arabic RTL dictionary).
 *
 * @param string $text English source string.
 * @return string
 */
function afhm_t( string $text ): string {
	return \AbdelhamedFunnel\Core\I18n::translate( $text );
}

/**
 * Declare WooCommerce High-Performance Order Storage (HPOS) & Cart/Checkout Blocks compatibility.
 */
add_action(
	'before_woocommerce_init',
	static function (): void {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', AFHM_FILE, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', AFHM_FILE, true );
		}
	}
);

/**
 * Activation hook: create tables, initialize default settings, schedule checks.
 */
register_activation_hook(
	AFHM_FILE,
	static function (): void {
		\AbdelhamedFunnel\Core\Database::install();
		\AbdelhamedFunnel\Core\Settings::ensure_defaults();
		\AbdelhamedFunnel\Core\Scheduler::schedule_all();
		set_transient( 'afhm_activation_redirect', 1, 60 );
	}
);

/**
 * Deactivation hook: unschedule cron events cleanly.
 */
register_deactivation_hook(
	AFHM_FILE,
	static function (): void {
		\AbdelhamedFunnel\Core\Scheduler::unschedule_all();
	}
);

/**
 * Boot the plugin once WordPress plugins are loaded.
 */
add_action(
	'plugins_loaded',
	static function (): void {
		\AbdelhamedFunnel\Core\Plugin::instance()->boot();
	},
	15
);
