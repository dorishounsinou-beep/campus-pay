<?php

declare(strict_types=1);

namespace CampusFrancePay\Payment;

/**
 * Passerelle locale : aucune requête vers FedaPay, le paiement est finalisé
 * sur la page Mobile Money intégrée (paiement-mobile.php). Pratique pour
 * tester le parcours complet sans clé API ni compte marchand.
 */
final class LocalGateway implements PaymentGateway
{
    public function nom(): string
    {
        return 'Mobile Money';
    }

    public function creerTransaction(array $paiement, array $utilisateur): array
    {
        return [
            'transaction_id' => 'TX-' . strtoupper(bin2hex(random_bytes(8))),
            'url'            => lien_paiement_local((string) $paiement['reference']),
        ];
    }

    public function verifierTransaction(string $transactionId): ?array
    {
        return null;
    }
}
