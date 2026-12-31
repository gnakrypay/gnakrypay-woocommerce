=== GnakryPay for WooCommerce ===
Contributors: gnakrypay
Tags: payment, mobile money, guinea, orange money, mtn
Requires at least: 6.0
Tested up to: 6.7
Requires PHP: 7.4
Stable tag: 0.1.1
License: GPLv2 or later

Encaissez en Orange Money, MTN MoMo et par carte avec GnakryPay.

== Description ==
Le client est redirigé vers une page de paiement sécurisée GnakryPay ; la commande est validée par webhook signé, jamais sur la simple URL de retour. Compatible HPOS et caisse en blocs. Devise : GNF.

== Installation ==
1. Installez et activez le plugin (WooCommerce requis).
2. WooCommerce › Réglages › Paiements › GnakryPay : saisissez vos clés (de préférence dans wp-config.php : GNAKRYPAY_SECRET_KEY, GNAKRYPAY_WEBHOOK_SECRET).
3. Déclarez l'adresse du webhook affichée dans votre tableau de bord GnakryPay.
4. Testez en mode test, puis passez en live.

== Changelog ==
= 0.1.1 =
* Recherche d'une commande par référence de paiement revérifiée côté PHP : un paiement ne peut plus être attribué à une autre commande si la base renvoie un mauvais résultat.
* Échec de création du paiement : la raison réelle est visible des gestionnaires (note de commande et avis), le client voit un message générique. Essayé en mode test sur un vrai WooCommerce (caisse en blocs, webhook signé).
= 0.1.0 =
* Première version : checkout hébergé, webhooks signés, rattrapage planifié.
