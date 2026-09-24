<?php

use App\Http\Controllers\Api\Admin\AuthController;
use App\Http\Controllers\Api\Admin\CheckinController;
use App\Http\Controllers\Api\Admin\DashboardController;
use App\Http\Controllers\Api\Admin\EventController as AdminEventController;
use App\Http\Controllers\Api\Admin\OrderController as AdminOrderController;
use App\Http\Controllers\Api\Admin\TicketTypeController;
use App\Http\Controllers\Api\Artist\AgentController;
use App\Http\Controllers\Api\Artist\WalletController;
use App\Http\Controllers\Api\PaymentController;
use App\Http\Controllers\Api\Public\EventController;
use App\Http\Controllers\Api\Public\OrderController;
use App\Http\Controllers\Api\SuperAdmin\ArtistController;
use App\Http\Controllers\Api\SuperAdmin\OverviewController;
use App\Http\Controllers\Api\SuperAdmin\WithdrawalController;
use App\Http\Controllers\Api\TicketController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Routes publiques (site vitrine + réservation)
|--------------------------------------------------------------------------
| Ici le binding se fait par slug (URL lisible), conformément au
| getRouteKeyName() du modèle Event.
*/
Route::get('/events', [EventController::class, 'index']);
Route::get('/events/{event}', [EventController::class, 'show']);

Route::post('/orders', [OrderController::class, 'store'])
    ->middleware('throttle:20,1');

Route::get('/orders/{order:order_ref}', [OrderController::class, 'show'])
    ->middleware('throttle:30,1');

Route::post('/orders/{order:order_ref}/pay', [PaymentController::class, 'initiate'])
    ->middleware('throttle:20,1');

Route::post('/orders/{order:order_ref}/demo-confirm', [PaymentController::class, 'demoConfirm'])
    ->middleware('throttle:20,1');

// Webhook CinetPay (appelé par leurs serveurs, pas par le navigateur).
Route::post('/payments/notify', [PaymentController::class, 'notify'])
    ->middleware('throttle:30,1');

Route::get('/payments/return/{orderRef}', [PaymentController::class, 'returnUrl'])
    ->middleware('throttle:30,1');

Route::get('/tickets/{code}/pdf', [TicketController::class, 'downloadPdf'])
    ->middleware('throttle:60,1');

/*
|--------------------------------------------------------------------------
| Authentification back-office
|--------------------------------------------------------------------------
*/
Route::post('/admin/login', [AuthController::class, 'login'])
    ->middleware('throttle:6,1');

/*
|--------------------------------------------------------------------------
| Socle commun — TOUS les comptes connectés, agents de contrôle compris
|--------------------------------------------------------------------------
| C'est volontairement minuscule : son profil, et le scan à l'entrée.
| Un agent de contrôle n'a accès à RIEN d'autre sur cette API.
*/
Route::middleware(['auth:sanctum', 'active'])->prefix('admin')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::get('/me', [AuthController::class, 'me']);
    Route::put('/me', [AuthController::class, 'updateProfile']);

    // Le périmètre est vérifié dans le contrôleur : un agent ne peut valider
    // que les billets des événements de l'artiste qui l'a créé.
    Route::post('/checkin', [CheckinController::class, 'checkin'])
        ->middleware('throttle:120,1');
});

