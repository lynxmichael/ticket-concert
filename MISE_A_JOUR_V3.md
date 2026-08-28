# Mise à jour v3 — portefeuilles artistes, superadmin, correctifs

## 1. Ce qui a été corrigé

### Le scan refusait les billets, même avec le bon numéro

Deux causes cumulées :

1. **Les billets disparaissaient de la base.** Le `.env` utilise `QUEUE_CONNECTION=database`,
   mais aucune migration ne créait les tables `jobs` / `failed_jobs` / `job_batches`.
   L'appel `Mail::queue()` de `TicketService` levait donc une exception. Comme cet appel se
   produit **à l'intérieur de la transaction** de confirmation de paiement, tout était annulé
   (rollback) : les lignes `tickets` créées juste avant étaient effacées, alors que le PDF et
   le QR code avaient déjà été écrits sur le disque. Le client repartait avec un billet
   imprimé dont le code n'existait plus nulle part.

   Corrigé de deux façons : les tables de queue sont créées par migration, et l'envoi d'email
   est isolé dans un `try/catch`. Un email qui ne part pas ne doit jamais annuler une vente.

2. **La saisie manuelle était trop stricte.** Le code était comparé tel quel : minuscules,
   tirets oubliés, espaces d'un copier-coller ou QR contenant une URL faisaient échouer la
   recherche. Le `CheckinController` normalise désormais la saisie et sait retrouver un billet
   même sans les tirets.

### Impossible d'ajouter/modifier un événement ou une catégorie

Le modèle `Event` déclare `getRouteKeyName() = 'slug'` — correct pour les URL publiques.
Mais le back-office appelle les routes avec l'**identifiant numérique**
(`/admin/events/12`, `/admin/events/12/ticket-types`). Laravel cherchait donc un événement
dont le *slug* vaut « 12 » : **404 systématique** sur la modification, la suppression et
toute la gestion des catégories.

Les routes du back-office déclarent maintenant explicitement `{event:id}` et `{ticketType:id}`.
Le slug reste utilisé côté public. Le champ `slug` est aussi devenu facultatif à la création :
il est dérivé du titre s'il est vide.

## 2. Installation

```bash
cd backend
composer install
php artisan migrate          # crée wallets, withdrawals, wallet_transactions, jobs…
php artisan db:seed --class=AdminUserSeeder
```

Le seeder crée le **superadmin**. Le mot de passe est soit celui de `ADMIN_PASSWORD`,
soit généré aléatoirement et affiché une seule fois dans le terminal.

Les comptes qui avaient le rôle `admin` deviennent automatiquement `superadmin`.

```bash
cd ../frontend
npm install
npm run dev
```

### Faire tourner la file d'attente

Les emails de billets partent maintenant en file d'attente. Il faut un worker :

```bash
php artisan queue:work
```

Sans worker, les billets sont bien créés et scannables, mais les emails restent en attente
dans la table `jobs`. En développement, `QUEUE_CONNECTION=sync` dans le `.env` envoie
directement, sans worker.

## 3. Réparer les données existantes

```bash
# Billets manquants sur des commandes payées (conséquence du bug de rollback)
php artisan tickets:repair              # liste sans rien changer
php artisan tickets:repair --fix        # génère les billets manquants
php artisan tickets:repair --fix --resend   # + renvoie l'email au client

# Créditer les portefeuilles pour les ventes antérieures
php artisan wallets:sync                # simulation
php artisan wallets:sync --fix          # applique
```

`wallets:sync` ne crédite que les ventes dont l'événement est rattaché à un compte artiste.
Rattachez d'abord vos événements existants à leur artiste (back-office → Événements →
Modifier → « Compte artiste »), puis relancez la commande.

## 4. Les rôles

| Rôle | Accès |
|---|---|
| `superadmin` | Tout : artistes, événements de tous, retraits, vue plateforme |
| `artist` | Ses événements, ses commandes, son portefeuille, son scanner |
| `staff` | Scanner uniquement (contrôle à l'entrée), sur tous les événements |

Un artiste ne peut ni voir ni modifier les événements des autres : le filtrage se fait
côté serveur (`scopeVisibleTo`), pas seulement dans l'interface.

### Créer un artiste

Depuis le back-office (**Artistes → + Nouvel artiste**), ou en ligne de commande :

```bash
php artisan artist:create "Didier Bilé" didier@exemple.ci --stage-name="Didier B." --commission=15
```

## 5. Comment circule l'argent

1. Un client paie → la commande passe en `paid`.
2. Le portefeuille de l'artiste propriétaire de l'événement est crédité du **montant net** :
   `total encaissé − commission plateforme`. Le taux est propre à chaque artiste (10 % par défaut).
3. Chaque mouvement écrit une ligne dans `wallet_transactions` avec le **solde résultant** :
   l'évolution du solde est donc reconstituable mouvement par mouvement, et affichée sous
   forme de courbe dans « Mon portefeuille ».
4. L'artiste demande un retrait : le montant quitte le solde disponible et passe en « en cours »,
   pour qu'il ne puisse pas être demandé deux fois.
5. Le superadmin valide, marque comme payé, ou refuse. Un refus **recrédite automatiquement**
   l'artiste.

Le crédit est **idempotent** : un index unique `(order_id, type)` garantit qu'un webhook CinetPay
rejoué ne crédite pas deux fois la même vente.

### Changer de moment de crédit

Actuellement l'argent est disponible dès le paiement. Pour ne le libérer qu'après le concert,
il suffit de créditer `pending_balance` au lieu de `balance` dans
`WalletService::creditForOrder()`, puis d'ajouter une commande planifiée qui bascule les
montants des événements passés vers `balance`.

## 6. Points de vigilance

- **Supprimer un événement** est refusé s'il a des commandes payées : les billets déjà émis
  resteraient inscannables. Passez-le en « Annulé ».
- **Supprimer un artiste** ayant un historique le suspend au lieu de le supprimer, pour
  préserver la traçabilité comptable.
- **Suspendre un artiste** révoque immédiatement ses jetons de connexion.
- **Modifier le taux de commission** ne s'applique qu'aux ventes à venir. Les ventes déjà
  créditées conservent le taux appliqué au moment de la vente (visible dans le détail du
  mouvement).
- **La caméra du scanner** exige HTTPS (ou `localhost`) sur mobile : c'est une contrainte des
  navigateurs. En HTTP sur IP locale, seule la saisie manuelle fonctionnera.
