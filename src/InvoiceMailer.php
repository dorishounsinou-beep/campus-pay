<?php

declare(strict_types=1);

namespace CampusFrancePay;

use Throwable;

/**
 * Prépare et envoie la facture (PDF en pièce jointe + e-mail HTML) au candidat.
 */
final class InvoiceMailer
{
    /**
     * Envoie la facture au candidat puis enregistre la date d'envoi.
     *
     * @param array<string, mixed> $paiement
     * @param array<string, mixed> $candidat
     */
    public function envoyerFacture(array $paiement, array $candidat): void
    {
        $pdf = InvoicePdf::generer($paiement, $candidat);
        $numero = (string) ($paiement['recu_numero'] ?? '');
        $campagne = Settings::campagne();
        $sujet = 'Votre facture ' . $numero . ' — ' . $campagne;
        $nom = trim((string) ($candidat['prenom'] ?? '') . ' ' . (string) ($candidat['nom'] ?? ''));

        Mailer::envoyer(
            (string) $candidat['email'],
            $nom,
            $sujet,
            $this->html($paiement, $candidat, $campagne),
            $this->texte($paiement, $candidat, $campagne),
            [[
                'name'    => 'Facture-' . preg_replace('/[^A-Za-z0-9._-]/', '_', $numero) . '.pdf',
                'content' => $pdf,
                'mime'    => 'application/pdf',
            ]]
        );

        Database::pdo()
            ->prepare('UPDATE paiements SET email_envoye_le = NOW() WHERE id = ?')
            ->execute([(int) $paiement['id']]);
    }

    /**
     * Envoie la facture après confirmation du paiement, sans bloquer le parcours
     * en cas d'erreur (l'échec est journalisé).
     *
     * @param array<string, mixed> $paiement
     */
    public static function envoyerApresConfirmation(array $paiement): void
    {
        if (!empty($paiement['email_envoye_le'])) {
            return;
        }

        try {
            $stmt = Database::pdo()->prepare('SELECT * FROM utilisateurs WHERE id = ? LIMIT 1');
            $stmt->execute([(int) $paiement['utilisateur_id']]);
            $candidat = $stmt->fetch();
            if (!$candidat) {
                return;
            }

            (new self())->envoyerFacture($paiement, $candidat);
        } catch (Throwable $e) {
            error_log('[Campus France Pay] Envoi facture : ' . $e->getMessage());
        }
    }

