<?php

declare(strict_types=1);

namespace CampusFrancePay;

use PDO;
use PDOException;

/**
 * Connexion PDO unique (patron singleton) vers la base MySQL/MariaDB.
 */
final class Database
{
    private static ?PDO $pdo = null;

    public static function pdo(): PDO
    {
        if (self::$pdo instanceof PDO) {
            return self::$pdo;
        }

        $host = (string) env('DB_HOST', '127.0.0.1');
        $port = (string) env('DB_PORT', '3306');
        $dbname = (string) env('DB_DATABASE', 'campus_pay');
        $user = (string) env('DB_USERNAME', 'root');
        $pass = (string) env('DB_PASSWORD', '');
        $charset = 'utf8mb4';

        // Connexion sans base pour pouvoir créer la base si besoin (install.php)
        $dsn = "mysql:host={$host};port={$port};charset={$charset}";

        try {
            self::$pdo = new PDO($dsn, $user, $pass, [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
                PDO::ATTR_STRINGIFY_FETCHES  => false,
            ]);
            self::$pdo->exec("USE `{$dbname}`");
        } catch (PDOException $e) {
            if (filter_var(env('APP_DEBUG', false), FILTER_VALIDATE_BOOLEAN)) {
                throw $e;
            }
            http_response_code(500);
            exit('Erreur de connexion à la base de données. Vérifiez la configuration dans le fichier .env.');
        }

        return self::$pdo;
    }

    /**
     * Connexion au serveur MySQL sans sélectionner de base (pour l'installation).
     */
    public static function pdoServeur(): PDO
    {
        $host = (string) env('DB_HOST', '127.0.0.1');
        $port = (string) env('DB_PORT', '3306');
        $user = (string) env('DB_USERNAME', 'root');
        $pass = (string) env('DB_PASSWORD', '');

        return new PDO("mysql:host={$host};port={$port};charset=utf8mb4", $user, $pass, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        ]);
    }
}
