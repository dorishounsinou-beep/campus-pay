<?php

declare(strict_types=1);

/**
 * Point d'entrée commun à toutes les pages : chargement du .env, de
 * l'autoload Composer, de la session et des fonctions utilitaires.
 */

if (!defined('BASE_PATH')) {
    define('BASE_PATH', dirname(__DIR__));
}

require BASE_PATH . '/vendor/autoload.php';

// ---------------------------------------------------------------------------
// Chargement du fichier .env (format CLE=valeur)
// ---------------------------------------------------------------------------
$GLOBALS['__env'] = [];

$envFile = BASE_PATH . '/.env';
if (is_file($envFile)) {
    $lines = file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];
    foreach ($lines as $line) {
        $line = trim($line);
        if ($line === '' || str_starts_with($line, '#')) {
            continue;
        }
        if (str_starts_with($line, 'export ')) {
            $line = trim(substr($line, 7));
        }
        $pos = strpos($line, '=');
        if ($pos === false) {
            continue;
        }
        $key = trim(substr($line, 0, $pos));
        $value = trim(substr($line, $pos + 1));
        if (strlen($value) >= 2) {
            $first = $value[0];
            $last = $value[strlen($value) - 1];
            if (($first === '"' && $last === '"') || ($first === "'" && $last === "'")) {
                $value = substr($value, 1, -1);
            }
        }
        $GLOBALS['__env'][$key] = $value;
    }
}

/**
 * Lit une variable d'environnement (ou retourne la valeur par défaut).
 */
function env(string $key, mixed $default = null): mixed
{
    if (array_key_exists($key, $GLOBALS['__env']) && $GLOBALS['__env'][$key] !== '') {
        return $GLOBALS['__env'][$key];
    }

    return $default;
}

date_default_timezone_set('Africa/Porto-Novo');
mb_internal_encoding('UTF-8');

$debug = filter_var(env('APP_DEBUG', false), FILTER_VALIDATE_BOOLEAN);
// Les dépréciations (ex. SDK FedaPay sur PHP 8.4+) ne doivent pas polluer les réponses.
error_reporting(E_ALL & ~E_DEPRECATED);
ini_set('display_errors', $debug ? '1' : '0');
ini_set('log_errors', '1');

require BASE_PATH . '/src/helpers.php';
require BASE_PATH . '/src/views.php';

// ---------------------------------------------------------------------------
// Session sécurisée
// ---------------------------------------------------------------------------
if (PHP_SAPI !== 'cli' && session_status() === PHP_SESSION_NONE) {
    $secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');

    session_name('campusfrancepay_session');
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'domain'   => '',
        'secure'   => $secure,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}
