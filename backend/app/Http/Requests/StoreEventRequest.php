<?php

namespace App\Http\Requests;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreEventRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Le slug est facultatif côté client : s'il n'est pas fourni (ou déjà pris),
     * on le dérive du titre. Cela évite l'échec silencieux « 422 slug requis »
     * qui empêchait la création d'événements depuis le formulaire.
     */
    protected function prepareForValidation(): void
    {
        $slug = trim((string) $this->input('slug'));

        if ($slug === '') {
            $slug = \Illuminate\Support\Str::slug((string) $this->input('title'));
        }

        $this->merge(['slug' => \Illuminate\Support\Str::slug($slug)]);
    }

    public function rules(): array
    {
        $eventId = $this->route('event')?->id;

        return [
            'title' => ['required', 'string', 'max:255'],
            'artist' => ['nullable', 'string', 'max:255'],
            // Réservé au superadmin : rattacher l'événement au compte d'un artiste.
            'user_id' => [
                'nullable',
                Rule::exists('users', 'id')->where(fn ($q) => $q->where('role', User::ROLE_ARTIST)),
            ],
            'slug' => ['required', 'string', 'max:255', Rule::unique('events', 'slug')->ignore($eventId)],
            'description' => ['nullable', 'string'],
            'venue' => ['required', 'string', 'max:255'],
            'address' => ['nullable', 'string', 'max:255'],
            'event_date' => ['required', 'date'],
            'status' => ['required', Rule::in(['draft', 'published', 'cancelled'])],
        ];
    }

    public function messages(): array
    {
        return [
            'slug.unique' => 'Ce slug est déjà utilisé par un autre événement, choisissez-en un autre.',
            'user_id.exists' => 'L\'artiste sélectionné est introuvable.',
        ];
    }
}
