# Installation

Une seule commande installe et lance l'application complète : PHP 8.3 + Apache, Symfony 7.4, MySQL 8.0. Les migrations et les données de démonstration s'appliquent automatiquement au premier démarrage.

## 1. Prérequis

- **Docker** avec **Docker Compose v2** (Docker Desktop sous Windows/macOS, ou Docker Engine + plugin compose sous Linux)
- **Git**
- Ports libres : **8080** (application) et **3307** (MySQL, accès facultatif depuis l'hôte)
- Connexion Internet au premier lancement (images Docker, dépendances Composer) et pour l'import Open Library

Rien d'autre : PHP, Composer et MySQL tournent dans les conteneurs.

## 2. Installation

```bash
git clone https://github.com/Salah-Diouane/-MediathequePrj.git mediatheque
cd mediatheque
docker compose up -d --build
```

Le **premier** démarrage prend quelques minutes : construction de l'image, `composer install`, création de la base, migrations, chargement de la démo. Pour suivre la progression :

```bash
docker compose logs -f app
```

C'est prêt quand le journal affiche `apache2 -D FOREGROUND`. Ouvrir ensuite **http://localhost:8080**.

Les démarrages suivants (`docker compose up -d`) prennent quelques secondes ; les données sont conservées.

## 3. Comptes de démonstration

| Rôle | E-mail | Mot de passe | Accès |
|---|---|---|---|
| Administrateur | `admin@mediatheque.test` | `admin` | tout le back-office, y compris sites, comptes et formules |
| Bibliothécaire (Centre-ville) | `biblio@mediatheque.test` | `biblio` | back-office : catalogue, guichet, circulation, statistiques, import ISBN |
| Bibliothécaire (Les Oliviers) | `biblio.oliviers@mediatheque.test` | `biblio` | idem, guichet pré-réglé sur Les Oliviers |
| Adhérent | `adherent@mediatheque.test` | `adherent` | catalogue, réservation, espace adhérent |
| Adhérent | `adherent2@mediatheque.test` | `adherent` | idem |

Ces mots de passe sont des valeurs de démonstration, documentées volontairement. À changer avant toute utilisation réelle.

**Pour essayer le guichet** (Back-office → Guichet) : carte `A000002` et un code-barres disponible, par exemple `CTR100004` (Back-office → Exemplaires, filtre « Disponible »). L'import Open Library se teste avec de vrais ISBN, par exemple `9782070360024`, `9780141036144`, `2253004227`.

## 4. Commandes utiles

| Action | Commande |
|---|---|
| Lancer les tests (35 tests, base `mediatheque_test`) | `docker compose exec app composer test` |
| Recharger les données de démo (efface tout) | `docker compose exec app php bin/console app:demo:load` |
| Importer des ISBN en ligne de commande | `docker compose exec app php bin/console app:isbn:import 9782070360024 --site=CTR --copies=1` |
| Faire expirer les mises de côté échues (à planifier chaque nuit) | `docker compose exec app php bin/console app:reservations:expire` |
| Console MySQL | `docker compose exec db mysql -umediatheque -pmediatheque mediatheque` |
| Arrêter | `docker compose down` |
| Tout réinitialiser (base, dépendances) | `docker compose down -v` |

## 5. Configuration

Les variables sont décrites dans **`.env.example`** (aucun secret réel). `compose.yaml` fournit des valeurs par défaut pour tout. Pour en changer, les exporter avant `docker compose up` ou les mettre dans un fichier `.env.local` :

```bash
APP_PORT=8081 DB_PORT=3308 docker compose up -d
```

`LOAD_DEMO_DATA=0` désactive le chargement automatique de la démo (base vide, migrations seules).

## 6. Dépannage

| Symptôme | Cause probable | Solution |
|---|---|---|
| `port is already allocated` | 8080 ou 3307 déjà utilisé | `APP_PORT=8081 DB_PORT=3308 docker compose up -d` |
| La page ne répond pas juste après `up` | premier démarrage en cours (composer, démo) | `docker compose logs -f app` et attendre `apache2 -D FOREGROUND` |
| `Cannot connect to the Docker daemon` | Docker Desktop non démarré | lancer Docker Desktop puis relancer la commande |
| Erreur 500 « route associated to DashboardController » | cache EasyAdmin obsolète | `docker compose restart app` (le cache est reconstruit au démarrage) |
| Erreur d'accès MySQL sur la base de test | volume MySQL créé avant l'ajout des droits | `docker compose down -v && docker compose up -d` |
| Import ISBN : « Open Library est injoignable » | pas d'accès Internet depuis le conteneur, ou API indisponible | vérifier la connexion ; relancer l'import (rien n'est créé à moitié) |
| `exec app-entrypoint: no such file` sous Windows | script converti en CRLF par Git | `git config core.autocrlf false`, recloner (le dépôt force LF via `.gitattributes`) |
| Lenteur sous Windows/macOS | montage de dossier | normal au premier chargement ; `vendor/` et `var/` sont déjà dans des volumes Docker |
