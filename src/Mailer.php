<?php

declare(strict_types=1);

namespace CampusFrancePay;

use PHPMailer\PHPMailer\PHPMailer;
use RuntimeException;
use Throwable;

/**
 * Envoi des e-mails transactionnels (SMTP, fonction mail() ou journal local).
 *
 * MAIL_MAILER=smtp  : envoi réel via un serveur SMTP (recommandé en production)
 * MAIL_MAILER=mail  : envoi via la fonction mail() de PHP
 * MAIL_MAILER=log   : écrit l'e-mail complet (.eml) dans storage/mails/ (développement)
 */
final class Mailer
{
    private const MODES = ['smtp', 'mail', 'log'];

    public static function mode(): string
    {
        $mode = strtolower(trim((string) env('MAIL_MAILER', 'log')));

        return in_array($mode, self::MODES, true) ? $mode : 'log';
    }

    public static function fromAddress(): string
    {
        return (string) env('MAIL_FROM_ADDRESS', 'no-reply@campusfrancepay.bj');
    }

    public static function fromName(): string
    {
        return (string) env('MAIL_FROM_NAME', app_name());
    }

    /**
     * Envoie un e-mail HTML (avec version texte et pièces jointes éventuelles).
     *
     * @param list<array{name:string, content:string, mime:string}> $piecesJointes
     * @throws RuntimeException si l'envoi échoue
     */
    public static function envoyer(
        string $toEmail,
        string $toName,
        string $sujet,
        string $html,
        string $texte,
        array $piecesJointes = []
    ): void {
        $mode = self::mode();

        if ($mode === 'log') {
            self::journaliser($toEmail, $toName, $sujet, $html, $texte, $piecesJointes);

            return;
        }

        try {
            $mail = new PHPMailer(true);
            $mail->CharSet = PHPMailer::CHARSET_UTF8;
            $mail->Encoding = PHPMailer::ENCODING_BASE64;

            if ($mode === 'smtp') {
                $mail->isSMTP();
                $mail->Host = (string) env('MAIL_HOST', '');
                $mail->Port = (int) env('MAIL_PORT', 587);
                $mail->Timeout = 15;

                $utilisateur = (string) env('MAIL_USERNAME', '');
                if ($utilisateur !== '') {
                    $mail->SMTPAuth = true;
                    $mail->Username = $utilisateur;
                    $mail->Password = (string) env('MAIL_PASSWORD', '');
                }

                $chiffrement = strtolower((string) env('MAIL_ENCRYPTION', 'tls'));
                if ($chiffrement === 'ssl') {
                    $mail->SMTPSecure = PHPMailer::ENCRYPTION_SMTPS;
                } elseif ($chiffrement === 'tls') {
                    $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
                } else {
                    $mail->SMTPSecure = '';
                    $mail->SMTPAutoTLS = false;
                }
            } else {
                $mail->isMail();
            }

            $mail->setFrom(self::fromAddress(), self::fromName());
            $mail->addAddress($toEmail, $toName);
            $mail->Subject = $sujet;
            $mail->isHTML(true);
            $mail->Body = $html;
            $mail->AltBody = $texte;

            foreach ($piecesJointes as $piece) {
                $mail->addStringAttachment($piece['content'], $piece['name'], PHPMailer::ENCODING_BASE64, $piece['mime']);
            }

            $mail->send();
        } catch (Throwable $e) {
            throw new RuntimeException("L'envoi de l'e-mail a échoué : " . $e->getMessage(), 0, $e);
        }
    }

    /**
     * @param list<array{name:string, content:string, mime:string}> $piecesJointes
     */
    private static function journaliser(
        string $toEmail,
        string $toName,
        string $sujet,
        string $html,
        string $texte,
        array $piecesJointes
    ): void {
        $dossier = BASE_PATH . '/storage/mails';
        if (!is_dir($dossier) && !@mkdir($dossier, 0775, true) && !is_dir($dossier)) {
            throw new RuntimeException("Impossible de créer le dossier storage/mails.");
        }

        $frontiere = '=_cfp_' . bin2hex(random_bytes(8));
        $frontiereAlt = '=_cfp_alt_' . bin2hex(random_bytes(8));
        $expediteur = self::fromAddress();
        $nomExpediteur = self::fromName();

        $entetes = [
            'Date: ' . date('r'),
            'From: ' . mb_encode_mimeheader($nomExpediteur, 'UTF-8', 'B') . ' <' . $expediteur . '>',
            'To: ' . mb_encode_mimeheader($toName, 'UTF-8', 'B') . ' <' . $toEmail . '>',
            'Subject: ' . mb_encode_mimeheader($sujet, 'UTF-8', 'B'),
            'MIME-Version: 1.0',
            'Content-Type: multipart/mixed; boundary="' . $frontiere . '"',
        ];

        $corps = '--' . $frontiere . "\r\n";
        $corps .= 'Content-Type: multipart/alternative; boundary="' . $frontiereAlt . "\"\r\n\r\n";
        $corps .= '--' . $frontiereAlt . "\r\n";
        $corps .= "Content-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n";
        $corps .= chunk_split(base64_encode($texte), 76, "\r\n") . "\r\n";
        $corps .= '--' . $frontiereAlt . "\r\n";
        $corps .= "Content-Type: text/html; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n";
        $corps .= chunk_split(base64_encode($html), 76, "\r\n") . "\r\n";
        $corps .= '--' . $frontiereAlt . "--\r\n";

        foreach ($piecesJointes as $piece) {
            $nom = preg_replace('/[^A-Za-z0-9._-]/', '_', $piece['name']) ?? 'piece-jointe';
            $corps .= '--' . $frontiere . "\r\n";
            $corps .= 'Content-Type: ' . $piece['mime'] . '; name="' . $nom . "\"\r\n";
            $corps .= "Content-Transfer-Encoding: base64\r\n";
            $corps .= 'Content-Disposition: attachment; filename="' . $nom . "\"\r\n\r\n";
            $corps .= chunk_split(base64_encode($piece['content']), 76, "\r\n") . "\r\n";
        }
        $corps .= '--' . $frontiere . "--\r\n";

        $fichier = $dossier . '/' . date('Ymd-His') . '-' . bin2hex(random_bytes(3)) . '.eml';
        if (@file_put_contents($fichier, implode("\r\n", $entetes) . "\r\n\r\n" . $corps) === false) {
            throw new RuntimeException("Impossible d'enregistrer l'e-mail dans storage/mails.");
        }

        error_log('[Campus France Pay] E-mail journalisé (log) : ' . $fichier . ' → ' . $toEmail);
    }
}
