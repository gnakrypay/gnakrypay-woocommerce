<?php
/**
 * Moyen de paiement WooCommerce « GnakryPay » (checkout hébergé).
 *
 * @package GnakryPay_Woo
 */

namespace GnakryPay_Woo;

use Gnakry\GnakryPay\Exception\GnakryPayException;

defined( 'ABSPATH' ) || exit;

final class Gateway extends \WC_Payment_Gateway {

	public function __construct() {
		$this->id                 = Plugin::GATEWAY_ID;
		$this->method_title       = 'GnakryPay';
		$this->method_description = __( 'Encaissez en Orange Money, MTN MoMo et par carte via GnakryPay. Le client paie sur une page sécurisée.', 'gnakrypay-for-woocommerce' );
		$this->has_fields         = false;
		$this->supports           = array( 'products' );

		$this->init_form_fields();
		$this->init_settings();

		$this->title       = $this->get_option( 'title', __( 'Mobile money et carte (GnakryPay)', 'gnakrypay-for-woocommerce' ) );
		$this->description = $this->get_option( 'description', __( 'Payez avec Orange Money, MTN MoMo ou votre carte bancaire.', 'gnakrypay-for-woocommerce' ) );

		add_action( 'woocommerce_update_options_payment_gateways_' . $this->id, array( $this, 'process_admin_options' ) );
		add_action( 'woocommerce_thankyou_' . $this->id, array( $this, 'thankyou' ) );
		add_action( 'wp_ajax_gnakrypay_test_connection', array( $this, 'ajax_test_connection' ) );
		add_action( 'admin_footer', array( $this, 'admin_script' ) );
	}

	public function init_form_fields(): void {
		$this->form_fields = array(
			'enabled'            => array( 'title' => __( 'Activer', 'gnakrypay-for-woocommerce' ), 'type' => 'checkbox', 'label' => __( 'Activer GnakryPay', 'gnakrypay-for-woocommerce' ), 'default' => 'no' ),
			'title'              => array( 'title' => __( 'Titre', 'gnakrypay-for-woocommerce' ), 'type' => 'text', 'default' => __( 'Mobile money et carte (GnakryPay)', 'gnakrypay-for-woocommerce' ), 'desc_tip' => true, 'description' => __( 'Affiché au client à la caisse.', 'gnakrypay-for-woocommerce' ) ),
			'description'        => array( 'title' => __( 'Description', 'gnakrypay-for-woocommerce' ), 'type' => 'textarea', 'default' => __( 'Payez avec Orange Money, MTN MoMo ou votre carte bancaire.', 'gnakrypay-for-woocommerce' ) ),
			'testmode'           => array( 'title' => __( 'Mode test', 'gnakrypay-for-woocommerce' ), 'type' => 'checkbox', 'label' => __( 'Utiliser les clés de test (aucun vrai argent)', 'gnakrypay-for-woocommerce' ), 'default' => 'yes' ),
			'test_secret_key'    => array( 'title' => __( 'Clé secrète de test', 'gnakrypay-for-woocommerce' ), 'type' => 'password', 'placeholder' => 'sk_test_…' ),
			'test_webhook_secret' => array( 'title' => __( 'Secret webhook de test', 'gnakrypay-for-woocommerce' ), 'type' => 'password' ),
			'live_secret_key'    => array( 'title' => __( 'Clé secrète live', 'gnakrypay-for-woocommerce' ), 'type' => 'password', 'placeholder' => 'sk_live_…' ),
			'live_webhook_secret' => array( 'title' => __( 'Secret webhook live', 'gnakrypay-for-woocommerce' ), 'type' => 'password' ),
			'webhook_url'        => array( 'title' => __( 'Adresse du webhook', 'gnakrypay-for-woocommerce' ), 'type' => 'title', 'description' => sprintf( /* translators: %s: URL */ __( 'Déclarez cette adresse dans votre tableau de bord GnakryPay : <code>%s</code>', 'gnakrypay-for-woocommerce' ), esc_html( rest_url( 'gnakrypay/v1/webhook' ) ) ) ),
			'allowed_operators'  => array( 'title' => __( 'Moyens proposés', 'gnakrypay-for-woocommerce' ), 'type' => 'multiselect', 'class' => 'wc-enhanced-select', 'default' => array(), 'description' => __( 'Vide = tous les moyens activés sur votre compte.', 'gnakrypay-for-woocommerce' ), 'desc_tip' => true, 'options' => array( 'ORANGE_GN' => 'Orange Money', 'MTN_GN' => 'MTN MoMo', 'VISA' => 'Visa', 'MASTERCARD' => 'Mastercard', 'PAYCARD_GN' => 'PayCard', 'WAVE_GN' => 'Wave' ) ),
			'link_expiry'        => array( 'title' => __( 'Durée du lien (minutes)', 'gnakrypay-for-woocommerce' ), 'type' => 'number', 'default' => '30', 'custom_attributes' => array( 'min' => 5, 'max' => 1440 ) ),
			'status_after_payment' => array( 'title' => __( 'Statut après paiement', 'gnakrypay-for-woocommerce' ), 'type' => 'select', 'default' => 'processing', 'options' => array( 'processing' => __( 'En cours', 'gnakrypay-for-woocommerce' ), 'completed' => __( 'Terminée', 'gnakrypay-for-woocommerce' ) ) ),
			'debug'              => array( 'title' => __( 'Journal détaillé', 'gnakrypay-for-woocommerce' ), 'type' => 'checkbox', 'label' => __( 'Activer (WooCommerce › État › Journaux, source « gnakrypay »)', 'gnakrypay-for-woocommerce' ), 'default' => 'no' ),
			'test_connection'    => array( 'title' => __( 'Connexion', 'gnakrypay-for-woocommerce' ), 'type' => 'title', 'description' => '<button type="button" class="button" id="gnakrypay-test">' . esc_html__( 'Tester la connexion', 'gnakrypay-for-woocommerce' ) . '</button> <span id="gnakrypay-test-result"></span>' ),
		);
	}

