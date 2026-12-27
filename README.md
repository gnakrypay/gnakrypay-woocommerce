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
**État** : la logique (`includes/` hors adaptateurs WP) est testée ; la glu WordPress/WooCommerce (passerelle, REST, blocs) est vérifiée par lint seulement et doit être essayée sur un vrai WooCommerce avant toute mise en production.
