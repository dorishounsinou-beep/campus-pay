<?php

declare(strict_types=1);

namespace CampusFrancePay;

/**
 * Génère la facture (PDF A4, une page) sans dépendance externe.
 * Polices standard Helvetica / Helvetica-Bold (encodage WinAnsi).
 */
final class InvoicePdf
{
    private const W = 595.28;
    private const H = 841.89;
    private const M = 48.0;

    /** @var list<string> */
    private array $ops = [];

    private function __construct()
    {
    }

    /**
     * @param array<string, mixed> $paiement
     * @param array<string, mixed> $candidat
     */
    public static function generer(array $paiement, array $candidat): string
    {
        $pdf = new self();
        $pdf->dessiner($paiement, $candidat);

        return $pdf->assembler();
    }

    /**
     * @param array<string, mixed> $paiement
     * @param array<string, mixed> $candidat
     */
    private function dessiner(array $paiement, array $candidat): void
    {
        $devise = (string) ($paiement['devise'] ?? 'XOF');
        $detail = detail_montants_paiement($paiement);
        $montant = (int) ($paiement['montant'] ?? $detail['total']);
        $campagne = Settings::campagne();

        // Bandeau supérieur (bleu + or)
        $this->rect(0, self::H - 7, self::W, 7, [22, 58, 155]);
        $this->rect(self::W * 0.72, self::H - 7, self::W * 0.28, 7, [246, 181, 30]);

        // Logo
        $this->rect(self::M, self::H - 94, 46, 46, [47, 102, 238]);
        $this->texte(self::M + 23, self::H - 74, 14, 'F2', 'CF', [255, 255, 255], 'center');
        $this->rect(self::M + 30, self::H - 78, 22, 22, [246, 181, 30]);
        $this->ops[] = sprintf('%.3f %.3f %.3f RG', 6 / 255, 20 / 255, 47 / 255);
        $this->ops[] = '1.6 w';
        $this->ops[] = sprintf('%.2f %.2f m %.2f %.2f l %.2f %.2f l S', self::M + 35.5, self::H - 67.5, self::M + 39.5, self::H - 71.5, self::M + 46.5, self::H - 63.5);

        $this->texte(self::M + 58, self::H - 62, 15, 'F2', 'CAMPUS FRANCE PAY', [6, 20, 47]);
        $this->texte(self::M + 58, self::H - 77, 8.3, 'F1', "Plateforme de paiement des frais d'inscription Campus France Bénin", [100, 116, 139]);

        // Titre à droite
        $this->texte(self::W - self::M, self::H - 58, 10.5, 'F2', 'FACTURE DE PAIEMENT', [47, 102, 238], 'right');
        $numero = (string) ($paiement['recu_numero'] ?? '');
        $this->texte(self::W - self::M, self::H - 74, 10.5, 'F2', 'N° ' . $numero, [6, 20, 47], 'right');
        $this->rect(self::W - self::M - 48, self::H - 96, 48, 16, [227, 248, 238]);
        $this->texte(self::W - self::M - 24, self::H - 91, 8, 'F2', 'PAYÉE', [8, 116, 67], 'center');

        // Ligne de séparation
        $this->ligne(self::M, self::H - 118, self::W - self::M, self::H - 118, [226, 232, 240], 0.8);

        // Deux colonnes : candidat / paiement
        $colDroite = 312.0;
        $haut = self::H - 146;
        $this->texte(self::M, $haut, 8.5, 'F2', 'CANDIDAT', [22, 58, 155]);
        $this->texte($colDroite, $haut, 8.5, 'F2', 'PAIEMENT', [22, 58, 155]);

        $lignesCandidat = [
            ['Nom complet', trim((string) ($candidat['prenom'] ?? '') . ' ' . (string) ($candidat['nom'] ?? ''))],
            ['Email', (string) ($candidat['email'] ?? '')],
            ['Téléphone', format_telephone((string) ($candidat['telephone'] ?? ''))],
            ['N° de dossier', (string) ($candidat['numero_dossier'] ?? '')],
        ];
        $lignesPaiement = [
            ['Référence', (string) ($paiement['reference'] ?? '')],
            ['Date du paiement', date_fr($paiement['paye_le'] ?? null, true)],
            ['Moyen de paiement', 'Mobile Money' . (!empty($paiement['operateur']) ? ' — ' . $paiement['operateur'] : '')],
            ['Transaction', (string) ($paiement['transaction_id'] ?? '—')],
            ['Campagne', $campagne],
        ];

        $y = $haut - 20;
        foreach ($lignesCandidat as [$label, $valeur]) {
            $this->texte(self::M, $y, 8.5, 'F1', $label, [100, 116, 139]);
            $this->texte(self::M + 84, $y, 9, 'F2', $valeur, [15, 23, 42]);
            $y -= 19;
        }

        $y = $haut - 20;
        foreach ($lignesPaiement as [$label, $valeur]) {
            $this->texte($colDroite, $y, 8.5, 'F1', $label, [100, 116, 139]);
            $this->texte($colDroite + 88, $y, 9, 'F2', $valeur, [15, 23, 42]);
            $y -= 19;
        }

        // Tableau des montants
        $tableTop = self::H - 302;
        $largeurTable = self::W - 2 * self::M;
        $this->rect(self::M, $tableTop - 26, $largeurTable, 26, [233, 240, 255]);
        $this->texte(self::M + 12, $tableTop - 17, 8.5, 'F2', 'DÉSIGNATION', [22, 58, 155]);
        $this->texte(self::W - self::M - 12, $tableTop - 17, 8.5, 'F2', 'MONTANT', [22, 58, 155], 'right');

        $y = $tableTop - 48;
        $deviseAffichee = devise_affichage($devise);
        $montantFrais = number_format($detail['frais'], 0, ',', ' ') . ' ' . $deviseAffichee;
        $this->texte(self::M + 12, $y, 9.8, 'F2', "Frais d'inscription Campus France Bénin", [15, 23, 42]);
        $this->texte(self::W - self::M - 12, $y, 9.8, 'F2', $montantFrais, [15, 23, 42], 'right');
        $y -= 14;
        $description = trim((string) ($paiement['description'] ?? ''));
        if ($description !== '') {
            foreach ($this->couperTexte($description, 8.2, 'F1', 360) as $ligne) {
                $this->texte(self::M + 12, $y, 8.2, 'F1', $ligne, [100, 116, 139]);
                $y -= 11;
            }
        }
        $y -= 14;
        $this->ligne(self::M, $y, self::W - self::M, $y, [226, 232, 240], 0.7);

        if ($detail['traitement'] > 0) {
            $y -= 22;
            $montantTraitement = number_format($detail['traitement'], 0, ',', ' ') . ' ' . $deviseAffichee;
            $this->texte(self::M + 12, $y, 9.8, 'F2', 'Frais de traitement', [15, 23, 42]);
            $this->texte(self::W - self::M - 12, $y, 9.8, 'F2', $montantTraitement, [15, 23, 42], 'right');
            $y -= 14;
            $this->texte(self::M + 12, $y, 8.2, 'F1', "Frais de traitement de l'inscription en ligne", [100, 116, 139]);
            $y -= 20;
            $this->ligne(self::M, $y, self::W - self::M, $y, [226, 232, 240], 0.7);
        }

        // Total
        $y -= 20;
        $this->rect(self::M, $y - 24, $largeurTable, 34, [234, 241, 255]);
        $this->texte(self::M + 12, $y - 14, 10.5, 'F2', 'Total réglé', [6, 20, 47]);
        $this->texte(self::W - self::M - 12, $y - 15, 13, 'F2', number_format($montant, 0, ',', ' ') . ' ' . $deviseAffichee, [47, 102, 238], 'right');

        // Montant en lettres
        $y -= 48;
        $lettres = montant_en_lettres($montant, $devise);
        $this->rect(self::M, $y - 38, $largeurTable, 44, [247, 249, 252]);
        $this->texte(self::M + 12, $y - 13, 8.3, 'F1', 'Arrêtée la présente facture à la somme de :', [100, 116, 139]);
        $this->texte(self::M + 12, $y - 28, 9.8, 'F2', $lettres . '.', [6, 20, 47]);

        // Mentions et signature
        $y -= 78;
        $this->texte(self::M, $y, 8.6, 'F1', "La présente facture atteste du règlement en ligne des frais d'inscription au titre de la", [71, 85, 105]);
        $this->texte(self::M, $y - 12, 8.6, 'F1', $campagne . '.', [71, 85, 105]);
        $this->texte(self::M, $y - 30, 8.6, 'F2', 'Paiement traité de manière sécurisée par FedaPay via Mobile Money.', [71, 85, 105]);

        $yBas = $y - 26;
        $this->texte(self::M, $yBas, 8.6, 'F1', 'Fait à Cotonou, le ' . date_fr($paiement['paye_le'] ?? null), [71, 85, 105]);

        // Cachet
        $this->rect(self::M, $yBas - 66, 190, 44, [247, 250, 255]);
        $this->rect(self::M, $yBas - 66, 190, 44, null, [47, 102, 238]);
        $this->texte(self::M + 12, $yBas - 40, 9.2, 'F2', 'Service des paiements', [22, 58, 155]);
        $this->texte(self::M + 12, $yBas - 53, 8.4, 'F1', app_name(), [71, 85, 105]);

        // Pied de page
        $this->ligne(self::M, 48, self::W - self::M, 48, [226, 232, 240], 0.7);
        $this->texte(self::M, 33, 8, 'F1', app_name() . ' — Paiement sécurisé par FedaPay via Mobile Money', [100, 116, 139]);
        $this->texte(self::W - self::M, 33, 8, 'F1', 'Facture ' . $numero, [100, 116, 139], 'right');
    }

