<?php
/**
 * Webhooks et rattrapage : vérifie, relit le paiement chez GnakryPay, applique à la commande.
 *
 * @package GnakryPay_Woo
 */

namespace GnakryPay_Woo;

use Gnakry\GnakryPay\Exception\GnakryPayException;
use Gnakry\GnakryPay\Exception\InvalidConfigException;
use Gnakry\GnakryPay\Exception\NotFoundException;
use Gnakry\GnakryPay\GnakryPay;
use Gnakry\GnakryPay\Model\WebhookEvent;

defined( 'ABSPATH' ) || defined( 'GNAKRYPAY_WOO_TESTING' ) || exit;

interface Order_Repository {
	public function find_by_reference( string $reference ): ?Order_Port;

	public function find_by_id( int $id ): ?Order_Port;

	/** @return Order_Port[] commandes GnakryPay en attente, récentes, à relire. */
	public function pending_for_reconcile( int $limit ): array;
}

final class Event_Processor {

	/** @var GnakryPay */
	private $gp;
	/** @var Order_Repository */
	private $orders;
	/** @var Payment_Applier */
	private $applier;
	/** @var Logger_Port */
	private $logger;

	public function __construct( GnakryPay $gp, Order_Repository $orders, Payment_Applier $applier, Logger_Port $logger ) {
		$this->gp      = $gp;
		$this->orders  = $orders;
		$this->applier = $applier;
		$this->logger  = $logger;
	}

	/**
	 * Vérifie un webhook entrant. Retourne `[statut HTTP, tâche|null, message]` :
	 * 200 + tâche à exécuter hors requête, ou 400 (rejeté), ou 500 (à rejouer).
	 *
	 * @param array<string, mixed> $headers
	 * @return array{0:int,1:?array{type:string,payment_id:string,dedup:string},2:string}
	 */
	public function receive( string $body, array $headers ): array {
		try {
			$event = $this->gp->webhooks->constructEvent( $body, Reference::normalize_headers( $headers ) );
		} catch ( InvalidConfigException $e ) {
			$this->logger->log( 'error', 'Webhook reçu mais secret non configuré' );

			return array( 500, null, 'configuration' );
		} catch ( GnakryPayException $e ) {
			$this->logger->log( 'warning', 'Webhook refusé : ' . get_class( $e ), array( 'message' => $e->getMessage() ) );

			return array( 400, null, 'refused' );
		}

		$payment = $event->payment();
		$paiements = array( WebhookEvent::PAYMENT_SUCCESS, WebhookEvent::PAYMENT_FAILED, WebhookEvent::PAYMENT_EXPIRED );
		if ( null === $payment || ! in_array( $event->type, $paiements, true ) ) {
			return array( 200, null, 'ignored' );
		}

		return array( 200, array( 'type' => $event->type, 'payment_id' => $payment->id, 'dedup' => $event->dedupKey() ), 'queued' );
	}

	/**
	 * Traite un événement déjà vérifié : relit le paiement (source de vérité) puis l'applique.
	 *
	 * @return string résultat de {@see Payment_Applier} ou `unknown_order`
	 * @throws GnakryPayException si la relecture échoue : l'appelant doit rejouer
	 */
	public function process( string $payment_id, string $dedup_key ): string {
		$payment = $this->gp->payments->retrieve( $payment_id );

		$order = '' !== (string) $payment->reference ? $this->orders->find_by_reference( (string) $payment->reference ) : null;
		if ( null === $order && isset( $payment->metadata['order_id'] ) ) {
			$candidate = $this->orders->find_by_id( (int) $payment->metadata['order_id'] );
			if ( null !== $candidate && $candidate->meta( Payment_Applier::META_REFERENCE ) === (string) $payment->reference ) {
				$order = $candidate;
			}
		}
		if ( null === $order ) {
			$this->logger->log( 'warning', 'Paiement sans commande correspondante', array( 'payment' => $payment_id ) );

			return 'unknown_order';
		}

		return $this->applier->apply( $order, $payment, $dedup_key );
	}

	/**
	 * Relit l'état d'une commande depuis GnakryPay (page de remerciement, tâche de rattrapage).
	 */
	public function reconcile( Order_Port $order ): string {
		$reference = $order->meta( Payment_Applier::META_REFERENCE );
		if ( '' === $reference ) {
			return 'no_reference';
		}
		try {
			$payment = $this->gp->payments->findByReference( $reference );
		} catch ( NotFoundException $e ) {
			return 'not_found';
		} catch ( GnakryPayException $e ) {
			$this->logger->log( 'warning', 'Relecture impossible : ' . $e->getMessage(), array( 'order' => $order->id() ) );

			return 'error';
		}
		if ( null === $payment ) {
			return 'not_found';
		}

		return $this->applier->apply( $order, $payment );
	}

	/** Tâche planifiée : relit toutes les commandes encore en attente. */
	public function reconcile_pending( int $limit = 50 ): int {
		$count = 0;
		foreach ( $this->orders->pending_for_reconcile( $limit ) as $order ) {
			$result = $this->reconcile( $order );
			if ( Payment_Applier::APPLIED === $result ) {
				++$count;
			}
		}

		return $count;
	}
}
