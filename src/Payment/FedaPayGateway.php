<?php

declare(strict_types=1);

namespace CampusFrancePay\Payment;

use FedaPay\FedaPay;
use FedaPay\Transaction;
use RuntimeException;

/**
 * Intégration officielle FedaPay (SDK PHP).
 *
 * Documentation : https://docs.fedapay.com/fr/sdks/php
 */
final class FedaPayGateway implements PaymentGateway
{
    public function __construct()
    {
        $apiKey = (string) env('FEDAPAY_API_KEY', '');
        if ($apiKey === '') {
            throw new RuntimeException("La clé API FedaPay n'est pas configurée (FEDAPAY_API_KEY).");
        }

        $environment = strtolower((string) env('FEDAPAY_ENVIRONMENT', 'sandbox'));
        if (!in_array($environment, ['sandbox', 'live'], true)) {
            $environment = 'sandbox';
        }

        FedaPay::setApiKey($apiKey);
        FedaPay::setEnvironment($environment);
    }

    public function nom(): string
    {
        return 'FedaPay';
    }

    public function creerTransaction(array $paiement, array $utilisateur): array
    {
        $transaction = Transaction::create([
            'description'        => (string) $paiement['description'],
            'amount'             => (int) $paiement['montant'],
            'currency'           => ['iso' => (string) $paiement['devise']],
            'callback_url'       => url('callback.php'),
            'merchant_reference' => (string) $paiement['reference'],
            'customer'           => [
                'firstname'    => (string) $utilisateur['prenom'],
                'lastname'     => (string) $utilisateur['nom'],
                'email'        => (string) $utilisateur['email'],
                'phone_number' => [
                    'number'  => telephone_international((string) $utilisateur['telephone']),
                    'country' => 'bj',
                ],
            ],
            'custom_metadata' => [
                'user_id'    => (string) $utilisateur['id'],
                'reference'  => (string) $paiement['reference'],
                'dossier'    => (string) $utilisateur['numero_dossier'],
            ],
        ]);

        $token = $transaction->generateToken();

        return [
            'transaction_id' => (string) $transaction->id,
            'url'            => (string) $token->url,
        ];
    }

    public function verifierTransaction(string $transactionId): ?array
    {
        $transaction = Transaction::retrieve($transactionId);
        $details = $transaction->__toArray(true);

        // L'opérateur Mobile Money utilisé peut se trouver sous différentes clés
        $operateur = $details['mode'] ?? $details['payment_method'] ?? null;
        if (is_array($operateur)) {
            $operateur = $operateur['name'] ?? $operateur['code'] ?? $operateur['label'] ?? null;
        }

        $statutBrut = strtolower((string) ($transaction->status ?? 'pending'));

        return [
            'statut'    => self::mapperStatut($statutBrut),
            'operateur' => is_string($operateur) ? $operateur : null,
            'details'   => [
                'fedapay_status'  => $statutBrut,
                'transaction_id'  => (string) ($details['id'] ?? $transactionId),
                'amount'          => $details['amount'] ?? null,
                'mode'            => $details['mode'] ?? null,
                'payment_method'  => $details['payment_method'] ?? null,
                'merchant_reference' => $details['merchant_reference'] ?? null,
            ],
        ];
    }

    /**
     * Traduit un statut FedaPay vers nos statuts internes.
     */
    public static function mapperStatut(string $statutFedapay): string
    {
        return match ($statutFedapay) {
            'approved', 'transferred' => 'approuve',
            'declined'                => 'refuse',
            'canceled'                => 'annule',
            'expired'                 => 'expire',
            'refunded', 'approved_partially_refunded', 'transferred_partially_refunded' => 'rembourse',
            default                   => 'en_attente',
        };
    }
}