    /**
     * @param array{0:int,1:int,2:int}|null $fill
     * @param array{0:int,1:int,2:int}|null $stroke
     */
    private function rect(float $x, float $y, float $w, float $h, ?array $fill, ?array $stroke = null, bool $strokeOnly = false): void
    {
        if ($fill !== null && !$strokeOnly) {
            $this->ops[] = sprintf('%.3f %.3f %.3f rg', $fill[0] / 255, $fill[1] / 255, $fill[2] / 255);
            $this->ops[] = sprintf('%.2f %.2f %.2f %.2f re f', $x, $y, $w, $h);
        }
        if ($stroke !== null) {
            $this->ops[] = sprintf('%.3f %.3f %.3f RG', $stroke[0] / 255, $stroke[1] / 255, $stroke[2] / 255);
            $this->ops[] = '0.7 w';
            $this->ops[] = sprintf('%.2f %.2f %.2f %.2f re S', $x, $y, $w, $h);
        }
    }

    /**
     * @param array{0:int,1:int,2:int} $couleur
     */
    private function ligne(float $x1, float $y1, float $x2, float $y2, array $couleur, float $epaisseur = 0.8): void
    {
        $this->ops[] = sprintf('%.3f %.3f %.3f RG', $couleur[0] / 255, $couleur[1] / 255, $couleur[2] / 255);
        $this->ops[] = sprintf('%.2f w', $epaisseur);
        $this->ops[] = sprintf('%.2f %.2f m %.2f %.2f l S', $x1, $y1, $x2, $y2);
    }

