# Campus France Pay

Plateforme complète de paiement en ligne des **frais d'inscription Campus France Bénin** par **Mobile Money**, via l'agrégateur **FedaPay** (Bénin).

**Tarif en vigueur : 70 100 FCFA au total**, soit :
- **70 000 FCFA** de frais d'inscription (frais de dossier) ;
- **100 FCFA** de frais de traitement de l'inscription en ligne.

Le détail est affiché sur le site (accueil, tableau de bord, page de paiement, facture / reçu, espace d'administration et export CSV). Les deux montants sont modifiables depuis l'espace d'administration.

Le site fonctionne immédiatement en **mode local** (page de paiement Mobile Money intégrée, aucune clé requise, aucun débit réel), puis bascule sur les paiements FedaPay réels en renseignant simplement les clés API dans le fichier `.env`.

---

## 1. Fonctionnalités

### Espace candidat
- Inscription / connexion sécurisées (mot de passe haché avec `password_hash`, e-mail et numéro de dossier uniques).
- **Aucun mot de passe ne peut jamais être réutilisé** : un mot de passe déjà employé (par le même compte ou par un autre) est refusé à l'inscription, lors d'un changement de mot de passe et lors de la création d'un administrateur. Seule une empreinte HMAC-SHA256 est conservée dans la table `mots_de_passe_historique` (jamais le mot de passe en clair).
- Page **« Changer mon mot de passe »** (`mot-de-passe.php`) accessible depuis le tableau de bord candidat et la barre latérale d'administration.
- Tableau de bord : statut du paiement, montant total et détail (frais d'inscription + frais de traitement), historique des tentatives.
- Paiement Mobile Money via FedaPay : redirection vers la page de paiement sécurisée FedaPay (choix de l'opérateur et confirmation sur le téléphone du candidat), puis retour sur le site.
- En mode local : page de paiement Mobile Money intégrée (choix de l'opérateur, confirmation ou annulation).
- **Facture / reçu** (`recu.php`) avec numéro unique (`REC-AAAA-000123`), montant en chiffres et en lettres, **imprimable** ou enregistrable en PDF.
- **Envoi automatique de la facture par e-mail** (PDF en pièce jointe + récapitulatif HTML) dès la confirmation du paiement, avec possibilité de la renvoyer en un clic depuis la page de la facture.
- **Notifications JavaScript** : les messages de confirmation, d'alerte ou d'erreur s'affichent sous forme de notifications animées, automatiquement masquées après quelques secondes.

### Espace d'administration (`/admin/`)
- Vue d'ensemble : total encaissé, nombre de candidats, paiements en attente, taux de recouvrement, graphique des encaissements sur 7 jours, répartition par statut, derniers paiements, derniers inscrits.
- Liste et fiche détaillée des candidats (avec leurs paiements).
- Liste des paiements : filtres par statut, recherche (référence, transaction, candidat, dossier), pagination, suivi de l'envoi de la facture par e-mail.
- **Interface de vérification Campus France** (`/admin/verification.php`) : recherche par candidat, e-mail, téléphone, numéro de dossier, référence ou transaction ; filtre par statut ; **fiche de vérification imprimable** rappelant le statut, le montant, l'opérateur, la référence, la transaction FedaPay, le numéro de facture et les dates respectives (création, paiement, envoi de la facture par e-mail, dernière mise à jour).
- Paramètres modifiables : frais d'inscription (70 000 FCFA par défaut), frais de traitement (100 FCFA par défaut), campagne, libellé des frais. Le montant total facturé (70 100 FCFA par défaut) est calculé automatiquement.
- **Envoi d'un e-mail de test** depuis les paramètres pour vérifier la configuration SMTP, avec avertissement explicite lorsque le mode `log` est actif (aucun e-mail réellement expédié).
- Export CSV des paiements (dates de création, de paiement et d'envoi de la facture incluses).
- Affichage de l'état de configuration : paiement (Mobile Money / FedaPay), clé API, secret webhook, envoi des factures par e-mail.

### Version mobile et desktop
- Même site, entièrement responsive : une seule base de code s'adapte du mobile (320 px) au grand écran (1440 px et plus), sans version séparée à maintenir.
- Mobile : menu « hamburger » (site et administration), colonnes empilées, boutons pleine largeur, tableaux défilables horizontalement dans leur carte, champs de formulaire au format tactile.
- Desktop : barre de navigation complète, tableau de bord candidat en deux colonnes, administration avec barre latérale fixe et grilles multi-colonnes.
- Aperçus générés automatiquement (390 px mobile / 1440 px desktop) dans [`docs/apercus/`](docs/apercus/).

### Paiement et sécurité
- **FedaPay** : SDK PHP officiel `fedapay/fedapay-php` — création de transaction, jeton de paiement, vérification par API.
- **Callback** : ne fait jamais confiance au statut de l'URL ; le statut réel est toujours relu via l'API FedaPay.
- **Webhook** (`webhook.php`) : vérification de la signature `X-FEDAPAY-SIGNATURE` avec le SDK, anti-doublon en base (`webhook_evenements`), puis re-vérification de la transaction via l'API avant mise à jour.
- Mise à jour des statuts idempotente : un paiement approuvé ne peut plus être rétrogradé.
- Toutes les requêtes SQL utilisent des requêtes préparées PDO.
- Formulaires protégés par jeton CSRF, échappement HTML systématique (`e()`), sessions `httponly` + `samesite=Lax`.
- Un candidat ne peut consulter que ses propres factures et paiements.

---

## 2. Prérequis

- **PHP 8.1 ou supérieur** avec les extensions `pdo_mysql`, `curl`, `openssl`, `mbstring`, `json`.
- **MySQL 5.7+ / MariaDB 10.4+**.
- **Composer** (pour installer le SDK FedaPay, PHPMailer et générer l'autoload).
- Un serveur web (Apache/Nginx) ou le serveur intégré PHP pour le développement.
- En production : **HTTPS obligatoire** (FedaPay exige une URL de webhook en HTTPS) et un accès SMTP pour l'envoi réel des e-mails.

---

## 3. Installation

### 3.1 Récupérer le projet et ses dépendances

```bash
cd campus-pay
composer install
```

### 3.2 Configurer l'environnement

Copier `.env.example` en `.env` puis adapter les valeurs :

```ini
APP_NAME="Campus France Pay"
APP_URL=http://localhost:8000
APP_ENV=local
APP_DEBUG=true
APP_SECRET=une-longue-chaine-aleatoire

DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=campus_pay
DB_USERNAME=root
DB_PASSWORD=

PAYMENT_MODE=local

FEDAPAY_ENVIRONMENT=sandbox
FEDAPAY_API_KEY=
FEDAPAY_WEBHOOK_SECRET=

MAIL_MAILER=log
MAIL_FROM_ADDRESS=no-reply@campusfrancepay.bj
MAIL_FROM_NAME="Campus France Pay"
MAIL_HOST=
MAIL_PORT=587
MAIL_USERNAME=
MAIL_PASSWORD=
MAIL_ENCRYPTION=tls
```

> `APP_URL` doit correspondre exactement à l'adresse à laquelle le site est visité (sans slash final). Elle sert à construire les redirections, l'URL de callback, l'URL de webhook et les liens présents dans les e-mails.

### 3.3 Créer la base de données et les tables

**Option A — script automatique (recommandé)**

```bash
php scripts/install.php
```

Le script crée la base `campus_pay` si besoin, crée les tables (dont `mots_de_passe_historique` pour interdire la réutilisation des mots de passe), insère les paramètres par défaut et le compte administrateur. Il peut être relancé sans risque. Sur une installation existante, il ajoute automatiquement les colonnes `montant_frais`, `montant_traitement` et `email_envoye_le`, la table `mots_de_passe_historique`, et fait passer les anciens tarifs (10 000 FCFA) à la nouvelle grille (70 000 + 100 = 70 100 FCFA).

**Option B — import manuel (phpMyAdmin / MySQL)**

1. Créer une base vide : `campus_pay` (encodage `utf8mb4`, collation `utf8mb4_unicode_ci`).
2. Importer le fichier `database/schema.sql`.

### 3.4 (Optionnel) Jeu de données d'exemple

```bash
php scripts/donnees_exemple.php
```

Insère 6 candidats fictifs et quelques paiements (payés, en attente, annulé, refusé, expiré) pour visualiser l'espace d'administration. Chaque compte d'exemple reçoit un mot de passe unique (enregistré dans l'historique des mots de passe). Le script est idempotent et crée le compte candidat de test :

| Rôle | E-mail | Mot de passe |
|---|---|---|
| Candidat de test (vierge, pour tester le paiement) | `test@campuspay.bj` | `Test@1234` |
| Candidat avec historique d'exemple | `etudiant@example.com` | `Etudiant@1234` |
| Administrateur | `admin@campuspay.bj` | `Admin@1234` |

> ⚠️ **Changez le mot de passe administrateur** avant toute mise en ligne (ou créez-en un autre avec le script ci-dessous).

### 3.5 Lancer le site

**Avec le serveur intégré PHP (développement) :**

```bash
php -S localhost:8000 -t public
```

Puis ouvrir <http://localhost:8000>.

**Avec Apache / XAMPP :** la racine web doit pointer sur le dossier `public/` (le dossier `src/`, `database/`, `scripts/` et `.env` ne doivent jamais être accessibles depuis le navigateur).

- VirtualHost : `DocumentRoot "C:/chemin/vers/campus-pay/public"`.
- Ou copier le projet dans `htdocs/` et configurer `APP_URL=http://localhost/campus-pay/public`.
- Le fichier `public/.htaccess` désactive le listage des répertoires et ajoute quelques en-têtes de sécurité.

### 3.6 Déploiement sur InfinityFree (hébergement gratuit, indépendant du PC)

Pour obtenir un lien public HTTPS permanent **sans laisser le PC allumé**, le site peut être hébergé gratuitement sur **InfinityFree** (PHP 8.4 / MariaDB, sous-domaine gratuit avec SSL automatique, sans carte bancaire). Cette offre convient à une vitrine, à la recette ou au mode local ; elle n'est pas recommandée pour encaisser de vrais paiements (voir les limites ci-dessous).

**Limites à connaître :**
- la racine web est obligatoirement `htdocs/` : tout le projet y est déposé, et le `.htaccess` racine bloque l'accès web à `.env`, `src/`, `vendor/`, `storage/`, `scripts/`, `database/` puis redirige vers `public/` ;
- pas de SSH, de Composer ni de cron : les dépendances `vendor/` sont incluses dans l'archive de déploiement ;
- le système de sécurité de l'hébergement gratuit exige JavaScript et cookies pour les visiteurs : les **webhooks et appels serveur-à-serveur sont bloqués** (dont le webhook FedaPay). La navigation navigateur et le mode local fonctionnent ; pour des paiements FedaPay réels, utiliser un hébergement payant ou un VPS ;
- 50 000 hits/jour ; suspension possible après 30 jours sans trafic ; SMTP sortant autorisé uniquement sur le port 587 en STARTTLS ; la fonction `mail()` de PHP n'est pas fiable.

**Procédure :**
1. Créer un compte sur [dash.infinityfree.com/register](https://dash.infinityfree.com/register), puis un compte d'hébergement avec un sous-domaine gratuit (par exemple `campusfrancepay.rf.gd`). Le SSL est automatique sur les sous-domaines gratuits : utiliser l'URL en `https://`.
2. Dans le panneau de contrôle : sélectionner PHP 8.4 (ou 8.1+), créer une base MySQL et noter `DB_HOST`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` (port `3306`).
3. Construire l'archive de déploiement :
   ```powershell
   powershell -ExecutionPolicy Bypass -File deploy\build-infinityfree.ps1
   ```
   Envoyer le ZIP dans `htdocs/` (gestionnaire de fichiers ou FTP) puis l'extraire. Vérifier que `htdocs/.htaccess` et `htdocs/public/index.php` existent.
4. Créer `htdocs/.env` à partir de `.env.example` avec : `APP_URL=https://votre-sous-domaine...`, `APP_ENV=production`, `APP_DEBUG=false`, un `APP_SECRET` aléatoire long, les identifiants MySQL, `PAYMENT_MODE=local`, `MAIL_MAILER=log` (ou SMTP port 587 plus tard).
5. Créer les tables : dans phpMyAdmin, importer `database/schema.sql`. Se connecter avec `admin@campuspay.bj` / `Admin@1234`, **puis changer immédiatement le mot de passe** via « Changer mon mot de passe » (le mot de passe par défaut ne doit jamais rester en ligne).
6. Tester : page d'accueil, inscription/connexion candidat, paiement local, facture, espace admin et `/admin/verification.php`. Vérifier que `https://votre-sous-domaine.../.env` renvoie bien 403 ou 404.

> Sur InfinityFree, `.env` se trouve dans `htdocs/` uniquement parce que les fichiers déposés hors de `htdocs/` sont supprimés automatiquement ; le `.htaccess` racine interdit son accès depuis le navigateur. Ne jamais versionner `.env` ni les fichiers SQL de déploiement contenant des comptes.

---

## 4. Comptes et scripts

| Commande | Rôle |
|---|---|
| `php scripts/install.php` | Crée la base, les tables, les paramètres et l'admin par défaut. |
| `php scripts/donnees_exemple.php` | Insère les candidats et paiements d'exemple. |
| `php scripts/creer_admin.php <email> <mot_de_passe> [nom] [prenom]` | Crée un administrateur ou réinitialise son mot de passe. |

Exemple :

```bash
php scripts/creer_admin.php direction@campusfrance-bj.org "MotDePasseSolide#2026" Admin Direction
```

---

## 5. Modes de paiement

### 5.1 Mode local (`PAYMENT_MODE=local`)

- Aucune clé FedaPay n'est nécessaire : la page de paiement Mobile Money est intégrée au site (`paiement-mobile.php`).
- Le candidat clique sur « Payer », arrive sur la page de paiement sécurisée :
  - choix de l'opérateur Mobile Money (MTN Mobile Money, Moov Money, Celtiis Cash, Coris Money, BMO) ;
  - numéro Mobile Money ;
  - bouton **Confirmer** (le paiement passe en « Payé » → facture disponible et envoyée par e-mail) ou **Annuler** (le candidat peut réessayer).
- Le webhook et le callback FedaPay réels sont inactifs dans ce mode.

### 5.2 Mode FedaPay réel (`PAYMENT_MODE=fedapay`)

1. **Créer / configurer le compte FedaPay** de l'établissement (Bénin) et activer la collecte Mobile Money.
2. **Récupérer les clés API** : tableau de bord FedaPay → *Développeurs* → *Clés API*.
   - Environnement **sandbox** : clé commençant par `sk_sandbox_...`
   - Environnement **live** : clé commençant par `sk_live_...`
3. **Configurer le webhook** : tableau de bord FedaPay → *Webhooks* → *Créer un webhook*.
   - URL : `https://votre-domaine.tld/webhook.php`
   - Événements : au minimum `transaction.approved`, `transaction.declined`, `transaction.canceled`, `transaction.expired`, `transaction.transferred`, `transaction.refunded` (ou « recevoir tous les événements »).
   - Révéler / copier la **clé secrète du point de terminaison** (`wh_sandbox_...` ou `wh_live_...`).
4. **Renseigner le fichier `.env`** :

```ini
APP_URL=https://votre-domaine.tld
APP_ENV=production
APP_DEBUG=false
APP_SECRET=une-nouvelle-chaine-aleatoire-tres-longue

PAYMENT_MODE=fedapay
FEDAPAY_ENVIRONMENT=sandbox
FEDAPAY_API_KEY=sk_sandbox_...
FEDAPAY_WEBHOOK_SECRET=wh_sandbox_...
```

5. **Tester en sandbox** avec les numéros / scénarios de test fournis par FedaPay : vérifier le parcours complet (paiement approuvé, refusé, annulé), la réception de la facture par e-mail, la mise à jour côté admin et les logs du webhook dans FedaPay.
6. **Passer en production** : remplacer la clé API et le secret webhook par ceux de l'environnement **live**, mettre `FEDAPAY_ENVIRONMENT=live`, recréer un webhook live pointant vers `https://votre-domaine.tld/webhook.php`, puis tester avec un petit montant réel avant d'ouvrir le service.

**Fonctionnement de l'intégration :**

- À la création du paiement, le site crée une transaction FedaPay avec :
  - `amount` = montant total à payer, frais d'inscription + frais de traitement (70 100 FCFA par défaut, entier) ;
  - `currency` = `XOF` (code ISO de la devise FCFA, attendu par l'API FedaPay ; l'interface affiche toujours « FCFA ») ;
  - `callback_url` = `url('callback.php')` (l'URL est envoyée automatiquement avec chaque transaction) ;
  - `merchant_reference` = référence locale du paiement (`CP-BJ-AAAAMMJJ-XXXXXXXXXX`) ;
  - `custom_metadata` = identifiant utilisateur, référence, numéro de dossier.
- Le candidat est redirigé vers l'URL du jeton de paiement FedaPay (`generateToken()->url`). Sur cette page sécurisée FedaPay, il choisit **Mobile Money**, sélectionne son opérateur (MTN, Moov, Celtiis, Coris, BMO) et son numéro : FedaPay envoie alors une demande de confirmation sur le téléphone du candidat. Une fois le dépôt confirmé, le montant est débité du compte Mobile Money du candidat et encaissé sur le **solde marchand FedaPay** de Campus France.
- **Versement automatique à Campus France** : le transfert du solde FedaPay vers le compte bancaire ou Mobile Money de Campus France est paramétré dans le **tableau de bord FedaPay** (bénéficiaire / retrait ou virement automatique, ou Payout après activation par le support FedaPay). Le code du site ne déplace pas les fonds lui-même : il collecte le paiement et suit son statut ; le versement est exécuté par FedaPay selon la configuration du compte marchand. Utilisez de préférence le compte marchand au nom de Campus France pour que les fonds arrivent directement sur son compte.
- Au retour, `callback.php?id=<transaction_id>` interroge l'API FedaPay (`Transaction::retrieve`) et met à jour le paiement local.
- Le webhook `webhook.php` vérifie la signature, ignore les doublons, puis interroge également l'API avant toute mise à jour (aucune confiance accordée au contenu brut de la notification).
- En cas d'échec de vérification (réseau, API indisponible), le webhook répond `500` pour que FedaPay réessaie automatiquement.

> **Pour activer les paiements réels**, fournissez à l'administrateur technique : la clé API FedaPay (`sk_live_...` ou `sk_sandbox_...`), le secret webhook (`wh_live_...` ou `wh_sandbox_...`), l'environnement (`live`/`sandbox`) et une URL publique HTTPS pour `APP_URL` (FedaPay doit pouvoir joindre `callback.php` et `webhook.php` depuis Internet ; une adresse locale `192.168.x.x` ou `localhost` ne convient pas). Renseignez ensuite le compte bénéficiaire de Campus France dans le tableau de bord FedaPay pour le versement automatique.

> **Remarque** : en cas de paiement resté « en attente » alors que le candidat a été débité, le webhook ou le callback suivant mettra le statut à jour ; le candidat peut aussi recharger son tableau de bord / relancer la vérification.

### 5.3 Facture par e-mail et impression

- **Envoi automatique** : dès qu'un paiement passe au statut « Payé », la facture PDF (`InvoicePdf`) est générée et envoyée au candidat avec un e-mail HTML récapitulatif (`InvoiceMailer`) ; la date d'envoi est enregistrée dans `paiements.email_envoye_le`.
- **Renvoi** : le candidat (ou un administrateur) peut renvoyer la facture à tout moment depuis la page de la facture avec le bouton **« Recevoir la facture par e-mail »**.
- **Impression** : le bouton **« Imprimer / Enregistrer en PDF »** de la page `recu.php` utilise la mise en page d'impression dédiée (format A4, sans menus ni boutons).
- **Trois modes d'envoi** (variable `MAIL_MAILER`) :

| Valeur | Comportement |
|---|---|
| `log` | Écrit chaque e-mail complet (`.eml`, pièce jointe PDF incluse) dans `storage/mails/`. Pratique en développement, **aucun e-mail réel n'est expédié**. |
| `smtp` | Envoi réel via un serveur SMTP (PHPMailer) : renseigner `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_ENCRYPTION` (`tls` ou `ssl`). Recommandé en production. |
| `mail` | Envoi via la fonction `mail()` de PHP (si le serveur est configuré pour). |

> **Pourquoi une facture n'arrive pas dans la vraie boîte de réception ?** Tant que `MAIL_MAILER=log`, les factures sont seulement enregistrées dans `storage/mails/` (aucun envoi). De plus, les comptes d'exemple utilisent des adresses fictives (`@example.com`, `@campuspay.bj`) qui ne reçoivent rien. Pour un envoi réel : configurer `MAIL_MAILER=smtp` avec un vrai compte SMTP et une adresse d'expédition autorisée, puis utiliser une **vraie adresse e-mail** de candidat. Le bouton **« Envoyer un e-mail de test »** des paramètres permet de valider l'envoi ; en mode `log`, il indique clairement qu'aucun e-mail réel n'a été expédié.

Exemple de configuration SMTP :

```ini
MAIL_MAILER=smtp
MAIL_HOST=smtp.votre-domaine.tld
MAIL_PORT=587
MAIL_USERNAME=no-reply@votre-domaine.tld
MAIL_PASSWORD=mot-de-passe-smtp
MAIL_ENCRYPTION=tls
MAIL_FROM_ADDRESS=no-reply@votre-domaine.tld
MAIL_FROM_NAME="Campus France Pay"
```

> En mode `log`, les fichiers sont créés dans `storage/mails/` (pensez à vider ce dossier de temps en temps en développement). Une erreur d'envoi n'empêche jamais la validation du paiement : elle est journalisée et le candidat peut renvoyer sa facture.

---

## 6. Sécurité et bonnes pratiques

- Ne jamais versionner le fichier `.env` (déjà dans `.gitignore`) ni `vendor/`.
- Utiliser des mots de passe administrateur forts et uniques ; ne pas conserver `Admin@1234` en production.
- Générer un `APP_SECRET` aléatoire long (par exemple `php -r "echo bin2hex(random_bytes(32));"`).
- En production : `APP_ENV=production`, `APP_DEBUG=false`, HTTPS actif, en-têtes de sécurité du `.htaccess` (ou équivalent Nginx), `MAIL_MAILER=smtp` avec un compte d'envoi dédié.
- Restreindre l'accès au dossier `public/` uniquement (racine web) ; les dossiers `src/`, `database/`, `scripts/`, `storage/`, `vendor/` et le fichier `.env` restent hors du web. Sur un hébergement mutualisé où la racine est `htdocs/` (InfinityFree), utiliser le `.htaccess` de `deploy/infinityfree/` qui bloque ces fichiers et redirige vers `public/`.
- Sauvegarder régulièrement la base de données `campus_pay`.
- Vérifier les logs PHP, les logs de webhooks FedaPay et la boîte d'envoi SMTP après la mise en production.

---

## 7. Arborescence

```text
campus-pay/
├── composer.json / composer.lock
├── .env / .env.example
├── README.md
├── database/
│   └── schema.sql                 # Tables + paramètres + compte admin par défaut
├── deploy/
│   ├── infinityfree/
│   │   └── htaccess               # .htaccess racine pour htdocs/ (InfinityFree)
│   └── build-infinityfree.ps1     # Construit l'archive ZIP de déploiement
├── docs/
│   └── apercus/                   # Captures mobile et desktop des pages principales
├── public/                        # Racine web (DocumentRoot)
│   ├── index.php                  # Page d'accueil
│   ├── inscription.php            # Création de compte candidat
│   ├── connexion.php              # Connexion
│   ├── deconnexion.php
│   ├── mot-de-passe.php           # Changement de mot de passe (non-réutilisation)
│   ├── tableau-de-bord.php        # Espace candidat
│   ├── payer.php                  # Initiation du paiement
│   ├── paiement-mobile.php        # Page de paiement Mobile Money (mode local)
│   ├── callback.php               # Retour FedaPay (vérification API)
│   ├── webhook.php                # Webhook FedaPay (signature + anti-doublon)
│   ├── recu.php                   # Facture / reçu imprimable + envoi e-mail
│   ├── .htaccess
│   ├── admin/
│   │   ├── index.php              # Tableau de bord admin
│   │   ├── candidats.php / candidat.php
│   │   ├── paiements.php
│   │   ├── verification.php       # Vérification Campus France (statuts + dates)
│   │   ├── parametres.php         # Tarifs, état FedaPay/SMTP, e-mail de test
│   │   └── export.php             # Export CSV
│   └── assets/
│       ├── css/app.css
│       ├── js/app.js
│       └── img/logo.svg, favicon.svg
├── scripts/
│   ├── install.php
│   ├── creer_admin.php
│   └── donnees_exemple.php
├── src/
│   ├── bootstrap.php              # .env, autoload, session, erreurs
│   ├── helpers.php                # Fonctions utilitaires (échappement, URLs, formats…)
│   ├── views.php                  # Rendu des layouts et notifications
│   ├── Database.php               # Connexion PDO
│   ├── Csrf.php                   # Protection CSRF
│   ├── Auth.php                   # Authentification et rôles
│   ├── PasswordPolicy.php         # Historique global : mot de passe non réutilisable
│   ├── Settings.php               # Paramètres en base
│   ├── InvoicePdf.php             # Génération de la facture PDF (A4)
│   ├── InvoiceMailer.php          # E-mail de facture (HTML + PDF joint)
│   ├── Mailer.php                 # Envoi SMTP / mail() / journal local (.eml)
│   ├── views/                     # header.php, footer.php
│   └── Payment/
│       ├── PaymentGateway.php     # Interface passerelle
│       ├── GatewayFactory.php     # Choix local / FedaPay
│       ├── LocalGateway.php       # Passerelle locale (page Mobile Money intégrée)
│       ├── FedaPayGateway.php     # Intégration SDK FedaPay
│       └── PaymentService.php     # Logique métier des paiements
├── storage/
│   └── mails/                     # E-mails journalisés en mode MAIL_MAILER=log
└── vendor/                        # Dépendances Composer
```

---

## 8. Dépannage

| Symptôme | Piste |
|---|---|
| Erreur de connexion MySQL | Vérifier `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`. Si le port 3306 est déjà occupé (Docker/WSL…), démarrer MySQL/MariaDB sur un autre port (ex. 3307) et mettre `DB_PORT=3307`. |
| « Le service de paiement est momentanément indisponible » | En mode `fedapay`, vérifier la clé API, l'environnement (`sandbox`/`live`) et l'accès réseau vers l'API FedaPay ; consulter les logs PHP. |
| Webhook répond `400 {"error":"Webhook non configuré"}` | Le site est en mode `local` ou `FEDAPAY_WEBHOOK_SECRET` est vide. Passer en `PAYMENT_MODE=fedapay` et renseigner le secret. |
| Webhook répond `400 {"error":"Signature invalide"}` | Secret webhook incorrect (secret sandbox ≠ live), horloge serveur décalée (tolérance 5 min), ou requête non envoyée par FedaPay. |
| Paiement FedaPay bloqué « en attente » | Vérifier que `APP_URL` est l'URL HTTPS publique (callback et webhook doivent être joignables). Consulter les logs FedaPay (Webhooks → Logs). |
| Aucun e-mail reçu | En local, `MAIL_MAILER=log` écrit les e-mails dans `storage/mails/` sans les expédier. Pour un envoi réel, configurer `MAIL_MAILER=smtp` avec les identifiants SMTP, puis tester avec le bouton « Envoyer un e-mail de test » dans Paramètres. Vérifier aussi que le candidat a une vraie adresse e-mail (les adresses `@example.com` sont fictives) et consulter les logs PHP / le dossier Spam. |
| « Ce mot de passe a déjà été utilisé » | C'est voulu : un mot de passe ne peut jamais être réutilisé, même après un changement ou par un autre compte. Choisir un mot de passe différent. |
| Paiement réel débité mais fonds non reçus sur le compte Campus France | Le versement est géré par FedaPay : vérifier dans le tableau de bord FedaPay que le compte bénéficiaire / le retrait automatique est configuré et que le compte marchand est au nom de Campus France. |
| Webhook / callback non reçu en production | `APP_URL` doit être une URL **publique HTTPS** ; une adresse locale (`192.168.x.x`, `localhost`) n'est pas joignable par FedaPay. |
| Page sans style | Vérifier que `public/assets/css/app.css` est accessible à l'URL `APP_URL/assets/css/app.css`. |
| Erreur « base de données introuvable » | Relancer `php scripts/install.php` ou importer `database/schema.sql`. |

---

## 9. Limites connues

- Un seul paiement approuvé par dossier (le candidat ne peut plus payer une fois ses frais réglés).
- Devise unique : FCFA (XOF), montants entiers.
- La facture PDF est générée en une page A4 avec les polices standard (pas de logo image intégré, le logo est redessiné vectoriellement) ; elle est également consultable et imprimable en HTML depuis `recu.php`.
- Les remboursements sont affichés mais ne sont pas initiés depuis l'interface d'administration (à effectuer depuis le tableau de bord FedaPay).
- Le versement automatique des fonds sur le compte de Campus France est assuré par la configuration du compte marchand FedaPay (bénéficiaire / virement automatique ou Payout) ; il nécessite les identifiants FedaPay réels et l'activation de l'option par FedaPay.
- La non-réutilisation des mots de passe repose sur l'historique global `mots_de_passe_historique`, alimenté à l'installation, à la création des comptes, au changement de mot de passe et à chaque connexion réussie (pour référencer les comptes antérieurs).
