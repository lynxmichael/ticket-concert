<!DOCTYPE html>
{{--
    Billet-affiche, format A4 portrait.

    Contraintes dompdf respectées volontairement — c'est ce qui fait la
    différence entre un rendu en 0,4 s et un rendu en 30 s :
      · aucun dégradé (dompdf les rastérise pixel par pixel) ;
      · aucune ressource distante, aucune police web : tout est embarqué ;
      · mise en page en tableaux, la seule que dompdf calcule sans surprise ;
      · l'affiche de l'événement arrive déjà redimensionnée à 900 px de large.

    Variables fournies par TicketService::generatePdf() :
      $ticket $order $event $qrBase64 $poster $index $total
      $accent (éclairci pour rester lisible sur fond noir)
      $accentRaw (couleur brute de la catégorie) $accentInk (noir ou blanc)
--}}
<html lang="fr">
<head>
    <meta charset="utf-8">
    @php
        // Barres décoratives dérivées du code du billet : chaque billet a donc
        // sa propre signature visuelle, sans rien calculer d'aléatoire.
        $seed = preg_replace('/[^A-Z0-9]/', '', $ticket->code);
        $bars = [];
        for ($i = 0, $n = strlen($seed); $i < $n; $i++) {
            $bars[] = (ord($seed[$i]) % 3) + 1;
        }
        $eventDate = $event->event_date;
        $headline = $event->artist ?: $event->title;
        $subline = $event->artist ? $event->title : null;
    @endphp
    <style>
        @page { margin: 0; size: 210mm 297mm; }

        html, body {
            margin: 0;
            padding: 0;
            background-color: #0B0B0F;
            color: #FFFFFF;
            font-family: "DejaVu Sans", sans-serif;
        }

        .rail { height: 9px; background-color: {{ $accent }}; font-size: 0; line-height: 0; }

        .pad { padding: 0 44px; }

        /* ---------- Entête ---------- */
        .top { width: 100%; border-collapse: collapse; margin-top: 26px; }
        .top td { vertical-align: middle; }
        .kicker {
            font-size: 8.5px;
            letter-spacing: 4px;
            text-transform: uppercase;
            color: #7A7A88;
        }
        .brand {
            margin-top: 5px;
            font-size: 13px;
            font-weight: bold;
            letter-spacing: 1px;
            text-transform: uppercase;
            color: #FFFFFF;
        }
        .counter {
            text-align: right;
            font-size: 34px;
            font-weight: bold;
            letter-spacing: -1px;
            color: {{ $accent }};
        }
        .counter span { font-size: 13px; color: #55555F; letter-spacing: 1px; }

        /* ---------- Bandeau affiche ---------- */
        .hero {
            margin-top: 22px;
            height: 252px;
            border-radius: 14px;
            @if ($poster)
                background-image: url('data:{{ $poster['mime'] }};base64,{{ $poster['data'] }}');
                background-size: cover;
                background-position: center center;
            @else
                background-color: {{ $accentRaw }};
            @endif
        }
        .hero-inner { padding: 22px 26px; height: 208px; }
        .hero-mark {
            font-size: 74px;
            font-weight: bold;
            line-height: 1;
            letter-spacing: -3px;
            text-transform: uppercase;
            color: {{ $accentInk }};
            opacity: 0.92;
        }
        .hero-sub {
            margin-top: 10px;
            font-size: 11px;
            letter-spacing: 6px;
            text-transform: uppercase;
            color: {{ $accentInk }};
        }

        .pill {
            display: inline-block;
            background-color: {{ $accent }};
            color: {{ $accentInk }};
            font-size: 10px;
            font-weight: bold;
            letter-spacing: 3px;
            text-transform: uppercase;
            padding: 7px 18px;
            border-radius: 999px;
        }

        /* ---------- Titre ---------- */
        .title-block { margin-top: 24px; }
        .headline {
            margin: 12px 0 0 0;
            font-size: 46px;
            font-weight: bold;
            line-height: 1.02;
            letter-spacing: -1.5px;
            text-transform: uppercase;
            color: #FFFFFF;
        }
        .subline {
            margin: 9px 0 0 0;
            font-size: 14px;
            letter-spacing: 1px;
            color: {{ $accent }};
        }

        .divider {
            margin-top: 20px;
            border-top: 1px solid #23232C;
            font-size: 0;
            line-height: 0;
        }

        /* ---------- Informations ---------- */
        .grid { width: 100%; border-collapse: collapse; margin-top: 18px; }
        .grid td { width: 50%; padding: 14px 0 14px 0; vertical-align: top; }
        .grid td.right { padding-left: 26px; border-left: 1px solid #23232C; }
        .label {
            font-size: 8px;
            font-weight: bold;
            letter-spacing: 3px;
            text-transform: uppercase;
            color: #6C6C7A;
        }
        .value {
            margin-top: 6px;
            font-size: 16px;
            font-weight: bold;
            color: #FFFFFF;
        }
        .value small { display: block; margin-top: 3px; font-size: 11px; font-weight: normal; color: #9A9AA8; }

        /* ---------- Bandeau défilant ---------- */
        .marquee {
            margin-top: 20px;
            background-color: {{ $accent }};
            color: {{ $accentInk }};
            font-size: 8px;
            font-weight: bold;
            letter-spacing: 4px;
            text-transform: uppercase;
            padding: 8px 14px;
            border-radius: 6px;
            overflow: hidden;
            white-space: nowrap;
        }

        /* ---------- Souche détachable ---------- */
        .stub {
            position: relative;
            margin-top: 24px;
            background-color: #F6F6F4;
            color: #0B0B0F;
            border-radius: 18px;
            padding: 26px 28px 22px 28px;
        }
        .notch {
            position: absolute;
            top: 44px;
            width: 26px;
            height: 26px;
            border-radius: 999px;
            background-color: #0B0B0F;
        }
        .notch-l { left: -13px; }
        .notch-r { right: -13px; }

        .perf {
            border-top: 2px dashed #C9C9C4;
            margin: 0 0 22px 0;
            font-size: 0;
            line-height: 0;
        }

        .stub-table { width: 100%; border-collapse: collapse; }
        .stub-table td { vertical-align: middle; }
        .stub-label {
            font-size: 8px;
            font-weight: bold;
            letter-spacing: 3px;
            text-transform: uppercase;
            color: #78786F;
        }
        .code {
            margin-top: 7px;
            font-family: "DejaVu Sans Mono", monospace;
            font-size: 17px;
            font-weight: bold;
            letter-spacing: 0.5px;
            color: #0B0B0F;
        }
        .price {
            margin-top: 16px;
            font-size: 26px;
            font-weight: bold;
            letter-spacing: -0.5px;
            color: #0B0B0F;
        }
        .price span { font-size: 12px; font-weight: normal; color: #78786F; }
        .ref { margin-top: 12px; font-size: 10px; color: #78786F; }

        .qr-cell { width: 188px; text-align: right; }
        .qr-card {
            background-color: #FFFFFF;
            border: 3px solid {{ $accentRaw }};
            border-radius: 14px;
            padding: 10px;
            width: 158px;
        }
        .qr-card img { width: 158px; height: 158px; display: block; }
        .qr-hint {
            margin-top: 9px;
            font-size: 8px;
            font-weight: bold;
            letter-spacing: 2px;
            text-transform: uppercase;
            color: #78786F;
            text-align: center;
        }

        /* ---------- Barres ---------- */
        .bars { width: 100%; border-collapse: collapse; margin-top: 20px; height: 30px; }
        .bars td { height: 30px; font-size: 0; line-height: 0; }

        /* ---------- Pied ---------- */
        .foot {
            margin-top: 18px;
            padding-bottom: 26px;
            font-size: 8.5px;
            line-height: 1.6;
            letter-spacing: 0.6px;
            color: #5E5E6B;
        }
        .foot strong { color: #9A9AA8; }
    </style>
</head>
<body>

<div class="rail">&nbsp;</div>

<div class="pad">

    {{-- Entête : nature du document + rang du billet dans la commande --}}
    <table class="top">
        <tr>
            <td>
                <div class="kicker">Billet officiel · Admission une personne</div>
                <div class="brand">{{ config('app.name') }}</div>
            </td>
            <td class="counter">
                {{ str_pad((string) $index, 2, '0', STR_PAD_LEFT) }}<span> / {{ str_pad((string) $total, 2, '0', STR_PAD_LEFT) }}</span>
            </td>
        </tr>
    </table>

    {{-- Bandeau : l'affiche de l'événement, ou un pavé typographique --}}
    <div class="hero">
        @unless ($poster)
            <div class="hero-inner">
                <div class="hero-mark">{{ Str::limit(Str::upper($headline), 22, '') }}</div>
                <div class="hero-sub">{{ $eventDate->translatedFormat('d.m.Y') }} · {{ Str::upper(Str::limit($event->venue, 26)) }}</div>
            </div>
        @endunless
    </div>

    {{-- Titre --}}
    <div class="title-block">
        <span class="pill">{{ $ticket->ticketType->name }}</span>
        <p class="headline">{{ $headline }}</p>
        @if ($subline)
            <p class="subline">{{ $subline }}</p>
        @endif
    </div>

    <div class="divider">&nbsp;</div>

    {{-- Informations pratiques --}}
    <table class="grid">
        <tr>
            <td>
                <div class="label">Date</div>
                <div class="value">
                    {{ $eventDate->translatedFormat('l d F Y') }}
                    <small>Ouverture des portes 1 h avant</small>
                </div>
            </td>
            <td class="right">
                <div class="label">Heure</div>
                <div class="value">
                    {{ $eventDate->translatedFormat('H\hi') }}
                    <small>Heure locale — {{ config('app.timezone') }}</small>
                </div>
            </td>
        </tr>
        <tr>
            <td>
                <div class="label">Lieu</div>
                <div class="value">
                    {{ $event->venue }}
                    @if ($event->address)<small>{{ $event->address }}</small>@endif
                </div>
            </td>
            <td class="right">
                <div class="label">Titulaire</div>
                <div class="value">
                    {{ $order->buyer_name }}
                    <small>{{ $order->buyer_email }}</small>
                </div>
            </td>
        </tr>
    </table>

    <div class="marquee">
        Non remboursable · Non échangeable · Une seule entrée · Billet officiel · Non remboursable · Non échangeable · Une seule entrée
    </div>

    {{-- Souche détachable --}}
    <div class="stub">
        <div class="notch notch-l">&nbsp;</div>
        <div class="notch notch-r">&nbsp;</div>
        <div class="perf">&nbsp;</div>

        <table class="stub-table">
            <tr>
                <td>
                    <div class="stub-label">Code du billet</div>
                    <div class="code">{{ $ticket->code }}</div>

                    <div class="price">
                        {{ number_format($ticket->ticketType->price, 0, ',', ' ') }} <span>FCFA</span>
                    </div>

                    <div class="ref">
                        Commande {{ $order->order_ref }}<br>
                        Émis le {{ $ticket->created_at->translatedFormat('d/m/Y à H\hi') }}
                    </div>
                </td>
                <td class="qr-cell">
                    <div class="qr-card">
                        <img src="data:image/png;base64,{{ $qrBase64 }}" alt="QR code du billet">
                    </div>
                    <div class="qr-hint">Scannez à l'entrée</div>
                </td>
            </tr>
        </table>
    </div>

    {{-- Signature visuelle dérivée du code --}}
    <table class="bars">
        <tr>
            @foreach ($bars as $i => $w)
                <td style="width: {{ $w * 4 }}px; background-color: {{ $i % 2 === 0 ? '#FFFFFF' : 'transparent' }};">&nbsp;</td>
                <td style="width: 4px; background-color: {{ $i % 5 === 0 ? $accent : 'transparent' }};">&nbsp;</td>
            @endforeach
            <td>&nbsp;</td>
        </tr>
    </table>

    <div class="foot">
        <strong>CE BILLET EST PERSONNEL ET NE PEUT ÊTRE UTILISÉ QU'UNE SEULE FOIS.</strong>
        Le QR code est vérifié à l'entrée ; toute reproduction, capture d'écran partagée ou revente
        rend le billet invalide dès le premier scan. Conservez ce document jusqu'à la fin de
        l'événement. En cas de perte, le code ci-dessus suffit à retrouver votre place auprès de
        l'organisateur.
    </div>

</div>

</body>
</html>
