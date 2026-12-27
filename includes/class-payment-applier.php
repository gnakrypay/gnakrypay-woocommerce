<?php
/**
 * Applique l'état réel d'un paiement GnakryPay à une commande.
 *
 * Règles :
 *  - seul le statut serveur compte (jamais le retour du navigateur) ;
 *  - une commande déjà payée n'est jamais rétrogradée ;
 *  - un succès n'est accepté que si référence, montant et devise correspondent ;
 *  - un événement déjà traité (même type, même paiement) est ignoré.
 *
 * @package GnakryPay_Woo
 */

namespace GnakryPay_Woo;

use Gnakry\GnakryPay\Enum\PaymentStatus;
use Gnakry\GnakryPay\Model\Payment;

defined( 'ABSPATH' ) || defined( 'GNAKRYPAY_WOO_TESTING' ) || exit;

final class Payment_Applier {

	public const APPLIED       = 'applied';
	public const IGNORED       = 'ignored';
	public const DUPLICATE     = 'duplicate';
	public const MISMATCH      = 'mismatch';
	public const BUSY          = 'busy';
	public const NOT_FINAL     = 'not_final';

	public const META_EVENTS    = '_gnakrypay_events';
	public const META_TO_VERIFY = '_gnakrypay_to_verify';
	public const META_PAYMENT   = '_gnakrypay_payment_id';
	public const META_REFERENCE = '_gnakrypay_reference';

	/** @var Lock */
	private $lock;
	/** @var Logger_Port */
	private $logger;
	/** @var string `processing` ou `completed` : statut après un paiement réussi. */
	private $status_after_payment;

	public function __construct( Lock $lock, Logger_Port $logger, string $status_after_payment = 'processing' ) {
		$this->lock                 = $lock;
		$this->logger               = $logger;
		$this->status_after_payment = 'completed' === $status_after_payment ? 'completed' : 'processing';
	}

	/**
	 * @param string $event_key clé de déduplication (`type:payment_id`), ou chaîne vide pour une relecture.
	 */
	public function apply( Order_Port $order, Payment $payment, string $event_key = '' ): string {
		if ( ! $this->lock->acquire( $order->id() ) ) {
			return self::BUSY;
		}
		try {
			return $this->apply_locked( $order, $payment, $event_key );
		} finally {
			$this->lock->release( $order->id() );
		}
	}

	private function apply_locked( Order_Port $order, Payment $payment, string $event_key ): string {
		$status = $payment->status;
		if ( ! in_array( $status, array( PaymentStatus::SUCCESS, PaymentStatus::FAILED, PaymentStatus::EXPIRED ), true ) ) {
			return self::NOT_FINAL;
		}

		$done = $this->events( $order );
		$key  = ( '' !== $event_key ? $event_key : 'status:' . $status ) . ':' . $payment->id;
		if ( in_array( $key, $done, true ) ) {
			return self::DUPLICATE;
		}

		if ( PaymentStatus::SUCCESS === $status ) {
			$outcome = $this->apply_success( $order, $payment );
		} else {
			$outcome = $this->apply_failure( $order, $payment );
		}

		if ( self::APPLIED === $outcome || self::MISMATCH === $outcome ) {
			$done[] = $key;
			$order->set_meta( self::META_EVENTS, (string) wp_json_encode_safe( array_slice( $done, -20 ) ) );
			$order->save();
		}

		return $outcome;
	}

	private function apply_success( Order_Port $order, Payment $payment ): string {
		if ( $order->is_paid() ) {
			return self::IGNORED;
		}

		$problems = array();
		$expected = $order->meta( self::META_REFERENCE );
		if ( '' === $expected || $payment->reference !== $expected ) {
			$problems[] = 'référence';
		}
		if ( $payment->amount !== $order->total_int() ) {
			$problems[] = 'montant (' . $payment->amount . ' reçu, ' . $order->total_int() . ' attendu)';
		}
		if ( strtoupper( $payment->currency ) !== strtoupper( $order->currency() ) ) {
			$problems[] = 'devise';
		}

		if ( array() !== $problems ) {
			$order->set_meta( self::META_TO_VERIFY, '1' );
			$order->set_status(
				'on-hold',
				'GnakryPay : paiement ' . $payment->id . ' reçu mais ' . implode( ', ', $problems ) . ' différent(s) de la commande. À vérifier avant toute livraison.'
			);
			$this->logger->log( 'error', 'Paiement incohérent avec la commande', array( 'order' => $order->id(), 'payment' => $payment->id ) );

			return self::MISMATCH;
		}

		$order->set_meta( self::META_PAYMENT, $payment->id );
		$order->complete(
			$payment->id,
			sprintf(
				'Paiement GnakryPay confirmé (%s). Opérateur : %s. Frais : %d GNF.',
				$payment->id,
				$payment->operator ?? 'inconnu',
				$payment->fee
			)
		);
		if ( 'completed' === $this->status_after_payment ) {
			$order->set_status( 'completed', 'Statut « terminée » demandé dans les réglages GnakryPay.' );
		}

		return self::APPLIED;
	}

	private function apply_failure( Order_Port $order, Payment $payment ): string {
		if ( $order->is_paid() || in_array( $order->status(), array( 'completed', 'refunded', 'cancelled' ), true ) ) {
			return self::IGNORED;
		}
		if ( PaymentStatus::EXPIRED === $payment->status ) {
			$order->set_status( 'cancelled', 'GnakryPay : lien de paiement expiré sans paiement.' );
		} else {
			$order->set_status( 'failed', 'GnakryPay : paiement ' . $payment->id . ' échoué ou refusé.' );
		}

		return self::APPLIED;
	}

	/** @return string[] */
	private function events( Order_Port $order ): array {
		$raw = $order->meta( self::META_EVENTS );
		$list = '' === $raw ? array() : json_decode( $raw, true );

		return is_array( $list ) ? array_values( array_filter( $list, 'is_string' ) ) : array();
	}
}

/** Encodage JSON sans dépendre de WordPress (tests) : `wp_json_encode` quand il existe. */
function wp_json_encode_safe( $data ) {
	return function_exists( 'wp_json_encode' ) ? wp_json_encode( $data ) : json_encode( $data );
}
