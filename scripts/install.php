<?php

declare(strict_types=1);

/**
 * Script d'installation en ligne de commande.
 *
 * Usage :  php scripts/install.php
 *
 * - crée la base de données si elle n'existe pas ;
 * - crée les tables et insère les paramètres par défaut + le compte admin ;
 * - peut être relancé sans danger (CREATE TABLE IF NOT EXISTS / INSERT IGNORE).
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("Ce script doit être exécuté en ligne de commande.\n");
}

require __DIR__ . '/../src/bootstrap.php';

use CampusFrancePay\Database;

$dbName = (string) env('DB_DATABASE', 'campus_pay');

if (!preg_match('/^[A-Za-z0-9_]+$/', $dbName)) {
    fwrite(STDERR, "Nom de base de données invalide : {$dbName}\n");
    exit(1);
}

try {
    echo "Connexion au serveur MySQL (" . env('DB_HOST', '127.0.0.1') . ':' . env('DB_PORT', '3306') . ")…\n";
    $serveur = Database::pdoServeur();
    $serveur->exec("CREATE DATABASE IF NOT EXISTS `{$dbName}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    echo "Base de données `{$dbName}` prête.\n";

    $pdo = Database::pdo();
    $sql = file_get_contents(__DIR__ . '/../database/schema.sql');
    if ($sql === false) {
        throw new RuntimeException('Impossible de lire database/schema.sql');
    }

    // Exécution instruction par instruction (on retire d'abord les commentaires --)
    $sqlSansCommentaires = preg_replace('/^\s*--.*$/m', '', $sql) ?? $sql;
    $instructions = array_filter(array_map('trim', explode(';', $sqlSansCommentaires)), static fn (string $s): bool => $s !== '');
    foreach ($instructions as $instruction) {
        $pdo->exec($instruction);
    }
    echo "Tables, paramètres et compte administrateur créés / vérifiés.\n";

    // Référencer le mot de passe par défaut de l'admin (s'il n'a pas été changé)
    $stmtAdmin = $pdo->prepare('SELECT id, mot_de_passe FROM utilisateurs WHERE email = ? LIMIT 1');
    $stmtAdmin->execute(['admin@campuspay.bj']);
    $admin = $stmtAdmin->fetch();
    if ($admin && password_verify('Admin@1234', (string) $admin['mot_de_passe'])) {
        \CampusFrancePay\PasswordPolicy::memoriser('Admin@1234', (int) $admin['id']);
    }

    // -----------------------------------------------------------------------
    // Migration douce des installations existantes
    // -----------------------------------------------------------------------
    $colonnesPaiements = $pdo->query('SHOW COLUMNS FROM paiements')->fetchAll(PDO::FETCH_COLUMN);
    if (!in_array('montant_frais', $colonnesPaiements, true)) {
        $pdo->exec('ALTER TABLE paiements ADD COLUMN montant_frais INT UNSIGNED NOT NULL DEFAULT 0 AFTER montant');
        echo "Colonne paiements.montant_frais ajoutée.\n";
    }
    if (!in_array('montant_traitement', $colonnesPaiements, true)) {
        $pdo->exec('ALTER TABLE paiements ADD COLUMN montant_traitement INT UNSIGNED NOT NULL DEFAULT 0 AFTER montant_frais');
        echo "Colonne paiements.montant_traitement ajoutée.\n";
    }
    if (!in_array('email_envoye_le', $colonnesPaiements, true)) {
        $pdo->exec('ALTER TABLE paiements ADD COLUMN email_envoye_le DATETIME NULL AFTER paye_le');
        echo "Colonne paiements.email_envoye_le ajoutée.\n";
    }

    $pdo->exec("INSERT IGNORE INTO parametres (cle, valeur) VALUES ('frais_traitement', '100')");
    // Ancienne grille tarifaire (10 000 FCFA) -> nouvelle grille (70 000 + 100 = 70 100 FCFA)
    $maj = $pdo->prepare('UPDATE parametres SET valeur = ? WHERE cle = ? AND valeur = ?');
    $maj->execute(['70000', 'frais_montant', '10000']);
    $maj->execute(["Frais d'inscription Campus France Bénin", 'libelle_frais', 'Frais de dossier Campus France Bénin']);

    // Anciens paiements enregistrés au tarif de 10 000 FCFA
    $pdo->exec(
        'UPDATE paiements
         SET montant_frais = 70000, montant_traitement = 100, montant = 70100
         WHERE montant = 10000 AND montant_frais = 0 AND montant_traitement = 0'
    );

    $montant = \CampusFrancePay\Settings::montant();
    $traitement = \CampusFrancePay\Settings::traitement();
    $total = \CampusFrancePay\Settings::total();
    $devise = devise_affichage(\CampusFrancePay\Settings::devise());
    echo "Frais configurés : " . number_format($montant, 0, ',', ' ') . " {$devise} (frais d'inscription) + "
        . number_format($traitement, 0, ',', ' ') . " {$devise} (frais de traitement) = "
        . number_format($total, 0, ',', ' ') . " {$devise} au total\n";
    echo "Mode de paiement : " . (mode_local() ? 'Mobile Money intégré' : 'FedaPay') . "\n";
    echo "Envoi des factures par e-mail : " . \CampusFrancePay\Mailer::mode() . " (expéditeur : " . \CampusFrancePay\Mailer::fromAddress() . ")\n";
    echo "\nInstallation terminée avec succès.\n";
    echo "Compte admin par défaut : admin@campuspay.bj / Admin@1234 (pensez à le modifier).\n";
} catch (Throwable $e) {
    fwrite(STDERR, "Erreur : " . $e->getMessage() . "\n");
    exit(1);
}
