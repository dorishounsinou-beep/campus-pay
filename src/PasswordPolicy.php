<?php

declare(strict_types=1);

namespace CampusFrancePay;

use Throwable;

/**
 * Politique des mots de passe : un mot de passe (ou un ancien mot de passe)
 * ne peut jamais être utilisé deux fois, ni par le même compte ni par un autre.
 *
 * On ne stocke jamais le mot de passe en clair ni son hash de connexion dans
 * cet historique : seule une empreinte HMAC-SHA256 (poivrée avec APP_SECRET)
 * est enregistrée dans la table mots_de_passe_historique.
 */
final class PasswordPolicy
{
    public static function empreinte(string $password): string
    {
        $secret = (string) env('APP_SECRET', '');
        if ($secret === '') {
            $secret = 'campus-france-pay';
        }

        return hash_hmac('sha256', $password, $secret);
    }

    /**
     * Indique si ce mot de passe a déjà été utilisé (par n'importe quel compte).
     */
    public static function dejaUtilise(string $password): bool
    {
        try {
            $stmt = Database::pdo()->prepare(
                'SELECT COUNT(*) FROM mots_de_passe_historique WHERE empreinte = ?'
            );
            $stmt->execute([self::empreinte($password)]);

            return (int) $stmt->fetchColumn() > 0;
        } catch (Throwable $e) {
            // Table absente sur une installation pas encore migrée : on ne bloque pas.
            error_log('[Campus France Pay] PasswordPolicy : ' . $e->getMessage());

            return false;
        }
    }

    /**
     * Réserve définitivement ce mot de passe (échoue si déjà utilisé).
     *
     * @throws \RuntimeException si le mot de passe a déjà été utilisé
     */
    public static function reserver(string $password, ?int $utilisateurId = null): void
    {
        if (self::dejaUtilise($password)) {
            throw new \RuntimeException('Ce mot de passe a déjà été utilisé. Choisissez un mot de passe différent.');
        }

        $stmt = Database::pdo()->prepare(
            'INSERT INTO mots_de_passe_historique (empreinte, utilisateur_id) VALUES (?, ?)'
        );
        $stmt->execute([self::empreinte($password), $utilisateurId]);
    }

    /**
     * Enregistre le mot de passe s'il n'est pas déjà connu (utilisé à la
     * connexion pour référencer les comptes existants ou lors des scripts).
     */
    public static function memoriser(string $password, ?int $utilisateurId = null): void
    {
        try {
            $stmt = Database::pdo()->prepare(
                'INSERT IGNORE INTO mots_de_passe_historique (empreinte, utilisateur_id) VALUES (?, ?)'
            );
            $stmt->execute([self::empreinte($password), $utilisateurId]);
        } catch (Throwable $e) {
            error_log('[Campus France Pay] PasswordPolicy : ' . $e->getMessage());
        }
    }
}