    /**
     * @param array<string, mixed> $paiement
     * @param array<string, mixed> $candidat
     */
    private function html(array $paiement, array $candidat, string $campagne): string
    {
        $devise = (string) ($paiement['devise'] ?? 'XOF');
        $detail = detail_montants_paiement($paiement);
        $montant = (int) ($paiement['montant'] ?? $detail['total']);
        $numero = e((string) ($paiement['recu_numero'] ?? ''));
        $reference = e((string) ($paiement['reference'] ?? ''));
        $nomComplet = e(trim((string) ($candidat['prenom'] ?? '') . ' ' . (string) ($candidat['nom'] ?? '')));
        $prenom = e((string) ($candidat['prenom'] ?? ''));
        $lien = e(url('recu.php?ref=' . rawurlencode((string) ($paiement['reference'] ?? ''))));
        $montantFrais = e(format_fcfa($detail['frais'], $devise));
        $montantTraitement = e(format_fcfa($detail['traitement'], $devise));
        $montantTotal = e(format_fcfa($montant, $devise));
        $lettres = e(montant_en_lettres($montant, $devise));
        $moyen = 'Mobile Money' . (!empty($paiement['operateur']) ? ' — ' . e((string) $paiement['operateur']) : '');
        $datePaiement = e(date_fr($paiement['paye_le'] ?? null, true));
        $campagneHtml = e($campagne);
        $nomApp = e(app_name());
        $description = e((string) ($paiement['description'] ?? ''));
        $traitementLigne = '';
        if ($detail['traitement'] > 0) {
            $traitementLigne = '
              <tr>
                <td style="padding:10px 0;border-bottom:1px solid #e2e8f0;font-size:14px;color:#0f172a;">
                  <strong>Frais de traitement</strong><br>
                  <span style="font-size:12px;color:#64748b;">Frais de traitement de l\'inscription en ligne</span>
                </td>
                <td align="right" style="padding:10px 0;border-bottom:1px solid #e2e8f0;font-size:14px;font-weight:bold;color:#0f172a;white-space:nowrap;">' . $montantTraitement . '</td>
              </tr>';
        }

        return '<!DOCTYPE html>
<html lang="fr">
<head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"><title>Facture ' . $numero . '</title></head>
<body style="margin:0;padding:0;background:#eef1f7;font-family:Arial,Helvetica,sans-serif;color:#0f172a;">
  <table role="presentation" cellpadding="0" cellspacing="0" width="100%" style="background:#eef1f7;padding:24px 12px;">
    <tr>
      <td align="center">
        <table role="presentation" cellpadding="0" cellspacing="0" width="600" style="width:100%;max-width:600px;background:#ffffff;border:1px solid #e2e8f0;border-radius:16px;overflow:hidden;">
          <tr>
            <td style="background:#0b1f4b;padding:26px 30px;color:#ffffff;">
              <div style="font-size:21px;font-weight:800;letter-spacing:-0.3px;">Campus France <span style="color:#ffd466;">Pay</span></div>
              <div style="margin-top:4px;font-size:12px;color:#cbd5e1;">Plateforme de paiement des frais d\'inscription Campus France Bénin</div>
            </td>
          </tr>
          <tr>
            <td style="padding:30px;">
              <p style="margin:0 0 14px;font-size:16px;">Bonjour <strong>' . $prenom . '</strong>,</p>
              <p style="margin:0 0 16px;font-size:14px;line-height:1.6;color:#334155;">
                Nous confirmons la bonne réception de votre paiement de <strong>' . $montantTotal . '</strong>
                au titre de la <strong>' . $campagneHtml . '</strong>. Votre facture est disponible en pièce jointe au format PDF
                et reste consultable à tout moment depuis votre espace candidat.
              </p>

              <table role="presentation" cellpadding="0" cellspacing="0" width="100%" style="background:#eff6ff;border:1px solid #bfdbfe;border-radius:12px;margin:0 0 20px;">
                <tr>
                  <td style="padding:14px 18px;">
                    <div style="font-size:11px;font-weight:700;letter-spacing:0.6px;text-transform:uppercase;color:#475569;">Facture de paiement</div>
                    <div style="margin-top:4px;font-size:17px;font-weight:800;color:#0b1f4b;">N° ' . $numero . '</div>
                    <span style="display:inline-block;margin-top:8px;padding:4px 12px;border-radius:999px;background:#e3f8ee;color:#087443;font-size:12px;font-weight:700;">Payée</span>
                  </td>
                </tr>
              </table>

              <table role="presentation" cellpadding="0" cellspacing="0" width="100%" style="font-size:13px;line-height:1.7;color:#334155;margin-bottom:20px;">
                <tr>
                  <td style="padding:2px 0;color:#64748b;width:150px;">Candidat</td>
                  <td style="padding:2px 0;font-weight:700;color:#0f172a;">' . $nomComplet . '</td>
                </tr>
                <tr>
                  <td style="padding:2px 0;color:#64748b;">N° de dossier</td>
                  <td style="padding:2px 0;font-weight:700;color:#0f172a;">' . e((string) ($candidat['numero_dossier'] ?? '')) . '</td>
                </tr>
                <tr>
                  <td style="padding:2px 0;color:#64748b;">Référence</td>
                  <td style="padding:2px 0;font-weight:700;color:#0f172a;">' . $reference . '</td>
                </tr>
                <tr>
                  <td style="padding:2px 0;color:#64748b;">Date du paiement</td>
                  <td style="padding:2px 0;font-weight:700;color:#0f172a;">' . $datePaiement . '</td>
                </tr>
                <tr>
                  <td style="padding:2px 0;color:#64748b;">Moyen de paiement</td>
                  <td style="padding:2px 0;font-weight:700;color:#0f172a;">' . $moyen . '</td>
                </tr>
                <tr>
                  <td style="padding:2px 0;color:#64748b;">Transaction</td>
                  <td style="padding:2px 0;font-weight:700;color:#0f172a;">' . e((string) ($paiement['transaction_id'] ?? '—')) . '</td>
                </tr>
              </table>

              <table role="presentation" cellpadding="0" cellspacing="0" width="100%" style="font-size:14px;margin-bottom:6px;">
                <tr>
                  <td style="padding:10px 12px;background:#e9f0ff;font-size:11px;font-weight:700;letter-spacing:0.6px;text-transform:uppercase;color:#163a9b;">Désignation</td>
                  <td align="right" style="padding:10px 12px;background:#e9f0ff;font-size:11px;font-weight:700;letter-spacing:0.6px;text-transform:uppercase;color:#163a9b;">Montant</td>
                </tr>
                <tr>
                  <td style="padding:12px;border-bottom:1px solid #e2e8f0;font-size:14px;color:#0f172a;">
                    <strong>Frais d\'inscription Campus France Bénin</strong><br>
                    <span style="font-size:12px;color:#64748b;">' . $description . '</span>
                  </td>
                  <td align="right" style="padding:12px;border-bottom:1px solid #e2e8f0;font-size:14px;font-weight:bold;color:#0f172a;white-space:nowrap;">' . $montantFrais . '</td>
                </tr>' . $traitementLigne . '
                <tr>
                  <td style="padding:14px 12px;background:#eaf1ff;font-size:15px;font-weight:800;color:#0b1f4b;border-radius:0 0 0 10px;">Total réglé</td>
                  <td align="right" style="padding:14px 12px;background:#eaf1ff;font-size:17px;font-weight:800;color:#2f66ee;border-radius:0 0 10px 0;white-space:nowrap;">' . $montantTotal . '</td>
                </tr>
              </table>

              <p style="margin:12px 0 22px;padding:12px 16px;background:#f7f9fc;border-radius:10px;font-size:12.5px;line-height:1.6;color:#475569;">
                Arrêtée la présente facture à la somme de : <strong style="color:#0b1f4b;">' . $lettres . '</strong>.
              </p>

              <table role="presentation" cellpadding="0" cellspacing="0" width="100%">
                <tr>
                  <td align="center" style="padding:4px 0 18px;">
                    <a href="' . $lien . '" style="display:inline-block;padding:13px 26px;border-radius:999px;background:#2f66ee;color:#ffffff;font-size:14px;font-weight:700;text-decoration:none;">Voir et imprimer ma facture</a>
                  </td>
                </tr>
              </table>

              <p style="margin:0;font-size:12.5px;line-height:1.6;color:#64748b;">
                Vous pouvez également imprimer la facture depuis votre espace candidat ou l\'enregistrer en PDF.
                Le lien ci-dessus vous invite à vous connecter avec votre adresse e-mail.
              </p>
            </td>
          </tr>
          <tr>
            <td style="padding:18px 30px;background:#f8fafc;border-top:1px solid #e2e8f0;font-size:11.5px;line-height:1.6;color:#64748b;">
              Paiement traité de manière sécurisée par <strong>FedaPay</strong> via Mobile Money.<br>
              ' . $nomApp . ' — ' . $campagneHtml . ' · E-mail automatique, merci de ne pas répondre.
            </td>
          </tr>
        </table>
      </td>
    </tr>
  </table>
</body>
</html>';
    }

