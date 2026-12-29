<?php

declare(strict_types=1);

require __DIR__ . '/../src/bootstrap.php';

use CampusFrancePay\Auth;
use CampusFrancePay\Csrf;
use CampusFrancePay\Payment\PaymentService;

Auth::requireCandidat();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('tableau-de-bord.php');
}

Csrf::verifyOrFail('tableau-de-bord.php');

$user = Auth::user();

try {
    $service = new PaymentService();
    $paiement = $service->creerPaiement($user);

    $url = (string) ($paiement['url_paiement'] ?? '');
    if ($url === '') {
        throw new RuntimeException("L'URL de paiement n'a pas pu être générée.");
    }

    redirect($url);
} catch (DomainException $e) {
    flash('info', $e->getMessage());
    redirect('tableau-de-bord.php');
} catch (Throwable $e) {
    error_log('[Campus France Pay] Initiation paiement : ' . $e->getMessage());
    $message = $e instanceof RuntimeException && $e->getPrevious() === null
        ? $e->getMessage()
        : "Impossible d'initier le paiement pour le moment. Merci de réessayer dans quelques instants.";
    flash('error', $message);
    redirect('tableau-de-bord.php');
}
