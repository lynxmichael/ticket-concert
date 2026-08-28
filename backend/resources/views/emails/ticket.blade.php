<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <title>Vos billets</title>
</head>
<body style="font-family: Arial, sans-serif; background:#f4f4f5; padding:24px; color:#18181b;">
    <div style="max-width:560px;margin:0 auto;background:#ffffff;border-radius:12px;overflow:hidden;">
        <div style="background:linear-gradient(120deg, {{ $order->ticketType->color ?: '#F5573B' }}, #18181b);padding:28px 24px;text-align:center;">
            <span style="display:inline-block;background:rgba(255,255,255,0.22);color:#fff;font-size:10px;font-weight:bold;letter-spacing:2px;text-transform:uppercase;padding:4px 12px;border-radius:999px;">
                {{ $order->ticketType->name }}
            </span>
            <h1 style="color:#fff;margin:10px 0 0 0;font-size:24px;">
                {{ $order->event->artist ?: $order->event->title }}
            </h1>
            @if($order->event->artist)
                <p style="color:rgba(255,255,255,0.85);margin:4px 0 0 0;font-size:13px;">{{ $order->event->title }}</p>
            @endif
        </div>
        <div style="padding:24px;">
            <p>Bonjour {{ $order->buyer_name }},</p>
            <p>Merci pour votre réservation ! Voici les détails de votre commande <strong>{{ $order->order_ref }}</strong> :</p>
            <ul>
                <li><strong>Lieu :</strong> {{ $order->event->venue }}</li>
                <li><strong>Date :</strong> {{ $order->event->event_date->translatedFormat('d F Y à H:i') }}</li>
                <li><strong>Catégorie :</strong> {{ $order->ticketType->name }}</li>
                <li><strong>Nombre de billets :</strong> {{ $order->quantity }}</li>
                <li><strong>Montant payé :</strong> {{ number_format($order->total_amount, 0, ',', ' ') }} {{ $order->currency }}</li>
            </ul>
            <p>Vos billets (avec QR code) sont joints à cet email en PDF. Présentez le QR code à l'entrée, chaque billet ne peut être scanné qu'une seule fois.</p>
            <p style="margin-top:32px;font-size:12px;color:#71717a;">Cet email a été envoyé automatiquement, merci de ne pas y répondre.</p>
        </div>
    </div>
</body>
</html>
