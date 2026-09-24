<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\WalletService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    /**
     * Point d'entrée unique du back-office : superadmin, artiste et staff de
     * contrôle se connectent au même endroit. C'est le rôle renvoyé qui
     * détermine ce que le frontend affiche.
     */
    public function login(Request $request)
    {
        $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        $user = User::where('email', $request->email)->first();

        $allowedRoles = [User::ROLE_SUPERADMIN, 'admin', User::ROLE_ARTIST, User::ROLE_STAFF];

        if (! $user || ! Hash::check($request->password, $user->password) || ! in_array($user->role, $allowedRoles, true)) {
            // Message volontairement générique pour ne pas révéler si l'email existe.
            throw ValidationException::withMessages([
                'email' => ['Identifiants incorrects.'],
            ]);
        }

        if (! $user->is_active) {
            throw ValidationException::withMessages([
                'email' => ['Ce compte est suspendu. Contactez l\'administrateur.'],
            ]);
        }

        $user->forceFill(['last_login_at' => now()])->save();

        $token = $user->createToken('back-office-'.$user->role)->plainTextToken;

        return response()->json([
            'token' => $token,
            'user' => $this->profile($user),
        ]);
    }

    public function logout(Request $request)
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json(['message' => 'Déconnecté.']);
    }

    public function me(Request $request)
    {
        return response()->json($this->profile($request->user()));
    }

    /**
     * Mise à jour par l'utilisateur de ses propres informations.
     * Le rôle, le statut et le taux de commission restent la chasse gardée du superadmin.
     */
    public function updateProfile(Request $request)
    {
        $user = $request->user();

        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:255'],
            'stage_name' => ['sometimes', 'nullable', 'string', 'max:255'],
            'phone' => ['sometimes', 'nullable', 'string', 'max:30'],
            'password' => ['sometimes', 'nullable', 'string', 'min:8', 'confirmed'],
        ]);

        if (empty($data['password'])) {
            unset($data['password']);
        }

        $user->update($data);

        return response()->json($this->profile($user->fresh()));
    }

    /**
     * Le superadmin dispose lui aussi d'un portefeuille (les commissions y sont
     * versées) : son solde est donc renvoyé au même titre que celui d'un
     * artiste, ce qui permet à la barre latérale de l'afficher pour les deux.
     */
    protected function profile(User $user): array
    {
        $data = [
            'id' => $user->id,
            'name' => $user->name,
            'stage_name' => $user->stage_name,
            'display_name' => $user->displayName(),
            'email' => $user->email,
            'phone' => $user->phone,
            'role' => $user->isSuperAdmin() ? User::ROLE_SUPERADMIN : $user->role,
            'is_active' => (bool) $user->is_active,
        ];

        if ($user->isArtist()) {
            $data['commission_rate'] = (int) $user->commission_rate;
        }

        // Un agent de contrôle doit voir pour qui il travaille : c'est son seul
        // repère quand il ouvre l'application, puisqu'il n'a accès à rien d'autre.
        if ($user->isStaff()) {
            $data['works_for'] = $user->manager?->displayName();
        }

        if ($user->isArtist() || $user->isSuperAdmin()) {
            $wallet = $user->walletOrCreate();

            $data['wallet'] = [
                'kind' => $user->isSuperAdmin() && app(WalletService::class)->isPlatformAccount($user)
                    ? 'platform'
                    : 'artist',
                'balance' => $wallet->balance,
                'pending_balance' => $wallet->pending_balance,
                'currency' => $wallet->currency,
            ];
        }

        return $data;
    }
}
