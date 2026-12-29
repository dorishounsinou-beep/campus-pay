<?php

declare(strict_types=1);

use CampusFrancePay\Csrf;

/**
 * Échappe une valeur pour l'affichage HTML (protection XSS).
 */
function e(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * Construit une URL absolue à partir de APP_URL.
 */
function url(string $path = ''): string
{
    if (preg_match('#^https?://#i', $path)) {
        return $path;
    }

    $base = rtrim((string) env('APP_URL', 'http://localhost:8000'), '/');

    return $base . '/' . ltrim($path, '/');
}

/**
 * URL d'un asset statique.
 */
function asset(string $path): string
{
    $chemin = BASE_PATH . '/public/' . ltrim($path, '/');
    $version = is_file($chemin) ? @filemtime($chemin) : false;

    return url($path) . ($version !== false ? '?v=' . $version : '');
}

/**
 * Redirige vers une URL interne (ou absolue) puis stoppe le script.
 */
function redirect(string $path): never
{
    $target = preg_match('#^https?://#i', $path) ? $path : url($path);

    if (!headers_sent()) {
        header('Location: ' . $target, true, 302);
    } else {
        echo '<script>window.location.href=' . json_encode($target) . ';</script>';
    }
    exit;
}

// ---------------------------------------------------------------------------
// Messages flash
// ---------------------------------------------------------------------------

function flash(string $type, string $message): void
{
    $_SESSION['_flashes'][] = ['type' => $type, 'message' => $message];
}

/**
 * Retourne puis vide les messages flash de la session.
 *
 * @return array<int, array{type: string, message: string}>
 */
function pull_flashes(): array
{
    $flashes = $_SESSION['_flashes'] ?? [];
    unset($_SESSION['_flashes']);

    return $flashes;
}

// ---------------------------------------------------------------------------
// Anciennes valeurs de formulaire (en cas d'erreur de validation)
// ---------------------------------------------------------------------------

/**
 * @param array<string, mixed> $data
 */
function set_old(array $data): void
{
    unset($data['mot_de_passe'], $data['mot_de_passe_confirmation'], $data['_csrf']);
    $_SESSION['_old'] = $data;
}

/**
 * @return array<string, mixed>
 */
function get_old(): array
{
    $old = $_SESSION['_old'] ?? [];
    unset($_SESSION['_old']);

    return is_array($old) ? $old : [];
}

function csrf_field(): string
{
    return Csrf::field();
}

// ---------------------------------------------------------------------------
// Formatage
// ---------------------------------------------------------------------------

/**
 * Libellé affiché de la devise : le code ISO interne XOF (utilisé par FedaPay
 * et stocké en base) est toujours présenté comme « FCFA » aux utilisateurs.
 */
function devise_affichage(string $devise): string
{
    return strtoupper(trim($devise)) === 'XOF' ? 'FCFA' : $devise;
}

function format_fcfa(int|float $montant, string $devise = 'XOF'): string
{
    $espaces = "\u{00A0}";

    return str_replace(' ', $espaces, number_format((float) $montant, 0, ',', ' ')) . $espaces . devise_affichage($devise);
}

/**
 * Détaille un paiement : frais d'inscription (frais de dossier) + frais de traitement.
 *
 * Les anciens paiements non ventilés (colonnes à 0) sont considérés comme
 * entièrement composés de frais d'inscription.
 *
 * @param array<string, mixed> $paiement
 * @return array{frais:int, traitement:int, total:int}
 */
function detail_montants_paiement(array $paiement): array
{
    $total = (int) ($paiement['montant'] ?? 0);
    $frais = (int) ($paiement['montant_frais'] ?? 0);
    $traitement = (int) ($paiement['montant_traitement'] ?? 0);

    if ($frais === 0 && $traitement === 0) {
        $frais = $total;
    }

    return [
        'frais'      => $frais,
        'traitement' => $traitement,
        'total'      => $total,
    ];
}

/**
 * Formate une date SQL en français : « 22 décembre 2026 à 14:05 ».
 */
function date_fr(?string $datetime, bool $withTime = false): string
{
    if ($datetime === null || $datetime === '') {
        return '—';
    }

    $ts = strtotime($datetime);
    if ($ts === false) {
        return '—';
    }

    $mois = [
        1 => 'janvier', 2 => 'février', 3 => 'mars', 4 => 'avril',
        5 => 'mai', 6 => 'juin', 7 => 'juillet', 8 => 'août',
        9 => 'septembre', 10 => 'octobre', 11 => 'novembre', 12 => 'décembre',
    ];

    $texte = date('j', $ts) . ' ' . $mois[(int) date('n', $ts)] . ' ' . date('Y', $ts);
    if ($withTime) {
        $texte .= ' à ' . date('H:i', $ts);
    }

    return $texte;
}

function format_datetime_sql(?string $datetime): string
{
    if ($datetime === null || $datetime === '') {
        return '—';
    }
    $ts = strtotime($datetime);

    return $ts ? date('d/m/Y H:i', $ts) : '—';
}

// ---------------------------------------------------------------------------
// Téléphone (Bénin)
// ---------------------------------------------------------------------------

/**
 * Ne conserve que les chiffres et retire l'indicatif 229 éventuel.
 */
function normaliser_telephone(string $telephone): string
{
    $digits = preg_replace('/\D+/', '', $telephone) ?? '';

    if (str_starts_with($digits, '229') && strlen($digits) > 8) {
        $digits = substr($digits, 3);
    }

    return $digits;
}

function telephone_valide(string $digits): bool
{
    return (bool) preg_match('/^[0-9]{8,10}$/', $digits);
}

/**
 * Format international pour l'API FedaPay : +229XXXXXXXX.
 */
function telephone_international(string $telephone): string
{
    $digits = normaliser_telephone($telephone);

    if (str_starts_with($digits, '229')) {
        return '+' . $digits;
    }

    return '+229' . $digits;
}

function format_telephone(string $telephone): string
{
    $digits = normaliser_telephone($telephone);

    if (strlen($digits) === 10 || strlen($digits) === 8) {
        return '+229 ' . implode(' ', str_split($digits, 2));
    }

    return $telephone;
}

/**
 * Numéro local sans indicatif, groupé par paires : « 01 97 00 01 12 ».
 */
function format_telephone_local(string $telephone): string
{
    $digits = normaliser_telephone($telephone);

    if (strlen($digits) === 10 || strlen($digits) === 8) {
        return implode(' ', str_split($digits, 2));
    }

    return $telephone;
}

// ---------------------------------------------------------------------------
// Statuts de paiement
// ---------------------------------------------------------------------------

/**
 * @return array<string, string>
 */
function statuts_labels(): array
{
    return [
        'en_attente' => 'En attente',
        'approuve'   => 'Payé',
        'refuse'     => 'Refusé',
        'annule'     => 'Annulé',
        'expire'     => 'Expiré',
        'rembourse'  => 'Remboursé',
    ];
}

function statut_label(string $statut): string
{
    return statuts_labels()[$statut] ?? $statut;
}

function statut_badge_class(string $statut): string
{
    return match ($statut) {
        'approuve'  => 'badge--success',
        'en_attente' => 'badge--warning',
        'refuse'    => 'badge--danger',
        'annule'    => 'badge--muted',
        'expire'    => 'badge--muted',
        'rembourse' => 'badge--info',
        default     => 'badge--muted',
    };
}

function statut_paiement_texte(string $statut): string
{
    return match ($statut) {
        'approuve'  => 'Paiement reçu',
        'en_attente' => 'Paiement en attente',
        'refuse'    => 'Paiement refusé',
        'annule'    => 'Paiement annulé',
        'expire'    => 'Paiement expiré',
        'rembourse' => 'Paiement remboursé',
        default     => 'Statut inconnu',
    };
}

// ---------------------------------------------------------------------------
// Montant en lettres (reçu)
// ---------------------------------------------------------------------------

function sous_cent_en_lettres(int $n): string
{
    $unites = [
        0 => 'zéro', 1 => 'un', 2 => 'deux', 3 => 'trois', 4 => 'quatre',
        5 => 'cinq', 6 => 'six', 7 => 'sept', 8 => 'huit', 9 => 'neuf',
        10 => 'dix', 11 => 'onze', 12 => 'douze', 13 => 'treize', 14 => 'quatorze',
        15 => 'quinze', 16 => 'seize', 17 => 'dix-sept', 18 => 'dix-huit', 19 => 'dix-neuf',
    ];
    $dizaines = [
        2 => 'vingt', 3 => 'trente', 4 => 'quarante',
        5 => 'cinquante', 6 => 'soixante',
    ];

    if ($n < 20) {
        return $unites[$n];
    }
    if ($n < 70) {
        $d = intdiv($n, 10);
        $u = $n % 10;
        $texte = $dizaines[$d];
        if ($u === 1) {
            return $texte . ' et un';
        }

        return $texte . ($u > 0 ? '-' . $unites[$u] : '');
    }
    if ($n < 80) {
        $r = $n - 60;
        if ($r === 11) {
            return 'soixante et onze';
        }

        return 'soixante-' . $unites[$r];
    }
    // 80 à 99
    $r = $n - 80;
    if ($r === 0) {
        return 'quatre-vingts';
    }

    return 'quatre-vingt-' . $unites[$r];
}

/**
 * Convertit un entier en toutes lettres en français (0 à 999 999 999).
 */
function nombre_en_lettres(int $n): string
{
    if ($n < 0) {
        return 'moins ' . nombre_en_lettres(-$n);
    }
    if ($n === 0) {
        return 'zéro';
    }
    if ($n >= 1000000000) {
        return (string) $n;
    }

    $parties = [];

    $millions = intdiv($n, 1000000);
    $reste = $n % 1000000;
    if ($millions > 0) {
        $parties[] = ($millions === 1 ? 'un' : nombre_en_lettres($millions))
            . ' million' . ($millions > 1 ? 's' : '');
    }

    $milliers = intdiv($reste, 1000);
    $reste %= 1000;
    if ($milliers > 0) {
        if ($milliers === 1) {
            $parties[] = 'mille';
        } else {
            $texteMilliers = nombre_en_lettres($milliers);
            // « quatre-vingt mille », « deux cent mille » (pas de « s » devant mille)
            $texteMilliers = preg_replace('/cents$/', 'cent', $texteMilliers);
            $texteMilliers = preg_replace('/vingts$/', 'vingt', $texteMilliers);
            $parties[] = trim($texteMilliers) . ' mille';
        }
    }

    $centaines = intdiv($reste, 100);
    $reste %= 100;
    if ($centaines > 0) {
        if ($centaines === 1) {
            $parties[] = 'cent';
        } else {
            $parties[] = sous_cent_en_lettres($centaines) . ' cent' . ($reste === 0 ? 's' : '');
        }
    }

    if ($reste > 0) {
        $parties[] = sous_cent_en_lettres($reste);
    }

    return implode(' ', $parties);
}

function montant_en_lettres(int $montant, string $devise = 'XOF'): string
{
    $texte = nombre_en_lettres($montant);
    $unite = in_array(strtoupper($devise), ['XOF', 'FCFA'], true) ? 'francs CFA' : strtoupper($devise);

    return ucfirst($texte) . ' ' . $unite;
}

// ---------------------------------------------------------------------------
// Divers
// ---------------------------------------------------------------------------

function initiales(string $prenom, string $nom): string
{
    $p = mb_strtoupper(mb_substr(trim($prenom), 0, 1));
    $n = mb_strtoupper(mb_substr(trim($nom), 0, 1));

    return $p . $n;
}

function masquer_email(string $email): string
{
    [$local, $domaine] = array_pad(explode('@', $email, 2), 2, '');
    if ($domaine === '') {
        return $email;
    }
    $visible = mb_substr($local, 0, 2);

    return $visible . str_repeat('•', max(2, mb_strlen($local) - 2)) . '@' . $domaine;
}

/**
 * Nom de l'application (marque affichée).
 */
function app_name(): string
{
    return (string) env('APP_NAME', 'Campus France Pay');
}

/**
 * Indique si le site tourne en mode local (page de paiement Mobile Money
 * intégrée, sans appel à l'API FedaPay).
 */
function mode_local(): bool
{
    return strtolower((string) env('PAYMENT_MODE', 'local')) !== 'fedapay';
}

/**
 * Lien signé vers la page locale de paiement Mobile Money.
 */
function lien_paiement_local(string $reference): string
{
    $token = hash_hmac('sha256', $reference, (string) env('APP_SECRET', 'secret'));
    $base = rtrim((string) env('APP_URL', 'http://localhost:8000'), '/');

    return $base . '/paiement-mobile.php?ref=' . rawurlencode($reference) . '&token=' . $token;
}