/*
|--------------------------------------------------------------------------
| Gestion — artiste et superadmin uniquement
|--------------------------------------------------------------------------
| Le rôle `staff` est exclu ici, et c'est ce qui garantit qu'un agent ne voit
| ni le chiffre d'affaires, ni les commandes, ni les montants. Le masquage
| côté React ne serait qu'un rideau : la porte est fermée côté serveur.
|
| ATTENTION : toutes ces routes utilisent {event:id} et {ticketType:id}. Le
| modèle Event résout par défaut ses routes via le slug (pratique pour les URL
| publiques), ce qui provoquait un 404 systématique ici puisque le back-office
| travaille avec des identifiants numériques.
*/
Route::middleware(['auth:sanctum', 'active', 'role:artist,superadmin'])->prefix('admin')->group(function () {
    Route::get('/dashboard', [DashboardController::class, 'stats']);

    // Événements — un artiste ne voit et ne modifie que les siens.
    Route::get('/events', [AdminEventController::class, 'index']);
    Route::post('/events', [AdminEventController::class, 'store']);
    Route::get('/events/{event:id}', [AdminEventController::class, 'show']);
    Route::put('/events/{event:id}', [AdminEventController::class, 'update']);
    Route::patch('/events/{event:id}', [AdminEventController::class, 'update']);
    Route::delete('/events/{event:id}', [AdminEventController::class, 'destroy']);

    // Catégories / tarifs de billets
    Route::get('/events/{event:id}/ticket-types', [TicketTypeController::class, 'index']);
    Route::post('/events/{event:id}/ticket-types', [TicketTypeController::class, 'store']);
    Route::put('/events/{event:id}/ticket-types/{ticketType:id}', [TicketTypeController::class, 'update']);
    Route::delete('/events/{event:id}/ticket-types/{ticketType:id}', [TicketTypeController::class, 'destroy']);

    Route::get('/orders', [AdminOrderController::class, 'index']);
    Route::get('/orders/{order:id}', [AdminOrderController::class, 'show']);
});

/*
|--------------------------------------------------------------------------
| Agents de contrôle — l'artiste gère les siens
|--------------------------------------------------------------------------
| Réservé au rôle artiste : le superadmin administre les comptes depuis
| l'espace Artistes, et un agent n'a évidemment pas à créer d'autres agents.
*/
Route::middleware(['auth:sanctum', 'active', 'role:artist'])->prefix('admin/agents')->group(function () {
    Route::get('/', [AgentController::class, 'index']);
    Route::post('/', [AgentController::class, 'store'])->middleware('throttle:10,1');
    Route::put('/{agent:id}', [AgentController::class, 'update']);
    Route::delete('/{agent:id}', [AgentController::class, 'destroy']);
});

/*
|--------------------------------------------------------------------------
| Portefeuille personnel — artiste ET compte plateforme (superadmin)
|--------------------------------------------------------------------------
| Le superadmin encaisse les commissions : il lui faut le même écran de
| portefeuille et les mêmes moyens de retrait que les artistes. Le contrôleur
| distingue les deux cas via WalletService::isPlatformAccount().
*/
Route::middleware(['auth:sanctum', 'active', 'role:artist,superadmin'])->prefix('admin/wallet')->group(function () {
    Route::get('/', [WalletController::class, 'show']);
    Route::get('/methods', [WalletController::class, 'methods']);
    Route::get('/transactions', [WalletController::class, 'transactions']);
    Route::get('/withdrawals', [WalletController::class, 'withdrawals']);
    Route::post('/withdrawals', [WalletController::class, 'requestWithdrawal'])
        ->middleware('throttle:10,1');
});

/*
|--------------------------------------------------------------------------
| Espace superadmin
|--------------------------------------------------------------------------
*/
Route::middleware(['auth:sanctum', 'active', 'role:superadmin'])->prefix('admin/super')->group(function () {
    Route::get('/overview', [OverviewController::class, 'index']);

    Route::get('/artists', [ArtistController::class, 'index']);
    Route::post('/artists', [ArtistController::class, 'store']);
    Route::get('/artists/{artist:id}', [ArtistController::class, 'show']);
    Route::put('/artists/{artist:id}', [ArtistController::class, 'update']);
    Route::delete('/artists/{artist:id}', [ArtistController::class, 'destroy']);
    Route::post('/artists/{artist:id}/wallet-adjustment', [ArtistController::class, 'adjustWallet']);

    Route::get('/withdrawals', [WithdrawalController::class, 'index']);
    Route::post('/withdrawals/{withdrawal:id}/approve', [WithdrawalController::class, 'approve']);
    Route::post('/withdrawals/{withdrawal:id}/pay', [WithdrawalController::class, 'markAsPaid']);
    Route::post('/withdrawals/{withdrawal:id}/reject', [WithdrawalController::class, 'reject']);
});
