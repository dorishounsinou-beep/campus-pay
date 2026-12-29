<?php

declare(strict_types=1);

namespace CampusFrancePay;

/**
 * Paramètres modifiables depuis l'administration (table parametres).
 */
final class Settings
{
    /** @var array<string, string>|null */
    private static ?array $cache = null;

    /**
     * @return array<string, string>
     */
    private static function all(): array
    {
        if (self::$cache !== null) {
            return self::$cache;
        }

        $cache = [];
        try {
            $rows = Database::pdo()->query('SELECT cle, valeur FROM parametres')->fetchAll();
            foreach ($rows as $row) {
                $cache[$row['cle']] = (string) $row['valeur'];
            }
        } catch (\Throwable) {
            // Si la table n'existe pas encore, on utilisera les valeurs par défaut
        }

        // Valeurs par défaut si absentes
        $cache += [
            'frais_montant'     => '70000',
            'frais_traitement'  => '100',
            'frais_devise'      => 'XOF',
            'campagne'          => 'Campagne 2026-2027',
            'libelle_frais'     => "Frais d'inscription Campus France Bénin",
        ];

        return self::$cache = $cache;
    }

    public static function get(string $cle, ?string $default = null): ?string
    {
        return self::all()[$cle] ?? $default;
    }

    /**
     * Frais de dossier (part principale du paiement), hors frais de traitement.
     */
    public static function montant(): int
    {
        return max(0, (int) self::get('frais_montant', '70000'));
    }

    /**
     * Frais de traitement de l'inscription en ligne.
     */
    public static function traitement(): int
    {
        return max(0, (int) self::get('frais_traitement', '100'));
    }

    /**
     * Montant total à payer par le candidat (frais de dossier + frais de traitement).
     */
    public static function total(): int
    {
        return self::montant() + self::traitement();
    }

    public static function devise(): string
    {
        return (string) self::get('frais_devise', 'XOF');
    }

    public static function campagne(): string
    {
        return (string) self::get('campagne', 'Campagne 2026-2027');
    }

    public static function libelleFrais(): string
    {
        return (string) self::get('libelle_frais', "Frais d'inscription Campus France Bénin");
    }

    public static function set(string $cle, string $valeur): void
    {
        $stmt = Database::pdo()->prepare(
            'INSERT INTO parametres (cle, valeur) VALUES (?, ?) ON DUPLICATE KEY UPDATE valeur = VALUES(valeur)'
        );
        $stmt->execute([$cle, $valeur]);
        self::$cache = null;
    }
}
