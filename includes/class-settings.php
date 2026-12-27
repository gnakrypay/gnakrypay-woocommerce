<?php
/**
 * Lecture des réglages : clés (constantes de wp-config.php en priorité), mode, durée.
 *
 * @package GnakryPay_Woo
 */

namespace GnakryPay_Woo;

defined( 'ABSPATH' ) || defined( 'GNAKRYPAY_WOO_TESTING' ) || exit;

final class Settings {

	/** Devises ouvertes. GNF seulement tant que l'API n'accepte pas XOF ni XAF (filtre : `gnakrypay_supported_currencies`). */
	public const SUPPORTED_CURRENCIES = array( 'GNF' );

	/** @var array<string, string> */
	private $options;
	/** @var callable(string): ?string lit une constante PHP, ou null si elle n'existe pas */
	private $constant;

	/**
	 * @param array<string, string> $options options du moyen de paiement
	 * @param callable|null         $constant lecteur de constantes (remplaçable en test)
	 */
	public function __construct( array $options, ?callable $constant = null ) {
		$this->options  = $options;
		$this->constant = $constant ? $constant : static function ( string $name ): ?string {
			return defined( $name ) ? (string) constant( $name ) : null;
		};
	}

	public function is_enabled(): bool {
		return 'yes' === $this->get( 'enabled' );
	}

	public function is_test_mode(): bool {
		return 'yes' === $this->get( 'testmode', 'yes' );
	}

	public function secret_key(): string {
		$constant = ( $this->constant )( $this->is_test_mode() ? 'GNAKRYPAY_TEST_SECRET_KEY' : 'GNAKRYPAY_SECRET_KEY' );
		if ( null === $constant || '' === $constant ) {
			$constant = ( $this->constant )( 'GNAKRYPAY_SECRET_KEY' );
			// Une constante unique ne sert que si sa famille de préfixe correspond au mode.
			$prefix = $this->is_test_mode() ? 'sk_test_' : 'sk_live_';
			if ( null !== $constant && 0 !== strpos( $constant, $prefix ) ) {
				$constant = null;
			}
		}
		if ( null !== $constant && '' !== $constant ) {
			return trim( $constant );
		}

		return trim( $this->get( $this->is_test_mode() ? 'test_secret_key' : 'live_secret_key' ) );
	}

	public function webhook_secret(): string {
		$constant = ( $this->constant )( $this->is_test_mode() ? 'GNAKRYPAY_TEST_WEBHOOK_SECRET' : 'GNAKRYPAY_WEBHOOK_SECRET' );
		if ( null !== $constant && '' !== $constant ) {
			return trim( $constant );
		}

		return trim( $this->get( $this->is_test_mode() ? 'test_webhook_secret' : 'live_webhook_secret' ) );
	}

	public function has_credentials(): bool {
		$key    = $this->secret_key();
		$prefix = $this->is_test_mode() ? 'sk_test_' : 'sk_live_';

		return 0 === strpos( $key, $prefix ) && strlen( $key ) > 12;
	}

	/** @return string[] opérateurs proposés ; vide = tous ceux ouverts sur le compte. */
	public function allowed_operators(): array {
		$raw = $this->options['allowed_operators'] ?? array();
		if ( ! is_array( $raw ) ) {
			return array();
		}

		return array_values( array_filter( $raw, static function ( $code ): bool {
			return is_string( $code ) && 1 === preg_match( '/^[A-Z][A-Z0-9_]{1,30}$/', $code );
		} ) );
	}

	/** Validité du lien de paiement, en minutes (5 à 1440 ; 30 par défaut). */
	public function link_expiry_minutes(): int {
		$minutes = (int) $this->get( 'link_expiry', '30' );

		return $minutes >= 5 && $minutes <= 1440 ? $minutes : 30;
	}

	public function status_after_payment(): string {
		return 'completed' === $this->get( 'status_after_payment', 'processing' ) ? 'completed' : 'processing';
	}

	public function is_debug(): bool {
		return 'yes' === $this->get( 'debug', 'no' );
	}

	private function get( string $key, string $default = '' ): string {
		$value = $this->options[ $key ] ?? $default;

		return is_string( $value ) ? $value : $default;
	}
}
