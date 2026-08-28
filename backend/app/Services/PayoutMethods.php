<?php

namespace App\Services;

use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Tout ce qui concerne les moyens de versement est centralisé ici : la liste
 * exposée au frontend, les règles de validation et la normalisation avant
 * enregistrement. Le catalogue lui-même vit dans config/payouts.php.
 */
class PayoutMethods
{
    /**
     * Liste destinée au frontend : le formulaire de retrait se construit
     * entièrement à partir de cette structure.
     */
    public function all(): array
    {
        $groups = config('payouts.groups', []);
        $out = [];

        foreach (config('payouts.methods', []) as $key => $method) {
            $out[] = [
                'key' => $key,
                'label' => $method['label'],
                'group' => $method['group'],
                'group_label' => $groups[$method['group']] ?? $method['group'],
                'field' => $method['field'],
                'field_label' => $method['field_label'] ?? null,
                'placeholder' => $method['placeholder'] ?? null,
                'color' => $method['color'] ?? null,
                'help' => $method['help'] ?? null,
                'extra' => $method['extra'] ?? [],
            ];
        }

        return $out;
    }

    public function keys(): array
    {
        return array_keys(config('payouts.methods', []));
    }

    public function get(string $method): ?array
    {
        return config("payouts.methods.{$method}");
    }

    public function label(string $method): string
    {
        return config("payouts.methods.{$method}.label")
            ?? config("payouts.legacy.{$method}")
            ?? $method;
    }

    public function minAmount(): int
    {
        return (int) config('payouts.min_amount', 1000);
    }

    /**
     * Règles de validation de la demande de retrait, adaptées au moyen choisi.
     */
    public function rules(?string $method, int $maxAmount): array
    {
        $rules = [
            'amount' => ['required', 'integer', "min:{$this->minAmount()}", "max:{$maxAmount}"],
            'method' => ['required', Rule::in($this->keys())],
            'account_name' => ['required', 'string', 'max:255'],
        ];

        $config = $this->get((string) $method);

        if (! $config) {
            // Méthode inconnue : la règle Rule::in ci-dessus rejettera déjà la
            // demande, inutile d'aller plus loin.
            return $rules;
        }

        $rules += match ($config['field']) {
            'phone' => ['account_number' => ['required', 'string', 'max:24', 'regex:/^\+?[0-9 ]{8,20}$/']],
            'iban' => ['account_number' => ['required', 'string', 'max:40', 'regex:/^[A-Za-z]{2}[0-9]{2}[A-Za-z0-9 ]{10,34}$/']],
            'card' => ['account_number' => ['required', 'string', 'size:4', 'regex:/^[0-9]{4}$/']],
            default => ['account_number' => ['nullable', 'string', 'max:64']],
        };

        foreach ($config['extra'] ?? [] as $name => $extra) {
            $rule = ($extra['required'] ?? false) ? 'required' : 'nullable';
            $rules["details.{$name}"] = [$rule, 'string', 'max:120'];

            if (! empty($extra['options'])) {
                $rules["details.{$name}"][] = Rule::in($extra['options']);
            }
        }

        return $rules;
    }

    public function messages(): array
    {
        return [
            'account_number.regex' => 'Le format de cet identifiant ne correspond pas au moyen de versement choisi.',
            'account_number.size' => 'Saisissez uniquement les 4 derniers chiffres de la carte.',
            'amount.min' => "Le montant minimum d'un retrait est de :min FCFA.",
            'amount.max' => 'Ce montant dépasse votre solde disponible.',
        ];
    }

    /**
     * Met les données au propre avant enregistrement et renvoie le couple
     * [account_number, details] tel qu'il sera stocké.
     *
     * C'est ici que le garde-fou carte bancaire s'applique : si un numéro
     * complet arrive malgré la validation, la demande est refusée plutôt que
     * tronquée silencieusement — mieux vaut un message clair qu'un PAN à moitié
     * enregistré quelque part.
     */
    public function normalize(string $method, array $data): array
    {
        $config = $this->get($method) ?? [];
        $field = $config['field'] ?? 'none';
        $raw = trim((string) ($data['account_number'] ?? ''));

        $details = [];

        foreach (array_keys($config['extra'] ?? []) as $name) {
            $value = trim((string) ($data['details'][$name] ?? ''));
            if ($value !== '') {
                $details[$name] = $value;
            }
        }

        $accountNumber = match ($field) {
            'phone' => preg_replace('/\s+/', '', $raw),
            'iban' => strtoupper(preg_replace('/\s+/', '', $raw)),
            'card' => $this->maskCard($raw),
            default => $raw ?: null,
        };

        if ($field === 'card') {
            $details['last4'] = substr(preg_replace('/\D/', '', $raw), -4);
        }

        return [
            'account_number' => $accountNumber,
            'details' => $details ?: null,
        ];
    }

    /**
     * Refuse tout ce qui ressemble à un numéro de carte complet et renvoie la
     * forme masquée que l'on conserve en base.
     */
    protected function maskCard(string $raw): string
    {
        $digits = preg_replace('/\D/', '', $raw);

        if (strlen($digits) > 4) {
            throw ValidationException::withMessages([
                'account_number' => [
                    "N'enregistrez jamais un numéro de carte complet. Saisissez uniquement les 4 derniers chiffres : le versement s'effectue depuis l'interface de votre banque.",
                ],
            ]);
        }

        return '•••• •••• •••• '.str_pad($digits, 4, '0', STR_PAD_LEFT);
    }
}
