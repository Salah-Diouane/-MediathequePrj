# Modèle de données

13 entités Doctrine, une migration initiale (`migrations/`). Les montants sont en **centimes** (entiers) pour éviter les erreurs d'arrondi.

```mermaid
erDiagram
    WORK ||--o{ EDITION : "est publiée en"
    WORK ||--o{ CONTRIBUTION : "créée par"
    EDITION ||--o{ CONTRIBUTION : "traduite / illustrée par"
    CONTRIBUTOR ||--o{ CONTRIBUTION : ""
    EDITION ||--o{ COPY : "exemplaires"
    SITE ||--o{ COPY : "site de rattachement (home)"
    SITE ||--o{ COPY : "localisation (current)"
    SUBSCRIPTION_PLAN ||--o{ MEMBER : "formule"
    SITE ||--o{ MEMBER : "site d'inscription"
    MEMBER |o--o| USER : "compte"
    SITE |o--o{ USER : "site de travail (bibliothécaire)"
    MEMBER ||--o{ LOAN : ""
    COPY ||--o{ LOAN : ""
    MEMBER ||--o{ RESERVATION : ""
    EDITION ||--o{ RESERVATION : "réserve"
    COPY |o--o{ RESERVATION : "exemplaire attribué"
    SITE ||--o{ RESERVATION : "site de retrait"
    COPY ||--o{ TRANSFER : "navette"
    RESERVATION |o--o{ TRANSFER : "sert"
    MEMBER ||--o{ PENALTY : ""
    LOAN |o--o{ PENALTY : "origine"

    WORK {
        string title
        string originalTitle
        enum type "livre | bd | dvd"
        string originalLanguage
        int firstPublicationYear
        string genre
        string openLibraryKey UK
    }
    EDITION {
        string title "si différent de l'œuvre"
        string isbn UK "ISBN-13 normalisé"
        string ean "DVD"
        string publisher
        int publicationYear
        string language
        int pageCount
        int duration "minutes (DVD)"
        string coverUrl
        json missingFields "import Open Library"
    }
    CONTRIBUTOR {
        string name
        string openLibraryKey UK
    }
    CONTRIBUTION {
        enum role "auteur, scénariste, dessinateur, réalisateur, traducteur, illustrateur, préfacier, coloriste"
        int position
    }
    COPY {
        string barcode UK
        enum status "disponible, emprunté, mis de côté, en transit, en réparation, perdu, retiré"
        string shelfMark
        int replacementCost "centimes"
        int version "verrou optimiste"
    }
    SITE {
        string code UK
        string name
    }
    SUBSCRIPTION_PLAN {
        string name UK
        int maxLoans
        int loanDurationDays
        int maxRenewals
        int maxReservations
        int annualFee
        int dailyLateFee
        int lateFeeCap
    }
    MEMBER {
        string cardNumber UK
        string firstName
        string lastName
        date subscriptionStart
        date subscriptionEnd
        bool suspended
    }
    USER {
        string email UK
        json roles "ROLE_MEMBER | ROLE_LIBRARIAN | ROLE_ADMIN"
        string password "haché"
    }
    LOAN {
        datetime loanedAt
        datetime dueAt
        datetime returnedAt "null = en cours"
        int renewalCount
        bool lost
    }
    RESERVATION {
        enum status "en attente, en transit, prête, honorée, annulée, expirée"
        datetime createdAt "ordre de la file"
        datetime holdUntil
    }
    TRANSFER {
        enum reason "réservation, retour au rattachement, rééquilibrage"
        enum status "en cours, reçu, annulé"
        datetime sentAt
        datetime receivedAt
    }
    PENALTY {
        enum type "retard, perte, dégradation"
        int amount "centimes"
        string label
        datetime paidAt "null = impayée"
    }
```

## Choix structurants

### Œuvre → Édition → Exemplaire

