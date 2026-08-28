# Depannage : evenements qui ne chargent pas / billet qui ne se telecharge pas

## Cause principale identifiee : `frontend/.env` manquant

Le projet ne contient que `frontend/.env.example`, pas `frontend/.env`. Resultat :
`VITE_API_URL` vaut `undefined` au build. C'est visible dans le build livre
(`frontend/dist/assets/index-*.js`, date du 13/07, donc anterieur a l'audit) :

    href: `undefined/tickets/${e}/pdf`   -> lien du billet casse
    baseURL: `http://192.168.1.11:8000/api`

Consequences :
- **Billet non telechargeable** : le lien pointe littéralement vers `undefined/tickets/CODE/pdf`.
- **Evenements qui ne chargent pas** : `services/api.js` retombe sur `http://localhost:8000/api`,
  introuvable depuis un autre appareil du reseau (telephone, autre PC).

### Correction

1. Creer le fichier `frontend/.env` :

       VITE_API_URL=http://192.168.1.11:8000/api

   (remplacez par l'adresse reellement joignable depuis l'appareil qui affiche le site :
   `localhost` si tout tourne sur la meme machine, l'IP LAN sinon, le domaine HTTPS en prod)

2. **Rebuild obligatoire** : les variables `VITE_*` sont figees au build, pas lues a l'execution.

       cd frontend
       npm run build     # ou : arreter puis relancer `npm run dev`

3. Verifier que la nouvelle valeur est bien prise en compte :

       grep -o "http://[^\"\`]*\/api" dist/assets/*.js | sort -u
       grep -c "undefined/tickets" dist/assets/*.js    # doit renvoyer 0

## Correctifs de code livres avec ce document

- `frontend/src/pages/public/PaymentReturn.jsx` : le lien du billet utilise desormais
  `api.defaults.baseURL` (qui possede une valeur de repli) au lieu de lire
  `import.meta.env.VITE_API_URL` en direct. Meme sans `frontend/.env`, le lien reste valide.
- `frontend/.env.example` : documente la necessite de creer `frontend/.env` et le rebuild.
- `backend/config/cors.php` : durci. Dans la version livree hier, un `FRONTEND_URLS=` **vide**
  dans le `.env` aurait produit une liste d'origines vide, donc un blocage CORS total de l'API.
  Chaque source est maintenant testee successivement, avec repli final sur localhost:5173.

## Si le probleme persiste, verifier dans l'ordre

1. **Cache de configuration Laravel.** L'audit a ajoute `config/sanctum.php` et modifie
   `config/cors.php`. Si la config etait mise en cache, ces fichiers ne sont pas pris en compte :

       cd backend
       php artisan optimize:clear     # vide config + routes + vues

2. **Base de donnees videe.** L'audit a modifie la migration `create_users_table` (defaut du
   role). Si vous avez lance `php artisan migrate:fresh` pour l'appliquer, **toutes les donnees
   ont ete effacees** : plus aucun evenement, plus aucune commande, plus aucun billet (les PDF
   restent dans `storage/` mais les lignes en base ont disparu -> 404 au telechargement).
   Verifiez :

       php artisan tinker --execute="echo App\Models\Event::count().' evenements, '.App\Models\Ticket::count().' billets';"

   Si la base est vide, c'est la cause. Pour eviter ce reset a l'avenir, la migration modifiee
   pouvait etre appliquee sans perte via :

       ALTER TABLE users ALTER COLUMN role SET DEFAULT 'staff';

   Le nouveau seeder genere un mot de passe admin aleatoire affiche une seule fois en console
   (ou utilise `ADMIN_PASSWORD` du `.env`) : recuperez-le lors du `db:seed`.

3. **Erreur reelle cote reseau.** Ouvrir la console du navigateur (F12) > onglet Reseau,
   recharger la page d'accueil et regarder la requete `GET /api/events` :
   - statut `0` / "CORS" / "Failed to fetch" -> probleme d'origine ou backend injoignable
   - statut `429` -> throttle (peu probable ici, `/events` n'en a pas)
   - statut `500` -> voir `backend/storage/logs/laravel.log`

## Anomalie annexe reperee dans votre `.env`

    PAYEMENT_MODE=demo      <- faute de frappe

`config/cinetpay.php` lit `PAYMENT_MODE` (sans le E). La ligne actuelle n'a donc **aucun effet** ;
le mode demo ne fonctionne que parce que c'est la valeur par defaut. Le jour ou vous passerez
`PAYEMENT_MODE=cinetpay`, l'application restera silencieusement en mode demo. A renommer en
`PAYMENT_MODE`.
