# Mesures de sécurité mises en place

| Risque | Protection |
|---|---|
| Mots de passe admin | Hash bcrypt (`Hash::make`, jamais stocké en clair) |
| Accès au back-office | Token Sanctum + middleware `is_admin`, expiration côté client à la déconnexion |
| Brute-force login admin | `throttle:6,1` (6 tentatives/minute) sur `/admin/login` |
| Abus sur la réservation publique | `throttle:20,1` sur création de commande et initiation de paiement |
| Falsification du paiement | Le webhook CinetPay ne déclenche qu'une vérification serveur → serveur (`/payment/check`) ; le statut « payé » n'est jamais déduit du seul POST reçu, et le montant reçu est comparé au montant de la commande |
| Survente de billets | `lockForUpdate()` en base lors de la réservation et lors du check-in (transactions atomiques) |
| Vol / falsification de QR code | Code de billet aléatoire (24 caractères), non séquentiel, non devinable ; vérifié en base à chaque scan |
| Double utilisation d'un billet | Statut `used` posé de façon atomique (verrou en base), un billet déjà scanné est rejeté avec l'horodatage du premier scan |
| Injection SQL | Eloquent ORM (requêtes préparées) partout, aucune requête SQL brute |
| XSS | React échappe le contenu par défaut ; aucune donnée utilisateur n'est injectée en HTML brut |
| Validation des entrées | Form Requests dédiées (`StoreOrderRequest`, `StoreEventRequest`, `StoreTicketTypeRequest`) sur toutes les routes qui écrivent en base |
| CORS | `config/cors.php` restreint aux origines déclarées dans `FRONTEND_URL` (pas de wildcard `*`) |
| Secrets | Clés CinetPay, base de données, SMTP uniquement dans `.env` (jamais commité, jamais en dur dans le code) |
| Fuite d'information au login | Message d'erreur générique (« Identifiants incorrects ») qui ne révèle pas si l'email existe |

## À faire toi-même avant la mise en production

- Changer le mot de passe du compte admin créé par le seeder.
- Activer HTTPS (obligatoire pour Sanctum et pour CinetPay).
- Mettre `APP_DEBUG=false` en production.
- Passer `CINETPAY_*` en clés de production (pas sandbox).
- Vérifier que `config/cors.php` pointe vers le vrai domaine du frontend.
