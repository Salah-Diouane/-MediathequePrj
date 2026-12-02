# Journal des décisions

Les heures sont en heure du Maroc. Chaque décision renvoie au code qui l'applique.

---

## Réponses aux « Questions à trancher »

### 1. Deux éditions d'un même roman sont-elles la même œuvre ?

**Oui.** Elles partagent une `Work` et sont deux `Edition` distinctes.

- *1984* chez Gallimard (trad. Audiberti, 1950) et chez Gallimard (trad. Kamoun, 2018) : **une œuvre, deux éditions**, avec deux traducteurs (rôle porté par l'édition).
- Les auteurs, le titre original, la langue originale et l'année de première parution appartiennent à l'œuvre. L'éditeur, l'ISBN, la collection, le nombre de pages, la couverture et le traducteur appartiennent à l'édition.
- **Ce que ça permet** : la fiche d'une édition propose « Autres éditions de cette œuvre ». On peut compter les emprunts d'une œuvre toutes éditions confondues. Et l'import Open Library rattache un nouvel ISBN à l'œuvre existante au lieu d'en créer une deuxième.
- **Limite assumée** : la réservation porte sur l'**édition**, pas sur l'œuvre. Un lecteur qui réserve la traduction Kamoun ne reçoit pas la traduction Audiberti. C'est le comportement attendu pour les traductions, les éditions annotées, les DVD et les Blu-ray. Une réservation « toutes éditions » serait une évolution simple (réserver une `Work`, servir avec n'importe quel exemplaire de ses éditions).
- Une adaptation (le film *La Communauté de l'anneau* et le roman) est une **œuvre distincte** : autre créateur, autre support.

### 2. Un adhérent peut-il réserver un document disponible uniquement dans l'autre site ?

**Oui.** L'abonnement est valable sur le réseau et l'adhérent choisit son **site de retrait** (par défaut son site d'inscription).

À la réservation (`ReservationService::reserve`) :
1. si un exemplaire est **disponible sur le site de retrait** : il est **mis de côté immédiatement** (l'adhérent est prévenu sur sa fiche) ;
2. sinon, si un exemplaire est **disponible sur l'autre site** : une **navette** est créée, l'exemplaire passe `en transit` et la réservation aussi ; à la réception (`TransferService::receive`) il est mis de côté au site de retrait ;
3. sinon l'adhérent entre dans la **file d'attente** ; au retour d'un exemplaire, le premier de la file est servi, par navette si besoin (`CopyDispatcher`).

**Pourquoi** : c'est le service attendu d'un réseau (le client parle de « faire circuler les exemplaires »). Le coût logistique reste borné par le quota de réservations de la formule. Refuser obligerait l'usager à se déplacer pour un document que la navette apporte de toute façon.

### 3. Combien de temps un document réservé reste-t-il mis de côté une fois revenu ?

**7 jours calendaires**, jusqu'à 23h59 le 7e jour (`app.hold_days` dans `config/services.yaml`).

- Le délai court à partir de la **mise de côté effective sur le site de retrait**, pas à partir du retour sur l'autre site : la navette ne mange pas le délai de l'adhérent.
- Passé le délai, la commande nocturne `app:reservations:expire` fait expirer la réservation. L'exemplaire passe **au réservant suivant**, ou retourne en rayon ou à son site de rattachement.
- **Pourquoi 7 jours** : cela couvre une semaine d'ouverture complète. Les deux sites n'ouvrent pas tous les jours (le site des Oliviers est fermé le lundi et le matin en semaine), et un adhérent qui ne passe que le samedi ne doit pas perdre sa réservation. Plus long, l'exemplaire dort au détriment de la file. C'est un paramètre unique pour le réseau, modifiable sans code.

### 4. Comment représenter les auteurs multiples, les traducteurs, les illustrateurs ?

Avec une **entité d'association porteuse d'un rôle**, `Contribution` (contributeur, rôle, ordre), rattachée **soit à l'œuvre, soit à l'édition** :

| Rôle | Porté par | Exemple |
|---|---|---|
| auteur, scénariste, dessinateur, réalisateur | œuvre | Goscinny (scénariste) + Uderzo (dessinateur) pour *Astérix le Gaulois* |
| traducteur, illustrateur, préfacier, coloriste | édition | Quentin Blake illustre *Matilda* chez Gallimard Jeunesse |

- **Auteurs multiples** : plusieurs contributions sur la même œuvre, ordonnées par `position` (ordre d'affichage « Nakache, Toledano »).
- **Une seule fiche par personne**, quel que soit le rôle. Dédoublonnage à l'import par clé Open Library, sinon par nom exact.
- **Rejeté : une colonne `author` texte** (pas de recherche fiable, pas de rôles). **Rejeté : une table par rôle** (rigide : ajouter un rôle demanderait une migration). Un enum `ContributorRole` se fait évoluer en une ligne.
- Cas limite assumé : Sempé est l'illustrateur du *Petit Nicolas* dans toutes ses éditions. On l'a porté sur chaque édition (règle simple et uniforme : l'illustration est attachée à l'édition) plutôt que de créer une exception.

### 5. Que faire quand Open Library renvoie des données incomplètes ou différentes de celles du catalogue ?

Principe : **le catalogue local fait foi, Open Library est une aide à la saisie**. Rien n'est écrasé sans décision humaine (`IsbnImporter`).

| Situation | Comportement |
|---|---|
| ISBN mal saisi (longueur, clé de contrôle) | rejeté **avant** tout appel réseau, statut « ISBN invalide » |
| ISBN inconnu d'Open Library, ou notice sans titre | « introuvable » : rien n'est créé, saisie manuelle |
| Notice **incomplète** (pas d'éditeur, d'année, d'auteurs, de couverture…) | la fiche est **créée** si le titre est connu ; les champs absents sont enregistrés dans `Edition.missingFields`, affichés dans le rapport et la liste des éditions (« À compléter ») |
| ISBN **déjà au catalogue** et données **différentes** | **aucune écriture automatique**. Le rapport montre côte à côte catalogue et Open Library, champ par champ. Le bibliothécaire coche ce qu'il veut reprendre (éditeur, année, pages, couverture) |
| Open Library ne renseigne pas un champ que le catalogue a | pas signalé comme écart : l'absence n'est pas une contradiction |
| Titres écrits différemment (`L’étranger` / `L'Étranger`) | comparaison **normalisée** (casse, accents, apostrophes typographiques) : pas de faux écart, pas d'œuvre en double |
| API injoignable ou en erreur | message clair, rien n'est créé à moitié, le lot peut être relancé |

**Pourquoi** : les notices Open Library sont collaboratives, de qualité inégale. Les éditeurs y sont souvent abrégés et les dates au format libre. Un import qui écrase dégraderait des fiches vérifiées par les bibliothécaires. Un import qui refuse tout ce qui est incomplet ne ferait gagner aucun temps.

---

## Journal daté

### 2026-12-02

- **15h10 — Sujet 4 (médiathèques).** Le domaine a des règles riches (files d'attente, navettes, pénalités) qui se testent bien, et une vraie question de modélisation (œuvre / édition / exemplaire).
- **15h30 — Stack.** Symfony 7.4, PHP 8.3, MySQL 8.0, Doctrine ORM et migrations, EasyAdmin 4 pour le back-office, Twig sans framework JS pour le front public. *Pourquoi EasyAdmin* : le niveau 1 demande un back-office pour gérer les objets principaux ; EasyAdmin le fournit en peu de code, et le temps gagné va aux règles métier.
- **15h40 — Docker d'abord.** Pas de PHP sur le poste de développement : tout passe par Docker dès le début (`php:8.3-apache` + `mysql:8.0`). C'est aussi le livrable du niveau 5, testé en continu plutôt qu'à la fin.
- **16h00 — `vendor/` en volume nommé.** Sous Windows, `composer require` sur le dossier monté mettait plusieurs minutes par paquet. `vendor/` et `var/` vivent dans des volumes Docker, le code reste monté pour l'édition.
- **16h10 — Modèle.** Œuvre / Édition / Exemplaire, `Contribution` avec rôle, deux localisations par exemplaire (rattachement / actuelle), montants en centimes, statuts en enums PHP.
- **16h15 — Ce qu'on réserve.** On réserve une **édition**, n'importe quel exemplaire, sur n'importe quel site (cf. Q1 et Q2).
- **16h20 — Règles réseau** (communes à toutes les formules, paramètres de `config/services.yaml`) :
  - mise de côté : 7 jours (Q3) ;
  - blocage au-delà de **5 € d'impayés** : ni prêt ni réservation ni prolongation. Le seuil évite de bloquer pour quelques centimes ;
  - **un document en retard bloque les nouveaux prêts** (mais pas les réservations) : on incite à rapporter avant d'emprunter ;
  - un document **en retard ne se prolonge pas** ;
  - une **prolongation ajoute une durée de prêt complète** à l'échéance actuelle, dans la limite de la formule, et **seulement si personne n'attend** (exigence du sujet) ;
  - pénalité de retard = jours entamés × tarif journalier de la formule, **plafonnée** par la formule (10 € en Standard) : le retard doit coûter, sans dépasser la valeur du document ;
  - perte : **prix de remplacement** de l'exemplaire + retard échu ;
  - dégradation : montant saisi au guichet ; l'exemplaire part **en réparation** (il ne sert pas la file tant qu'il n'est pas réparé) ou est **retiré** ;
  - retour sur l'autre site sans réservation : **retour au site de rattachement** par navette (fonds non flottant : chaque site garde la maîtrise de ses collections). Le rééquilibrage manuel change le rattachement.
- **16h23 — Transactions.** Chaque opération de guichet est transactionnelle et verrouille l'exemplaire, pour que deux bibliothécaires ne puissent pas prêter le même document en même temps.
- **16h26 — Bug trouvé par les tests.** `EntityManager::wrapInTransaction()` **ferme l'EntityManager** à la moindre exception : après un prêt refusé, toute opération suivante plantait. Remplacé par `TransactionalTrait` (rollback sans fermeture) ; les règles sont vérifiées avant toute modification.
- **16h27 — Horloge injectée.** Les services dépendent de `ClockInterface`. Les tests simulent le temps (retards, expiration des mises de côté) sans `sleep` ni dates codées en dur.
- **16h30 — Données de démo.** De vraies œuvres (classiques français et étrangers, littérature marocaine et africaine, BD franco-belges, mangas, films), avec traducteurs et éditions plausibles, et 18 mois d'historique pour que les statistiques aient du sens. **Hypothèse** : les ISBN des éditions de démo sont **fictifs** (préfixe 979-10-99, clé valide) pour ne pas être confondus avec de vraies notices ; les vrais ISBN servent à la démo Open Library. Les réservations de démo passent par le service métier, donc respectent les règles.
- **16h35 — Rôles.** `ROLE_ADMIN` hérite de `ROLE_LIBRARIAN`. `ROLE_MEMBER` est distinct (un bibliothécaire n'a pas de fiche adhérent). Sites, comptes et formules sont réservés à l'administrateur. Le reste du back-office est ouvert aux bibliothécaires.
- **16h38 — Les règles ne se contournent pas par le back-office.** Prêts, réservations et navettes ne se créent pas par un formulaire CRUD libre : uniquement par le guichet ou par des actions branchées sur les services. Le statut d'un exemplaire reste modifiable à la main pour les corrections, avec un avertissement.
- **16h40 — CSRF.** La recette Symfony active des jetons CSRF « stateless » qui supposent un contrôleur Stimulus côté navigateur, absent ici. Retour aux jetons en session.
- **16h42 — Statistiques.** Taux de rotation = prêts de la période ÷ exemplaires du fonds actif (perdus et retirés exclus), par type de document et par site ; top des éditions empruntées ; éditions **jamais empruntées** (candidates à la valorisation ou au désherbage) ; prêts par mois. Requêtes SQL d'agrégat directes.
- **16h45 — Open Library.** `api/books?jscmd=data` (plusieurs ISBN par requête : adapté au lot), plus `/books/{id}.json` pour la clé d'œuvre. Règles en Q5.
- **16h48 — Bug trouvé en essai réel.** Open Library écrit « L’étranger » (apostrophe typographique) : l'import créait une seconde œuvre à côté de « L'Étranger ». Rapprochement par auteur + titre normalisé, avec un test dédié.

## Hypothèses et limites connues

- Pas d'envoi d'e-mails (avis de mise de côté, relances de retard) : l'information est dans l'espace adhérent. Brancher Symfony Mailer sur `CopyDispatcher::hold()` serait l'étape suivante.
- Pas de paiement en ligne : les pénalités s'encaissent au guichet (action « Encaisser »).
- Les pénalités de retard se calculent **au retour**. Un document jamais rendu se traite par « Déclarer perdu ».
- Inscription des adhérents par le personnel uniquement (pas d'auto-inscription en ligne).
- Le catalogue public liste les éditions ; une vue regroupée « par œuvre » serait une amélioration d'ergonomie.
