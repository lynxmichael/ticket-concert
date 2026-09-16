<!DOCTYPE html>
{{--
    Billet premium, format A4 portrait.

    Les partis pris qui font l'effet « document officiel » plutôt que « page web
    imprimée » — et qui tiennent tous dans les limites de dompdf :

    · Cadre gravé. Un filet d'un pixel en retrait des bords : c'est la convention
      visuelle du titre de transport et du certificat depuis un siècle.

    · Bande holographique. dompdf rastérise les dégradés pixel par pixel, ce qui
      coûte des secondes. Ici, 34 cellules de tableau en aplats de clarté
      décroissante donnent le même effet de reflet métallique pour un coût nul.

    · Typographie à empattements. DejaVu Serif est livrée avec dompdf : aucune
      police à embarquer, et un titre qui cesse instantanément de ressembler à
      une interface.

    · Microtexte de sécurité. Le code du billet répété en 4 px se lit comme un
      filet gris à l'œil nu et devient lisible à la loupe. C'est ce détail qui
      distingue un billet d'une capture d'écran imprimée.

    · Papier chaud pour la souche (#F3F0E9) plutôt qu'un gris froid.

    Variables fournies par TicketService::generatePdf() :
      $ticket $order $event $qrBase64 $poster $index $total
      $accent $accentRaw $accentInk $foil $monogram $serial
--}}
<html lang="fr">
<head>
    <meta charset="utf-8">
    @php
        $eventDate = $event->event_date;
        $headline = $event->artist ?: $event->title;
        $subline = $event->artist ? $event->title : null;
        // Le microtexte doit remplir la largeur : on répète jusqu'à saturation.
        $micro = trim(str_repeat($ticket->code.' · ', 9), ' ·');
    @endphp
    <style>
        @page { margin: 0; size: 210mm 297mm; }

        html, body {
            margin: 0;
            padding: 0;
            background-color: #08080B;
            color: #F3F0E9;
            font-family: "DejaVu Sans", sans-serif;
        }

        /* ---------- Bande holographique ---------- */
        .foil { width: 100%; border-collapse: collapse; }
        .foil td { height: 11px; font-size: 0; line-height: 0; }

        /* ---------- Cadre gravé ---------- */
        .plate {
            margin: 16px;
            border: 1px solid #2A2A33;
            padding: 26px 30px 22px 30px;
        }

        /* ---------- Entête ---------- */
        .head { width: 100%; border-collapse: collapse; }
        .head td { vertical-align: middle; }

        .seal {
            width: 52px;
            height: 52px;
            border: 2px solid {{ $accent }};
            border-radius: 999px;
            text-align: center;
            line-height: 48px;
            font-family: "DejaVu Serif", serif;
            font-size: 19px;
            font-weight: bold;
            color: {{ $accent }};
        }
        .seal-cap {
            margin-top: 6px;
            font-size: 7px;
            letter-spacing: 2px;
            text-transform: uppercase;
            color: #55555F;
        }

        .admit {
            text-align: right;
            font-family: "DejaVu Serif", serif;
            font-size: 15px;
            letter-spacing: 5px;
            text-transform: uppercase;
            color: #F3F0E9;
        }
        .serial {
            margin-top: 7px;
            text-align: right;
            font-family: "DejaVu Sans Mono", monospace;
            font-size: 9px;
            letter-spacing: 1px;
            color: #6C6C7A;
        }

        /* ---------- Filet à losange ---------- */
        .rule { width: 100%; border-collapse: collapse; margin: 22px 0 0 0; }
        .rule td { height: 1px; background-color: #2A2A33; font-size: 0; line-height: 0; }
        .rule td.gem {
            width: 34px;
            height: auto;
            background-color: transparent;
            text-align: center;
            font-size: 8px;
            line-height: 8px;
            color: {{ $accent }};
        }

        /* ---------- Bandeau ---------- */
        .hero {
            margin-top: 22px;
            height: 236px;
            @if ($poster)
                background-image: url('data:{{ $poster['mime'] }};base64,{{ $poster['data'] }}');
                background-size: cover;
                background-position: center center;
                border: 1px solid #2A2A33;
            @else
                border: 1px solid #1C1C24;
                background-color: #0C0C11;
            @endif
        }
        .hero-pad { padding: 26px 28px; }
        .hero-eyebrow {
            font-size: 8px;
            letter-spacing: 5px;
            text-transform: uppercase;
            color: {{ $accent }};
        }
        .hero-name {
            margin-top: 14px;
            font-family: "DejaVu Serif", serif;
            font-size: 52px;
            font-weight: bold;
            line-height: 1.04;
            letter-spacing: -1px;
            color: #F3F0E9;
        }
        .ghost {
            margin-top: 10px;
            text-align: right;
            font-family: "DejaVu Serif", serif;
            font-size: 62px;
            font-weight: bold;
            line-height: 1;
            color: #16161D;
        }

        /* ---------- Titre ---------- */
        .pill {
            display: inline-block;
            background-color: {{ $accent }};
            color: {{ $accentInk }};
            font-size: 8px;
            font-weight: bold;
            letter-spacing: 3px;
            text-transform: uppercase;
            padding: 6px 16px;
            border-radius: 999px;
        }
        .headline {
            margin: 14px 0 0 0;
            font-family: "DejaVu Serif", serif;
            font-size: 38px;
            font-weight: bold;
            line-height: 1.06;
            letter-spacing: -0.8px;
            color: #F3F0E9;
        }
        .subline {
            margin: 8px 0 0 0;
            font-size: 12px;
            letter-spacing: 3px;
            text-transform: uppercase;
            color: {{ $accent }};
        }

        /* ---------- Informations ---------- */
        .grid { width: 100%; border-collapse: collapse; margin-top: 6px; }
        .grid td { width: 50%; padding: 16px 0; vertical-align: top; }
        .grid td.right { padding-left: 28px; border-left: 1px solid #1C1C24; }
        .grid tr.second td { border-top: 1px solid #1C1C24; }
        .label {
            font-size: 7.5px;
            font-weight: bold;
            letter-spacing: 3.5px;
            text-transform: uppercase;
            color: #6C6C7A;
        }
        .value {
            margin-top: 7px;
            font-family: "DejaVu Serif", serif;
            font-size: 16px;
            font-weight: bold;
            color: #F3F0E9;
        }
        .value small {
            display: block;
            margin-top: 4px;
            font-family: "DejaVu Sans", sans-serif;
            font-size: 10px;
            font-weight: normal;
            letter-spacing: 0.3px;
            color: #8B8B99;
        }

        /* ---------- Microtexte de sécurité ---------- */
        .micro {
            margin-top: 14px;
            font-family: "DejaVu Sans Mono", monospace;
            font-size: 4px;
            letter-spacing: 0.6px;
            line-height: 7px;
            color: #33333D;
            overflow: hidden;
            white-space: nowrap;
        }

        /* ---------- Souche détachable ---------- */
        .stub {
            position: relative;
            margin-top: 16px;
            background-color: #F3F0E9;
            color: #08080B;
            padding: 24px 26px 20px 26px;
        }
        .notch {
            position: absolute;
            top: 40px;
            width: 24px;
            height: 24px;
            border-radius: 999px;
            background-color: #08080B;
        }
        .notch-l { left: -12px; }
        .notch-r { right: -12px; }

        .perf {
            border-top: 1px dashed #B9B3A4;
            margin-bottom: 20px;
            font-size: 0;
            line-height: 0;
        }

        .stub-table { width: 100%; border-collapse: collapse; }
        .stub-table td { vertical-align: top; }

        .stub-label {
            font-size: 7.5px;
            font-weight: bold;
            letter-spacing: 3.5px;
            text-transform: uppercase;
            color: #8A8271;
        }
        .code {
            margin-top: 7px;
            font-family: "DejaVu Sans Mono", monospace;
            font-size: 15px;
            font-weight: bold;
            letter-spacing: 0.4px;
            color: #08080B;
        }
        .price {
            margin-top: 18px;
            font-family: "DejaVu Serif", serif;
            font-size: 30px;
            font-weight: bold;
            letter-spacing: -0.5px;
            color: #08080B;
        }
        .price span {
            font-family: "DejaVu Sans", sans-serif;
            font-size: 11px;
            font-weight: normal;
            letter-spacing: 2px;
            color: #8A8271;
        }
        .ref { margin-top: 14px; font-size: 9.5px; line-height: 1.6; color: #6F6858; }

        .qr-cell { width: 176px; text-align: center; }
        .qr-card {
            background-color: #FFFFFF;
            border: 1px solid #08080B;
            padding: 9px;
            width: 148px;
        }
        .qr-card img { width: 148px; height: 148px; display: block; }
        .qr-hint {
            margin-top: 8px;
            font-size: 7.5px;
            font-weight: bold;
            letter-spacing: 2.5px;
            text-transform: uppercase;
            color: #8A8271;
        }

        /* ---------- Pied ---------- */
        .foot {
            margin-top: 16px;
            font-size: 8px;
            line-height: 1.65;
            letter-spacing: 0.4px;
            color: #55555F;
        }
        .foot strong {
            display: block;
            margin-bottom: 4px;
            font-size: 8px;
            letter-spacing: 2.5px;
            text-transform: uppercase;
            color: #8B8B99;
        }
    </style>
</head>
<body>

{{-- Bande holographique : aplats successifs, aucun dégradé --}}
<table class="foil">
    <tr>
        @foreach ($foil as $step)
            <td style="background-color: {{ $step }};">&nbsp;</td>
        @endforeach
    </tr>
</table>

<div class="plate">

    {{-- Entête : sceau, nature du document, numéro de série --}}
    <table class="head">
        <tr>
            <td style="width: 60px;">
                <div class="seal">{{ $monogram }}</div>
            </td>
            <td style="padding-left: 16px;">
                <div class="label">{{ config('app.name') }}</div>
                <div class="seal-cap">Billetterie officielle · Émission certifiée</div>
            </td>
            <td>
                <div class="admit">Admit one</div>
                <div class="serial">{{ $serial }}</div>
            </td>
        </tr>
    </table>

    <table class="rule">
        <tr>
            <td>&nbsp;</td>
            <td class="gem">&#9670;</td>
            <td>&nbsp;</td>
        </tr>
    </table>

    {{-- Bandeau : affiche de l'événement, ou composition typographique --}}
    <div class="hero">
        @unless ($poster)
            <div class="hero-pad">
                <div class="hero-eyebrow">{{ $eventDate->translatedFormat('d F Y') }} · {{ $event->venue }}</div>
                <div class="hero-name">{{ Str::limit($headline, 34, '') }}</div>
                <div class="ghost">{{ str_pad((string) $index, 2, '0', STR_PAD_LEFT) }}/{{ str_pad((string) $total, 2, '0', STR_PAD_LEFT) }}</div>
            </div>
        @endunless
    </div>

    {{-- Titre --}}
    <div style="margin-top: 22px;">
        <span class="pill">{{ $ticket->ticketType->name }}</span>
        <p class="headline">{{ $headline }}</p>
        @if ($subline)
            <p class="subline">{{ Str::limit($subline, 52) }}</p>
        @endif
    </div>

    <table class="rule">
        <tr>
            <td>&nbsp;</td>
            <td class="gem">&#9670;</td>
            <td>&nbsp;</td>
        </tr>
    </table>

    {{-- Informations pratiques --}}
    <table class="grid">
        <tr>
            <td>
                <div class="label">Date</div>
                <div class="value">
                    {{ $eventDate->translatedFormat('l d F Y') }}
                    <small>Ouverture des portes une heure avant</small>
                </div>
            </td>
            <td class="right">
                <div class="label">Heure</div>
                <div class="value">
                    {{ $eventDate->translatedFormat('H\hi') }}
                    <small>Heure locale · {{ config('app.timezone') }}</small>
                </div>
            </td>
        </tr>
        <tr class="second">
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

    {{-- Microtexte : filet gris à l'œil nu, lisible à la loupe --}}
    <div class="micro">{{ $micro }}</div>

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
                        Billet {{ str_pad((string) $index, 2, '0', STR_PAD_LEFT) }} sur {{ str_pad((string) $total, 2, '0', STR_PAD_LEFT) }}<br>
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

    <div class="foot">
        <strong>Conditions d'admission</strong>
        Ce billet est personnel et ne donne droit qu'à une seule entrée. Le QR code est vérifié au
        contrôle ; toute reproduction, capture partagée ou revente le rend invalide dès le premier
        scan. Conservez ce document jusqu'à la fin de l'événement : en cas de perte, le code
        ci-dessus suffit à retrouver votre place auprès de l'organisateur.
    </div>

</div>

<table class="foil">
    <tr>
        @foreach (array_reverse($foil) as $step)
            <td style="background-color: {{ $step }};">&nbsp;</td>
        @endforeach
    </tr>
</table>

</body>
</html>