	private function settings_object(): Settings {
		return Plugin::instance()->settings();
	}

	public function is_available(): bool {
		if ( 'yes' !== $this->enabled ) {
			return false;
		}
		$settings = $this->settings_object();
		if ( ! $settings->has_credentials() ) {
			return false;
		}
		$devises = apply_filters( 'gnakrypay_supported_currencies', Settings::SUPPORTED_CURRENCIES );

		return in_array( get_woocommerce_currency(), (array) $devises, true );
	}

	/** @param int $order_id */
	public function process_payment( $order_id ): array {
		$order = wc_get_order( $order_id );
		if ( ! $order instanceof \WC_Order ) {
			return array( 'result' => 'failure' );
		}
		$plugin   = Plugin::instance();
		$settings = $plugin->settings();
		$sdk      = $plugin->sdk( $settings );
		if ( null === $sdk ) {
			wc_add_notice( __( 'Le paiement n’est pas disponible pour le moment.', 'gnakrypay-for-woocommerce' ), 'error' );

			return array( 'result' => 'failure' );
		}

		// Une référence neuve à chaque tentative : un ancien lien ne peut pas valider la nouvelle.
		$reference = Reference::build( $order->get_order_number() );
		$order->update_meta_data( Payment_Applier::META_REFERENCE, $reference );

		$params = array(
			'amount'      => (int) round( (float) $order->get_total() ),
			'currency'    => $order->get_currency(),
			'reference'   => $reference,
			'return_url'  => $this->get_return_url( $order ),
			'cancel_url'  => wc_get_checkout_url(),
			'description' => sprintf( /* translators: %s: order number */ __( 'Commande %s', 'gnakrypay-for-woocommerce' ), $order->get_order_number() ),
			'metadata'    => array( 'order_id' => (string) $order->get_id(), 'site' => home_url() ),
			'expires_in_minutes' => $settings->link_expiry_minutes(),
		);
		$operators = $settings->allowed_operators();
		if ( $operators ) {
			$params['allowed_operators'] = $operators;
		}

		try {
			$checkout = $sdk->payments->createCheckout( $params );
		} catch ( GnakryPayException $e ) {
			( new WC_Logger_Adapter( $settings->is_debug() ) )->log( 'error', 'Création du paiement refusée : ' . $e->getMessage(), array( 'order' => $order->get_id() ) );
			// Le détail (clé refusée, domaine non déclaré…) reste réservé à l'administration :
			// note de commande + message affiché seulement à un gestionnaire de la boutique.
			$order->add_order_note( sprintf( /* translators: %s: error message */ __( 'Création du paiement GnakryPay impossible : %s', 'gnakrypay-for-woocommerce' ), $e->getMessage() ) );
			$order->save();
			$notice = __( 'Le paiement n’a pas pu être lancé. Réessayez ou choisissez un autre moyen.', 'gnakrypay-for-woocommerce' );
			if ( current_user_can( 'manage_woocommerce' ) ) {
				/* translators: %s: error message */
				$notice .= ' ' . sprintf( __( '[Visible des administrateurs seulement] Raison : %s', 'gnakrypay-for-woocommerce' ), $e->getMessage() );
			}
			wc_add_notice( $notice, 'error' );

			return array( 'result' => 'failure' );
		}

		$order->update_status( 'pending', __( 'En attente du paiement GnakryPay.', 'gnakrypay-for-woocommerce' ) . ' ' );
		$order->add_order_note( sprintf( /* translators: %s: reference */ __( 'Lien de paiement GnakryPay créé (%s).', 'gnakrypay-for-woocommerce' ), $reference ) );
		$order->save();
		WC()->cart->empty_cart();

		return array( 'result' => 'success', 'redirect' => $checkout->url );
	}

