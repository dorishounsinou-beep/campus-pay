<?php

declare(strict_types=1);

namespace CampusFrancePay;

/**
 * Protection CSRF : un jeton aléatoire par session, vérifié sur chaque POST.
 */
final class Csrf
{
    public static function token(): string
    {
        if (empty($_SESSION['_csrf']) || !is_string($_SESSION['_csrf'])) {
            $_SESSION['_csrf'] = bin2hex(random_bytes(32));
        }

        return $_SESSION['_csrf'];
    }

    public static function field(): string
    {
        return '<input type="hidden" name="_csrf" value="' . e(self::token()) . '">';
    }

    public static function verify(?string $token = null): bool
    {
        $token ??= $_POST['_csrf'] ?? '';

        return is_string($token)
            && $token !== ''
            && !empty($_SESSION['_csrf'])
            && hash_equals((string) $_SESSION['_csrf'], $token);
    }

    /**
     * Vérifie le jeton ou renvoie l'utilisateur avec un message d'erreur.
     */
    public static function verifyOrFail(string $redirectTo): void
    {
        if (!self::verify()) {
            flash('error', 'Votre session a expiré ou la requête est invalide. Merci de réessayer.');
            redirect($redirectTo);
        }
    }
}
