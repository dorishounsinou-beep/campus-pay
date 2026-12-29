<?php

declare(strict_types=1);

require __DIR__ . '/../src/bootstrap.php';

use CampusFrancePay\Database;
use CampusFrancePay\Payment\PaymentService;
use FedaPay\Webhook;

/**
 * Endpoint webhook FedaPay : reçoit les notifications d'événements
 * (transaction.approved, transaction.canceled, …).
 *
 * Configuration : tableau de bord FedaPay > Webhooks > URL
 *   https://votre-domaine.tld/webhook.php
 * puis renseignez FEDAPAY_WEBHOOK_SECRET dans le fichier .env.
 */

header('Content-Type: application/json; charset=utf-8');
// La réponse doit toujours être un JSON propre, même en cas d'avertissement PHP.
ini_set('display_errors', '0');

function webhook_repondre(int $code, array $body): never
{
    http_response_code($code);
    echo json_encode($body, JSON_UNESCAPED_UNICODE);
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    webhook_repondre(405, ['error' => 'Méthode non autorisée']);
}

$secret = (string) env('FEDAPAY_WEBHOOK_SECRET', '');
if (mode_local() || $secret === '') {
    webhook_repondre(400, ['error' => 'Webhook non configuré']);
}

$payload = file_get_contents('php://input');
if ($payload === false || $payload === '') {
    webhook_repondre(400, ['error' => 'Payload vide']);
}

$signature = (string) ($_SERVER['HTTP_X_FEDAPAY_SIGNATURE'] ?? '');

try {
    Webhook::constructEvent($payload, $signature, $secret);
} catch (Throwable $e) {
    webhook_repondre(400, ['error' => 'Signature invalide']);
}

$data = json_decode($payload, true);
if (!is_array($data)) {
    webhook_repondre(400, ['error' => 'JSON invalide']);
}

$nomEvenement = (string) ($data['name'] ?? $data['type'] ?? '');
$evenementId = (string) ($data['id'] ?? hash('sha256', $payload));

$pdo = Database::pdo();

// Anti-doublon : un même événement peut être envoyé plusieurs fois par FedaPay
$stmt = $pdo->prepare('SELECT COUNT(*) FROM webhook_evenements WHERE evenement_id = ?');
$stmt->execute([$evenementId]);
if ((int) $stmt->fetchColumn() > 0) {
    webhook_repondre(200, ['received' => true, 'duplicate' => true]);
}

try {
    // Seuls les événements de transaction nous intéressent
    if (str_starts_with($nomEvenement, 'transaction.')) {
        $transactionId = null;
        $reference = null;

        // L'événement FedaPay peut contenir la transaction dans « object », « entity » ou « data »
        foreach (['object', 'entity', 'data'] as $cle) {
            $objet = $data[$cle] ?? null;
            if (!is_array($objet)) {
                continue;
            }
            if ($reference === null && isset($objet['merchant_reference']) && is_scalar($objet['merchant_reference']) && $objet['merchant_reference'] !== '') {
                $reference = (string) $objet['merchant_reference'];
            }
            if ($transactionId === null && isset($objet['id']) && is_scalar($objet['id'])
                && (isset($objet['status']) || isset($objet['amount']) || isset($objet['merchant_reference']))) {
                $transactionId = (string) $objet['id'];
            }
        }

        // Structure d'événement standard : { id, type, entity, object_id }
        if ($transactionId === null && isset($data['object_id']) && is_scalar($data['object_id'])) {
            $transactionId = (string) $data['object_id'];
        }
        if ($reference === null && isset($data['merchant_reference']) && is_scalar($data['merchant_reference'])) {
            $reference = (string) $data['merchant_reference'];
        }

        $service = new PaymentService();
        $paiement = null;

        if ($transactionId !== null && $transactionId !== '') {
            $paiement = $service->trouverParTransactionId($transactionId);
        }
        if ($paiement === null && $reference !== null && $reference !== '') {
            $paiement = $service->trouverParReference($reference);
        }

        if ($paiement !== null) {
            // On revérifie toujours le statut réel auprès de l'API FedaPay
            $service->verifierEtMettreAJour($paiement);
        }
    }

    $stmt = $pdo->prepare(
        'INSERT IGNORE INTO webhook_evenements (evenement_id, nom) VALUES (?, ?)'
    );
    $stmt->execute([$evenementId, mb_substr($nomEvenement, 0, 100)]);

    webhook_repondre(200, ['received' => true]);
} catch (Throwable $e) {
    error_log('[Campus France Pay] Webhook : ' . $e->getMessage());
    webhook_repondre(500, ['error' => 'Erreur interne']);
}