	/** Page de remerciement : confirme l'état réel en interrogeant le serveur, jamais l'URL de retour. */
	public function thankyou( $order_id ): void {
		$order = wc_get_order( $order_id );
		if ( ! $order instanceof \WC_Order || $order->is_paid() ) {
			return;
		}
		wp_enqueue_script( 'gnakrypay-thankyou', GNAKRYPAY_WOO_URL . 'assets/js/thankyou.js', array(), GNAKRYPAY_WOO_VERSION, true );
		wp_localize_script(
			'gnakrypay-thankyou',
			'gnakrypayThankyou',
			array(
				'url'     => esc_url_raw( rest_url( 'gnakrypay/v1/order-status' ) ),
				'orderId' => $order->get_id(),
				'key'     => $order->get_order_key(),
				'waiting' => __( 'Paiement en cours de confirmation…', 'gnakrypay-for-woocommerce' ),
				'paid'    => __( 'Paiement confirmé. Merci !', 'gnakrypay-for-woocommerce' ),
				'late'    => __( 'Nous n’avons pas encore reçu la confirmation. Vous serez prévenu par e-mail dès qu’elle arrive.', 'gnakrypay-for-woocommerce' ),
			)
		);
		echo '<p id="gnakrypay-status" role="status">' . esc_html__( 'Paiement en cours de confirmation…', 'gnakrypay-for-woocommerce' ) . '</p>';
	}

	public function ajax_test_connection(): void {
		check_ajax_referer( 'gnakrypay_test', 'nonce' );
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( array( 'message' => __( 'Accès refusé.', 'gnakrypay-for-woocommerce' ) ), 403 );
		}
		$sdk = Plugin::instance()->sdk();
		if ( null === $sdk ) {
			wp_send_json_error( array( 'message' => __( 'Clé secrète manquante pour le mode choisi (enregistrez d’abord les réglages).', 'gnakrypay-for-woocommerce' ) ) );
		}
		try {
			$sdk->payments->all( array( 'limit' => 1 ) );
		} catch ( GnakryPayException $e ) {
			wp_send_json_error( array( 'message' => $e->getMessage() ) );
		}
		wp_send_json_success( array( 'message' => __( 'Connexion réussie.', 'gnakrypay-for-woocommerce' ) ) );
	}

	public function admin_script(): void {
		if ( ! isset( $_GET['section'] ) || Plugin::GATEWAY_ID !== sanitize_key( wp_unslash( $_GET['section'] ) ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			return;
		}
		$nonce = wp_create_nonce( 'gnakrypay_test' );
		?>
		<script>
		document.addEventListener('DOMContentLoaded', function () {
			var b = document.getElementById('gnakrypay-test'), r = document.getElementById('gnakrypay-test-result');
			if (!b) { return; }
			b.addEventListener('click', function () {
				r.textContent = '…';
				var f = new FormData();
				f.append('action', 'gnakrypay_test_connection');
				f.append('nonce', <?php echo wp_json_encode( $nonce ); ?>);
				fetch(ajaxurl, { method: 'POST', body: f, credentials: 'same-origin' })
					.then(function (x) { return x.json(); })
					.then(function (j) { r.textContent = (j.data && j.data.message) || ''; r.style.color = j.success ? 'green' : 'crimson'; })
					.catch(function () { r.textContent = 'Erreur réseau'; r.style.color = 'crimson'; });
			});
		});
		</script>
		<?php
	}
}
