<?php

declare(strict_types=1);

/**
 * Crée un administrateur, ou réinitialise son mot de passe s'il existe déjà.
 *
 * Usage : php scripts/creer_admin.php <email> <mot_de_passe> [nom] [prenom]
 * Exemple : php scripts/creer_admin.php admin@campuspay.bj "MonMotDePasse2026!" Admin Campus
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("Ce script doit être exécuté en ligne de commande.\n");
}

require __DIR__ . '/../src/bootstrap.php';

use CampusFrancePay\Database;
use CampusFrancePay\PasswordPolicy;

$email = isset($argv[1]) ? mb_strtolower(trim($argv[1])) : '';
$password = $argv[2] ?? '';
$nom = trim($argv[3] ?? 'Admin');
$prenom = trim($argv[4] ?? 'Campus France Pay');

if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($password) < 8) {
    fwrite(STDERR, "Usage : php scripts/creer_admin.php <email> <mot_de_passe (8 caractères min)> [nom] [prenom]\n");
    exit(1);
}

try {
    $pdo = Database::pdo();

    $stmt = $pdo->prepare('SELECT id, role, mot_de_passe FROM utilisateurs WHERE email = ? LIMIT 1');
    $stmt->execute([$email]);
    $existant = $stmt->fetch();

    if ($existant && password_verify($password, (string) $existant['mot_de_passe'])) {
        fwrite(STDERR, "Erreur : ce mot de passe est déjà celui de ce compte. Choisissez un nouveau mot de passe.\n");
        exit(1);
    }

    if (PasswordPolicy::dejaUtilise($password)) {
        fwrite(STDERR, "Erreur : ce mot de passe a déjà été utilisé. Un mot de passe ne peut pas être réutilisé.\n");
        exit(1);
    }

    $hash = password_hash($password, PASSWORD_DEFAULT);

    if ($existant) {
        $pdo->beginTransaction();
        $update = $pdo->prepare("UPDATE utilisateurs SET mot_de_passe = ?, role = 'admin', nom = ?, prenom = ? WHERE id = ?");
        $update->execute([$hash, $nom, $prenom, $existant['id']]);
        PasswordPolicy::reserver($password, (int) $existant['id']);
        $pdo->commit();
        echo "Administrateur mis à jour : {$email}\n";
    } else {
        $pdo->beginTransaction();
        $stmt = $pdo->prepare(
            "INSERT INTO utilisateurs (nom, prenom, email, telephone, numero_dossier, mot_de_passe, role)
             VALUES (?, ?, ?, '+22900000000', ?, ?, 'admin')"
        );
        $dossier = 'ADMIN-' . strtoupper(bin2hex(random_bytes(3)));
        $stmt->execute([$nom, $prenom, $email, $dossier, $hash]);
        $id = (int) $pdo->lastInsertId();
        PasswordPolicy::reserver($password, $id);
        $pdo->commit();
        echo "Administrateur créé : {$email}\n";
    }
} catch (Throwable $e) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    fwrite(STDERR, "Erreur : " . $e->getMessage() . "\n");
    exit(1);
}
