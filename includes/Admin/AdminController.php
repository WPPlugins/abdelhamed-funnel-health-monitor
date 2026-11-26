<?php
/**
 * WordPress Admin Controller: Menu, Assets, Admin Bar, Dashboard Widget, AJAX & Export Endpoints.
 *
 * @package AbdelhamedFunnel\Admin
 */

declare(strict_types=1);

namespace AbdelhamedFunnel\Admin;

use AbdelhamedFunnel\Agency\WhiteLabel;
use AbdelhamedFunnel\Alerts\AlertDispatcher;
use AbdelhamedFunnel\Core\Database;
use AbdelhamedFunnel\Core\HealthScore;
use AbdelhamedFunnel\Core\I18n;
use AbdelhamedFunnel\Core\IncidentManager;
use AbdelhamedFunnel\Core\Plugin;
use AbdelhamedFunnel\Core\Settings;
use AbdelhamedFunnel\Licensing\LicenseManager;
use AbdelhamedFunnel\Monitors\CacheNonceChecker;
use AbdelhamedFunnel\Monitors\FormsMonitor;
use AbdelhamedFunnel\Monitors\GhostCheckoutRunner;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class AdminController {

	/**
	 * Register admin menus, assets, AJAX endpoints, dashboard widget & admin bar.
	 */
	public static function init(): void {
		add_action( 'admin_menu', array( __CLASS__, 'register_menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_assets' ) );
		add_action( 'admin_init', array( __CLASS__, 'maybe_handle_downloads' ) );
		add_action( 'admin_init', array( __CLASS__, 'maybe_redirect_on_activation' ) );

		if ( Settings::get( 'general.show_dashboard_widget', true ) ) {
			add_action( 'wp_dashboard_setup', array( __CLASS__, 'register_dashboard_widget' ) );
		}

		if ( Settings::get( 'general.show_admin_bar', true ) ) {
			add_action( 'admin_bar_menu', array( __CLASS__, 'register_admin_bar_node' ), 95 );
		}

		add_filter( 'plugin_action_links_' . AFHM_BASENAME, array( __CLASS__, 'plugin_action_links' ) );

		// Authenticated Admin AJAX handlers.
		$ajax_actions = array(
			'afhm_run_full_scan',
			'afhm_run_ghost_checkout',
			'afhm_run_cache_check',
			'afhm_send_test_alert',
			'afhm_incident_action',
			'afhm_resend_email',
			'afhm_save_settings',
			'afhm_save_whitelabel',
			'afhm_license_action',
			'afhm_import_settings',
			'afhm_send_report_now',
			'afhm_purge_logs',
		);

		foreach ( $ajax_actions as $action ) {
			add_action( 'wp_ajax_' . $action, array( __CLASS__, 'ajax_' . substr( $action, 4 ) ) );
		}
	}

	/**
	 * Capability required to manage Abdelhamed Funnel Health Monitor.
	 */
	public static function capability(): string {
		return (string) apply_filters( 'afhm_manage_capability', 'manage_options' );
	}

	/**
	 * Add Settings shortcut on Plugins screen.
	 *
	 * @param array<int, string> $links Existing action links.
	 * @return array<int, string>
	 */
	public static function plugin_action_links( array $links ): array {
		array_unshift(
			$links,
			'<a href="' . esc_url( admin_url( 'admin.php?page=abdelhamed-funnel-health-monitor' ) ) . '">' . esc_html( afhm_t( 'Command Center' ) ) . '</a>'
		);
		return $links;
	}

	/**
	 * Redirect cleanly once after single plugin activation.
	 */
	public static function maybe_redirect_on_activation(): void {
		if ( ! get_transient( 'afhm_activation_redirect' ) ) {
			return;
		}
		delete_transient( 'afhm_activation_redirect' );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( is_network_admin() || isset( $_GET['activate-multi'] ) || wp_doing_ajax() ) {
			return;
		}
		wp_safe_redirect( admin_url( 'admin.php?page=abdelhamed-funnel-health-monitor' ) );
		exit;
	}

	/**
	 * Register top-level admin menu with live incident count badge.
	 */
	public static function register_menu(): void {
		$brand  = WhiteLabel::brand_name();
		$active = IncidentManager::count_active();
		$badge  = $active > 0 ? sprintf( ' <span class="awaiting-mod count-%d"><span class="pending-count">%d</span></span>', $active, $active ) : '';

		add_menu_page(
			$brand,
			$brand . $badge,
			self::capability(),
			'abdelhamed-funnel-health-monitor',
			array( __CLASS__, 'render_page' ),
			'dashicons-shield-alt',
			56
		);

		$subpages = array(
			'dashboard' => afhm_t( 'Command Center' ),
			'incidents' => afhm_t( 'Incidents & Diagnostics' ),
			'monitors'  => afhm_t( 'Monitors Hub' ),
			'alerts'    => afhm_t( 'Alerts & Automation' ),
			'reports'   => afhm_t( 'Reports & SLA' ),
		);
		if ( WhiteLabel::is_agency_tab_visible() ) {
			$subpages['agency'] = afhm_t( 'Agency & License' );
		}
		$subpages['tools'] = afhm_t( 'Tools & System' );

		foreach ( $subpages as $slug => $label ) {
			$menu_slug = ( 'dashboard' === $slug ) ? 'abdelhamed-funnel-health-monitor' : 'abdelhamed-funnel-health-monitor&tab=' . $slug;
			add_submenu_page(
				'abdelhamed-funnel-health-monitor',
				$brand . ' — ' . $label,
				$label,
				self::capability(),
				$menu_slug,
				array( __CLASS__, 'render_page' )
			);
		}
	}

	/**
	 * Enqueue admin CSS/JS only on Abdelhamed Funnel Health Monitor screens.
	 */
	public static function enqueue_assets( string $hook_suffix ): void {
		if ( ! str_contains( $hook_suffix, 'abdelhamed-funnel-health-monitor' ) ) {
			return;
		}

		$is_rtl = I18n::is_rtl();
		$wl     = WhiteLabel::get_all();
		$accent = ! empty( $wl['enabled'] ) && ! empty( $wl['primary_color'] ) ? (string) $wl['primary_color'] : '#4f46e5';

		wp_enqueue_style( 'afhm-admin', AFHM_URL . 'assets/css/afhm-admin.css', array(), AFHM_VERSION );
		if ( $is_rtl ) {
			wp_enqueue_style( 'afhm-admin-rtl', AFHM_URL . 'assets/css/afhm-admin-rtl.css', array( 'afhm-admin' ), AFHM_VERSION );
		}
		wp_add_inline_style( 'afhm-admin', ':root { --afhm-primary: ' . esc_attr( $accent ) . '; }' );

		wp_enqueue_script( 'afhm-admin', AFHM_URL . 'assets/js/afhm-admin.js', array(), AFHM_VERSION, true );

		wp_localize_script(
			'afhm-admin',
			'AFHM_ADMIN',
			array(
				'ajaxUrl'     => admin_url( 'admin-ajax.php' ),
				'nonce'       => wp_create_nonce( 'afhm_admin_nonce' ),
				'isRtl'       => $is_rtl,
				'i18n'        => array(
					'running'      => afhm_t( 'Running...' ),
					'saved'        => afhm_t( 'Settings saved successfully.' ),
					'error'        => afhm_t( 'Something went wrong. Please try again.' ),
					'copied'       => afhm_t( 'Copied to clipboard!' ),
					'confirmPurge' => afhm_t( 'Are you sure you want to clear old diagnostic logs?' ),
					'testSent'     => afhm_t( 'Test alert dispatched!' ),
				),
				'n8nTemplate' => AlertDispatcher::generate_n8n_template_json(),
			)
		);
	}

	/**
	 * Add live Funnel Health indicator to WordPress Admin Bar.
	 *
	 * @param \WP_Admin_Bar $wp_admin_bar Admin bar object.
	 */
	public static function register_admin_bar_node( $wp_admin_bar ): void {
		if ( ! current_user_can( self::capability() ) ) {
			return;
		}

		$snap = get_option( 'afhm_last_health_snapshot', null );
		if ( ! is_array( $snap ) ) {
			$snap = HealthScore::get_live_snapshot();
		}

		$score = (int) ( $snap['score'] ?? 100 );
		$color = (string) ( $snap['color'] ?? '#10b981' );
		$brand = WhiteLabel::brand_name();

		$wp_admin_bar->add_node(
			array(
				'id'    => 'abdelhamed-funnel-health-monitor-health',
				'title' => sprintf(
					'<span style="display:inline-flex;align-items:center;gap:6px;"><span style="width:9px;height:9px;border-radius:50%%;background:%s;display:inline-block;"></span><span>%s: %d/100</span></span>',
					esc_attr( $color ),
					esc_html( $brand ),
					$score
				),
				'href'  => admin_url( 'admin.php?page=abdelhamed-funnel-health-monitor' ),
			)
		);
	}

	/**
	 * Register WordPress Dashboard overview widget.
	 */
	public static function register_dashboard_widget(): void {
		if ( ! current_user_can( self::capability() ) ) {
			return;
		}
		wp_add_dashboard_widget(
			'afhm_dashboard_widget',
			WhiteLabel::brand_name() . ' — ' . afhm_t( 'Funnel Health' ),
			array( __CLASS__, 'render_dashboard_widget' )
		);
	}

	/**
	 * Render WP Home Dashboard Widget.
	 */
	public static function render_dashboard_widget(): void {
		$snap      = HealthScore::get_live_snapshot();
		$incidents = IncidentManager::query( array( 'status' => 'active', 'limit' => 4 ) );
		?>
		<div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:12px;">
			<div>
				<div style="font-size:28px;font-weight:800;color:<?php echo esc_attr( (string) $snap['color'] ); ?>;line-height:1.1;">
					<?php echo esc_html( (string) $snap['score'] ); ?>/100
				</div>
				<div style="font-size:12px;color:#64748b;"><?php echo esc_html( (string) $snap['label'] ); ?></div>
			</div>
			<a class="button button-primary" href="<?php echo esc_url( admin_url( 'admin.php?page=abdelhamed-funnel-health-monitor' ) ); ?>">
				<?php echo esc_html( afhm_t( 'Open Command Center' ) ); ?>
			</a>
		</div>
		<?php if ( empty( $incidents ) ) : ?>
			<p style="color:#059669;margin:0;"><?php echo esc_html( afhm_t( 'All monitored checkout, form, and tracking flows look healthy.' ) ); ?></p>
		<?php else : ?>
			<ul style="margin:0;padding:0;list-style:none;">
				<?php foreach ( $incidents as $inc ) : ?>
					<li style="padding:6px 0;border-top:1px solid #e2e8f0;font-size:12px;">
						<strong>[<?php echo esc_html( strtoupper( (string) $inc['severity'] ) ); ?>]</strong>
						<?php echo esc_html( (string) $inc['title'] ); ?>
					</li>
				<?php endforeach; ?>
			</ul>
		<?php endif;
	}

	/**
	 * Render main tabbed SPA admin screen.
	 */
	public static function render_page(): void {
		if ( ! current_user_can( self::capability() ) ) {
			wp_die( esc_html( afhm_t( 'You do not have permission to access this page.' ) ) );
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$tab     = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( (string) $_GET['tab'] ) ) : 'dashboard';
		$allowed = array( 'dashboard', 'incidents', 'monitors', 'alerts', 'reports', 'agency', 'tools' );
		if ( ! in_array( $tab, $allowed, true ) ) {
			$tab = 'dashboard';
		}
		if ( 'agency' === $tab && ! WhiteLabel::is_agency_tab_visible() ) {
			$tab = 'dashboard';
		}

		$settings   = Settings::get_all();
		$whitelabel = WhiteLabel::get_all();
		$license    = LicenseManager::get_data();
		$health     = HealthScore::get_live_snapshot();
		$is_rtl     = I18n::is_rtl();

		require AFHM_DIR . 'includes/Admin/Views/layout.php';
	}

	/**
	 * Handle file downloads (Settings Export JSON, CSV Exports, Printable SLA Report HTML).
	 */
	public static function maybe_handle_downloads(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( empty( $_GET['afhm_download'] ) ) {
			return;
		}
		if ( ! current_user_can( self::capability() ) ) {
			wp_die( 'Forbidden', 403 );
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$nonce = isset( $_GET['_wpnonce'] ) ? sanitize_text_field( wp_unslash( (string) $_GET['_wpnonce'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, 'afhm_download_nonce' ) ) {
			wp_die( 'Invalid security token', 403 );
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$type = isset( $_GET['afhm_download'] ) ? sanitize_key( wp_unslash( (string) $_GET['afhm_download'] ) ) : '';

		if ( 'settings_json' === $type ) {
			header( 'Content-Type: application/json; charset=utf-8' );
			header( 'Content-Disposition: attachment; filename="abdelhamed-funnel-health-monitor-settings-' . gmdate( 'Y-m-d' ) . '.json"' );
			echo Settings::export_json(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			exit;
		}

		if ( 'n8n_workflow' === $type ) {
			header( 'Content-Type: application/json; charset=utf-8' );
			header( 'Content-Disposition: attachment; filename="abdelhamed-funnel-health-monitor-ad-brake-n8n.json"' );
			echo AlertDispatcher::generate_n8n_template_json(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			exit;
		}

		if ( 'incidents_csv' === $type ) {
			ReportGenerator::stream_incidents_csv();
			exit;
		}

		if ( 'printable_report' === $type ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$days = isset( $_GET['days'] ) ? max( 1, min( 90, absint( wp_unslash( $_GET['days'] ) ) ) ) : 30;
			header( 'Content-Type: text/html; charset=utf-8' );
			echo ReportGenerator::render_printable_html( $days ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			exit;
		}
	}

	public static function ajax_run_full_scan(): void {
		check_ajax_referer( 'afhm_admin_nonce', 'nonce' );
		if ( ! current_user_can( self::capability() ) ) {
			wp_send_json_error( array( 'message' => afhm_t( 'Permission denied.' ) ), 403 );
		}
		$results = Plugin::instance()->run_full_scan( 'manual' );
		$health  = HealthScore::get_live_snapshot();
		wp_send_json_success( array( 'results' => $results, 'health' => $health ) );
	}

	public static function ajax_run_ghost_checkout(): void {
		check_ajax_referer( 'afhm_admin_nonce', 'nonce' );
		if ( ! current_user_can( self::capability() ) ) {
			wp_send_json_error( array( 'message' => afhm_t( 'Permission denied.' ) ), 403 );
		}
		$res = GhostCheckoutRunner::run( 'manual' );
		wp_send_json_success( $res );
	}

	public static function ajax_run_cache_check(): void {
		check_ajax_referer( 'afhm_admin_nonce', 'nonce' );
		if ( ! current_user_can( self::capability() ) ) {
			wp_send_json_error( array( 'message' => afhm_t( 'Permission denied.' ) ), 403 );
		}
		$res = CacheNonceChecker::run( 'manual' );
		wp_send_json_success( $res );
	}

	public static function ajax_send_test_alert(): void {
		check_ajax_referer( 'afhm_admin_nonce', 'nonce' );
		if ( ! current_user_can( self::capability() ) ) {
			wp_send_json_error( array( 'message' => afhm_t( 'Permission denied.' ) ), 403 );
		}
		$channel = isset( $_POST['channel'] ) ? sanitize_key( wp_unslash( (string) $_POST['channel'] ) ) : 'all';
		$res     = AlertDispatcher::send_test( $channel );
		wp_send_json_success( array( 'results' => $res ) );
	}

	public static function ajax_incident_action(): void {
		check_ajax_referer( 'afhm_admin_nonce', 'nonce' );
		if ( ! current_user_can( self::capability() ) ) {
			wp_send_json_error( array( 'message' => afhm_t( 'Permission denied.' ) ), 403 );
		}
		$id     = isset( $_POST['id'] ) ? absint( wp_unslash( $_POST['id'] ) ) : 0;
		$action = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( (string) $_POST['do'] ) ) : '';

		if ( $id <= 0 ) {
			wp_send_json_error( array( 'message' => 'Invalid incident ID' ) );
		}

		$ok = false;
		if ( 'acknowledge' === $action ) {
			$ok = IncidentManager::acknowledge( $id );
		} elseif ( 'mute' === $action ) {
			$ok = IncidentManager::mute( $id, 24 );
		} elseif ( 'resolve' === $action ) {
			$ok = IncidentManager::resolve( $id, 'Resolved manually from Command Center.' );
		} elseif ( 'delete' === $action ) {
			global $wpdb;
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$ok = (bool) $wpdb->delete( Database::table( 'incidents' ), array( 'id' => $id ), array( '%d' ) );
		}

		$health = HealthScore::get_live_snapshot();
		wp_send_json_success( array( 'ok' => $ok, 'health' => $health ) );
	}

	public static function ajax_resend_email(): void {
		check_ajax_referer( 'afhm_admin_nonce', 'nonce' );
		if ( ! current_user_can( self::capability() ) ) {
			wp_send_json_error( array( 'message' => afhm_t( 'Permission denied.' ) ), 403 );
		}
		$id  = isset( $_POST['id'] ) ? absint( wp_unslash( $_POST['id'] ) ) : 0;
		$res = FormsMonitor::resend_failed_email( $id );
		if ( $res['ok'] ) {
			wp_send_json_success( $res );
		}
		wp_send_json_error( $res );
	}

	public static function ajax_save_settings(): void {
		check_ajax_referer( 'afhm_admin_nonce', 'nonce' );
		if ( ! current_user_can( self::capability() ) ) {
			wp_send_json_error( array( 'message' => afhm_t( 'Permission denied.' ) ), 403 );
		}
		$raw_json = isset( $_POST['payload'] ) ? sanitize_textarea_field( wp_unslash( (string) $_POST['payload'] ) ) : '';
		$raw      = '' !== $raw_json ? json_decode( $raw_json, true ) : array();
		if ( ! is_array( $raw ) ) {
			wp_send_json_error( array( 'message' => afhm_t( 'Invalid settings payload.' ) ) );
		}
		$saved = Settings::update( $raw );
		wp_send_json_success( array( 'message' => afhm_t( 'Settings saved successfully.' ), 'settings' => $saved ) );
	}

	public static function ajax_save_whitelabel(): void {
		check_ajax_referer( 'afhm_admin_nonce', 'nonce' );
		if ( ! current_user_can( self::capability() ) ) {
			wp_send_json_error( array( 'message' => afhm_t( 'Permission denied.' ) ), 403 );
		}
		$raw_json = isset( $_POST['payload'] ) ? sanitize_textarea_field( wp_unslash( (string) $_POST['payload'] ) ) : '';
		$raw      = '' !== $raw_json ? json_decode( $raw_json, true ) : array();
		if ( ! is_array( $raw ) ) {
			wp_send_json_error( array( 'message' => afhm_t( 'Invalid White-Label payload.' ) ) );
		}
		$saved = WhiteLabel::update( $raw );
		wp_send_json_success( array( 'message' => afhm_t( 'White-Label settings updated.' ), 'whitelabel' => $saved ) );
	}

	public static function ajax_license_action(): void {
		check_ajax_referer( 'afhm_admin_nonce', 'nonce' );
		if ( ! current_user_can( self::capability() ) ) {
			wp_send_json_error( array( 'message' => afhm_t( 'Permission denied.' ) ), 403 );
		}
		$do       = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( (string) $_POST['do'] ) ) : 'activate';
		$key      = isset( $_POST['license_key'] ) ? sanitize_text_field( wp_unslash( (string) $_POST['license_key'] ) ) : '';
		$provider = isset( $_POST['provider'] ) ? sanitize_key( wp_unslash( (string) $_POST['provider'] ) ) : 'custom_api';
		$api_url  = isset( $_POST['api_url'] ) ? esc_url_raw( wp_unslash( (string) $_POST['api_url'] ) ) : '';

		if ( 'deactivate' === $do ) {
			LicenseManager::deactivate();
			wp_send_json_success( array( 'message' => afhm_t( 'License deactivated.' ), 'data' => LicenseManager::get_data() ) );
		}

		$res = LicenseManager::activate( $key, $provider, $api_url );
		if ( $res['ok'] ) {
			wp_send_json_success( $res );
		}
		wp_send_json_error( $res );
	}

	public static function ajax_import_settings(): void {
		check_ajax_referer( 'afhm_admin_nonce', 'nonce' );
		if ( ! current_user_can( self::capability() ) ) {
			wp_send_json_error( array( 'message' => afhm_t( 'Permission denied.' ) ), 403 );
		}
		$json = isset( $_POST['json'] ) ? sanitize_textarea_field( wp_unslash( (string) $_POST['json'] ) ) : '';
		$res  = Settings::import_json( $json );
		if ( $res['ok'] ) {
			wp_send_json_success( $res );
		}
		wp_send_json_error( $res );
	}

	public static function ajax_send_report_now(): void {
		check_ajax_referer( 'afhm_admin_nonce', 'nonce' );
		if ( ! current_user_can( self::capability() ) ) {
			wp_send_json_error( array( 'message' => afhm_t( 'Permission denied.' ) ), 403 );
		}
		$days = isset( $_POST['days'] ) ? max( 1, min( 90, absint( wp_unslash( $_POST['days'] ) ) ) ) : 7;
		$sent = ReportGenerator::send_scheduled_email( $days );
		if ( $sent ) {
			wp_send_json_success( array( 'message' => afhm_t( 'SLA report emailed successfully.' ) ) );
		}
		wp_send_json_error( array( 'message' => afhm_t( 'Could not dispatch report email. Check recipients and SMTP.' ) ) );
	}

	public static function ajax_purge_logs(): void {
		check_ajax_referer( 'afhm_admin_nonce', 'nonce' );
		if ( ! current_user_can( self::capability() ) ) {
			wp_send_json_error( array( 'message' => afhm_t( 'Permission denied.' ) ), 403 );
		}
		global $wpdb;
		$scope = isset( $_POST['scope'] ) ? sanitize_key( wp_unslash( (string) $_POST['scope'] ) ) : 'prune';

		if ( 'all' === $scope ) {
			foreach ( array( 'events', 'checks', 'alert_log', 'changes_log' ) as $tbl ) {
				$full = Database::table( $tbl );
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				$wpdb->query( $wpdb->prepare( 'TRUNCATE TABLE %i', $full ) );
			}
		} else {
			Database::prune_old_data();
		}

		wp_send_json_success( array( 'message' => afhm_t( 'Diagnostic logs cleaned successfully.' ) ) );
	}
}
