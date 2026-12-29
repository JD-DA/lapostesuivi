# La Poste Suivi

**Module PrestaShop de suivi des colis La Poste, Colissimo et Chronopost, avec mise à jour automatique de l'état des commandes.**

[![Tests](https://github.com/JD-DA/lapostesuivi/actions/workflows/tests.yml/badge.svg)](https://github.com/JD-DA/lapostesuivi/actions/workflows/tests.yml)
![PrestaShop 1.7.7 à 9](https://img.shields.io/badge/PrestaShop-1.7.7%20%C3%A0%209-df0067)
![PHP 7.2+](https://img.shields.io/badge/PHP-7.2%2B-777bb4)
[![Licence CC BY-SA 4.0](https://img.shields.io/badge/licence-CC%20BY--SA%204.0-lightgrey)](LICENSE.md)

La Poste Suivi interroge l'[API Suivi officielle de La Poste](https://developer.laposte.fr/products/suivi/latest) toutes les 4 heures pour toutes vos commandes expédiées. Il enregistre le dernier événement de chaque colis, l'affiche au marchand et au client, et fait passer les commandes en « Expédié », « Livré » ou « Incident de livraison » sans intervention.

![Suivi des commandes dans Commandes > La Poste Suivi](documentation/src/images/fr/admin-tab.png)

## Ce que fait le module

### Pour le marchand

* **États de commande automatiques** : « Expédié » dès que La Poste prend le colis en charge, « Livré » à la distribution au destinataire, avec l'e-mail habituel au client.
* **Incidents de livraison détectés** : colis retourné à l'expéditeur, non distribuable ou retenu en douane passent dans un état « Incident de livraison » (sans e-mail au client), pour que vous puissiez réagir.
* **Une page de synthèse** `Commandes > La Poste Suivi` avec l'état, le numéro et le dernier événement de chaque colis suivi.
* **Un onglet « La Poste Suivi » sur la fiche commande** et une **colonne « Numéro de suivi »** dans la liste des commandes.
* **Configuration en 2 minutes** : une clé d'API gratuite, les transporteurs à suivre, les états à appliquer.
* **Tâche planifiée prête à l'emploi** : une URL protégée par un jeton, ajoutée en un clic au module « Éditeur de tâches cron » de PrestaShop.
* Fonctionne avec tout transporteur dont la commande a un numéro de suivi (saisi à la main ou par un module de transport).

| Fiche commande | Liste des commandes |
| --- | --- |
| ![Onglet La Poste Suivi de la fiche commande](documentation/src/images/fr/order-tab.png) | ![Colonne Numéro de suivi](documentation/src/images/fr/orders-list.png) |

### Pour le client

Le détail de la commande, dans son compte, affiche le numéro de suivi, le dernier événement et un bouton vers la page de suivi de La Poste.

![Suivi dans le détail de la commande, côté client](documentation/src/images/fr/front-order.png)

## Comment ça marche

Toutes les 4 heures, la tâche planifiée sélectionne les commandes passées avec un transporteur suivi, qui ont un numéro de suivi, sont récentes (2 semaines par défaut) et ne sont ni livrées ni dans un état exclu. Elle interroge l'API Suivi pour tous ces colis en une fois, puis :

| Événement La Poste | État de la commande |
| --- | --- |
| Colis pris en charge, en cours d'acheminement | « Expédié » (une seule fois) |
| Distribué au destinataire (DI0, DI1) | « Livré », fin du suivi |
| Retourné (RE1), non distribuable (ND1), retenu en douane (DO3), distribué à l'expéditeur (DI2), suivi terminé sans livraison | « Incident de livraison », la commande reste suivie |

Une commande livrée n'est jamais remise en « Expédié ». Les trois états se choisissent dans la configuration.

## Installation

1. Téléchargez `lapostesuivi-vX.Y.Z.zip` depuis la [dernière release](https://github.com/JD-DA/lapostesuivi/releases/latest).
2. Dans le back-office : `Modules > Gestionnaire de modules > Installer un module`, déposez le zip.
3. Créez un compte sur [La Poste Developer](https://developer.laposte.fr/products/suivi/latest), abonnez-vous à l'offre Suivi (gratuite) et copiez votre clé X-Okapi-Key.
4. Dans la configuration du module, collez la clé, choisissez les transporteurs et les états, puis mettez en place la tâche planifiée (onglet « Paramètres »).

| Configuration | |
| --- | --- |
| ![Onglet Authentification](documentation/src/images/fr/config-authentication.png) | ![Onglet Statuts](documentation/src/images/fr/config-status.png) |

### Tâche planifiée (cron)

L'URL de la tâche est affichée dans la configuration du module, onglet « Paramètres ». Elle a la forme :

`https://votre-boutique.fr/module/lapostesuivi/cron?token=XXXX`

Appelez-la toutes les 4 heures, depuis le module « Éditeur de tâches cron » de PrestaShop (bouton dans la configuration) ou depuis votre serveur.

## Documentation

La documentation complète (installation, configuration, fonctionnement, dépannage) est disponible en PDF dans quatre langues, jointe à chaque release et incluse dans le zip du module :

* [Français](https://github.com/JD-DA/lapostesuivi/releases/latest/download/lapostesuivi-fr.pdf)
* [English](https://github.com/JD-DA/lapostesuivi/releases/latest/download/lapostesuivi-en.pdf)
* [Español](https://github.com/JD-DA/lapostesuivi/releases/latest/download/lapostesuivi-es.pdf)
* [Deutsch](https://github.com/JD-DA/lapostesuivi/releases/latest/download/lapostesuivi-de.pdf)

Les sources LaTeX sont dans [documentation/src](documentation/src) (`documentation/src/build.sh` pour générer les PDF).

## Compatibilité et prérequis

* PrestaShop 1.7.7 à 9 (testé sur PrestaShop 8.2.9 avec PHP 8.1 et PrestaShop 9.2.1 avec PHP 8.5). Pour PrestaShop 1.6 ou 1.7.0 à 1.7.6, utilisez la version 2.1.0 du module.
* PHP 7.2 ou plus récent, avec l'extension **cURL**.
* Une clé de l'API Suivi de La Poste (gratuite).

## Support

Il s'agit d'un module gratuit mis à la disposition de la communauté PrestaShop : il est fourni « tel quel », sans garantie d'aucune sorte ni support technique (voir [LICENSE.md](LICENSE.md)). Le module étant relativement simple, votre webmaster ou votre agence web pourra l'adapter à votre boutique.

En cas de bug avéré, ouvrez une issue sur [https://github.com/JD-DA/lapostesuivi/issues](https://github.com/JD-DA/lapostesuivi/issues) en suivant [CONTRIBUTING.md](CONTRIBUTING.md). Les contributions sont les bienvenues.

## Origine et licence

Ce module est basé sur le module La Poste Suivi d'Alexandre Debusschere (debuss-a), Copyright (c) 2018 Common-Services, publié sous licence [CC BY-SA 4.0](https://creativecommons.org/licenses/by-sa/4.0/). Le module original n'étant plus maintenu, il a été modifié à partir de la version 2.2.0 (voir l'historique ci-dessous) et est distribué sous la même licence (voir [LICENSE.md](LICENSE.md)).

Cette version est maintenue indépendamment sur [https://github.com/JD-DA/lapostesuivi](https://github.com/JD-DA/lapostesuivi) et n'est pas affiliée à Common-Services. Pour toute question ou rapport de bug, utilisez ce dépôt et non Common-Services.

## Tests

Les tests automatiques tournent sur GitHub Actions à chaque pull request : syntaxe PHP 7.2 à 8.5, tests unitaires, puis tests d'intégration dans PrestaShop 8.2 et 9 (Docker). Pour les lancer en local, voir [tests/README.md](tests/README.md).

## Historique

### 2.2.3

Corrections de la revue de sécurité avant mise en production.

* Tâche cron : bouton « Générer une nouvelle URL » pour remplacer le jeton s'il a pu fuiter (la tâche du module « Éditeur de tâches cron » est mise à jour). Le suivi s'exécute au plus une fois toutes les 5 minutes (réponse 429 sinon) et jamais deux fois en même temps (verrou, réponse 409).
* Appels à l'API par lots de 10, au plus un lot par seconde, pour respecter la limite de l'offre gratuite (10 appels par seconde). Le temps d'exécution maximal s'adapte au nombre de commandes.
* Le mode debug n'affiche plus les erreurs PHP sur toute la boutique, seulement dans la réponse de la tâche cron.
* La clé X-Okapi-Key n'est plus réaffichée dans la configuration (champ masqué, 4 derniers caractères indiqués) ; un champ vide conserve la clé enregistrée.
* À l'installation, les états Annulé, Remboursé et Erreur de paiement sont exclus du suivi. La mise à jour les exclut si aucun état n'était exclu.
* Les numéros de suivi saisis avec des espaces sont reconnus partout (fiche commande, compte client, liste « La Poste Suivi »).
* Le lien de suivi renvoyé par l'API n'est affiché que s'il s'agit d'une adresse http(s), sinon la page de suivi de La Poste.
* Multiboutique : la liste « La Poste Suivi » ne montre que les commandes des boutiques de l'employé.
* `sql/install.php` refuse un appel direct ; `index.php` ajoutés dans `classes/api/` et `classes/api/v2/`.

### 2.2.2

* Documentation réécrite en LaTeX, en français, anglais, espagnol et allemand, avec captures d'écran. Les PDF sont générés et joints à chaque release GitHub, et inclus dans le zip du module. La configuration du module propose la documentation dans la langue de l'employé.
* Le module n'est plus présenté comme affilié à Common-Services ; l'attribution à l'auteur original est conservée. Les liens (rapport de bug, contribution) pointent vers ce dépôt.
* Correction de l'aide du champ « Tâche planifiée », qui affichait l'aide des transporteurs quand le module « Éditeur de tâches cron » n'est pas installé.

### 2.2.1

* Correction : une commande ne passe en « Livré » que si le dernier événement du colis est une distribution au destinataire (DI0 ou DI1). Avant, tout colis marqué « terminé » par La Poste passait en « Livré », y compris un colis refusé en douane, non distribuable ou retourné à l'expéditeur, avec l'e-mail « livré » au client.
* Nouvel état de commande « Incident de livraison », créé à l'installation et à la mise à jour. Il est appliqué quand La Poste termine le suivi sans livraison, ou sur les événements RE1 (retourné à l'expéditeur), ND1 (non distribuable), DO3 (retenu en douane) et DI2 (distribué à l'expéditeur). Il n'envoie pas d'e-mail au client. Le réglage « État de commande en cas d'incident de livraison » (onglet « Statuts ») permet de choisir un autre état, ou de ne pas changer l'état.
* Une commande en incident reste suivie et passe en « Livré » si le colis est finalement distribué.
* Lecture de la réponse de l'API plus tolérante : une date invalide, une valeur d'un type inattendu ou une nouvelle clé ne bloquent plus le suivi d'une commande.
* L'événement retenu est le plus récent, quel que soit l'ordre renvoyé par l'API.
* Correction de la date de livraison de l'API, qui écrasait la date de prise en charge.
* Tests automatiques (PHPUnit) et intégration continue sur PrestaShop 8.2 et 9.

### 2.2.0

* Compatibilité PrestaShop 8 et 9.
* Le suivi lit le numéro de suivi dans `order_carrier` (la colonne `orders.shipping_number` n'existe plus).
* La tâche cron passe par un contrôleur du module ; les anciennes URL `functions/tracking.php` et `functions/cronjobs.php` sont supprimées. La mise à jour corrige automatiquement la tâche du module « Éditeur de tâches cron ».
* Uniquement l'API Suivi v2 (la v1 est fermée).
* Une commande livrée n'est plus jamais remise en « Expédié » ; les états de commande exclus sont respectés.
* Onglet « La Poste Suivi » sur la fiche commande et colonne « Numéro de suivi » dans la liste des commandes.
* Le module ne crée plus de compte employé SuperAdmin ; celui créé par les versions précédentes est désactivé à la mise à jour.
* Vérification du certificat SSL de l'API.
