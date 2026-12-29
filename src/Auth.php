<?php

declare(strict_types=1);

namespace CampusFrancePay;

/**
 * Gestion de l'authentification et des rôles (candidat / admin).
 */
final class Auth
{
    private static ?array $user = null;
    private static bool $loaded = false;

    /**
     * Utilisateur actuellement connecté (ou null).
     *
     * @return array<string, mixed>|null
     */
    public static function user(): ?array
    {
        if (self::$loaded) {
            return self::$user;
        }
        self::$loaded = true;

        if (empty($_SESSION['user_id'])) {
            return null;
        }

        $stmt = Database::pdo()->prepare('SELECT * FROM utilisateurs WHERE id = ? LIMIT 1');
        $stmt->execute([(int) $_SESSION['user_id']]);
        $user = $stmt->fetch();

        if (!$user) {
            unset($_SESSION['user_id']);

            return null;
        }

        self::$user = $user;

        return self::$user;
    }

    public static function check(): bool
    {
        return self::user() !== null;
    }

    public static function id(): ?int
    {
        $user = self::user();

        return $user ? (int) $user['id'] : null;
    }

    public static function isAdmin(): bool
    {
        $user = self::user();

        return $user !== null && $user['role'] === 'admin';
    }

    /**
     * Tente une connexion par email + mot de passe.
     */
    public static function attempt(string $email, string $password): bool
    {
        $stmt = Database::pdo()->prepare('SELECT * FROM utilisateurs WHERE email = ? LIMIT 1');
        $stmt->execute([mb_strtolower(trim($email))]);
        $user = $stmt->fetch();

        if (!$user || !password_verify($password, (string) $user['mot_de_passe'])) {
            return false;
        }

        // Re-hash si l'algorithme par défaut a évolué
        if (password_needs_rehash((string) $user['mot_de_passe'], PASSWORD_DEFAULT)) {
            $update = Database::pdo()->prepare('UPDATE utilisateurs SET mot_de_passe = ? WHERE id = ?');
            $update->execute([password_hash($password, PASSWORD_DEFAULT), $user['id']]);
        }

        // Référence ce mot de passe dans l'historique global pour empêcher
        // sa réutilisation future (même par un autre compte).
        PasswordPolicy::memoriser($password, (int) $user['id']);

        self::login($user);

        return true;
    }

    /**
     * @param array<string, mixed> $user
     */
    public static function login(array $user): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }
        $_SESSION['user_id'] = (int) $user['id'];
        self::$user = $user;
        self::$loaded = true;
    }

    public static function logout(): void
    {
        self::$user = null;
        self::$loaded = true;
        unset($_SESSION['user_id']);
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
            $_SESSION = [];
            if (ini_get('session.use_cookies')) {
                $params = session_get_cookie_params();
                setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], (bool) $params['secure'], (bool) $params['httponly']);
            }
            session_destroy();
        }
    }

    /**
     * Réserve une page aux utilisateurs connectés.
     */
    public static function requireLogin(string $redirect = 'connexion.php'): void
    {
        if (!self::check()) {
            flash('info', 'Connectez-vous pour accéder à votre espace.');
            redirect($redirect);
        }
    }

    /**
     * Réserve une page aux candidats connectés (redirige les admins vers leur espace).
     */
    public static function requireCandidat(): void
    {
        self::requireLogin();
        if (self::isAdmin()) {
            redirect('admin/index.php');
        }
    }

    /**
     * Réserve une page aux administrateurs.
     */
    public static function requireAdmin(): void
    {
        self::requireLogin();
        if (!self::isAdmin()) {
            flash('error', 'Accès réservé aux administrateurs.');
            redirect('tableau-de-bord.php');
        }
    }

    /**
     * Réserve une page aux visiteurs non connectés.
     */
    public static function guestOnly(): void
    {
        if (self::check()) {
            redirect(self::isAdmin() ? 'admin/index.php' : 'tableau-de-bord.php');
        }
    }
}
