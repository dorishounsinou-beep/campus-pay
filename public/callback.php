<?php

declare(strict_types=1);

require __DIR__ . '/../src/bootstrap.php';

use CampusFrancePay\Auth;
use CampusFrancePay\Payment\PaymentService;

if (mode_local()) {
    redirect('index.php');
}

$transactionId = trim((string) ($_GET['id'] ?? ''));
if ($transactionId === '') {
    flash('error', 'Réponse de paiement invalide.');
    redirect(Auth::check() ? 'tableau-de-bord.php' : 'index.php');
}

try {
    $service = new PaymentService();
    $paiement = $service->trouverParTransactionId($transactionId);

    if ($paiement === null) {
        flash('error', "Paiement introuvable. Si vous avez été débité, contactez l'administration avec votre référence.");
        redirect(Auth::check() ? 'tableau-de-bord.php' : 'index.php');
    }

    // Sécurité : on ne se fie JAMAIS au statut présent dans l'URL,
    // on interroge directement l'API FedaPay.
    $paiement = $service->verifierEtMettreAJour($paiement);

    $estProprietaire = Auth::check() && (int) Auth::id() === (int) $paiement['utilisateur_id'];

    if ($paiement['statut'] === 'approuve') {
        flash('success', 'Paiement confirmé ! Votre facture est disponible.');
        if ($estProprietaire) {
            redirect('recu.php?ref=' . rawurlencode($paiement['reference']));
        }
        if (Auth::check()) {
            redirect(Auth::isAdmin() ? 'admin/paiements.php' : 'tableau-de-bord.php');
        }
        flash('info', 'Connectez-vous pour consulter votre facture.');
        redirect('connexion.php');
    }

    if ($paiement['statut'] === 'en_attente') {
        flash('info', 'Votre paiement est en cours de traitement. Actualisez votre tableau de bord dans quelques instants.');
        if (Auth::check()) {
            redirect(Auth::isAdmin() ? 'admin/paiements.php' : 'tableau-de-bord.php');
        }
        redirect('index.php');
    }

    flash('warning', 'Votre paiement n\'a pas abouti (' . mb_strtolower(statut_label($paiement['statut'])) . '). Aucun montant n\'a été débité : vous pouvez réessayer.');
    redirect(Auth::check() ? 'tableau-de-bord.php' : 'index.php');
} catch (Throwable $e) {
    error_log('[Campus France Pay] Callback : ' . $e->getMessage());
    flash('error', 'Impossible de vérifier votre paiement pour le moment. Si un montant a été débité, connectez-vous un peu plus tard ou contactez l\'administration.');
    redirect(Auth::check() ? 'tableau-de-bord.php' : 'index.php');
}
