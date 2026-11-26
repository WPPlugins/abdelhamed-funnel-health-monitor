<?php
/**
 * Incident Lifecycle Manager: Deduplication, Root-Cause Correlation, Revenue Risk & Alert Dispatch.
 *
 * @package AbdelhamedFunnel\Core
 */

declare(strict_types=1);

namespace AbdelhamedFunnel\Core;

use AbdelhamedFunnel\Alerts\AlertDispatcher;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class IncidentManager {

	/**
	 * Open a new incident or update an existing active incident with the same key.
	 *
	 * @param array<string, mixed> $args Incident details.
	 * @return int Incident ID (0 if suppressed in maintenance mode).
	 */
	public static function report( array $args ): int {
		if ( ! Settings::get( 'general.enabled', true ) || Settings::is_in_maintenance() ) {
			return 0;
		}

		global $wpdb;
		$table = Database::table( 'incidents' );
		$now   = current_time( 'mysql', true );

		$key          = sanitize_key( (string) ( $args['key'] ?? md5( (string) ( $args['title'] ?? 'unknown' ) ) ) );
		$title        = sanitize_text_field( (string) ( $args['title'] ?? 'Funnel Health Issue' ) );
		$description  = sanitize_textarea_field( (string) ( $args['description'] ?? '' ) );
		$module       = sanitize_key( (string) ( $args['module'] ?? 'general' ) );
		$severity     = self::normalize_severity( (string) ( $args['severity'] ?? 'high' ) );
		$affected_url = esc_url_raw( (string) ( $args['affected_url'] ?? home_url( '/' ) ) );
		$plugin_slug  = sanitize_text_field( (string) ( $args['plugin_slug'] ?? '' ) );
		$meta         = is_array( $args['meta'] ?? null ) ? $args['meta'] : array();

		// Look for an already open or acknowledged incident with this key.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$existing = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM %i WHERE incident_key = %s AND status IN ('open', 'acknowledged', 'muted') ORDER BY id DESC LIMIT 1",
				$table,
				$key
			),
			ARRAY_A
		);

		if ( $existing ) {
			$incident_id = (int) $existing['id'];
			$opened_ts   = strtotime( (string) $existing['opened_at'] ) ?: time();
			$est_loss    = HealthScore::estimate_revenue_at_risk( max( 1, time() - $opened_ts ) );

			$update_data = array(
				'occurrences'            => (int) $existing['occurrences'] + 1,
				'last_seen_at'           => $now,
				'estimated_lost_revenue' => $est_loss,
				'description'            => $description ?: $existing['description'],
				'meta_json'              => wp_json_encode( $meta ),
			);

			// Escalate severity if newly reported severity is worse.
			if ( self::severity_rank( $severity ) > self::severity_rank( (string) $existing['severity'] ) ) {
				$update_data['severity'] = $severity;
			}

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->update( $table, $update_data, array( 'id' => $incident_id ) );

			// Dispatch alert if outside cooldown and not muted.
			$fresh = self::get( $incident_id );
			if ( $fresh && self::should_send_alert( $fresh ) ) {
				AlertDispatcher::dispatch( $fresh, 'incident.reminder' );
			}

			return $incident_id;
		}

		// Correlate against recent site changes (updates/activations) for Root-Cause Attribution.
		$root_cause = self::correlate_root_cause( $plugin_slug );

		$insert = array(
			'incident_key'           => $key,
			'title'                  => $title,
			'description'            => $description,
			'module'                 => $module,
			'severity'               => $severity,
			'status'                 => 'open',
			'affected_url'           => $affected_url,
			'plugin_slug'            => $plugin_slug,
			'root_cause_change_id'   => $root_cause['id'],
			'root_cause_summary'     => $root_cause['summary'],
			'estimated_lost_revenue' => HealthScore::estimate_revenue_at_risk( 300 ),
			'occurrences'            => 1,
			'alert_count'            => 0,
			'escalated'              => 0,
			'meta_json'              => wp_json_encode( $meta ),
			'opened_at'              => $now,
			'last_seen_at'           => $now,
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->insert( $table, $insert );
		$incident_id = (int) $wpdb->insert_id;

		if ( $incident_id > 0 ) {
			$incident = self::get( $incident_id );
			if ( $incident ) {
				AlertDispatcher::dispatch( $incident, 'incident.opened' );
			}
		}

		return $incident_id;
	}

	/**
	 * Resolve an active incident by key (e.g., when a subsequent health check passes).
	 */
	public static function resolve_by_key( string $key, string $note = '' ): bool {
		global $wpdb;
		$table = Database::table( 'incidents' );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$incident = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM %i WHERE incident_key = %s AND status IN ('open', 'acknowledged', 'muted') ORDER BY id DESC LIMIT 1",
				$table,
				sanitize_key( $key )
			),
			ARRAY_A
		);

		if ( ! $incident ) {
			return false;
		}

		return self::resolve( (int) $incident['id'], $note );
	}

	/**
	 * Resolve an incident by ID and optionally send recovery notice.
	 */
	public static function resolve( int $incident_id, string $note = '' ): bool {
		global $wpdb;
		$table    = Database::table( 'incidents' );
		$incident = self::get( $incident_id );

		if ( ! $incident || 'resolved' === $incident['status'] ) {
			return false;
		}

		$now       = current_time( 'mysql', true );
		$opened_ts = strtotime( (string) $incident['opened_at'] ) ?: time();
		$est_loss  = HealthScore::estimate_revenue_at_risk( max( 1, time() - $opened_ts ) );

		$meta = json_decode( (string) ( $incident['meta_json'] ?? '{}' ), true );
		if ( ! is_array( $meta ) ) {
			$meta = array();
		}
		if ( '' !== $note ) {
			$meta['resolution_note'] = $note;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->update(
			$table,
			array(
				'status'                 => 'resolved',
				'resolved_at'            => $now,
				'estimated_lost_revenue' => $est_loss,
				'meta_json'              => wp_json_encode( $meta ),
			),
			array( 'id' => $incident_id )
		);

		$updated = self::get( $incident_id );
		if ( $updated && Settings::get( 'alerts.send_recovery_alerts', true ) ) {
			AlertDispatcher::dispatch( $updated, 'incident.resolved' );
		}

		// Auto-resume Ad-Spend Brake if no critical incidents remain.
		self::maybe_resume_ad_brake();

		return true;
	}

	/**
	 * Acknowledge an incident.
	 */
	public static function acknowledge( int $incident_id, int $user_id = 0 ): bool {
		global $wpdb;
		$table = Database::table( 'incidents' );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return (bool) $wpdb->update(
			$table,
			array(
				'status'          => 'acknowledged',
				'acknowledged_by' => $user_id ?: get_current_user_id(),
				'acknowledged_at' => current_time( 'mysql', true ),
			),
			array( 'id' => $incident_id )
		);
	}

	/**
	 * Mute an incident for N hours.
	 */
	public static function mute( int $incident_id, int $hours = 24 ): bool {
		global $wpdb;
		$table = Database::table( 'incidents' );
		$until = gmdate( 'Y-m-d H:i:s', time() + ( max( 1, $hours ) * HOUR_IN_SECONDS ) );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return (bool) $wpdb->update(
			$table,
			array(
				'status'      => 'muted',
				'muted_until' => $until,
			),
			array( 'id' => $incident_id )
		);
	}

	/**
	 * Fetch single incident row.
	 *
	 * @return array<string, mixed>|null
	 */
	public static function get( int $incident_id ): ?array {
		global $wpdb;
		$table = Database::table( 'incidents' );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', $table, $incident_id ), ARRAY_A );
		return is_array( $row ) ? $row : null;
	}

	/**
	 * Fetch incidents with optional filtering.
	 *
	 * @param array<string, mixed> $filters Filters (status, severity, module, limit, offset).
	 * @return array<int, array<string, mixed>>
	 */
	public static function query( array $filters = array() ): array {
		global $wpdb;
		$table    = Database::table( 'incidents' );
		$status   = sanitize_key( (string) ( $filters['status'] ?? 'all' ) );
		$severity = sanitize_key( (string) ( $filters['severity'] ?? 'all' ) );
		$module   = sanitize_key( (string) ( $filters['module'] ?? 'all' ) );
		$limit    = min( 200, max( 1, (int) ( $filters['limit'] ?? 50 ) ) );
		$offset   = max( 0, (int) ( $filters['offset'] ?? 0 ) );

		$st_active = ( 'active' === $status ) ? 1 : 0;
		$st_exact  = ( '' !== $status && 'all' !== $status && 'active' !== $status ) ? $status : '';
		$sev_val   = ( '' !== $severity && 'all' !== $severity ) ? $severity : '';
		$mod_val   = ( '' !== $module && 'all' !== $module ) ? $module : '';

		// Static fully-prepared SQL query using %i identifier placeholder (zero dynamic SQL interpolation).
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM %i
				 WHERE (%d = 0 OR status IN ('open', 'acknowledged', 'muted'))
				   AND (%s = '' OR status = %s)
				   AND (%s = '' OR severity = %s)
				   AND (%s = '' OR module = %s)
				 ORDER BY opened_at DESC
				 LIMIT %d OFFSET %d",
				$table,
				$st_active,
				$st_exact,
				$st_exact,
				$sev_val,
				$sev_val,
				$mod_val,
				$mod_val,
				$limit,
				$offset
			),
			ARRAY_A
		);
		return is_array( $rows ) ? $rows : array();
	}

	/**
	 * Count active open incidents (optionally filtered by severity).
	 */
	public static function count_active( ?string $severity = null ): int {
		global $wpdb;
		$table = Database::table( 'incidents' );

		if ( $severity ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			return (int) $wpdb->get_var(
				$wpdb->prepare(
					"SELECT COUNT(*) FROM %i WHERE status IN ('open', 'acknowledged') AND severity = %s",
					$table,
					$severity
				)
			);
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM %i WHERE status IN ('open', 'acknowledged')",
				$table
			)
		);
	}

	/**
	 * Check pending escalations and Ad-Spend Emergency Brake triggers (called every 5 mins).
	 */
	public static function process_escalations_and_ad_brake(): void {
		global $wpdb;
		$table = Database::table( 'incidents' );

		// 1. Escalation ladder for unacknowledged Critical/High incidents.
		if ( Settings::get( 'alerts.escalation_enabled', false ) ) {
			$esc_mins = max( 5, (int) Settings::get( 'alerts.escalation_minutes', 15 ) );
			$cutoff   = gmdate( 'Y-m-d H:i:s', time() - ( $esc_mins * MINUTE_IN_SECONDS ) );

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$to_escalate = $wpdb->get_results(
				$wpdb->prepare(
					"SELECT * FROM %i WHERE status = 'open' AND escalated = 0 AND severity IN ('critical', 'high') AND opened_at <= %s",
					$table,
					$cutoff
				),
				ARRAY_A
			);

			if ( is_array( $to_escalate ) ) {
				foreach ( $to_escalate as $inc ) {
					// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
					$wpdb->update( $table, array( 'escalated' => 1 ), array( 'id' => (int) $inc['id'] ) );
					$inc['escalated'] = 1;
					AlertDispatcher::dispatch( $inc, 'incident.escalated' );
				}
			}
		}

		// 2. Ad-Spend Emergency Brake trigger for sustained Critical incidents.
		if ( Settings::get( 'marketing.ad_brake_enabled', false ) && '' !== (string) Settings::get( 'marketing.ad_brake_webhook_url', '' ) ) {
			$state = get_option( 'afhm_ad_brake_state', array( 'paused' => false ) );
			if ( empty( $state['paused'] ) ) {
				$delay_mins = max( 1, (int) Settings::get( 'marketing.ad_brake_delay_minutes', 15 ) );
				$cutoff     = gmdate( 'Y-m-d H:i:s', time() - ( $delay_mins * MINUTE_IN_SECONDS ) );

				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
				$critical = $wpdb->get_row(
					$wpdb->prepare(
						"SELECT * FROM %i WHERE status IN ('open', 'acknowledged') AND severity = 'critical' AND opened_at <= %s ORDER BY opened_at ASC LIMIT 1",
						$table,
						$cutoff
					),
					ARRAY_A
				);

				if ( $critical ) {
					AlertDispatcher::trigger_ad_brake( $critical, 'ad_brake.pause' );
					update_option(
						'afhm_ad_brake_state',
						array(
							'paused'      => true,
							'incident_id' => (int) $critical['id'],
							'paused_at'   => current_time( 'mysql', true ),
						),
						false
					);
				}
			}
		}
	}

	/**
	 * Auto-resume ad brake if all critical incidents are resolved.
	 */
	private static function maybe_resume_ad_brake(): void {
		if ( ! Settings::get( 'marketing.ad_brake_auto_resume', true ) ) {
			return;
		}

		$state = get_option( 'afhm_ad_brake_state', array( 'paused' => false ) );
		if ( empty( $state['paused'] ) ) {
			return;
		}

		if ( self::count_active( 'critical' ) === 0 ) {
			$inc = ! empty( $state['incident_id'] ) ? self::get( (int) $state['incident_id'] ) : null;
			AlertDispatcher::trigger_ad_brake(
				$inc ?: array(
					'id'       => 0,
					'title'    => 'All critical funnel incidents resolved',
					'severity' => 'info',
					'module'   => 'system',
				),
				'ad_brake.resume'
			);
			update_option(
				'afhm_ad_brake_state',
				array(
					'paused'     => false,
					'resumed_at' => current_time( 'mysql', true ),
				),
				false
			);
		}
	}

	/**
	 * Correlate incident against recent plugin/theme/setting changes.
	 *
	 * @return array{id: int|null, summary: string}
	 */
	public static function correlate_root_cause( string $plugin_slug = '' ): array {
		global $wpdb;
		$table  = Database::table( 'changes_log' );
		$hours  = max( 1, (int) Settings::get( 'guard.blame_window_hours', 24 ) );
		$cutoff = gmdate( 'Y-m-d H:i:s', time() - ( $hours * HOUR_IN_SECONDS ) );

		// First try exact plugin slug match within blame window.
		if ( '' !== $plugin_slug ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$exact = $wpdb->get_row(
				$wpdb->prepare(
					'SELECT * FROM %i WHERE item_slug = %s AND changed_at >= %s ORDER BY changed_at DESC LIMIT 1',
					$table,
					$plugin_slug,
					$cutoff
				),
				ARRAY_A
			);

			if ( $exact ) {
				return array(
					'id'      => (int) $exact['id'],
					'summary' => self::format_root_cause( $exact, 95 ),
				);
			}
		}

		// Otherwise fetch most recent change within the blame window.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$latest = $wpdb->get_row(
			$wpdb->prepare(
				'SELECT * FROM %i WHERE changed_at >= %s ORDER BY changed_at DESC LIMIT 1',
				$table,
				$cutoff
			),
			ARRAY_A
		);

		if ( $latest ) {
			$age_mins   = max( 1, (int) round( ( time() - ( strtotime( (string) $latest['changed_at'] ) ?: time() ) ) / 60 ) );
			$confidence = $age_mins <= 30 ? 88 : ( $age_mins <= 180 ? 70 : 45 );
			return array(
				'id'      => (int) $latest['id'],
				'summary' => self::format_root_cause( $latest, $confidence ),
			);
		}

		return array(
			'id'      => null,
			'summary' => '',
		);
	}

	/**
	 * Format human-readable root cause string.
	 *
	 * @param array<string, mixed> $change     Change row.
	 * @param int                  $confidence Confidence percentage.
	 */
	private static function format_root_cause( array $change, int $confidence ): string {
		$ts   = strtotime( (string) $change['changed_at'] ) ?: time();
		$diff = max( 1, (int) round( ( time() - $ts ) / 60 ) );
		$when = $diff < 60
			? sprintf( '%d min ago', $diff )
			: sprintf( '%.1f hrs ago', $diff / 60 );

		$ver = '';
		if ( ! empty( $change['old_version'] ) && ! empty( $change['new_version'] ) ) {
			$ver = sprintf( ' (%s -> %s)', $change['old_version'], $change['new_version'] );
		} elseif ( ! empty( $change['new_version'] ) ) {
			$ver = sprintf( ' (v%s)', $change['new_version'] );
		}

		return sprintf(
			'%d%% likely related to %s "%s"%s — %s',
			$confidence,
			(string) $change['change_type'],
			(string) $change['item_name'],
			$ver,
			$when
		);
	}

	/**
	 * Determine whether cooldown allows re-alerting.
	 *
	 * @param array<string, mixed> $incident Incident row.
	 */
	private static function should_send_alert( array $incident ): bool {
		if ( 'muted' === $incident['status'] ) {
			$muted_until = strtotime( (string) ( $incident['muted_until'] ?? '' ) );
			if ( false !== $muted_until && time() < $muted_until ) {
				return false;
			}
		}

		if ( 'acknowledged' === $incident['status'] ) {
			return false;
		}

		$cooldown = max( 5, (int) Settings::get( 'alerts.cooldown_minutes', 30 ) );
		$last     = strtotime( (string) ( $incident['last_alerted_at'] ?? '' ) );

		if ( false === $last ) {
			return true;
		}

		return ( time() - $last ) >= ( $cooldown * MINUTE_IN_SECONDS );
	}

	/**
	 * Normalize severity label.
	 */
	public static function normalize_severity( string $severity ): string {
		$severity = strtolower( trim( $severity ) );
		return in_array( $severity, array( 'critical', 'high', 'warning', 'info' ), true ) ? $severity : 'high';
	}

	/**
	 * Numeric severity rank for escalation comparison.
	 */
	public static function severity_rank( string $severity ): int {
		$map = array(
			'info'     => 1,
			'warning'  => 2,
			'high'     => 3,
			'critical' => 4,
		);
		return $map[ $severity ] ?? 2;
	}
}
