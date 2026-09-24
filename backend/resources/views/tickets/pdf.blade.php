<!DOCTYPE html>
{{--
    Billet de concert — format billet (105 × 182 mm par défaut), UNE PAGE.

    ┌─ DEUX MÉCANISMES À CONNAÎTRE AVANT DE MODIFIER CE FICHIER ─────────┐
    │                                                                     │
    │ 1. AUCUNE DIMENSION EN DUR. Tout passe par $px(), qui applique le  │
    │    facteur $scale. TicketService rend le billet, COMPTE LES PAGES  │
    │    et recommence plus petit tant que ça déborde : la contrainte    │
    │    « une page » est vérifiée, jamais supposée. Vous pouvez donc    │
    │    ajouter du contenu sans recalculer de budget vertical.          │
    │                                                                     │
    │ 2. LE FORMAT VIENT DE config/ticket.php. Repasser en A4 = changer  │
    │    105/182 en 210/297 dans ce fichier, rien d'autre.               │
    │                                                                     │
    │ Les champs libres arrivent DÉJÀ tronqués depuis le service : ne    │
    │ remettez pas $event->venue en direct, un retour à la ligne         │
    │ imprévu décalerait tout le bas de la composition.                   │
    └─────────────────────────────────────────────────────────────────────┘

    Variables : $ticket $order $qrSrc $poster $index $total $scale
                $pageWidth $pageHeight $headline $subline $venue $dateLabel
                $timeLabel $buyerName $typeName $accent $foil $serial $ghost
--}}
<html lang="fr">
<head>
    <meta charset="utf-8">
    @php
        $px = fn ($v) => round($v * $scale, 2).'px';
        $micro = trim(str_repeat($ticket->code.' · ', 6), ' ·');
        $counter = str_pad((string) $index, 2, '0', STR_PAD_LEFT).'/'.str_pad((string) $total, 2, '0', STR_PAD_LEFT);
    @endphp
    <style>
        @page { margin: 0; size: {{ $pageWidth }}mm {{ $pageHeight }}mm; }

        html, body {
            margin: 0;
            padding: 0;
            background-color: #0B0D12;
            color: #FFFFFF;
            font-family: "DejaVu Sans", sans-serif;
        }

        /* Bande métallisée : aplats successifs, jamais un dégradé CSS
           (dompdf rastérise les dégradés pixel par pixel — des secondes
           perdues pour un effet identique). */
        .foil { width: 100%; border-collapse: collapse; }
        .foil td { height: {{ $px(5) }}; font-size: 0; line-height: 0; }

        .sheet { position: relative; padding: {{ $px(24) }} {{ $px(26) }} {{ $px(20) }} {{ $px(26) }}; }

        /* ---------- Motif décoratif ---------- */
        .disc {
            position: absolute;
            top: {{ $px(-78) }};
            right: {{ $px(-86) }};
            width: {{ $px(210) }};
            height: {{ $px(210) }};
            border-radius: 999px;
            background-color: {{ $accent }};
        }
        .ring {
            position: absolute;
            top: {{ $px(38) }};
            right: {{ $px(104) }};
            width: {{ $px(58) }};
            height: {{ $px(58) }};
            border: {{ $px(2) }} solid {{ $accent }};
            border-radius: 999px;
        }
        /* Filigrane.
           L'ordre dans le DOM ne suffit PAS à le faire passer dessous : en CSS,
           un élément positionné se dessine APRÈS le contenu du flux normal.
           Sans z-index explicite, le filigrane recouvrait les lignes LIEU et
           DATE et les rendait illisibles. D'où le couple .deco (z-index 1) /
           .layer (z-index 2) ci-dessous.

           `nowrap` est l'autre moitié du correctif : une catégorie un peu
           longue passait à la ligne, et le filigrane s'étalait alors sur toute
           la hauteur du bloc d'informations. */
        .deco { z-index: 1; }
        .layer { position: relative; z-index: 2; }

        .ghost {
            position: absolute;
            top: {{ $px(138) }};
            left: {{ $px(14) }};
            font-size: {{ $px(62) }};
            font-weight: bold;
            letter-spacing: {{ $px(-2) }};
            text-transform: uppercase;
            white-space: nowrap;
            /* Volontairement très proche du fond : même si un moteur ignorait
               le z-index, le texte resterait lisible par-dessus. */
            color: #12151C;
        }

        /* ---------- Badge catégorie ---------- */
        .badge {
            display: inline-block;
            border: {{ $px(2) }} solid #FFFFFF;
            border-radius: {{ $px(8) }};
            padding: {{ $px(6) }} {{ $px(14) }};
            font-size: {{ $px(11) }};
            font-weight: bold;
            letter-spacing: {{ $px(3) }};
            text-transform: uppercase;
        }

        /* ---------- Affiche (si l'événement en a une) ---------- */
        .poster {
            margin-top: {{ $px(18) }};
            height: {{ $px(132) }};
            border-radius: {{ $px(10) }};
            background-image: url('{{ $poster ? "data:{$poster['mime']};base64,{$poster['data']}" : '' }}');
            background-size: cover;
            background-position: center center;
        }

        /* ---------- Titre ---------- */
        .eyebrow {
            margin-top: {{ $px(42) }};
            font-size: {{ $px(10) }};
            font-weight: bold;
            letter-spacing: {{ $px(4) }};
            text-transform: uppercase;
            color: #8C93A3;
        }
        .artist {
            margin: {{ $px(8) }} 0 0 0;
            font-size: {{ $px(42) }};
            font-weight: bold;
            line-height: 1.02;
            letter-spacing: {{ $px(-1.5) }};
            text-transform: uppercase;
            color: {{ $accent }};
        }
        .subtitle {
            margin: {{ $px(10) }} 0 0 0;
            font-size: {{ $px(15) }};
            font-weight: bold;
            line-height: 1.25;
            color: #FFFFFF;
        }

        /* ---------- Lieu / date / heure ---------- */
        .facts { width: 100%; border-collapse: collapse; margin-top: {{ $px(22) }}; }
        .facts td { padding: {{ $px(3) }} 0; vertical-align: top; }
        .facts td.k {
            width: {{ $px(46) }};
            font-size: {{ $px(9.5) }};
            font-weight: bold;
            letter-spacing: {{ $px(2) }};
            text-transform: uppercase;
            color: #8C93A3;
        }
        .facts td.v {
            font-size: {{ $px(11.5) }};
            font-weight: bold;
            letter-spacing: {{ $px(0.6) }};
            text-transform: uppercase;
            color: #FFFFFF;
        }

        .bar {
            margin-top: {{ $px(22) }};
            height: {{ $px(9) }};
            border-radius: 999px;
            background-color: {{ $accent }};
            font-size: 0;
            line-height: 0;
        }

        /* Microtexte : filet gris à l'œil nu, lisible à la loupe. C'est ce
           détail qui distingue un billet d'une capture d'écran imprimée. */
        .micro {
            margin-top: {{ $px(10) }};
            font-family: "DejaVu Sans Mono", monospace;
            font-size: {{ $px(3.6) }};
            letter-spacing: {{ $px(0.5) }};
            line-height: {{ $px(6) }};
            color: #262B36;
            overflow: hidden;
            white-space: nowrap;
        }

        /* ---------- Ligne de détachement ---------- */
        .tear { margin-top: {{ $px(16) }}; border-top: {{ $px(2) }} dashed #2B3140; font-size: 0; line-height: 0; }
        .tear-label {
            margin-top: {{ $px(9) }};
            text-align: center;
            font-size: {{ $px(9) }};
            font-weight: bold;
            letter-spacing: {{ $px(4) }};
            text-transform: uppercase;
            color: #5B6274;
        }

        /* ---------- Souche ---------- */
        .stub {
            margin-top: {{ $px(14) }};
            background-color: #FFFFFF;
            color: #0B0D12;
            border-radius: {{ $px(14) }};
            padding: {{ $px(18) }} {{ $px(18) }} {{ $px(14) }} {{ $px(18) }};
        }
        .stub-table { width: 100%; border-collapse: collapse; }
        .stub-table td { vertical-align: top; }
        .stub-k {
            font-size: {{ $px(9) }};
            font-weight: bold;
            letter-spacing: {{ $px(2.4) }};
            text-transform: uppercase;
            color: #8A8F9C;
        }
        .holder { margin-top: {{ $px(4) }}; font-size: {{ $px(17) }}; font-weight: bold; }
        .code {
            margin-top: {{ $px(4) }};
            font-family: "DejaVu Sans Mono", monospace;
            font-size: {{ $px(12.5) }};
            font-weight: bold;
        }
        .price { margin-top: {{ $px(12) }}; font-size: {{ $px(19) }}; font-weight: bold; }
        .price span { font-size: {{ $px(9.5) }}; font-weight: normal; letter-spacing: {{ $px(1.5) }}; color: #8A8F9C; }

        .qr-cell { width: {{ $px(124) }}; text-align: right; }
        .qr-frame {
            border: {{ $px(2) }} solid {{ $accent }};
            border-radius: {{ $px(10) }};
            padding: {{ $px(7) }};
            width: {{ $px(104) }};
        }
        .qr-frame img { width: {{ $px(104) }}; height: {{ $px(104) }}; display: block; }

        .stub-foot {
            margin-top: {{ $px(14) }};
            padding-top: {{ $px(10) }};
            border-top: 1px solid #E6E8ED;
            text-align: center;
            font-size: {{ $px(9) }};
            line-height: 1.55;
            color: #8A8F9C;
        }

        .tail {
            margin-top: {{ $px(12) }};
            font-size: {{ $px(9) }};
            letter-spacing: {{ $px(1.2) }};
            color: #5B6274;
        }
        .tail .right { float: right; font-family: "DejaVu Sans Mono", monospace; }
    </style>
</head>
<body>

<table class="foil">
    <tr>
        @foreach ($foil as $step)
            <td style="background-color: {{ $step }};">&nbsp;</td>
        @endforeach
    </tr>
</table>

<div class="sheet">

    {{-- Décor : sans affiche, le disque et l'anneau occupent le coin haut --}}
    @unless ($poster)
        <div class="disc deco">&nbsp;</div>
        <div class="ring deco">&nbsp;</div>
    @endunless
    <div class="ghost deco">{{ $ghost }}</div>

    <div class="layer">

    <span class="badge">{{ $typeName }}</span>

    @if ($poster)
        <div class="poster">&nbsp;</div>
    @endif

    <div class="eyebrow">Billet de concert</div>
    <p class="artist">{{ $headline }}</p>
    @if ($subline)
        <p class="subtitle">{{ $subline }}</p>
    @endif

    <table class="facts">
        <tr>
            <td class="k">Lieu</td>
            <td class="v">{{ $venue }}</td>
        </tr>
        <tr>
            <td class="k">Date</td>
            <td class="v">{{ $dateLabel }}</td>
        </tr>
        <tr>
            <td class="k">Heure</td>
            <td class="v">{{ $timeLabel }}</td>
        </tr>
    </table>

    <div class="bar">&nbsp;</div>

    <div class="micro">{{ $micro }}</div>

    <div class="tear">&nbsp;</div>
    <div class="tear-label">— — Détacher ici — —</div>

    <div class="stub">
        <table class="stub-table">
            <tr>
                <td>
                    <div class="stub-k">Titulaire</div>
                    <div class="holder">{{ $buyerName }}</div>

                    <div class="stub-k" style="margin-top: {{ $px(12) }};">N° de ticket</div>
                    <div class="code">{{ $ticket->code }}</div>

                    <div class="price">
                        {{ number_format($ticket->ticketType->price, 0, ',', ' ') }} <span>FCFA</span>
                    </div>
                </td>
                <td class="qr-cell">
                    <div class="qr-frame">
                        <img src="{{ $qrSrc }}" alt="QR code du billet">
                    </div>
                </td>
            </tr>
        </table>

        <div class="stub-foot">
            Présentez ce ticket à l'entrée — non remboursable, non échangeable<br>
            Gardez-le jusqu'à la fin du concert
        </div>
    </div>

    <div class="tail">
        Billet {{ $counter }} · {{ $order->order_ref }}
        <span class="right">{{ $serial }}</span>
    </div>

    </div>{{-- .layer --}}

</div>

</body>
</html>
