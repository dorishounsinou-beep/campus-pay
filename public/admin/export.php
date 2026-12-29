<?php

declare(strict_types=1);

require __DIR__ . '/../../src/bootstrap.php';

use CampusFrancePay\Auth;
use CampusFrancePay\Database;

Auth::requireAdmin();

$pdo = Database::pdo();

$sql = 'SELECT p.reference, p.description, p.montant, p.montant_frais, p.montant_traitement,
               p.devise, p.statut, p.operateur, p.transaction_id, p.recu_numero, p.cree_le, p.paye_le,
               p.email_envoye_le,
               u.nom, u.prenom, u.email, u.telephone, u.numero_dossier
        FROM paiements p
        JOIN utilisateurs u ON u.id = p.utilisateur_id
        ORDER BY p.id DESC';
$lignes = $pdo->query($sql)->fetchAll();

$nomFichier = 'paiements_campus_france_pay_' . date('Ymd_His') . '.csv';

header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="' . $nomFichier . '"');
header('Pragma: no-cache');
header('Expires: 0');

$sortie = fopen('php://output', 'w');

// BOM UTF-8 pour une ouverture correcte dans Excel
fwrite($sortie, "\xEF\xBB\xBF");

$labels = statuts_labels();

fputcsv($sortie, [
    'Référence', 'Candidat', 'Email', 'Téléphone', 'Numéro de dossier',
    "Frais d'inscription", 'Frais de traitement', 'Montant total', 'Devise',
    'Statut', 'Opérateur', 'Transaction FedaPay', 'Numéro de facture',
    'Description', 'Créé le', 'Payé le', 'Facture envoyée par e-mail le',
], ';', '"', '');

foreach ($lignes as $l) {
    $detail = detail_montants_paiement($l);
    fputcsv($sortie, [
        $l['reference'],
        $l['prenom'] . ' ' . $l['nom'],
        $l['email'],
        telephone_international((string) $l['telephone']),
        $l['numero_dossier'],
        $detail['frais'],
        $detail['traitement'],
        $l['montant'],
        devise_affichage((string) $l['devise']),
        $labels[$l['statut']] ?? $l['statut'],
        $l['operateur'] ?? '',
        $l['transaction_id'] ?? '',
        $l['recu_numero'] ?? '',
        $l['description'],
        $l['cree_le'],
        $l['paye_le'] ?? '',
        $l['email_envoye_le'] ?? '',
    ], ';', '"', '');
}

fclose($sortie);
exit;
