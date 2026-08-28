# Concert Ticket v2 — Laravel + React

Refonte complète de ton projet de billetterie. Nouvelle stack : **Laravel 11 (API)** +
**React/Vite** (comme PresenceApp), avec gestion multi-événements, back-office admin,
paiement **CinetPay** (Mobile Money + carte bancaire), billets PDF avec QR code, et
scanner de check-in.

## Ce qui a changé par rapport à l'ancien projet

L'ancien projet (`concert-ticket-php-final.zip`) n'était qu'un squelette : les fichiers
(`reserve.php`, `checkin.php`, `mail.php`...) ne contenaient que des commentaires, aucun
code fonctionnel. Cette v2 est une reconstruction complète, pas une simple mise à jour.

## Fonctionnalités

- **Public** : liste des concerts, page événement avec tarifs, réservation, paiement
  CinetPay, page de confirmation avec téléchargement des billets PDF, email automatique
  avec billets + QR code en pièce jointe.
- **Admin** : connexion sécurisée, tableau de bord (ventes, revenus), CRUD événements et
  tarifs, liste des commandes, **scanner de check-in** (caméra ou saisie manuelle) qui
  empêche la réutilisation d'un billet.
- **Sécurité** (détail dans `SECURITY.md`) : mots de passe hashés, tokens Sanctum,
  validation stricte de toutes les entrées, vérification du paiement directement auprès
  de CinetPay (jamais de confiance aveugle dans le webhook), codes de billets
  non-devinables, verrouillage anti-double-scan, rate limiting sur les routes sensibles.

## Structure du zip

```
concert-ticket-v2/
├── backend/     -> fichiers Laravel à copier dans un projet Laravel fraîchement créé
└── frontend/    -> projet React/Vite complet, prêt à npm install
```

Le dossier `backend/` ne contient **que le code applicatif** (models, controllers,
migrations, routes, vues) et non un squelette Laravel complet — c'est plus fiable de
partir d'un `laravel new` officiel puis d'y copier ces fichiers, plutôt que de
reconstituer à la main tout le squelette (bootstrap, artisan, vendor...).

## Installation — Backend (Laravel)

```bash
# 1. Créer un projet Laravel neuf
composer create-project laravel/laravel backend
cd backend

# 2. Copier les fichiers fournis (models, controllers, migrations, routes, vues, config)
#    en écrasant les fichiers par défaut concernés (routes/api.php, routes/console.php)

# 3. Installer les dépendances nécessaires
composer require laravel/sanctum barryvdh/laravel-dompdf simplesoftwareio/simple-qrcode guzzlehttp/guzzle

# 4. Activer les routes API + Sanctum
php artisan install:api

# 5. Ajouter l'alias du middleware admin dans bootstrap/app.php
#    -> voir backend/BOOTSTRAP_APP_SNIPPET.md pour le code exact à coller

# 6. Configurer l'environnement
cp .env.example .env   # (utiliser le .env.example fourni dans backend/)
php artisan key:generate

# 7. Renseigner dans .env :
#    - DB_* (base MySQL)
#    - MAIL_* (SMTP, ex: Mailtrap en dev)
#    - CINETPAY_API_KEY / CINETPAY_SITE_ID (BackOffice CinetPay > Intégration)
#    - FRONTEND_URL (ex: http://localhost:5173)

# 8. Base de données
php artisan migrate
php artisan db:seed --class=AdminUserSeeder
php artisan storage:link

# 9. Lancer
php artisan serve
php artisan queue:work   # dans un 2e terminal, pour l'envoi des emails
```

Compte admin créé par le seeder : `admin@concert-ticket.local` / `ChangeMoi123!`
**→ change ce mot de passe immédiatement.**

### CinetPay

1. Crée un compte sur [cinetpay.com](https://cinetpay.com) (ou sandbox.cinetpay.com pour
   tester) et récupère ta clé API + ton Site ID dans le BackOffice.
2. En local, CinetPay doit pouvoir appeler ton `notify_url` : utilise un tunnel comme
   [ngrok](https://ngrok.com) (`ngrok http 8000`) et mets l'URL générée dans
   `CINETPAY_NOTIFY_URL`.
3. En production, `CINETPAY_NOTIFY_URL` doit être ton vrai domaine en HTTPS.

### Tâche planifiée

Ajoute au crontab du serveur (production) :

```
* * * * * cd /chemin/vers/backend && php artisan schedule:run >> /dev/null 2>&1
```

Cela exécute `orders:release-expired` toutes les 5 minutes, pour libérer le stock des
commandes non payées après 30 minutes.

## Installation — Frontend (React)

```bash
cd frontend
npm install
cp .env.example .env
# VITE_API_URL=http://localhost:8000/api

npm run dev
```

Le site public est sur `http://localhost:5173`, l'admin sur `/admin/login`.

## Déploiement

- **Backend** : n'importe quel hébergeur PHP/MySQL (ex: mêmes solutions que tes autres
  projets Laravel). HTTPS obligatoire en production (CinetPay + Sanctum en dépendent).
- **Frontend** : `npm run build` génère un dossier `dist/` statique, déployable sur
  Vercel, Netlify, ou directement servi par ton serveur PHP.
- Pense à mettre à jour `FRONTEND_URL`, `CINETPAY_NOTIFY_URL`, `CINETPAY_RETURN_URL` et
  `config/cors.php` avec les vraies URL de production.
