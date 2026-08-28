<?php

/**
 * Catalogue des moyens de versement proposés aux artistes ET au compte
 * plateforme (superadmin) au moment d'une demande de retrait.
 *
 * Ajouter un opérateur = ajouter une entrée ici. Le formulaire du frontend et
 * les règles de validation se construisent automatiquement à partir de ce
 * fichier (voir App\Services\PayoutMethods), il n'y a rien d'autre à modifier.
 *
 * `field` détermine ce qui est demandé et comment c'est validé :
 *   phone → numéro de téléphone du compte mobile money
 *   iban  → IBAN / RIB
 *   card  → 4 DERNIERS chiffres uniquement (voir la note ci-dessous)
 *   none  → aucun identifiant (retrait en espèces au bureau)
 *
 * ⚠️ CARTE BANCAIRE — à lire avant de modifier quoi que ce soit.
 * On ne stocke JAMAIS un numéro de carte complet : ce serait une donnée soumise
 * à la norme PCI-DSS, qu'une base applicative ordinaire n'a pas le droit
 * d'héberger. Le formulaire ne collecte donc que le nom du porteur et les 4
 * derniers chiffres, qui suffisent à identifier la carte lors du versement. Le
 * virement lui-même est exécuté depuis l'interface de la banque ou du
 * prestataire de paiement, jamais par cette application.
 */
return [

    // Montant minimum d'une demande de retrait, toutes méthodes confondues.
    'min_amount' => (int) env('WITHDRAWAL_MIN_AMOUNT', 1000),

    // Libellés des familles, utilisés pour regrouper les options du formulaire.
    'groups' => [
        'mobile_money' => 'Mobile Money',
        'card' => 'Carte bancaire',
        'bank' => 'Virement bancaire',
        'cash' => 'Espèces',
    ],

    'methods' => [

        /*
        |----------------------------------------------------------------------
        | Mobile Money
        |----------------------------------------------------------------------
        */
        'orange_money' => [
            'label' => 'Orange Money',
            'group' => 'mobile_money',
            'field' => 'phone',
            'field_label' => 'Numéro Orange Money',
            'placeholder' => '07 00 00 00 00',
            'color' => '#FF7900',
        ],

        'mtn_momo' => [
            'label' => 'MTN MoMo',
            'group' => 'mobile_money',
            'field' => 'phone',
            'field_label' => 'Numéro MTN MoMo',
            'placeholder' => '05 00 00 00 00',
            'color' => '#FFCC00',
        ],

        'moov_money' => [
            'label' => 'Moov Money',
            'group' => 'mobile_money',
            'field' => 'phone',
            'field_label' => 'Numéro Moov Money',
            'placeholder' => '01 00 00 00 00',
            'color' => '#0057B8',
        ],

        'wave' => [
            'label' => 'Wave',
            'group' => 'mobile_money',
            'field' => 'phone',
            'field_label' => 'Numéro Wave',
            'placeholder' => '07 00 00 00 00',
            'color' => '#1DC8FF',
        ],

        /*
        |----------------------------------------------------------------------
        | Carte bancaire — 4 derniers chiffres uniquement
        |----------------------------------------------------------------------
        */
        'card' => [
            'label' => 'Carte bancaire (Visa / Mastercard)',
            'group' => 'card',
            'field' => 'card',
            'field_label' => '4 derniers chiffres de la carte',
            'placeholder' => '4242',
            'color' => '#1A1F71',
            'help' => "Ne saisissez que les 4 derniers chiffres. Le numéro complet ne doit jamais être enregistré ici : le versement est exécuté depuis l'interface de votre banque.",
            'extra' => [
                'brand' => [
                    'label' => 'Réseau',
                    'options' => ['Visa', 'Mastercard', 'GIM-UEMOA', 'American Express'],
                    'required' => true,
                ],
                'issuer' => [
                    'label' => 'Banque émettrice',
                    'required' => false,
                ],
            ],
        ],

        /*
        |----------------------------------------------------------------------
        | Virement bancaire
        |----------------------------------------------------------------------
        */
        'bank' => [
            'label' => 'Virement bancaire',
            'group' => 'bank',
            'field' => 'iban',
            'field_label' => 'IBAN / RIB',
            'placeholder' => 'CI93 CI00 0000 0000 0000 0000 0000',
            'color' => '#0F766E',
            'extra' => [
                'bank_name' => ['label' => 'Nom de la banque', 'required' => true],
                'swift' => ['label' => 'Code SWIFT / BIC', 'required' => false],
            ],
        ],

        /*
        |----------------------------------------------------------------------
        | Espèces
        |----------------------------------------------------------------------
        */
        'cash' => [
            'label' => 'Espèces (retrait au bureau)',
            'group' => 'cash',
            'field' => 'none',
            'color' => '#57534E',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Anciennes valeurs
    |--------------------------------------------------------------------------
    | Les retraits enregistrés avant l'ajout des opérateurs portent method =
    | 'mobile_money'. On garde un libellé lisible pour l'historique, sans les
    | reproposer dans le formulaire.
    */
    'legacy' => [
        'mobile_money' => 'Mobile Money (opérateur non précisé)',
    ],
];
