# La Poste Suivi

## À propos

La Poste Suivi est une solution de suivie professionnelle en back-office utilisant l'API Suivi de La Poste.  
**Suivre vos colis La Poste, Colissimo et Chronopost avec un seul module** devient possible, et même changer de statut automatiquement en fonction du suivi !

## Fonctionnalités

La nouvelle API La Poste vous permettra de suivre aussi bien vos colis La Poste, Colissimo et Chronopost de façon simple et automatisée grâce à une interface claire et sans fioriture.  
Il est également possible de changer le statut des commandes automatiquement en fonction des statuts de suivi des colis.
 
Il suffit de souscrire à l'API sur [https://developer.laposte.fr/products/suivi/latest](https://developer.laposte.fr/products/suivi/latest) pour recevoir votre clé API.

Le service est fiable et pérenne, vous utilisez une API officielle La Poste ce qui vous garanti le bon fonctionnement du service.


## Les "+" pour vous

* Module de suivi simple et efficace (~2 minutes pour la configuration)
* Mise à jour automatique des suivis et statuts de vos commandes
* Le suivi est affiché au marchand dans un nouvel onglet dédié sur la fiche de commande
* Un résumé de tous les suivis est disponible dans le nouvel onglet Commandes > La Poste Suivi
* Le numéro de suivi est affiché dans la liste de vos commandes
* Le suivi est affiché au client (front-office) dans l'historique des commandes
* Ajout de la tache planifiée automatiquement dans le module "Éditeur de tâches cron" de PrestaShop
* Compatible avec les modules Colissimo et SoNice

## Les "+" pour le client

* L'assurance de savoir à tout moment l'avancement de la livraison, la position du colis
* Une information claire et pertinente

## Limite de support

Il s’agit d’un module gratuit mis à la disposition de la communauté PrestaShop, ainsi, aucun support technique ne sera fourni de notre part.
Le module est fourni “tel quel”, sans garantie d’aucune sorte (voir LICENCE.md).

Le module étant relativement simple, en cas de support technique, votre webmaster et/ou agence web devraient avoir les connaissances techniques nécessaires à la correction et/ou adaptation du module à votre boutique.

En cas de bug avéré, vous pouvez nous soumettre un rapport de bug sur GitHub en suivant la procédure décrite dans l’entête de la configuration du module :
[https://github.com/JD-DA/lapostesuivi/issues](https://github.com/JD-DA/lapostesuivi/issues)

## Origine et licence

Ce module est basé sur le module La Poste Suivi d'Alexandre Debusschere (debuss-a), Copyright (c) 2018 Common-Services, publié sous licence [CC BY-SA 4.0](https://creativecommons.org/licenses/by-sa/4.0/). Le module original n'étant plus maintenu, il a été modifié à partir de la version 2.2.0 (voir l'historique ci-dessous) et est distribué sous la même licence (voir [LICENSE.md](LICENSE.md)).

Cette version est maintenue indépendamment sur [https://github.com/JD-DA/lapostesuivi](https://github.com/JD-DA/lapostesuivi) et n'est pas affiliée à Common-Services. Pour toute question ou rapport de bug, utilisez ce dépôt et non Common-Services.

## Compatibilité

PrestaShop 1.7.7 à 9 (testé sur PrestaShop 8.2.9 avec PHP 8.1 et PrestaShop 9.2.1 avec PHP 8.5).

Pour PrestaShop 1.6 ou 1.7.0 à 1.7.6, utilisez la version 2.1.0 du module.

## Prérequis

* Technique :
  * Librairie **cURL** installée
  * PHP 7.2 ou plus récent
* API :
  * S'inscrire et créer un projet pour l'API Suivi sur [https://developer.laposte.fr/products/suivi/latest](https://developer.laposte.fr/products/suivi/latest)

## Tâche planifiée (cron)

L'URL de la tâche est affichée dans la configuration du module, onglet « Paramètres ». Elle a la forme :

`https://votre-boutique.fr/module/lapostesuivi/cron?token=XXXX`

Appelez-la toutes les 4 heures, depuis le module « Éditeur de tâches cron » de PrestaShop (bouton dans la configuration) ou depuis votre serveur.

## Tests

Les tests automatiques tournent sur GitHub Actions à chaque pull request : syntaxe PHP 7.2 à 8.5, tests unitaires, puis tests d'intégration dans PrestaShop 8.2 et 9 (Docker). Pour les lancer en local, voir [tests/README.md](tests/README.md).

## Historique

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
