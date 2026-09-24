<?php

namespace App\Http\Controllers\Api\Artist;

use App\Http\Controllers\Controller;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Agents de contrôle : les comptes que l'artiste crée pour faire scanner les
 * billets à l'entrée.
 *
 * Un agent ne voit ni le portefeuille, ni les commandes, ni le chiffre
 * d'affaires — et ce n'est pas une affaire de masquage à l'affichage : les
 * routes correspondantes sont fermées au rôle `staff` dans routes/api.php. Un
 * agent n'a accès qu'à deux points d'entrée, /admin/me et /admin/checkin. Même
 * en appelant l'API à la main, il n'a rien d'autre à atteindre.
 */
class AgentController extends Controller
{
    /**
     * Au-delà, c'est probablement que les identifiants circulent plutôt qu'on
     * ne crée des comptes — et chaque compte actif est une clé d'entrée de plus.
     */
    protected const MAX_AGENTS = 20;

    public function index(Request $request)
    {
        $agents = $request->user()->agents()
            ->withCount('checkins')
            ->orderBy('name')
            ->get(['id', 'name', 'email', 'phone', 'is_active', 'last_login_at', 'created_at']);

        return response()->json([
            'agents' => $agents,
            'max' => self::MAX_AGENTS,
        ]);
    }

    public function store(Request $request)
    {
        $artist = $request->user();

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'phone' => ['nullable', 'string', 'max:30'],
            'password' => ['required', 'string', 'min:8'],
        ]);

        abort_if(
            $artist->agents()->count() >= self::MAX_AGENTS,
            422,
            'Vous avez atteint la limite de '.self::MAX_AGENTS.' agents. Désactivez ceux qui ne servent plus.'
        );

        $agent = User::create([
            'name' => $data['name'],
            'email' => $data['email'],
            'phone' => $data['phone'] ?? null,
            'password' => $data['password'],
            'role' => User::ROLE_STAFF,
            'parent_user_id' => $artist->id,
            'is_active' => true,
            'commission_rate' => 0,
        ]);

        return response()->json($agent->only(['id', 'name', 'email', 'phone', 'is_active']), 201);
    }

    public function update(Request $request, User $agent)
    {
        $this->authorizeAgent($request, $agent);

        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:255'],
            'email' => ['sometimes', 'email', 'max:255', Rule::unique('users', 'email')->ignore($agent->id)],
            'phone' => ['sometimes', 'nullable', 'string', 'max:30'],
            'is_active' => ['sometimes', 'boolean'],
            'password' => ['sometimes', 'nullable', 'string', 'min:8'],
        ]);

        if (empty($data['password'])) {
            unset($data['password']);
        }

        $agent->update($data);

        // Désactiver un agent doit le déconnecter immédiatement, sinon son
        // téléphone continue de scanner avec le jeton déjà en mémoire.
        if (array_key_exists('is_active', $data) && ! $data['is_active']) {
            $agent->tokens()->delete();
        }

        // Un changement de mot de passe invalide aussi les sessions ouvertes :
        // c'est le geste qu'on fait quand un téléphone a été perdu.
        if (array_key_exists('password', $data)) {
            $agent->tokens()->delete();
        }

        return response()->json($agent->only(['id', 'name', 'email', 'phone', 'is_active']));
    }

    public function destroy(Request $request, User $agent)
    {
        $this->authorizeAgent($request, $agent);

        // Supprimer un agent qui a déjà scanné effacerait l'auteur de ces
        // contrôles (la clé étrangère passe à null) : on perdrait la trace de
        // qui a laissé entrer qui. La désactivation conserve l'historique et
        // bloque tout aussi bien l'accès.
        $hasCheckins = Ticket::where('checked_in_by', $agent->id)->exists();

        abort_if(
            $hasCheckins,
            422,
            "Cet agent a déjà scanné des billets : désactivez-le plutôt que de le supprimer, pour conserver l'historique des contrôles."
        );

        $agent->tokens()->delete();
        $agent->delete();

        return response()->json(['message' => 'Agent supprimé.']);
    }

    /**
     * Un artiste ne touche qu'à ses propres agents. On répond 404 et non 403 :
     * inutile de confirmer l'existence d'un compte appartenant à quelqu'un d'autre.
     */
    protected function authorizeAgent(Request $request, User $agent): void
    {
        abort_unless(
            $agent->role === User::ROLE_STAFF && $agent->parent_user_id === $request->user()->id,
            404
        );
    }
}
