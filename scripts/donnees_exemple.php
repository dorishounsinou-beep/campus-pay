<?php

declare(strict_types=1);

/**
 * Insère un jeu de données d'exemple (candidats + paiements)
 * pour visualiser l'espace d'administration et le parcours candidat.
 *
 * Usage : php scripts/donnees_exemple.php
 * Compte candidat de test : etudiant@example.com / Etudiant@1234
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("Ce script doit être exécuté en ligne de commande.\n");
}

require __DIR__ . '/../src/bootstrap.php';

use CampusFrancePay\Database;
use CampusFrancePay\PasswordPolicy;

$pdo = Database::pdo();

// Chaque compte d'exemple possède un mot de passe unique : un mot de passe
// ne peut jamais être réutilisé par un autre compte.
$candidats = [
    ['AHOUANSOU', 'Grâce', 'grace.ahouansou@example.com', '0197123450', 'BJ-2026-04101', 'Grace@2026!'],
    ['DOSSOU', 'Kévin', 'kevin.dossou@example.com', '0196567890', 'BJ-2026-04215', 'Kevin@2026!'],
    ['AGOSSOU', 'Mireille', 'etudiant@example.com', '0197000112', 'BJ-2026-04821', 'Etudiant@1234'],
    ['SOGLO', 'Arnaud', 'arnaud.soglo@example.com', '0194552233', 'BJ-2026-05002', 'Arnaud@2026!'],
    ['TOGNON', 'Bénédicte', 'benedicte.tognon@example.com', '0197556600', 'BJ-2026-05133', 'Benedicte@2026!'],
    ['ZANNOU', 'Wilfried', 'wilfried.zannou@example.com', '0166889900', 'BJ-2026-05310', 'Wilfried@2026!'],
];

$stmtUser = $pdo->prepare(
    'SELECT id FROM utilisateurs WHERE email = ? LIMIT 1'
);
$stmtInsertUser = $pdo->prepare(
    "INSERT INTO utilisateurs (nom, prenom, email, telephone, numero_dossier, mot_de_passe, role, cree_le)
     VALUES (?, ?, ?, ?, ?, ?, 'candidat', ?)"
);

$ids = [];
foreach ($candidats as $i => $c) {
    $stmtUser->execute([$c[2]]);
    $id = $stmtUser->fetchColumn();
    if (!$id) {
        $stmtInsertUser->execute([
            $c[0],
            $c[1],
            $c[2],
            $c[3],
            $c[4],
            password_hash($c[5], PASSWORD_DEFAULT),
            date('Y-m-d H:i:s', strtotime('-' . (12 - $i * 2) . ' days')),
        ]);
        $id = (int) $pdo->lastInsertId();
        PasswordPolicy::memoriser($c[5], $id);
    }
    $ids[] = (int) $id;
}

// Compte candidat de test dédié (sans aucun paiement) pour essayer le parcours complet
$stmtUser->execute(['test@campuspay.bj']);
$testId = $stmtUser->fetchColumn();
if (!$testId) {
    $stmtInsertUser->execute([
        'HOUNSOU',
        'Rodrigue',
        'test@campuspay.bj',
        '0197000099',
        'BJ-2026-99999',
        password_hash('Test@1234', PASSWORD_DEFAULT),
        date('Y-m-d H:i:s'),
    ]);
    $testId = (int) $pdo->lastInsertId();
    PasswordPolicy::memoriser('Test@1234', $testId);
}

// Tarifs appliqués : 70 000 FCFA de frais d'inscription + 100 FCFA de frais de traitement = 70 100 FCFA
$montantFrais = 70000;
$montantTraitement = 100;
$montantTotal = $montantFrais + $montantTraitement;

// Paiements d'exemple : [index candidat, statut, opérateur, jours en arrière]
$paiements = [
    [0, 'approuve', 'MTN Mobile Money', 9],
    [1, 'approuve', 'Moov Money', 7],
    [2, 'en_attente', null, 0],
    [2, 'annule', null, 1],
    [3, 'refuse', null, 4],
    [4, 'approuve', 'Celtiis Cash', 3],
    [5, 'en_attente', null, 0],
    [5, 'expire', null, 2],
    [0, 'approuve', 'MTN Mobile Money', 1],
    [1, 'en_attente', null, 0],
];

$stmtInsertPaiement = $pdo->prepare(
    'INSERT INTO paiements
        (utilisateur_id, reference, description, montant, montant_frais, montant_traitement, devise, statut, operateur, transaction_id, url_paiement, recu_numero, paye_le, details_json, cree_le)
     VALUES (?, ?, ?, ?, ?, ?, "XOF", ?, ?, ?, ?, ?, ?, ?, ?)'
);

$nb = 0;
foreach ($paiements as $p) {
    [$idx, $statut, $operateur, $jours] = $p;
    $nb++;
    $reference = 'CP-BJ-2026-' . str_pad((string) $nb, 4, '0', STR_PAD_LEFT);
    $existe = $pdo->prepare('SELECT COUNT(*) FROM paiements WHERE reference = ?');
    $existe->execute([$reference]);
    if ((int) $existe->fetchColumn() > 0) {
        continue;
    }

    $creeLe = date('Y-m-d H:i:s', strtotime("-{$jours} days -" . ($nb * 37) . ' minutes'));
    $payeLe = $statut === 'approuve' ? date('Y-m-d H:i:s', strtotime($creeLe . ' +3 minutes')) : null;
    $recu = $statut === 'approuve' ? 'REC-2026-' . str_pad((string) $nb, 6, '0', STR_PAD_LEFT) : null;
    $url = $statut === 'en_attente' ? lien_paiement_local($reference) : null;
    $transactionId = 'TX-' . strtoupper(substr(hash('sha256', 'paiement-' . $nb . '-' . $reference), 0, 16));
    $details = json_encode(['mode' => 'mobile_money', 'operateur' => $operateur], JSON_UNESCAPED_UNICODE);

    $stmtInsertPaiement->execute([
        $ids[$idx],
        $reference,
        "Frais d'inscription Campus France Bénin — Campagne 2026-2027 — Dossier " . $candidats[$idx][4],
        $montantTotal,
        $montantFrais,
        $montantTraitement,
        $statut,
        $operateur,
        $transactionId,
        $url,
        $recu,
        $payeLe,
        $details,
        $creeLe,
    ]);
}

echo "Données d'exemple insérées.\n";
echo "Compte candidat : etudiant@example.com / Etudiant@1234\n";
echo "Compte candidat de test (aucun paiement) : test@campuspay.bj / Test@1234\n";
