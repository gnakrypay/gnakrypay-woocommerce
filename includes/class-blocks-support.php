<?php
/**
 * Prise en charge de la caisse en blocs (Cart & Checkout Blocks).
 *
 * @package GnakryPay_Woo
 */

namespace GnakryPay_Woo;

use Automattic\WooCommerce\Blocks\Payments\Integrations\AbstractPaymentMethodType;

defined( 'ABSPATH' ) || exit;

final class Blocks_Support extends AbstractPaymentMethodType {

	/** @var string */
	protected $name = Plugin::GATEWAY_ID;

	public function initialize(): void {
		$this->settings = get_option( 'woocommerce_' . Plugin::GATEWAY_ID . '_settings', array() );
	}

	public function is_active(): bool {
		return 'yes' === ( $this->settings['enabled'] ?? 'no' );
	}

	/** @return array<int, string> */
	public function get_payment_method_script_handles(): array {
		wp_register_script( 'gnakrypay-blocks', GNAKRYPAY_WOO_URL . 'assets/js/blocks.js', array( 'wc-blocks-registry', 'wc-settings', 'wp-element', 'wp-html-entities' ), GNAKRYPAY_WOO_VERSION, true );

		return array( 'gnakrypay-blocks' );
	}

	/** @return array<string, mixed> */
	public function get_payment_method_data(): array {
		return array(
			'title'       => $this->settings['title'] ?? 'GnakryPay',
			'description' => $this->settings['description'] ?? '',
			'supports'    => array( 'products' ),
		);
	}
}
