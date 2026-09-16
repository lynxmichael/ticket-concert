# À faire — dans l'ordre

Cette archive contient **tout** : les correctifs sur les billets bloqués, le
portefeuille du superadmin, les moyens de retrait et le billet-affiche. Elle
remplace les deux lots précédents.

## 1. Décompresser

Décompressez l'archive **au-dessus** de votre dossier de projet, de façon à ce que
le `concert-ticket-v2` de l'archive recouvre le vôtre :

```
C:\Users\hp\Documents\concert-ticket-v2\
```

Windows demandera de confirmer le remplacement des fichiers existants : acceptez.
Les dossiers `backend\app\Jobs\` et `backend\storage\fonts\` sont créés au passage
— c'est justement ce qui manquait.

Aucun autre fichier n'est touché : vos migrations, vos modèles, votre base et vos
autres écrans restent tels quels.

## 2. Backend

```
cd C:\Users\hp\Documents\concert-ticket-v2\backend

composer dump-autoload
php artisan migrate
php artisan config:clear
php artisan cache:clear
php artisan view:clear

php artisan wallets:sync --fix     REM crée le portefeuille plateforme, rattrape les commissions
php artisan tickets:repair --fix   REM régénère les billets manquants au nouveau format
```

`tickets:repair --fix` peut prendre plusieurs minutes au premier passage : il
rattrape tout l'arriéré et le cache de polices est encore vide. Les fois
suivantes, c'est quasi instantané.

## 3. Frontend

Si `frontend\.env` n'existe pas encore, créez-le avec cette seule ligne :

```
VITE_API_URL=http://192.168.1.11:8000/api
```

Puis :

```
cd C:\Users\hp\Documents\concert-ticket-v2\frontend
npm run build
```

Les variables `VITE_*` sont figées au moment du build, jamais lues à l'exécution :
toute modification de ce fichier impose un nouveau `npm run build`.

## 4. Lancer

Trois terminaux :

```
cd backend && php artisan serve --host=0.0.0.0 --port=8000
cd backend && php artisan queue:work --tries=3 --timeout=300
cd frontend && npm run dev
```

Le worker n'est pas indispensable — sans lui les billets existent quand même et
le PDF se fabrique au premier téléchargement — mais sans worker, **aucun email ne
part**.

Notez le `--host=0.0.0.0` : sans lui, le backend n'écoute que sur `127.0.0.1` et
reste injoignable depuis un autre appareil du réseau. Vos logs montrent deux
tentatives avec la mauvaise syntaxe (`serve 0.0.0.0` puis `serve host=0.0.0.0`) ;
ce sont les tirets qui manquaient.

## 5. Une ligne à corriger à la main

Dans `backend\.env`, ligne 36, la variable est mal orthographiée :

```
PAYEMENT_MODE=demo      →      PAYMENT_MODE=demo
```

`config/cinetpay.php` lit `PAYMENT_MODE`. Le mode démo ne marche aujourd'hui que
par la valeur par défaut ; le jour où vous basculerez en `cinetpay`, la ligne
n'aurait toujours aucun effet.

## 6. Vérifier

1. `php artisan config:show payouts` → les sept moyens de versement.
2. Connexion superadmin → « Portefeuille plateforme » dans le menu, avec le cumul
   des commissions.
3. Demande de retrait en Orange Money, puis en carte : les champs changent.
   Saisissez 16 chiffres dans le champ carte → la demande doit être refusée.
4. Ouvrez un billet régénéré : **quelques dizaines de Ko**. S'il dépasse le
   mégaoctet, `storage\fonts` n'est pas accessible en écriture.

---

## Ce qui reste ouvert

* **Le délai d'attente sur `192.168.1.11:5173`** ne vient pas du code : Vite
  tourne sous Node, indépendamment du backend. Un *timeout* plutôt qu'un « refus
  de connexion » désigne un pare-feu qui filtre le port. Vérifiez avec
  `netstat -ano | findstr "5173 8000"` sur la machine hôte, et autorisez
  `node.exe` et `php.exe` dans le pare-feu Windows pour le réseau privé.

* **L'affiche des événements.** `events.image_path` existe en base mais aucun
  formulaire ne permet d'y déposer une image : `StoreEventRequest` ne la valide
  pas, `EventForm.jsx` n'a pas de champ. Le billet bascule alors sur son bandeau
  typographique — correct, mais il ne donnera son plein effet qu'une fois
  l'upload branché.

* **L'appel HTTP à CinetPay dans `confirmPayment()`** reste à l'intérieur de la
  transaction, avec un verrou posé sur la commande. Sans effet en mode démo, mais
  à sortir avant la production : un timeout réseau chez CinetPay bloquerait la
  ligne pendant toute sa durée.
