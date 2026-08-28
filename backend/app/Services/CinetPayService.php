<?php

namespace App\Services;

use GuzzleHttp\Client;
use GuzzleHttp\Exception\GuzzleException;
use Illuminate\Support\Facades\Log;

class CinetPayService
{
    protected Client $client;

    protected string $baseUrl = 'https://api-checkout.cinetpay.com/v2';

    public function __construct()
    {
        $this->client = new Client(['timeout' => 15]);
    }

    /**
     * Initialise un paiement CinetPay et renvoie l'URL de paiement à ouvrir.
     */
    public function initiatePayment(array $data): array
    {
        $payload = [
            'apikey' => config('cinetpay.api_key'),
            'site_id' => config('cinetpay.site_id'),
            'transaction_id' => $data['transaction_id'],
            'amount' => (int) $data['amount'],
            'currency' => $data['currency'] ?? 'XOF',
            'description' => $data['description'],
            'customer_name' => $data['customer_name'],
            'customer_surname' => $data['customer_surname'] ?? '.',
            'customer_email' => $data['customer_email'],
            'customer_phone_number' => $data['customer_phone_number'],
            'customer_address' => $data['customer_address'] ?? 'Abidjan',
            'customer_city' => $data['customer_city'] ?? 'Abidjan',
            'customer_country' => 'CI',
            'customer_state' => 'CI',
            'customer_zip_code' => '00225',
            'notify_url' => config('cinetpay.notify_url'),
            'return_url' => $data['return_url'] ?? config('cinetpay.return_url'),
            'channels' => 'ALL',
            'lang' => 'FR',
        ];

        try {
            $response = $this->client->post("{$this->baseUrl}/payment", ['json' => $payload]);

            return json_decode($response->getBody()->getContents(), true) ?? [];
        } catch (GuzzleException $e) {
            Log::error('CinetPay initiatePayment failed', ['error' => $e->getMessage()]);

            return ['code' => 'ERROR', 'message' => $e->getMessage()];
        }
    }

    /**
     * Vérifie le statut réel d'une transaction directement auprès de CinetPay.
     * On ne fait JAMAIS confiance aux données envoyées par le webhook seules :
     * on rappelle systématiquement cette méthode côté serveur avant de valider une commande.
     */
    public function checkTransactionStatus(string $transactionId): array
    {
        $payload = [
            'apikey' => config('cinetpay.api_key'),
            'site_id' => config('cinetpay.site_id'),
            'transaction_id' => $transactionId,
        ];

        try {
            $response = $this->client->post("{$this->baseUrl}/payment/check", ['json' => $payload]);

            return json_decode($response->getBody()->getContents(), true) ?? [];
        } catch (GuzzleException $e) {
            Log::error('CinetPay checkTransactionStatus failed', ['error' => $e->getMessage()]);

            return ['code' => 'ERROR', 'message' => $e->getMessage()];
        }
    }
}