    /**
     * @param array<string, mixed> $paiement
     * @param array<string, mixed> $candidat
     */
    private function texte(array $paiement, array $candidat, string $campagne): string
    {
        $devise = (string) ($paiement['devise'] ?? 'XOF');
        $detail = detail_montants_paiement($paiement);
        $montant = (int) ($paiement['montant'] ?? $detail['total']);
        $numero = (string) ($paiement['recu_numero'] ?? '');

        $lignes = [
            'Bonjour ' . trim((string) ($candidat['prenom'] ?? '') . ' ' . (string) ($candidat['nom'] ?? '')) . ',',
            '',
            'Nous confirmons la bonne réception de votre paiement de ' . format_fcfa($montant, $devise) . ' au titre de la ' . $campagne . '.',
            'Votre facture est disponible en pièce jointe (PDF) et reste consultable depuis votre espace candidat.',
            '',
            'FACTURE DE PAIEMENT N° ' . $numero,
            'Candidat : ' . trim((string) ($candidat['prenom'] ?? '') . ' ' . (string) ($candidat['nom'] ?? '')),
            'N° de dossier : ' . (string) ($candidat['numero_dossier'] ?? ''),
            'Référence : ' . (string) ($paiement['reference'] ?? ''),
            'Date du paiement : ' . date_fr($paiement['paye_le'] ?? null, true),
            'Moyen de paiement : Mobile Money' . (!empty($paiement['operateur']) ? ' — ' . $paiement['operateur'] : ''),
            'Transaction : ' . (string) ($paiement['transaction_id'] ?? '—'),
            '',
            "Frais d'inscription Campus France Bénin : " . format_fcfa($detail['frais'], $devise),
        ];
        if ($detail['traitement'] > 0) {
            $lignes[] = 'Frais de traitement : ' . format_fcfa($detail['traitement'], $devise);
        }
        $lignes[] = 'Total réglé : ' . format_fcfa($montant, $devise);
        $lignes[] = 'Arrêtée la présente facture à la somme de : ' . montant_en_lettres($montant, $devise) . '.';
        $lignes[] = '';
        $lignes[] = 'Voir et imprimer la facture : ' . url('recu.php?ref=' . rawurlencode((string) ($paiement['reference'] ?? '')));
        $lignes[] = '';
        $lignes[] = 'Paiement traité de manière sécurisée par FedaPay via Mobile Money.';
        $lignes[] = app_name() . ' — ' . $campagne . ' · E-mail automatique, merci de ne pas répondre.';

        return implode("\n", $lignes);
    }
}
