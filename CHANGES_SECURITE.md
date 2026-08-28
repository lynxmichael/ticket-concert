# Correctifs de sécurité appliqués

Cette archive ne contient que les fichiers modifiés/ajoutés lors de l'audit. Copiez-les
par-dessus votre copie du projet en respectant l'arborescence (`backend/...` à la racine
du repo, `.gitignore` à la racine).

## 1. `.gitignore` (nouveau, racine du projet)
Absent jusqu'ici : `.env` (avec `APP_KEY` réel), `vendor/`, `node_modules/` étaient livrés
tels quels. Empêche désormais leur commit accidentel.

## 2. `backend/app/Console/Commands/ReleaseExpiredOrders.php`
**Race condition corrigée.** La libération des commandes "pending" expirées (cron toutes les
5 min) ne verrouillait pas les lignes : une commande confirmée payée pile au même moment
(webhook CinetPay ou retour utilisateur) pouvait être écrasée en "cancelled" après coup, avec
son stock décrémenté une seconde fois — alors que les billets avaient déjà été émis et le
client débité. Ajout d'un verrou (`lockForUpdate`) + re-vérification du statut dans une
transaction avant toute modification.

## 3. `backend/database/migrations/2026_01_01_000001_create_users_table.php`
Le rôle par défaut d'un utilisateur était `'admin'` (`role` est mass-assignable sur le modèle
`User`). Pas d'endpoint public exploitant ça aujourd'hui, mais un "fail-open" dangereux pour
toute évolution future. Défaut changé pour `'staff'`.
**Si la table est déjà migrée en base**, appliquez manuellement :
```sql
ALTER TABLE users ALTER COLUMN role SET DEFAULT 'staff';
```

## 4. `backend/database/seeders/AdminUserSeeder.php`
L'email et le mot de passe admin (`ChangeMoi123!`) étaient fixes et documentés en clair dans
le code source. Le seeder refuse maintenant de s'exécuter en production sans `ADMIN_PASSWORD`
explicite dans l'environnement, et génère un mot de passe aléatoire (affiché une seule fois en
console) si aucun n'est fourni. Voir les nouvelles variables `ADMIN_EMAIL` / `ADMIN_PASSWORD`
dans `.env.example`.

## 5. `backend/config/sanctum.php` (nouveau)
Les tokens Sanctum n'expiraient jamais par défaut : un token admin volé restait valide
indéfiniment. Expiration ajoutée (8h par défaut, réglable via `SANCTUM_TOKEN_EXPIRATION`
en minutes dans `.env`).

## 6. `backend/routes/api.php`
Rate limiting ajouté sur 4 routes qui n'en avaient pas :
- `GET /orders/{order:order_ref}`
- `POST /payments/notify` — surtout important : cette route déclenche un appel serveur→serveur
  vers CinetPay pour toute commande "pending" existante ; sans limite, un attaquant pouvait
  créer ses propres commandes puis spammer cet appel externe.
- `GET /payments/return/{orderRef}`
- `GET /tickets/{code}/pdf`

## 7. `backend/config/cors.php`
`FRONTEND_URLS` (pluriel, liste séparée par virgules) était défini dans `.env` mais jamais lu :
seule `FRONTEND_URL` (singulier) comptait. Corrigé pour lire la liste complète, toujours sans
wildcard `*` et avec `supports_credentials: false` inchangé.

## 8. `backend/.env.example`
- `APP_DEBUG` par défaut passé de `true` à `false` (une stack trace complète, avec des secrets
  d'environnement, ne doit jamais être exposée par défaut).
- Ajout de `FRONTEND_URLS`, `SANCTUM_TOKEN_EXPIRATION`, `ADMIN_EMAIL`, `ADMIN_PASSWORD`.

## Recommandations non appliquées (nécessitent une décision produit)
- Le token admin est stocké en `localStorage` côté frontend plutôt qu'en cookie httpOnly.
  Aucune XSS n'a été trouvée pour l'exploiter aujourd'hui, mais c'est un choix à documenter.
- Lancer `composer audit` et `npm audit` côté client (pas d'accès réseau dans l'environnement
  d'audit) pour vérifier les CVE connues sur les dépendances figées dans `composer.lock` /
  `package-lock.json`.
- Avant mise en production : changer le mot de passe admin, désactiver `PAYMENT_MODE=demo`,
  vérifier `APP_ENV=production` + `APP_DEBUG=false`, régénérer `APP_KEY`, activer HTTPS.
