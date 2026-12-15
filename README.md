# Wishlist — projet Symfony

Application de listes de cadeaux partagées : je crée ma liste, je la partage avec mes proches
(lien + code d'accès), et chacun réserve un cadeau pour éviter les doublons.
Le propriétaire ne voit **jamais** ce qui a été acheté : la surprise est préservée.

Projet du cours Symfony (2e année, Bachelor Web Development & AI — CREA Genève).

## Installation

Prérequis : PHP 8.4, Composer, Symfony CLI, MySQL (MAMP, port 8889).

```bash
composer install
```

Créer le fichier `.env.local` à la racine (il n'est pas versionné) :

```
DATABASE_URL="mysql://root:root@127.0.0.1:8889/wishlist?serverVersion=8.0.40&charset=utf8mb4"
```

Puis :

```bash
php bin/console doctrine:database:create
php bin/console doctrine:migrations:migrate
php bin/console doctrine:fixtures:load
symfony serve
```

Le site est disponible sur http://127.0.0.1:8000

## Comptes de test (fixtures)

| Compte | Mot de passe | Contenu |
|---|---|---|
| daniel@test.ch | test1234 | Liste « Noël 2026 » (code `1234`) |
| marie@test.ch | test1234 | Liste « Anniversaire Marie » (code `5678`), participe à « Noël 2026 » et y a réservé le puzzle |

## Fonctionnalités

**Propriétaire**
- Créer une liste (le code d'accès à 4 chiffres est généré automatiquement), ajouter / modifier / supprimer des souhaits.
- Partager la liste (message avec le lien et le code), changer le code si la liste a fuité.
- Archiver (événement terminé) / réouvrir, supprimer définitivement.
- Voir les participants (noms seulement) et en retirer un (ses réservations sont annulées).

**Proches**
- Avec le code : voir les titres des cadeaux, puis « Participer » (compte obligatoire).
- Participant : voir les détails, réserver un cadeau, annuler sa réservation (« Mes achats »).
- Ne plus suivre une liste, ou la garder en souvenir (lecture seule) ; reparticiper si elle est réouverte.
- Liste archivée : lecture seule avec la mention « Événement terminé ».

## Notions du cours utilisées

| Notion (slides) | Où |
|---|---|
| Contrôleurs, routes, Twig (p. 11) | `src/Controller/`, `templates/` |
| Entités et relations Doctrine, migrations (p. 12, 17) | `src/Entity/`, `migrations/` |
| Fixtures (p. 13) | `src/DataFixtures/AppFixtures.php` |
| Repositories, QueryBuilder, jointure (p. 14) | `FollowRepository`, `PurchaseRepository` |
| Formulaires et validation (p. 15) | `src/Form/WishlistType.php`, `src/Form/WishType.php` |
| Service et injection de dépendances (p. 18) | `src/Service/ParticipationManager.php` |
| Zone membre : `make:user`, inscription, connexion (p. 19) | `User`, `RegistrationController`, `SecurityController` |
| Voter (p. 20) | `src/Security/Voter/WishlistVoter.php` |

## Choix techniques

- **Turbo désactivé** (`assets/controllers.json`) : formulaires HTML classiques (requête → réponse).
- **Suppression en cascade** : MySQL supprime les participations d'une liste supprimée (`ON DELETE CASCADE`),
  Doctrine supprime ses souhaits (`orphanRemoval`) et leurs réservations (`cascade: remove`).
- **Code d'accès en session** : on stocke le code lui-même, pas un simple « ok » ; changer le code
  coupe donc l'accès de ceux qui n'avaient que l'ancien code.
