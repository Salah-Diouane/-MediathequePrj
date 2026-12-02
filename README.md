# Réseau de médiathèques

Application de gestion pour un réseau de deux médiathèques de quartier : catalogue (œuvres, éditions, exemplaires), adhérents et formules, prêts, retours, prolongations, réservations avec file d'attente, pénalités, navettes entre sites, catalogue public, espace adhérent, statistiques et import par ISBN via Open Library.

**PFE Challenge EMC — sujet 4 : Gestion d'un réseau de médiathèques.**
Stack : Symfony 7.4 · PHP 8.3 · MySQL 8.0 · Doctrine ORM et migrations · EasyAdmin 4 · Twig · Docker.

## Lancer le projet

```bash
docker compose up -d --build
# puis http://localhost:8080 — comptes : admin@ / biblio@ / adherent@mediatheque.test (mot de passe = admin / biblio / adherent)
```

Détails, comptes et dépannage : **[INSTALL.md](INSTALL.md)**.

## Niveaux atteints

| Niveau | État | Contenu |
|---|---|---|
| 1 — Modéliser | ✅ | 13 entités, migration, démo réaliste (114 œuvres réelles, 134 éditions, 335 exemplaires, 160 adhérents, ~1 600 prêts sur 18 mois), back-office EasyAdmin |
| 2 — Règles | ✅ | quotas et durées par formule, file d'attente FIFO, prolongation seulement si personne n'attend, pénalités plafonnées, perte et dégradation, navettes, transactions et verrous, **35 tests** |
| 3 — Produit | ✅ | rôles adhérent / bibliothécaire / administrateur, catalogue public avec recherche, espace adhérent, guichet, tableau de bord, statistiques (rotation, plus empruntés, jamais empruntés) |
| 4 — API externe | ✅ | création de fiches depuis Open Library par ISBN, à l'unité ou par lot (liste ou fichier), gestion des notices incomplètes ou divergentes |
| 5 — Livrer | ✅ | `docker compose up` installe tout (migrations et démo automatiques), INSTALL.md, testé sur un clone propre |

## Ce qui fonctionne

**Back-office** (`/admin`, bibliothécaires et administrateurs)
- CRUD : œuvres (avec créateurs), éditions (avec traducteurs et illustrateurs), exemplaires, contributeurs, adhérents ; formules, sites et comptes réservés à l'administrateur.
- **Guichet** : prêt et retour au code-barres pour le site du bibliothécaire, fiche adhérent (prêts, réservations, motifs de blocage), déclaration de dégât (réparation ou retrait).
- Actions métier depuis les listes : prolonger, rendre, déclarer perdu, annuler une réservation, réceptionner une navette, encaisser une pénalité, marquer réparé, transférer vers l'autre site.
- **Tableau de bord** (prêts en cours, retards, réservations à retirer, navettes) et **statistiques** : rotation par type et par site, top des emprunts, documents jamais empruntés, prêts par mois.
- **Import ISBN** (Open Library) : saisie libre ou fichier, rapport par ISBN, rattachement à l'œuvre existante, champs manquants signalés, écarts avec le catalogue appliqués champ par champ.

**Règles métier** (`src/Service/Circulation`)
- Nombre de prêts simultanés, durée de prêt, prolongations et réservations selon la formule.
- Blocage : abonnement expiré, compte suspendu, plus de 5 € d'impayés, document en retard.
- Prolongation refusée si quelqu'un attend le document, si le prêt est en retard ou si le maximum est atteint.
- Réservation réseau : mise de côté immédiate si le document est disponible sur le site de retrait, navette s'il est sur l'autre site, sinon file d'attente ; au retour, le premier réservant est servi. Mise de côté de 7 jours, puis passage au suivant.
- Pénalités : retard (tarif journalier plafonné), perte (prix de remplacement), dégradation.
- Retour sur l'autre site : navette automatique vers le site de rattachement.

**Public**
- Catalogue (`/`) : recherche par titre, titre original, auteur, traducteur, ISBN ou éditeur ; filtres type, site, disponible ; fiche avec disponibilités par site et autres éditions.
- Espace adhérent (`/mon-espace`) : prêts en cours (prolongation), réservations (rang dans la file, annulation), pénalités, historique.

## Ce qui reste à faire

- Notifications par e-mail (document mis de côté, relances de retard).
- Réservation « toutes éditions » d'une œuvre ; vue du catalogue regroupée par œuvre.
- Planification automatique (cron) de `app:reservations:expire` dans le conteneur.
- Auto-inscription des adhérents et paiement en ligne des pénalités.
- Tests fonctionnels du guichet et des écrans EasyAdmin (les règles sont couvertes au niveau des services).

## Documentation

- [docs/MODELE.md](docs/MODELE.md) : modèle de données (diagramme Mermaid) et choix de conception
- [docs/DECISIONS.md](docs/DECISIONS.md) : journal daté des décisions et réponses aux « Questions à trancher »
- [INSTALL.md](INSTALL.md) : installation, comptes, dépannage
- `tests/` : règles de circulation, import Open Library, contrôle d'accès

## Organisation du code

```
src/
  Entity/, Enum/, Repository/   modèle Doctrine
  Service/Circulation/          règles métier (prêts, réservations, navettes, pénalités)
  Service/OpenLibrary/          client API et import ISBN
  Service/Stats/                indicateurs
  Controller/Admin/             back-office EasyAdmin, guichet, statistiques, import
  Controller/                   catalogue public, espace adhérent, connexion
  DataFixtures/                 données de démonstration
  Command/                      app:demo:load, app:isbn:import, app:reservations:expire
tests/                          PHPUnit (MySQL réel, horloge simulée, HTTP simulé)
docker/                         entrypoint, vhost Apache, php.ini, droits MySQL
```

## Usage de l'IA

Le développement a été mené avec Claude Code (agent en ligne de commande). Le code produit avec l'IA est signalé dans les commits par le trailer `Co-Authored-By`. Les erreurs de l'IA repérées par les tests ou les essais réels sont tracées dans [docs/DECISIONS.md](docs/DECISIONS.md) (fermeture de l'EntityManager, doublon d'œuvre à l'import, CSRF « stateless »).
