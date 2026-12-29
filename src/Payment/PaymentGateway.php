<?php

declare(strict_types=1);

namespace CampusFrancePay\Payment;

/**
 * Contrat commun à tous les fournisseurs de paiement (FedaPay, paiement local…).
 */
interface PaymentGateway
{
    /**
     * Nom lisible du fournisseur.
     */
    public function nom(): string;

    /**
     * Crée une transaction distante et retourne l'identifiant + l'URL de paiement.
     *
     * @param array<string, mixed> $paiement
     * @param array<string, mixed> $utilisateur
     * @return array{transaction_id: string, url: string}
     */
    public function creerTransaction(array $paiement, array $utilisateur): array;

    /**
     * Interroge le fournisseur pour connaître le statut réel d'une transaction.
     * Retourne null si le fournisseur ne permet pas la vérification.
     *
     * @return array{statut: string, operateur: ?string, details: array<string, mixed>}|null
     */
    public function verifierTransaction(string $transactionId): ?array;
}
