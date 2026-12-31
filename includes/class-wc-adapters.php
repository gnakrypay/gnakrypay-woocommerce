<?php
/**
 * Adaptateurs WooCommerce : commande, verrou, journal, recherche de commandes.
 * Seul endroit où la logique touche à `WC_Order`.
 *
 * @package GnakryPay_Woo
 */

namespace GnakryPay_Woo;

defined( 'ABSPATH' ) || exit;

final class WC_Order_Adapter implements Order_Port {

	/** @var \WC_Order */
	private $order;

	public function __construct( \WC_Order $order ) {
		$this->order = $order;
	}

	public function id(): int {
		return (int) $this->order->get_id();
	}

	public function total_int(): int {
		return (int) round( (float) $this->order->get_total() );
	}

	public function currency(): string {
		return (string) $this->order->get_currency();
	}

	public function status(): string {
		return (string) $this->order->get_status();
	}

	public function is_paid(): bool {
		return (bool) $this->order->is_paid();
	}

	public function meta( string $key ): string {
		$value = $this->order->get_meta( $key, true );

		return is_scalar( $value ) ? (string) $value : '';
	}

	public function set_meta( string $key, string $value ): void {
		$this->order->update_meta_data( $key, $value );
	}

	public function set_status( string $status, string $note ): void {
		$this->order->update_status( $status, $note . ' ' );
	}

	public function complete( string $transaction_id, string $note ): void {
		$this->order->payment_complete( $transaction_id );
		$this->order->add_order_note( $note );
	}

	public function add_note( string $note ): void {
		$this->order->add_order_note( $note );
	}

	public function save(): void {
		$this->order->save();
	}
}

/**
 * Verrou par commande, atomique : `add_option` échoue si la ligne existe déjà.
 * Un verrou plus vieux que 60 secondes est considéré abandonné.
 */
final class Option_Lock implements Lock {

	private const TTL = 60;

	public function acquire( int $order_id ): bool {
		$name = $this->name( $order_id );
		if ( add_option( $name, time(), '', 'no' ) ) {
			return true;
		}
		$since = (int) get_option( $name, 0 );
		if ( $since > 0 && ( time() - $since ) > self::TTL ) {
			delete_option( $name );

			return (bool) add_option( $name, time(), '', 'no' );
		}

		return false;
	}

	public function release( int $order_id ): void {
		delete_option( $this->name( $order_id ) );
	}

	private function name( int $order_id ): string {
		return 'gnakrypay_lock_' . $order_id;
	}
}

final class WC_Logger_Adapter implements Logger_Port {

	/** @var bool */
	private $debug;

	public function __construct( bool $debug ) {
		$this->debug = $debug;
	}

	public function log( string $level, string $message, array $context = array() ): void {
		if ( ! $this->debug && ! in_array( $level, array( 'error', 'warning' ), true ) ) {
			return;
		}
		if ( ! function_exists( 'wc_get_logger' ) ) {
			return;
		}
		// Jamais de clé, de secret ni de numéro de téléphone complet dans le journal.
		unset( $context['phone'], $context['secret_key'], $context['webhook_secret'] );
		wc_get_logger()->log( $level, $message . ( $context ? ' ' . wp_json_encode( $context ) : '' ), array( 'source' => 'gnakrypay' ) );
	}
}

final class WC_Order_Repository implements Order_Repository {

	public function find_by_reference( string $reference ): ?Order_Port {
		if ( '' === $reference ) {
			return null;
		}
		// Chaque candidat est revérifié : on ne fait jamais confiance au seul filtre de la base, qui peut renvoyer
		// une autre commande (moteur de base non standard, extension de cache…). Un paiement ne doit jamais
		// être attribué à la mauvaise commande.
		$candidates = wc_get_orders(
			array(
				'limit'      => 5,
				'orderby'    => 'date',
				'order'      => 'DESC',
				'meta_query' => array(
					array(
						'key'   => Payment_Applier::META_REFERENCE,
						'value' => $reference,
					),
				),
			)
		);
		foreach ( (array) $candidates as $candidate ) {
			if ( $candidate instanceof \WC_Order && (string) $candidate->get_meta( Payment_Applier::META_REFERENCE ) === $reference ) {
				return new WC_Order_Adapter( $candidate );
			}
		}
		// Repli : les commandes GnakryPay récentes, comparées côté PHP.
		$recent = wc_get_orders(
			array(
				'limit'          => 100,
				'orderby'        => 'date',
				'order'          => 'DESC',
				'payment_method' => 'gnakrypay',
			)
		);
		foreach ( (array) $recent as $candidate ) {
			if ( $candidate instanceof \WC_Order && (string) $candidate->get_meta( Payment_Applier::META_REFERENCE ) === $reference ) {
				return new WC_Order_Adapter( $candidate );
			}
		}

		return null;
	}

	public function find_by_id( int $id ): ?Order_Port {
		$order = $id > 0 ? wc_get_order( $id ) : false;

		return $order instanceof \WC_Order && 'gnakrypay' === $order->get_payment_method() ? new WC_Order_Adapter( $order ) : null;
	}

	public function pending_for_reconcile( int $limit ): array {
		$orders = wc_get_orders(
			array(
				'limit'          => $limit,
				'status'         => array( 'pending', 'on-hold', 'failed' ),
				'payment_method' => 'gnakrypay',
				'date_created'   => '>' . ( time() - DAY_IN_SECONDS ),
				'orderby'        => 'date',
				'order'          => 'DESC',
			)
		);

		$out = array();
		foreach ( $orders as $order ) {
			if ( $order instanceof \WC_Order && '' !== (string) $order->get_meta( Payment_Applier::META_REFERENCE, true ) ) {
				$out[] = new WC_Order_Adapter( $order );
			}
		}

		return $out;
	}
}
