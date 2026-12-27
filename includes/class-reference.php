<?php
/**
 * Références de paiement et lecture des en-têtes de webhook.
 *
 * @package GnakryPay_Woo
 */

namespace GnakryPay_Woo;

defined( 'ABSPATH' ) || defined( 'GNAKRYPAY_WOO_TESTING' ) || exit;

final class Reference {

	/**
	 * `WC-<numéro de commande>-<4 caractères aléatoires>` : unique même si le client repaye
	 * la même commande (l'API refuse une référence réutilisée).
	 */
	public static function build( string $order_number ): string {
		$clean = preg_replace( '/[^A-Za-z0-9]/', '', $order_number );
		$clean = '' === $clean ? '0' : substr( $clean, 0, 40 );

		return 'WC-' . $clean . '-' . substr( bin2hex( random_bytes( 3 ) ), 0, 4 );
	}

	/**
	 * L'API REST de WordPress rend les en-têtes en minuscules avec des `_` : on retrouve
	 * `x-gnakrypay-signature`, que le SDK attend.
	 *
	 * @param array<string, mixed> $headers
	 * @return array<string, string>
	 */
	public static function normalize_headers( array $headers ): array {
		$out = array();
		foreach ( $headers as $name => $value ) {
			if ( ! is_string( $name ) ) {
				continue;
			}
			if ( is_array( $value ) ) {
				$value = reset( $value );
			}
			if ( is_string( $value ) || is_int( $value ) ) {
				$out[ strtolower( str_replace( '_', '-', $name ) ) ] = (string) $value;
			}
		}

		return $out;
	}
}
