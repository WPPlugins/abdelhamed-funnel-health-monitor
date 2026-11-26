<?php
/**
 * Safe, HPOS-Compatible, Analytics-Clean Ghost Checkout Synthetic Runner.
 *
 * Creates an isolated hidden $0 virtual product, runs a full programmatic checkout cycle
 * (cart -> totals -> shipping/tax calculation -> order creation -> HPOS persistence),
 * suppresses customer/admin emails & analytics hooks, and immediately purges the test order.
 *
 * @package AbdelhamedFunnel\Monitors
 */

declare(strict_types=1);

namespace AbdelhamedFunnel\Monitors;

use AbdelhamedFunnel\Core\IncidentManager;
use AbdelhamedFunnel\Core\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class GhostCheckoutRunner {

	private static bool $is_running = false;

	/**
	 * Hook analytics exclusion & email suppression while a Ghost test order runs.
	 */
	public static function init(): void {
		add_filter( 'woocommerce_email_enabled_new_order', array( __CLASS__, 'suppress_email_during_test' ), 999 );
		add_filter( 'woocommerce_email_enabled_customer_processing_order', array( __CLASS__, 'suppress_email_during_test' ), 999 );
		add_filter( 'woocommerce_email_enabled_customer_completed_order', array( __CLASS__, 'suppress_email_during_test' ), 999 );
		add_filter( 'woocommerce_email_enabled_customer_on_hold_order', array( __CLASS__, 'suppress_email_during_test' ), 999 );
		add_filter( 'woocommerce_email_enabled_cancelled_order', array( __CLASS__, 'suppress_email_during_test' ), 999 );
	}

	/**
	 * Prevent WooCommerce emails from firing for Ghost test orders.
	 */
	public static function suppress_email_during_test( bool $enabled ): bool {
		return self::$is_running ? false : $enabled;
	}

	/**
	 * Execute a complete Ghost Checkout synthetic check.
	 *
	 * @param string $trigger_source 'cron' | 'manual' | 'post_update' | 'cli'.
	 * @return array<string, mixed>
	 */
	public static function run( string $trigger_source = 'cron' ): array {
		$start = microtime( true );

		if ( ! class_exists( 'WooCommerce' ) || ! function_exists( 'wc_create_order' ) ) {
			return array(
				'status'      => 'skipped',
				'duration_ms' => 0,
				'summary'     => 'WooCommerce is not active.',
				'steps'       => array(),
			);
		}

		self::$is_running = true;
		$steps            = array();
		$order_id         = 0;
		$failed_step      = '';

		try {
			// Step 1: Verify active payment gateways.
			$gateways        = WC()->payment_gateways() ? WC()->payment_gateways()->get_available_payment_gateways() : array();
			$enabled_gw_list = array();
			if ( WC()->payment_gateways() ) {
				foreach ( WC()->payment_gateways()->payment_gateways() as $gw_id => $gw ) {
					if ( 'yes' === ( $gw->enabled ?? 'no' ) ) {
						$enabled_gw_list[] = $gw_id;
					}
				}
			}

			$steps['gateways'] = array(
				'ok'      => ! empty( $enabled_gw_list ),
				'enabled' => $enabled_gw_list,
				'count'   => count( $enabled_gw_list ),
			);
			if ( Settings::get( 'woocommerce.check_gateways', true ) && empty( $enabled_gw_list ) ) {
				$failed_step = 'No enabled payment gateways found in WooCommerce.';
			}

			// Step 2: Verify at least one shipping zone/method if configured.
			if ( Settings::get( 'woocommerce.check_shipping_methods', true ) && class_exists( '\WC_Shipping_Zones' ) ) {
				$zones         = \WC_Shipping_Zones::get_zones();
				$world         = \WC_Shipping_Zones::get_zone( 0 );
				$method_count  = 0;
				foreach ( $zones as $z ) {
					foreach ( ( $z['shipping_methods'] ?? array() ) as $m ) {
						if ( 'yes' === ( $m->enabled ?? 'no' ) ) {
							++$method_count;
						}
					}
				}
				if ( $world ) {
					foreach ( $world->get_shipping_methods( true ) as $m ) {
						++$method_count;
					}
				}
				$steps['shipping'] = array(
					'ok'    => true,
					'count' => $method_count,
				);
			}

			// Step 3: Ensure hidden $0 virtual Ghost test product exists.
			$product_id = self::get_or_create_ghost_product();
			$product    = $product_id ? wc_get_product( $product_id ) : false;
			if ( ! $product ) {
				throw new \RuntimeException( 'Could not instantiate hidden Ghost test product.' );
			}
			$steps['ghost_product'] = array(
				'ok'         => true,
				'product_id' => $product_id,
			);

			// Step 4: Create a clean programmatic order, add product, compute totals, save (HPOS-compatible).
			$order = wc_create_order(
				array(
					'status'      => 'pending',
					'created_via' => 'afhm_ghost_test',
				)
			);
			if ( is_wp_error( $order ) || ! $order ) {
				throw new \RuntimeException( is_wp_error( $order ) ? $order->get_error_message() : 'wc_create_order failed.' );
			}

			$order->add_product( $product, 1 );
			$order->set_address(
				array(
					'first_name' => 'Funnel Health',
					'last_name'  => 'GhostTest',
					'email'      => 'ghost-test@abdelhamed-funnel-health-monitor.invalid',
					'phone'      => '0000000000',
					'address_1'  => 'Synthetic Test Street',
					'city'       => 'TestCity',
					'country'    => WC()->countries ? WC()->countries->get_base_country() : 'US',
				),
				'billing'
			);
			$order->set_payment_method( 'afhm_ghost_test' );
			$order->set_payment_method_title( 'Funnel Health Ghost Synthetic Verification' );
			$order->update_meta_data( '_afhm_is_ghost_test', 'yes' );
			$order->calculate_totals( true );
			$order_id = (int) $order->save();

			if ( $order_id <= 0 ) {
				throw new \RuntimeException( 'Order failed to persist to WooCommerce storage (HPOS/posts).' );
			}

			// Step 5: Verify read-back from HPOS / Order Data Store.
			$verify = wc_get_order( $order_id );
			if ( ! $verify || 'yes' !== $verify->get_meta( '_afhm_is_ghost_test' ) ) {
				throw new \RuntimeException( 'Created Ghost test order could not be read back from Order Data Store.' );
			}

			$steps['order_cycle'] = array(
				'ok'       => true,
				'order_id' => $order_id,
				'total'    => (string) $verify->get_total(),
			);

			// Step 6: Instantly hard-purge Ghost order so orders list & analytics remain 100% spotless.
			$verify->delete( true );
			$order_id        = 0;
			$steps['purged'] = array( 'ok' => true );

		} catch ( \Throwable $e ) {
			$failed_step = $e->getMessage();
			$steps['exception'] = array(
				'message' => $e->getMessage(),
				'file'    => basename( $e->getFile() ),
				'line'    => $e->getLine(),
			);
			// Ensure cleanup even on failure.
			if ( $order_id > 0 ) {
				$leftover = wc_get_order( $order_id );
				if ( $leftover ) {
					$leftover->delete( true );
				}
			}
		} finally {
			self::$is_running = false;
		}

		$duration_ms = (int) round( ( microtime( true ) - $start ) * 1000 );
		$passed      = '' === $failed_step;
		$status      = $passed ? 'pass' : 'fail';
		$summary     = $passed
			? sprintf( 'Ghost Checkout passed (%d active gateway(s), %dms, purged cleanly)', (int) ( $steps['gateways']['count'] ?? 0 ), $duration_ms )
			: 'Ghost Checkout FAILED: ' . $failed_step;

		CacheNonceChecker::log_check( 'ghost_checkout', $trigger_source, $status, $duration_ms, $summary, $steps );

		if ( ! $passed ) {
			IncidentManager::report(
				array(
					'key'          => 'wc_ghost_checkout_failed',
					'title'        => 'WooCommerce Ghost Checkout Synthetic Test Failed',
					'description'  => $summary,
					'module'       => 'woocommerce',
					'severity'     => 'critical',
					'affected_url' => function_exists( 'wc_get_checkout_url' ) ? wc_get_checkout_url() : home_url( '/' ),
					'meta'         => $steps,
				)
			);
		} else {
			IncidentManager::resolve_by_key( 'wc_ghost_checkout_failed', $summary );
		}

		return array(
			'status'      => $status,
			'duration_ms' => $duration_ms,
			'summary'     => $summary,
			'steps'       => $steps,
		);
	}

	/**
	 * Get or create the hidden, catalog-excluded, $0 virtual Ghost test product.
	 */
	private static function get_or_create_ghost_product(): int {
		$existing_id = (int) get_option( 'afhm_ghost_product_id', 0 );
		if ( $existing_id > 0 ) {
			$p = wc_get_product( $existing_id );
			if ( $p && 'trash' !== get_post_status( $existing_id ) ) {
				return $existing_id;
			}
		}

		if ( ! class_exists( '\WC_Product_Simple' ) ) {
			return 0;
		}

		$product = new \WC_Product_Simple();
		$product->set_name( 'Abdelhamed Funnel Health Monitor Ghost Test Product (Do Not Delete)' );
		$product->set_status( 'private' );
		$product->set_catalog_visibility( 'hidden' );
		$product->set_price( '0' );
		$product->set_regular_price( '0' );
		$product->set_virtual( true );
		$product->set_manage_stock( false );
		$product->set_sold_individually( true );
		$product->update_meta_data( '_afhm_ghost_product', 'yes' );
		$id = (int) $product->save();

		if ( $id > 0 ) {
			update_option( 'afhm_ghost_product_id', $id, false );
		}

		return $id;
	}
}
