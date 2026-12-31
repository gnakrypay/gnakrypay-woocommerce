# GnakryPay for WooCommerce

Plugin WooCommerce (checkout hébergé GnakryPay) — GPL-2.0-or-later. Construit sur le SDK `gnakry/gnakrypay-php`.

- Commande validée **uniquement** par webhook signé, après relecture du paiement via l'API (référence, montant et devise contrôlés ; sinon commande en attente + note).
- Rattrapage planifié toutes les 10 min (Action Scheduler) et relecture sur la page de remerciement.
- HPOS et caisse en blocs déclarés ; GNF (extensible par le filtre `gnakrypay_supported_currencies`).
- Clés possibles dans `wp-config.php` : `GNAKRYPAY_SECRET_KEY`, `GNAKRYPAY_TEST_SECRET_KEY`, `GNAKRYPAY_WEBHOOK_SECRET`, `GNAKRYPAY_TEST_WEBHOOK_SECRET`.

## Développement
```bash
composer install && composer test     # logique métier, avec des faux (sans WordPress)
php bin/build.php                     # dist/gnakrypay-for-woocommerce.zip (SDK embarqué, espace de noms préfixé)
```
## Prérequis côté GnakryPay
- Le site doit être en **HTTPS** et son **domaine déclaré** dans votre compte GnakryPay : sinon l'API refuse l'adresse de retour (« ne fait partie d'aucun de vos domaines déclarés »).
- Webhook (mode test : `POST /v1/webhooks` ; événements `payment.success`, `payment.failed`, `payment.expired`) : adresse `https://votre-site/wp-json/gnakrypay/v1/webhook`, secret à copier dans les réglages.
- Boutique en GNF.

**État** : essayé en mode test sur un vrai WooCommerce (WordPress 7.2, WooCommerce 11.4, caisse en blocs) : création du paiement, retour, webhook signé reçu et traité par Action Scheduler, rejeu sans doublon, affichage de GnakryPay dans la caisse en blocs. Pas encore essayé : mode live, e-mails de commande (serveur de messagerie absent du site d'essai), remboursement (non implémenté dans le SDK).
