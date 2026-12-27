<?php
/**
 * Contrats minimaux entre la logique de paiement et WooCommerce.
 *
 * La logique (statuts, doublons, contrôle montant/référence) ne parle qu'à ces
 * interfaces : elle se teste sans WordPress, et WooCommerce n'est touché que dans
 * les adaptateurs.
 *
 * @package GnakryPay_Woo
 */

namespace GnakryPay_Woo;

defined( 'ABSPATH' ) || defined( 'GNAKRYPAY_WOO_TESTING' ) || exit;

interface Order_Port {
	public function id(): int;

	/** Total en entier (GNF : aucune sous-unité). */
	public function total_int(): int;

	public function currency(): string;

	public function status(): string;

	public function is_paid(): bool;

	public function meta( string $key ): string;

	public function set_meta( string $key, string $value ): void;

	public function set_status( string $status, string $note ): void;

	/** Marque payée (décompte du stock, statut « en cours »). */
	public function complete( string $transaction_id, string $note ): void;

	public function add_note( string $note ): void;

	public function save(): void;
}

interface Lock {
	/** Verrou par commande : un webhook et la page de remerciement ne la traitent pas ensemble. */
	public function acquire( int $order_id ): bool;

	public function release( int $order_id ): void;
}

interface Logger_Port {
	/** @param array<string, mixed> $context */
	public function log( string $level, string $message, array $context = array() ): void;
}