Le catalogue suit les trois niveaux classiques des bibliothèques (inspirés du modèle FRBR / IFLA-LRM) :

| Niveau | Entité | Exemple |
|---|---|---|
| Œuvre | `Work` | *1984* de George Orwell |
| Édition | `Edition` | Gallimard, Folio, 1972, trad. Amélie Audiberti, ISBN… |
| Exemplaire | `Copy` | code-barres `CTR100123`, rattaché au Centre-ville |

- La **recherche** et la **réservation** portent sur l'**édition** : c'est ce que l'usager voit et identifie par son ISBN. La fiche affiche aussi les autres éditions de la même œuvre.
- Les **statistiques** d'emprunt sont calculées par édition ; la rotation l'est par type de document et par site.

### Contributeurs et rôles

`Contribution` relie un `Contributor` soit à une œuvre, soit à une édition (contrainte « l'un ou l'autre », vérifiée par validation), avec un **rôle** et un **ordre** :

- au niveau **œuvre** : auteur, scénariste, dessinateur (BD), réalisateur (DVD). Ils sont communs à toutes les éditions ;
- au niveau **édition** : traducteur, illustrateur, préfacier, coloriste. Deux traductions de *1984* sont deux éditions avec deux traducteurs différents.

Un contributeur est une seule fiche, quel que soit le nombre de rôles qu'il tient (Goscinny est scénariste d'*Astérix* et auteur du *Petit Nicolas*).

### Deux sites et deux localisations

Un exemplaire a un **site de rattachement** (`homeSite`, propriétaire) et une **localisation** (`currentSite`). Quand un document est rendu sur l'autre site, une navette (`Transfer`) le ramène chez lui, sauf s'il doit servir une réservation. Un rééquilibrage manuel change le site de rattachement.

### Prêts, réservations, pénalités

- `Loan.returnedAt = null` signifie que le prêt est en cours. On n'a pas de table « prêts en cours » à part, donc pas d'état dupliqué.
- `Reservation` porte une **file d'attente** implicite : ordre de `createdAt` (puis `id`) parmi les réservations `en attente` de l'édition.
- Les droits (quota, durée, prolongations, réservations, tarif de retard et plafond) sont des **colonnes de la formule** : l'administrateur les règle sans toucher au code.
- `Penalty` garde la trace de chaque somme due, avec le prêt d'origine ; le total impayé d'un adhérent se calcule, il n'est pas stocké.

### Intégrité et concurrence

- Unicités en base : ISBN, code-barres, n° de carte, e-mail, code site, clés Open Library.
- Chaque opération de circulation tourne **dans une transaction** avec un **verrou pessimiste** sur l'exemplaire (`SELECT … FOR UPDATE`). `Copy` porte en plus un champ `version` (verrou optimiste) contre les modifications concurrentes depuis le back-office.
- Les statuts sont des **enums PHP** typés (`src/Enum`), stockés en chaînes lisibles.

## Cycle de vie d'un exemplaire

```mermaid
stateDiagram-v2
    [*] --> disponible
    disponible --> emprunte : prêt
    disponible --> mis_de_cote : réservation (sur place)
    disponible --> en_transit : réservation sur l'autre site / rééquilibrage
    emprunte --> disponible : retour (personne n'attend)
    emprunte --> mis_de_cote : retour, 1er réservant retire ici
    emprunte --> en_transit : retour, 1er réservant ailleurs / hors site de rattachement
    emprunte --> en_reparation : retour abîmé
    emprunte --> retire : retour irréparable
    emprunte --> perdu : perte déclarée
    en_transit --> mis_de_cote : réception pour une réservation
    en_transit --> disponible : réception (retour / rééquilibrage)
    mis_de_cote --> emprunte : retiré par le réservant
    mis_de_cote --> mis_de_cote : délai expiré, réservant suivant
    mis_de_cote --> disponible : délai expiré / annulation, file vide
    en_reparation --> disponible : réparé (ou sert la file)
```
