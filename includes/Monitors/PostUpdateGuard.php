<?php
/**
 * Post-Update Guard, Site Change Audit Logger (for Root-Cause Blame) & PHP Fatal Shutdown Catcher.
 *
 * @package AbdelhamedFunnel\Monitors
 */

declare(strict_types=1);

namespace AbdelhamedFunnel\Monitors;

use AbdelhamedFunnel\Core\Database;
use AbdelhamedFunnel\Core\IncidentManager;
use AbdelhamedFunnel\Core\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class PostUpdateGuard {

	/**
	 * Register WordPress lifecycle hooks & PHP fatal shutdown listener.
	 */
	public static function init(): void {
		if ( ! Settings::get( 'guard.enabled', true ) ) {
			return;
		}

		if ( Settings::get( 'guard.log_site_changes', true ) ) {
			add_action( 'upgrader_process_complete', array( __CLASS__, 'on_upgrader_complete' ), 20, 2 );
			add_action( 'activated_plugin', array( __CLASS__, 'on_plugin_activated' ), 20, 1 );
			add_action( 'deactivated_plugin', array( __CLASS__, 'on_plugin_deactivated' ), 20, 1 );
			add_action( 'switch_theme', array( __CLASS__, 'on_theme_switched' ), 20, 3 );
			add_action( 'update_option', array( __CLASS__, 'on_critical_option_updated' ), 20, 3 );
		}

		add_action( 'afhm_cron_post_update_smoke', array( __CLASS__, 'run_post_update_smoke_test' ), 10, 1 );

		if ( Settings::get( 'guard.capture_fatal_errors', true ) ) {
			register_shutdown_function( array( __CLASS__, 'on_php_shutdown' ) );
		}
	}

	/**
	 * Log plugin / theme / core updates and schedule automatic Post-Update Smoke Test.
	 *
	 * @param mixed                $upgrader WP_Upgrader instance.
	 * @param array<string, mixed> $options  Upgrade context.
	 */
	public static function on_upgrader_complete( $upgrader, array $options ): void {
		$type   = sanitize_key( (string) ( $options['type'] ?? '' ) );
		$action = sanitize_key( (string) ( $options['action'] ?? '' ) );
		if ( 'update' !== $action && 'install' !== $action ) {
			return;
		}

		$snapshot = get_option( 'afhm_known_plugins_snapshot', array() );
		$snapshot = is_array( $snapshot ) ? $snapshot : array();

		if ( 'plugin' === $type ) {
			$plugins = (array) ( $options['plugins'] ?? ( ! empty( $options['plugin'] ) ? array( $options['plugin'] ) : array() ) );
			if ( ! function_exists( 'get_plugins' ) ) {
				require_once ABSPATH . 'wp-admin/includes/plugin.php';
			}
			$all = function_exists( 'get_plugins' ) ? get_plugins() : array();

			foreach ( $plugins as $plugin_file ) {
				$plugin_file = (string) $plugin_file;
				$slug        = dirname( $plugin_file );
				if ( '.' === $slug ) {
					$slug = basename( $plugin_file, '.php' );
				}
				$name    = (string) ( $all[ $plugin_file ]['Name'] ?? $slug );
				$new_ver = (string) ( $all[ $plugin_file ]['Version'] ?? '' );
				$old_ver = (string) ( $snapshot[ $plugin_file ] ?? '' );

				self::record_change( 'plugin_' . $action, $slug, $name, $old_ver, $new_ver );
				$snapshot[ $plugin_file ] = $new_ver;
			}
			update_option( 'afhm_known_plugins_snapshot', $snapshot, false );
		} elseif ( 'theme' === $type ) {
			$themes = (array) ( $options['themes'] ?? ( ! empty( $options['theme'] ) ? array( $options['theme'] ) : array() ) );
			foreach ( $themes as $slug ) {
				$theme = wp_get_theme( (string) $slug );
				self::record_change( 'theme_' . $action, (string) $slug, (string) $theme->get( 'Name' ), '', (string) $theme->get( 'Version' ) );
			}
		} elseif ( 'core' === $type ) {
			global $wp_version;
			self::record_change( 'core_update', 'wordpress-core', 'WordPress Core', '', (string) $wp_version );
		}

		self::schedule_post_update_smoke( $type . '_' . $action );
	}

	/**
	 * Log plugin activation & trigger smoke check.
	 */
	public static function on_plugin_activated( string $plugin_file ): void {
		$slug = dirname( $plugin_file );
		if ( '.' === $slug ) {
			$slug = basename( $plugin_file, '.php' );
		}
		if ( 'abdelhamed-funnel-health-monitor' === $slug ) {
			return;
		}
		self::record_change( 'plugin_activated', $slug, $slug );
		self::schedule_post_update_smoke( 'plugin_activated:' . $slug );
	}

	/**
	 * Log plugin deactivation & trigger smoke check.
	 */
	public static function on_plugin_deactivated( string $plugin_file ): void {
		$slug = dirname( $plugin_file );
		if ( '.' === $slug ) {
			$slug = basename( $plugin_file, '.php' );
		}
		if ( 'abdelhamed-funnel-health-monitor' === $slug ) {
			return;
		}
		self::record_change( 'plugin_deactivated', $slug, $slug );
		self::schedule_post_update_smoke( 'plugin_deactivated:' . $slug );
	}

	/**
	 * Log theme switch & trigger smoke check.
	 *
	 * @param string    $new_name  New theme name.
	 * @param \WP_Theme $new_theme New theme object.
	 * @param \WP_Theme $old_theme Old theme object.
	 */
	public static function on_theme_switched( string $new_name, $new_theme, $old_theme ): void {
		$old_name = is_object( $old_theme ) && method_exists( $old_theme, 'get' ) ? (string) $old_theme->get( 'Name' ) : '';
		$slug     = is_object( $new_theme ) && method_exists( $new_theme, 'get_stylesheet' ) ? (string) $new_theme->get_stylesheet() : sanitize_key( $new_name );
		self::record_change( 'theme_switched', $slug, $new_name, $old_name, '' );
		self::schedule_post_update_smoke( 'theme_switched:' . $slug );
	}

	/**
	 * Log WooCommerce payment gateway / checkout setting changes.
	 *
	 * @param string $option Option name.
	 * @param mixed  $old    Previous value.
	 * @param mixed  $new    New value.
	 */
	public static function on_critical_option_updated( string $option, $old, $new ): void {
		if ( ! preg_match( '/^woocommerce_(.*)_settings$/', $option, $m ) && ! in_array( $option, array( 'woocommerce_checkout_page_id', 'woocommerce_cart_page_id', 'permalink_structure' ), true ) ) {
			return;
		}
		if ( $old === $new ) {
			return;
		}
		self::record_change( 'setting_updated', sanitize_key( $option ), $option );
	}

	/**
	 * Schedule a non-blocking post-update smoke check 30s after the change.
	 */
	private static function schedule_post_update_smoke( string $reason ): void {
		if ( ! Settings::get( 'guard.post_update_smoke_test', true ) ) {
			return;
		}
		$delay = max( 10, (int) Settings::get( 'guard.post_update_delay_seconds', 30 ) );
		if ( ! wp_next_scheduled( 'afhm_cron_post_update_smoke', array( $reason ) ) ) {
			wp_schedule_single_event( time() + $delay, 'afhm_cron_post_update_smoke', array( $reason ) );
		}
	}

	/**
	 * Run automated Post-Update Smoke Test suite.
	 */
	public static function run_post_update_smoke_test( string $reason = 'update' ): void {
		CacheNonceChecker::run( 'post_update' );
		if ( Settings::get( 'woocommerce.ghost_checkout_enabled', true ) ) {
			GhostCheckoutRunner::run( 'post_update' );
		}
		FormsMonitor::run_smoke_tests( 'post_update' );
	}

	/**
	 * Capture PHP Fatal / Parse Errors during shutdown and immediately alert with file/line/plugin blame.
	 */
	public static function on_php_shutdown(): void {
		$error = error_get_last();
		if ( ! is_array( $error ) ) {
			return;
		}

		$fatal_types = array( E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR );
		if ( ! in_array( (int) ( $error['type'] ?? 0 ), $fatal_types, true ) ) {
			return;
		}

		$uri = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( (string) $_SERVER['REQUEST_URI'] ) ) : '';
		if ( Settings::get( 'guard.fatal_paths_only', false ) ) {
			if ( ! preg_match( '/(checkout|cart|wc-ajax|wp-json|admin-ajax)/i', $uri ) ) {
				return;
			}
		}

		$file        = (string) ( $error['file'] ?? '' );
		$line        = (int) ( $error['line'] ?? 0 );
		$msg         = (string) ( $error['message'] ?? 'PHP Fatal Error' );
		$plugin_slug = TelemetryCollector::extract_plugin_slug( str_replace( '\\', '/', $file ) );

		// Avoid self-loop if fatal is inside our own plugin.
		if ( 'abdelhamed-funnel-health-monitor' === $plugin_slug ) {
			return;
		}

		try {
			IncidentManager::report(
				array(
					'key'          => 'php_fatal_' . md5( $file . ':' . $line ),
					'title'        => 'PHP Fatal Error Detected' . ( $plugin_slug ? " ({$plugin_slug})" : '' ),
					'description'  => sprintf(
						"%s\nFile: %s (Line %d)\nRequest URI: %s",
						substr( $msg, 0, 500 ),
						$file,
						$line,
						$uri
					),
					'module'       => 'guard',
					'severity'     => 'critical',
					'affected_url' => home_url( $uri ),
					'plugin_slug'  => $plugin_slug,
					'meta'         => array(
						'file' => $file,
						'line' => $line,
						'type' => (int) $error['type'],
					),
				)
			);
		} catch ( \Throwable $ignored ) {
			// Never interfere with WordPress shutdown recovery.
		}
	}

	/**
	 * Insert row into afhm_changes_log.
	 */
	public static function record_change(
		string $change_type,
		string $item_slug,
		string $item_name,
		string $old_version = '',
		string $new_version = ''
	): void {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->insert(
			Database::table( 'changes_log' ),
			array(
				'change_type' => sanitize_key( $change_type ),
				'item_slug'   => sanitize_text_field( $item_slug ),
				'item_name'   => sanitize_text_field( $item_name ),
				'old_version' => sanitize_text_field( $old_version ),
				'new_version' => sanitize_text_field( $new_version ),
				'actor_id'    => function_exists( 'get_current_user_id' ) ? (int) get_current_user_id() : 0,
				'changed_at'  => current_time( 'mysql', true ),
			)
		);
	}
}
