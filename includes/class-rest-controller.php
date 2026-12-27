<?php
/**
 * Routes REST : réception des webhooks, et statut d'une commande pour la page de remerciement.
 *
 * @package GnakryPay_Woo
 */

namespace GnakryPay_Woo;

defined( 'ABSPATH' ) || exit;

final class Rest_Controller {

	/** @var Plugin */
	private $plugin;

	public function __construct( Plugin $plugin ) {
		$this->plugin = $plugin;
	}

	public function register_routes(): void {
		register_rest_route(
			'gnakrypay/v1',
			'/webhook',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'webhook' ),
				// Ouverte : c'est la signature, vérifiée dans le callback, qui fait foi.
				'permission_callback' => '__return_true',
			)
		);
		register_rest_route(
			'gnakrypay/v1',
			'/order-status',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'order_status' ),
				'permission_callback' => '__return_true',
				'args'                => array(
					'order_id' => array( 'required' => true, 'sanitize_callback' => 'absint' ),
					'key'      => array( 'required' => true, 'sanitize_callback' => 'sanitize_text_field' ),
				),
			)
		);
	}

	/** Réponse rapide : vérification de la signature ici, traitement dans une tâche. */
	public function webhook( \WP_REST_Request $request ): \WP_REST_Response {
		$processor = $this->plugin->processor();
		if ( null === $processor ) {
			return new \WP_REST_Response( array( 'status' => 'error', 'code' => 'NOT_CONFIGURED' ), 503 );
		}

		list( $status, $task, $message ) = $processor->receive( $request->get_body(), $request->get_headers() );

		if ( 200 === $status && null !== $task ) {
			if ( function_exists( 'as_enqueue_async_action' ) ) {
				as_enqueue_async_action( Plugin::ACTION_EVENT, array( $task['type'], $task['payment_id'], $task['dedup'] ), 'gnakrypay' );
			} else {
				// Action Scheduler absent (ne devrait pas arriver avec WooCommerce) : traitement direct.
				try {
					$processor->process( $task['payment_id'], $task['dedup'] );
				} catch ( \Throwable $e ) {
					return new \WP_REST_Response( array( 'status' => 'error', 'code' => 'RETRY' ), 500 );
				}
			}
		}

		return new \WP_REST_Response( array( 'status' => 200 === $status ? 'ok' : 'error', 'code' => strtoupper( $message ) ), $status );
	}

	/**
	 * Statut d'une commande pour la page de remerciement. Protégé par la clé de commande
	 * (`order_key`) : sans elle, aucune information ne sort. Relit le paiement chez GnakryPay.
	 */
	public function order_status( \WP_REST_Request $request ): \WP_REST_Response {
		$order = wc_get_order( (int) $request['order_id'] );
		if ( ! $order instanceof \WC_Order || ! hash_equals( (string) $order->get_order_key(), (string) $request['key'] ) ) {
			return new \WP_REST_Response( array( 'status' => 'error' ), 404 );
		}
		if ( Plugin::GATEWAY_ID !== $order->get_payment_method() ) {
			return new \WP_REST_Response( array( 'status' => 'error' ), 404 );
		}

		if ( ! $order->is_paid() ) {
			$processor = $this->plugin->processor();
			if ( null !== $processor ) {
				$processor->reconcile( new WC_Order_Adapter( $order ) );
				$order = wc_get_order( $order->get_id() );
			}
		}

		return new \WP_REST_Response(
			array(
				'status' => 'ok',
				'paid'   => (bool) $order->is_paid(),
				'final'  => in_array( $order->get_status(), array( 'processing', 'completed', 'failed', 'cancelled', 'on-hold', 'refunded' ), true ),
			),
			200
		);
	}
}
