<?php
/**
 * Câblage du plugin : SDK, traitement des événements, route REST, tâche planifiée.
 *
 * @package GnakryPay_Woo
 */

namespace GnakryPay_Woo;

use Gnakry\GnakryPay\GnakryPay;

defined( 'ABSPATH' ) || exit;

final class Plugin {

	public const GATEWAY_ID       = 'gnakrypay';
	public const ACTION_EVENT     = 'gnakrypay_process_event';
	public const ACTION_RECONCILE = 'gnakrypay_reconcile';

	/** @var Plugin|null */
	private static $instance = null;

	public static function instance(): Plugin {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	public function init(): void {
		add_filter( 'woocommerce_payment_gateways', array( $this, 'register_gateway' ) );
		add_action( 'rest_api_init', array( new Rest_Controller( $this ), 'register_routes' ) );
		add_action( self::ACTION_EVENT, array( $this, 'run_event_task' ), 10, 3 );
		add_action( self::ACTION_RECONCILE, array( $this, 'run_reconcile_task' ) );
		add_action( 'init', array( $this, 'schedule_reconcile' ) );
		add_action( 'woocommerce_blocks_loaded', array( $this, 'register_blocks_support' ) );
		add_action( 'before_woocommerce_init', array( $this, 'declare_compatibility' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( GNAKRYPAY_WOO_FILE ), array( $this, 'action_links' ) );
	}

	/** @param array<int, string> $links @return array<int, string> */
	public function action_links( array $links ): array {
		$url = admin_url( 'admin.php?page=wc-settings&tab=checkout&section=' . self::GATEWAY_ID );
		array_unshift( $links, '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Réglages', 'gnakrypay-for-woocommerce' ) . '</a>' );

		return $links;
	}

	/** @param array<int, mixed> $gateways @return array<int, mixed> */
	public function register_gateway( array $gateways ): array {
		$gateways[] = Gateway::class;

		return $gateways;
	}

	public function declare_compatibility(): void {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', GNAKRYPAY_WOO_FILE, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', GNAKRYPAY_WOO_FILE, true );
		}
	}

	public function register_blocks_support(): void {
		if ( class_exists( '\Automattic\WooCommerce\Blocks\Payments\Integrations\AbstractPaymentMethodType' ) ) {
			require_once GNAKRYPAY_WOO_DIR . 'includes/class-blocks-support.php';
			add_action(
				'woocommerce_blocks_payment_method_type_registration',
				static function ( $registry ): void {
					$registry->register( new Blocks_Support() );
				}
			);
		}
	}

	public function settings(): Settings {
		$options = get_option( 'woocommerce_' . self::GATEWAY_ID . '_settings', array() );

		return new Settings( is_array( $options ) ? $options : array() );
	}

	/** Un SDK configuré pour le mode en cours, ou `null` si les clés manquent. */
	public function sdk( ?Settings $settings = null ): ?GnakryPay {
		$settings = $settings ?? $this->settings();
		if ( ! $settings->has_credentials() ) {
			return null;
		}
		$options = array(
			'secret_key' => $settings->secret_key(),
			'app_info'   => array(
				'name'    => 'woocommerce',
				'version' => GNAKRYPAY_WOO_VERSION,
			),
		);
		if ( '' !== $settings->webhook_secret() ) {
			$options['webhook_secret'] = $settings->webhook_secret();
		}

		return new GnakryPay( $options );
	}

	public function processor( ?Settings $settings = null ): ?Event_Processor {
		$settings = $settings ?? $this->settings();
		$sdk      = $this->sdk( $settings );
		if ( null === $sdk ) {
			return null;
		}
		$logger = new WC_Logger_Adapter( $settings->is_debug() );

		return new Event_Processor(
			$sdk,
			new WC_Order_Repository(),
			new Payment_Applier( new Option_Lock(), $logger, $settings->status_after_payment() ),
			$logger
		);
	}

	/** Tâche asynchrone : traite un webhook déjà vérifié. Une exception relance l'action (Action Scheduler). */
	public function run_event_task( string $type, string $payment_id, string $dedup ): void {
		$processor = $this->processor();
		if ( null === $processor ) {
			return;
		}
		$processor->process( $payment_id, $dedup );
	}

	public function run_reconcile_task(): void {
		$processor = $this->processor();
		if ( null !== $processor ) {
			$processor->reconcile_pending( 50 );
		}
	}

	/** Filet de sécurité : relit les commandes en attente toutes les 10 minutes. */
	public function schedule_reconcile(): void {
		if ( function_exists( 'as_has_scheduled_action' ) && ! as_has_scheduled_action( self::ACTION_RECONCILE ) ) {
			as_schedule_recurring_action( time() + 60, 10 * MINUTE_IN_SECONDS, self::ACTION_RECONCILE, array(), 'gnakrypay' );
		}
	}

	public static function deactivate(): void {
		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( self::ACTION_RECONCILE );
		}
	}
}