    /**
     * @param array{0:int,1:int,2:int} $couleur
     */
    private function texte(float $x, float $y, float $taille, string $police, string $texte, array $couleur, string $align = 'left'): void
    {
        $texte = $this->nettoyer($texte);
        if ($texte === '') {
            return;
        }
        if ($align !== 'left') {
            $largeur = $this->largeurTexte($texte, $taille, $police);
            $x -= $align === 'right' ? $largeur : $largeur / 2;
        }
        $this->ops[] = sprintf('%.3f %.3f %.3f rg', $couleur[0] / 255, $couleur[1] / 255, $couleur[2] / 255);
        $this->ops[] = sprintf('BT /%s %.2f Tf %.2f %.2f Td (%s) Tj ET', $police, $taille, $x, $y, $this->echapper($texte));
    }

    private function nettoyer(string $texte): string
    {
        $texte = str_replace(["\u{00A0}", "\u{202F}", "\r", "\n"], ' ', $texte);
        $texte = preg_replace('/\s+/u', ' ', $texte) ?? $texte;

        return trim($texte);
    }

    private function encoder(string $texte): string
    {
        $conv = @mb_convert_encoding($texte, 'Windows-1252', 'UTF-8');

        return $conv === false ? $texte : $conv;
    }

    private function echapper(string $texte): string
    {
        $ascii = $this->encoder($texte);

        return str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $ascii);
    }

    private function largeurTexte(string $texte, float $taille, string $police): float
    {
        $longueur = strlen($this->encoder($texte));
        $facteur = $police === 'F2' ? 0.56 : 0.52;

        return $longueur * $taille * $facteur;
    }

    /**
     * @return list<string>
     */
    private function couperTexte(string $texte, float $taille, string $police, float $largeurMax): array
    {
        $mots = preg_split('/\s+/u', $this->nettoyer($texte)) ?: [];
        $lignes = [];
        $courante = '';

        foreach ($mots as $mot) {
            $essai = $courante === '' ? $mot : $courante . ' ' . $mot;
            if ($courante !== '' && $this->largeurTexte($essai, $taille, $police) > $largeurMax) {
                $lignes[] = $courante;
                $courante = $mot;
            } else {
                $courante = $essai;
            }
        }
        if ($courante !== '') {
            $lignes[] = $courante;
        }

        return $lignes;
    }

    private function assembler(): string
    {
        $flux = implode("\n", $this->ops);
        $objets = [
            1 => '<< /Type /Catalog /Pages 2 0 R >>',
            2 => '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
            3 => sprintf(
                '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 %.2f %.2f] /Resources << /Font << /F1 4 0 R /F2 5 0 R >> >> /Contents 6 0 R >>',
                self::W,
                self::H
            ),
            4 => '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>',
            5 => '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>',
            6 => "<< /Length " . strlen($flux) . " >>\nstream\n" . $flux . "\nendstream",
        ];

        $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
        $offsets = [];
        foreach ($objets as $num => $contenu) {
            $offsets[$num] = strlen($pdf);
            $pdf .= "{$num} 0 obj\n{$contenu}\nendobj\n";
        }

        $debutXref = strlen($pdf);
        $pdf .= "xref\n0 " . (count($objets) + 1) . "\n";
        $pdf .= "0000000000 65535 f \n";
        for ($i = 1; $i <= count($objets); $i++) {
            $pdf .= sprintf("%010d 00000 n \n", $offsets[$i]);
        }
        $pdf .= "trailer\n<< /Size " . (count($objets) + 1) . " /Root 1 0 R >>\nstartxref\n{$debutXref}\n%%EOF\n";

        return $pdf;
    }
}
