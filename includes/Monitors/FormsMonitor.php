<?php
/**
 * Universal WordPress Forms Sentinel (8 Major Form Plugins + Custom Selectors)
 * & Failed Email Recovery Vault (wp_mail_failed capture + 1-Click Resend).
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

class FormsMonitor {

	/**
	 * Track active email capture recursion guard.
	 */
	private static bool $is_resending = false;

	/**
	 * Register native hooks across all supported form plugins & wp_mail_failed.
	 */
	public static function init(): void {
		if ( ! Settings::get( 'forms.enabled', true ) ) {
			return;
		}

		// Failed Email Vault — never lose a lead when SMTP breaks.
		if ( Settings::get( 'forms.capture_failed_emails', true ) ) {
			add_action( 'wp_mail_failed', array( __CLASS__, 'on_wp_mail_failed' ), 10, 1 );
		}

		// 1. Contact Form 7.
		if ( Settings::get( 'forms.monitor_cf7', true ) ) {
			add_action( 'wpcf7_mail_sent', array( __CLASS__, 'on_lead_success_cf7' ) );
			add_action( 'wpcf7_mail_failed', array( __CLASS__, 'on_lead_fail_cf7' ) );
			add_action( 'wpcf7_spam', array( __CLASS__, 'on_spam_block_cf7' ) );
		}

		// 2. WPForms.
		if ( Settings::get( 'forms.monitor_wpforms', true ) ) {
			add_action( 'wpforms_process_complete', array( __CLASS__, 'on_lead_success_generic' ), 20 );
		}

		// 3. Elementor Pro Forms.
		if ( Settings::get( 'forms.monitor_elementor', true ) ) {
			add_action( 'elementor_pro/forms/new_record', array( __CLASS__, 'on_lead_success_generic' ), 20 );
		}

		// 4. Fluent Forms.
		if ( Settings::get( 'forms.monitor_fluentforms', true ) ) {
			add_action( 'fluentform/submission_inserted', array( __CLASS__, 'on_lead_success_generic' ), 20 );
		}

		// 5. Gravity Forms.
		if ( Settings::get( 'forms.monitor_gravityforms', true ) ) {
			add_action( 'gform_after_submission', array( __CLASS__, 'on_lead_success_generic' ), 20 );
		}

		// 6. Ninja Forms.
		if ( Settings::get( 'forms.monitor_ninjaforms', true ) ) {
			add_action( 'ninja_forms_after_submission', array( __CLASS__, 'on_lead_success_generic' ), 20 );
		}

		// 7. Formidable Forms.
		if ( Settings::get( 'forms.monitor_formidable', true ) ) {
			add_action( 'frm_after_create_entry', array( __CLASS__, 'on_lead_success_generic' ), 20 );
		}

		// 8. WS Form.
		if ( Settings::get( 'forms.monitor_wsform', true ) ) {
			add_action( 'wsf_submit_post_complete', array( __CLASS__, 'on_lead_success_generic' ), 20 );
		}
	}

	/**
	 * Detect which form plugins and SMTP plugins are currently installed & active.
	 *
	 * @return array<string, mixed>
	 */
	public static function detect_environment(): array {
		$forms = array(
			'cf7'          => array( 'name' => 'Contact Form 7', 'active' => defined( 'WPCF7_VERSION' ) ),
			'wpforms'      => array( 'name' => 'WPForms', 'active' => defined( 'WPFORMS_VERSION' ) || class_exists( 'WPForms' ) ),
			'elementor'    => array( 'name' => 'Elementor Pro Forms', 'active' => defined( 'ELEMENTOR_PRO_VERSION' ) ),
			'fluentforms'  => array( 'name' => 'Fluent Forms', 'active' => defined( 'FLUENTFORM' ) ),
			'gravityforms' => array( 'name' => 'Gravity Forms', 'active' => class_exists( 'GFForms' ) ),
			'ninjaforms'   => array( 'name' => 'Ninja Forms', 'active' => class_exists( 'Ninja_Forms' ) ),
			'formidable'   => array( 'name' => 'Formidable Forms', 'active' => class_exists( 'FrmHooksController' ) ),
			'wsform'       => array( 'name' => 'WS Form', 'active' => class_exists( 'WS_Form' ) ),
		);

		$smtp_plugins = array(
			'WP Mail SMTP' => defined( 'WPMS_PLUGIN_VER' ),
			'FluentSMTP'   => defined( 'FLUENTMAIL' ),
			'Post SMTP'    => defined( 'POST_SMTP_VER' ),
			'Easy WP SMTP' => defined( 'EasyWPSMTP_PLUGIN_VERSION' ) || class_exists( 'EasyWPSMTP' ),
			'Brevo / Sendinblue' => defined( 'SIB_PLUGIN_VERSION' ),
			'Mailgun'      => class_exists( 'Mailgun' ),
			'SendGrid'     => defined( 'SENDGRID_VERSION' ),
		);

		$active_smtp = array();
		foreach ( $smtp_plugins as $label => $is_on ) {
			if ( $is_on ) {
				$active_smtp[] = $label;
			}
		}

		return array(
			'forms'       => $forms,
			'smtp_active' => $active_smtp,
			'has_smtp'    => ! empty( $active_smtp ),
		);
	}

	/**
	 * Record a successful lead submission.
	 */
	public static function on_lead_success_generic(): void {
		Database::increment_metric( 'leads_submitted', 1 );
		IncidentManager::resolve_by_key( 'forms_zero_leads', 'New lead received.' );
	}

	/**
	 * Contact Form 7 successful submission.
	 *
	 * @param mixed $contact_form CF7 form object.
	 */
	public static function on_lead_success_cf7( $contact_form ): void {
		self::on_lead_success_generic();
		if ( is_object( $contact_form ) && method_exists( $contact_form, 'id' ) ) {
			IncidentManager::resolve_by_key( 'cf7_mail_fail_' . $contact_form->id() );
		}
	}

	/**
	 * Contact Form 7 mail delivery failure.
	 *
	 * @param mixed $contact_form CF7 form object.
	 */
	public static function on_lead_fail_cf7( $contact_form ): void {
		Database::increment_metric( 'leads_failed', 1 );
		$title = is_object( $contact_form ) && method_exists( $contact_form, 'title' ) ? (string) $contact_form->title() : 'Contact Form 7';
		$id    = is_object( $contact_form ) && method_exists( $contact_form, 'id' ) ? (int) $contact_form->id() : 0;

		IncidentManager::report(
			array(
				'key'          => 'cf7_mail_fail_' . $id,
				'title'        => sprintf( 'Contact Form 7 Failed to Send Email: %s', $title ),
				'description'  => sprintf( 'Form "%s" (#%d) failed to dispatch notification email. Check SMTP settings and Failed Email Vault.', $title, $id ),
				'module'       => 'forms',
				'severity'     => 'critical',
				'plugin_slug'  => 'contact-form-7',
				'affected_url' => wp_get_referer() ?: home_url( '/' ),
			)
		);
	}

	/**
	 * Contact Form 7 spam/CAPTCHA block spike detector (catches broken reCAPTCHA/Turnstile keys!).
	 */
	public static function on_spam_block_cf7(): void {
		$count = (int) get_transient( 'afhm_cf7_spam_spike' ) + 1;
		set_transient( 'afhm_cf7_spam_spike', $count, 30 * MINUTE_IN_SECONDS );
		$limit = max( 3, (int) Settings::get( 'forms.captcha_fail_threshold', 5 ) );

		if ( $count >= $limit ) {
			IncidentManager::report(
				array(
					'key'          => 'forms_captcha_spam_spike',
					'title'        => sprintf( 'High Form Spam / CAPTCHA Rejection Spike (%d in 30m)', $count ),
					'description'  => 'Your form rejected an unusually high number of submissions as spam/CAPTCHA failures. Verify your reCAPTCHA / Cloudflare Turnstile keys are valid and not blocking real leads.',
					'module'       => 'forms',
					'severity'     => 'high',
					'plugin_slug'  => 'contact-form-7',
					'affected_url' => wp_get_referer() ?: home_url( '/' ),
				)
			);
		}
	}

	/**
	 * Capture every wp_mail_failed event into the Failed Email Vault & trigger immediate alert.
	 *
	 * @param \WP_Error $wp_error Error passed by WordPress core.
	 */
	public static function on_wp_mail_failed( $wp_error ): void {
		if ( self::$is_resending || ! ( $wp_error instanceof \WP_Error ) ) {
			return;
		}

		$data        = (array) $wp_error->get_error_data();
		$to          = $data['to'] ?? '';
		$to_str      = is_array( $to ) ? implode( ', ', $to ) : (string) $to;
		$subject     = (string) ( $data['subject'] ?? '' );
		$message     = (string) ( $data['message'] ?? '' );
		$headers     = $data['headers'] ?? array();
		$attachments = $data['attachments'] ?? array();
		$err_msg     = $wp_error->get_error_message();

		// Avoid infinite loop if our own alert email failed.
		if ( str_contains( $subject, '[Abdelhamed Funnel Health Monitor]' ) || str_contains( $subject, '[مراقب صحة التحويل]' ) ) {
			return;
		}

		Database::increment_metric( 'leads_failed', 1 );

		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->insert(
			Database::table( 'failed_emails' ),
			array(
				'to_email'      => sanitize_text_field( $to_str ),
				'subject'       => substr( sanitize_text_field( $subject ), 0, 255 ),
				'message'       => $message,
				'headers'       => wp_json_encode( $headers ),
				'attachments'   => wp_json_encode( $attachments ),
				'error_message' => sanitize_textarea_field( $err_msg ),
				'source_hint'   => self::guess_email_source( $subject, $headers ),
				'status'        => 'failed',
				'resent_count'  => 0,
				'created_at'    => current_time( 'mysql', true ),
			)
		);

		if ( Settings::get( 'forms.alert_on_email_fail', true ) ) {
			IncidentManager::report(
				array(
					'key'          => 'wp_mail_delivery_failed',
					'title'        => 'WordPress Email Delivery Failed (Lead / Order Email Saved in Vault)',
					'description'  => sprintf(
						"To: %s\nSubject: %s\nError: %s\nThe full email has been safely saved in Abdelhamed Funnel Health Monitor -> Failed Email Vault for 1-Click Resend.",
						$to_str,
						$subject,
						$err_msg
					),
					'module'       => 'forms',
					'severity'     => 'critical',
					'affected_url' => admin_url( 'admin.php?page=abdelhamed-funnel-health-monitor&tab=monitors&sub=forms' ),
					'meta'         => array(
						'to'      => $to_str,
						'subject' => $subject,
						'error'   => $err_msg,
					),
				)
			);
		}
	}

	/**
	 * 1-Click Resend a captured failed email from the Vault.
	 *
	 * @return array{ok: bool, message: string}
	 */
	public static function resend_failed_email( int $email_id ): array {
		global $wpdb;
		$table = Database::table( 'failed_emails' );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', $table, $email_id ), ARRAY_A );
		if ( ! $row ) {
			return array( 'ok' => false, 'message' => afhm_t( 'Email record not found.' ) );
		}

		$headers     = json_decode( (string) ( $row['headers'] ?? '[]' ), true );
		$attachments = json_decode( (string) ( $row['attachments'] ?? '[]' ), true );
		$headers     = is_array( $headers ) ? $headers : array();
		$attachments = is_array( $attachments ) ? array_filter( $attachments, 'file_exists' ) : array();

		self::$is_resending = true;
		$sent               = wp_mail( (string) $row['to_email'], (string) $row['subject'], (string) $row['message'], $headers, $attachments );
		self::$is_resending = false;

		if ( $sent ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->update(
				$table,
				array(
					'status'       => 'resent',
					'resent_count' => (int) $row['resent_count'] + 1,
					'resent_at'    => current_time( 'mysql', true ),
				),
				array( 'id' => $email_id )
			);
			IncidentManager::resolve_by_key( 'wp_mail_delivery_failed', 'Email successfully resent from Failed Email Vault.' );
			return array( 'ok' => true, 'message' => afhm_t( 'Email resent successfully.' ) );
		}

		return array( 'ok' => false, 'message' => afhm_t( 'Resend failed. Verify your SMTP plugin configuration first.' ) );
	}

	/**
	 * Scheduled Form URL Smoke Check & SMTP Configuration Check.
	 *
	 * @param string $trigger_source Trigger source.
	 * @return array<string, mixed>
	 */
	public static function run_smoke_tests( string $trigger_source = 'cron' ): array {
		$start = microtime( true );
		if ( ! Settings::get( 'forms.enabled', true ) ) {
			return array( 'status' => 'skipped', 'summary' => 'Forms monitor disabled.' );
		}

		$issues  = array();
		$details = array();

		// 1. Check SMTP configuration warning.
		$env = self::detect_environment();
		$details['environment'] = $env;
		if ( Settings::get( 'forms.check_smtp_configured', true ) && ! $env['has_smtp'] ) {
			$issues[] = 'No dedicated SMTP plugin detected (PHP mail() often silently drops leads).';
		}

		// 2. Check configured smoke test form URLs for HTTP 200 & <form> tag rendering.
		$raw_urls = (string) Settings::get( 'forms.smoke_test_urls', '' );
		$urls     = array_values( array_filter( array_map( 'trim', preg_split( '/[\r\n]+/', $raw_urls ) ?: array() ) ) );
		$checked  = array();

		foreach ( array_slice( $urls, 0, 10 ) as $url ) {
			$url = esc_url_raw( $url );
			if ( '' === $url ) {
				continue;
			}
			$res = wp_remote_get( $url, array( 'timeout' => 12, 'sslverify' => (bool) apply_filters( 'afhm_http_sslverify', true ) ) );
			if ( is_wp_error( $res ) ) {
				$msg       = 'Form page unreachable: ' . $url . ' (' . $res->get_error_message() . ')';
				$issues[]  = $msg;
				$checked[] = array( 'url' => $url, 'ok' => false, 'error' => $res->get_error_message() );
				IncidentManager::report(
					array(
						'key'          => 'form_page_down_' . md5( $url ),
						'title'        => 'Lead Form Page Unreachable',
						'description'  => $msg,
						'module'       => 'forms',
						'severity'     => 'critical',
						'affected_url' => $url,
					)
				);
				continue;
			}

			$code     = (int) wp_remote_retrieve_response_code( $res );
			$body     = (string) wp_remote_retrieve_body( $res );
			$has_form = stripos( $body, '<form' ) !== false;

			if ( $code >= 400 || ! $has_form ) {
				$err       = $code >= 400 ? "HTTP {$code}" : 'No <form> element rendered on page';
				$issues[]  = "{$url}: {$err}";
				$checked[] = array( 'url' => $url, 'ok' => false, 'code' => $code, 'error' => $err );
				IncidentManager::report(
					array(
						'key'          => 'form_page_broken_' . md5( $url ),
						'title'        => 'Lead Form Missing or Broken on Page',
						'description'  => "URL: {$url} — {$err}",
						'module'       => 'forms',
						'severity'     => 'high',
						'affected_url' => $url,
					)
				);
			} else {
				$checked[] = array( 'url' => $url, 'ok' => true, 'code' => $code );
				IncidentManager::resolve_by_key( 'form_page_down_' . md5( $url ) );
				IncidentManager::resolve_by_key( 'form_page_broken_' . md5( $url ) );
			}
		}

		$details['checked_urls'] = $checked;

		$duration_ms = (int) round( ( microtime( true ) - $start ) * 1000 );
		$status      = empty( $issues ) ? 'pass' : 'fail';
		$summary     = empty( $issues )
			? sprintf( 'Forms & email delivery healthy (%d URL(s) verified).', count( $checked ) )
			: implode( ' | ', $issues );

		CacheNonceChecker::log_check( 'forms_smoke', $trigger_source, $status, $duration_ms, $summary, $details );

		return array(
			'status'      => $status,
			'duration_ms' => $duration_ms,
			'summary'     => $summary,
			'details'     => $details,
		);
	}

	/**
	 * Infer likely source of a failed email from subject/headers.
	 *
	 * @param mixed $headers Email headers.
	 */
	private static function guess_email_source( string $subject, $headers ): string {
		$haystack = strtolower( $subject . ' ' . wp_json_encode( $headers ) );
		if ( str_contains( $haystack, 'order' ) || str_contains( $haystack, 'woocommerce' ) ) {
			return 'WooCommerce';
		}
		if ( str_contains( $haystack, 'wpcf7' ) || str_contains( $haystack, 'contact' ) ) {
			return 'Contact Form';
		}
		if ( str_contains( $haystack, 'wpforms' ) ) {
			return 'WPForms';
		}
		if ( str_contains( $haystack, 'elementor' ) ) {
			return 'Elementor Form';
		}
		if ( str_contains( $haystack, 'fluent' ) ) {
			return 'Fluent Forms';
		}
		return 'WordPress Mail';
	}
}
