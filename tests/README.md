# Tests

Deux suites PHPUnit :

* **unit** : lecture des réponses de l'API La Poste (fixtures JSON dans `fixtures/`), sans PrestaShop.
* **integration** : dans un PrestaShop installé avec ses données de démo et le module installé. Elles vérifient l'installation (hooks, onglet, jeton), la sélection des commandes à suivre, le changement d'état des commandes et l'appel de la tâche cron par le serveur web.

## Installer les outils

```sh
composer install
```

PHPUnit est installé dans `tests/vendor/` (et non dans `vendor/`, que PrestaShop charge automatiquement pour les modules actifs). Ne pas inclure `tests/vendor/` dans le zip du module.

## Tests unitaires

```sh
php tests/vendor/bin/phpunit --testsuite unit
```

## Tests d'intégration

Avec Docker, comme sur GitHub Actions :

```sh
tests/ci/run-integration.sh 8.2   # image prestashop/prestashop:8.2
tests/ci/run-integration.sh 9     # image prestashop/prestashop:9
```

Le script démarre MariaDB et PrestaShop, installe le module puis lance les tests. `LPS_KEEP=1` garde les conteneurs pour déboguer.

Sur une boutique de test existante (jamais en production : les tests modifient la première commande et la configuration du module) :

```sh
PS_ROOT_DIR=/chemin/vers/prestashop php tests/vendor/bin/phpunit --testsuite integration
```

## Fixtures

`sandbox-*.json` sont des réponses réelles de l'API Suivi v2 en sandbox (colis livré, colis en cours, numéro inconnu). `future-api.json` et `malformed-api.json` simulent une API qui ajoute des clés ou renvoie des valeurs inattendues : le module doit continuer à fonctionner.
