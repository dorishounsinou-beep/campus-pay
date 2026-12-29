<?php

declare(strict_types=1);

namespace CampusFrancePay\Payment;

use CampusFrancePay\Database;
use CampusFrancePay\InvoiceMailer;
use CampusFrancePay\Settings;
use DomainException;
use RuntimeException;
use Throwable;

/**
 * Logique métier des paiements : création, statuts, reçus, vérification.
 */
final class PaymentService
{
    public function __construct(private ?PaymentGateway $gateway = null)
    {
    }

    /**
     * Instancie la passerelle seulement quand un appel distant est nécessaire
     * (la consultation des paiements locaux fonctionne sans clé API).
     */
    public function gateway(): PaymentGateway
    {
        return $this->gateway ??= GatewayFactory::make();
    }

    /**
     * @return array<string, mixed>|null
     */
    public function dernierPaiement(int $utilisateurId): ?array
    {
        $stmt = Database::pdo()->prepare(
            'SELECT * FROM paiements WHERE utilisateur_id = ? ORDER BY cree_le DESC, id DESC LIMIT 1'
        );
        $stmt->execute([$utilisateurId]);

        return $stmt->fetch() ?: null;
    }

    /**
     * Dernier paiement approuvé (ou remboursé) d'un candidat.
     *
     * @return array<string, mixed>|null
     */
    public function paiementApprouve(int $utilisateurId): ?array
    {
        $stmt = Database::pdo()->prepare(
            "SELECT * FROM paiements WHERE utilisateur_id = ? AND statut IN ('approuve', 'rembourse')
             ORDER BY cree_le DESC, id DESC LIMIT 1"
        );
        $stmt->execute([$utilisateurId]);

        return $stmt->fetch() ?: null;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function historique(int $utilisateurId): array
    {
        $stmt = Database::pdo()->prepare(
            'SELECT * FROM paiements WHERE utilisateur_id = ? ORDER BY cree_le DESC, id DESC'
        );
        $stmt->execute([$utilisateurId]);

        return $stmt->fetchAll();
    }

    /**
     * @return array<string, mixed>|null
     */
    public function trouverParReference(string $reference): ?array
    {
        $stmt = Database::pdo()->prepare('SELECT * FROM paiements WHERE reference = ? LIMIT 1');
        $stmt->execute([$reference]);

        return $stmt->fetch() ?: null;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function trouverParTransactionId(string $transactionId): ?array
    {
        $stmt = Database::pdo()->prepare('SELECT * FROM paiements WHERE transaction_id = ? LIMIT 1');
        $stmt->execute([$transactionId]);

        return $stmt->fetch() ?: null;
    }

    /**
     * Crée une nouvelle tentative de paiement et renvoie le paiement avec son URL.
     *
     * @param array<string, mixed> $utilisateur
     * @return array<string, mixed>
     */
    public function creerPaiement(array $utilisateur): array
    {
        $utilisateurId = (int) $utilisateur['id'];

        if ($this->paiementApprouve($utilisateurId) !== null) {
            throw new DomainException('Vos frais d\'inscription ont déjà été réglés. Consultez votre reçu.');
        }

        $pdo = Database::pdo();
        $montantFrais = Settings::montant();
        $montantTraitement = Settings::traitement();
        $montantTotal = $montantFrais + $montantTraitement;
        $devise = Settings::devise();
        $reference = $this->genererReference();

        $description = Settings::libelleFrais()
            . ' (' . $montantFrais . ' ' . devise_affichage($devise) . ' + ' . $montantTraitement . ' ' . devise_affichage($devise) . ' de traitement)'
            . ' — ' . Settings::campagne()
            . ' — Dossier ' . $utilisateur['numero_dossier'];

        $stmt = $pdo->prepare(
            'INSERT INTO paiements
                (utilisateur_id, reference, description, montant, montant_frais, montant_traitement, devise, statut)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            $utilisateurId,
            $reference,
            mb_substr($description, 0, 255),
            $montantTotal,
            $montantFrais,
            $montantTraitement,
            $devise,
            'en_attente',
        ]);

        $paiement = $this->trouverParReference($reference);
        if ($paiement === null) {
            throw new RuntimeException("Impossible d'enregistrer le paiement.");
        }

        try {
            $resultat = $this->gateway()->creerTransaction($paiement, $utilisateur);
        } catch (Throwable $e) {
            // On nettoie la tentative avortée
            $pdo->prepare('DELETE FROM paiements WHERE id = ?')->execute([$paiement['id']]);
            error_log('[Campus France Pay] Échec création transaction : ' . $e->getMessage());

            throw new RuntimeException(
                "Le service de paiement est momentanément indisponible. Merci de réessayer dans quelques instants.",
                0,
                $e
            );
        }

        $update = $pdo->prepare(
            'UPDATE paiements SET transaction_id = ?, url_paiement = ? WHERE id = ?'
        );
        $update->execute([$resultat['transaction_id'], $resultat['url'], $paiement['id']]);

        return $this->trouverParReference($reference) ?? $paiement;
    }

    /**
     * Interroge la passerelle puis met à jour le paiement local.
     *
     * @param array<string, mixed> $paiement
     * @return array<string, mixed>
     */
    public function verifierEtMettreAJour(array $paiement): array
    {
        $transactionId = (string) ($paiement['transaction_id'] ?? '');
        if ($transactionId === '') {
            return $paiement;
        }

        $verification = $this->gateway()->verifierTransaction($transactionId);
        if ($verification === null) {
            return $paiement;
        }

        return $this->appliquerStatut(
            $paiement,
            $verification['statut'],
            $verification['operateur'],
            $verification['details']
        );
    }

    /**
     * Applique un nouveau statut de façon idempotente et sécurisée.
     *
     * @param array<string, mixed> $paiement
     * @param array<string, mixed>|null $details
     * @return array<string, mixed>
     */
    public function appliquerStatut(
        array $paiement,
        string $nouveauStatut,
        ?string $operateur = null,
        ?array $details = null
    ): array {
        if (!array_key_exists($nouveauStatut, statuts_labels())) {
            return $paiement;
        }

        $actuel = (string) $paiement['statut'];

        // Un paiement approuvé ne peut plus repasser en attente / refusé / annulé
        if ($actuel === 'approuve' && !in_array($nouveauStatut, ['approuve', 'rembourse'], true)) {
            return $paiement;
        }
        if ($actuel === 'rembourse' && $nouveauStatut !== 'rembourse') {
            return $paiement;
        }

        $pdo = Database::pdo();

        $champs = [
            'statut'     => $nouveauStatut,
            'operateur'  => $operateur !== null && $operateur !== '' ? mb_substr($operateur, 0, 40) : ($paiement['operateur'] ?? null),
            'details_json' => $details !== null
                ? json_encode($details, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
                : ($paiement['details_json'] ?? null),
        ];

        if ($nouveauStatut === 'approuve') {
            if (empty($paiement['paye_le'])) {
                $champs['paye_le'] = date('Y-m-d H:i:s');
            }
            if (empty($paiement['recu_numero'])) {
                $champs['recu_numero'] = 'REC-' . date('Y') . '-' . str_pad((string) $paiement['id'], 6, '0', STR_PAD_LEFT);
            }
        }

        $set = implode(', ', array_map(static fn (string $col): string => "{$col} = :{$col}", array_keys($champs)));
        $params = $champs;
        $params['id'] = (int) $paiement['id'];

        $stmt = $pdo->prepare("UPDATE paiements SET {$set} WHERE id = :id");
        $stmt->execute($params);

        $stmt = $pdo->prepare('SELECT * FROM paiements WHERE id = ? LIMIT 1');
        $stmt->execute([(int) $paiement['id']]);
        $paiementMaj = $stmt->fetch() ?: $paiement;

        // Envoi automatique de la facture par e-mail lors de la confirmation du paiement
        if ($nouveauStatut === 'approuve' && $actuel !== 'approuve' && empty($paiementMaj['email_envoye_le'])) {
            InvoiceMailer::envoyerApresConfirmation($paiementMaj);

            // Recharge la ligne pour récupérer la date d'envoi éventuelle
            $stmt->execute([(int) $paiement['id']]);
            $paiementMaj = $stmt->fetch() ?: $paiementMaj;
        }

        return $paiementMaj;
    }

    /**
     * Valide un paiement Mobile Money sur la page de paiement locale (sans appel API).
     *
     * @param array<string, mixed> $paiement
     * @return array<string, mixed>
     */
    public function confirmerPaiementLocal(array $paiement, string $operateur): array
    {
        $details = [
            'mode'        => 'mobile_money',
            'operateur'   => $operateur,
            'confirme_le' => date('c'),
        ];

        return $this->appliquerStatut($paiement, 'approuve', $operateur, $details);
    }

    private function genererReference(): string
    {
        $pdo = Database::pdo();

        do {
            $reference = 'CP-BJ-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(5)));
            $stmt = $pdo->prepare('SELECT COUNT(*) FROM paiements WHERE reference = ?');
            $stmt->execute([$reference]);
            $existe = (int) $stmt->fetchColumn() > 0;
        } while ($existe);

        return $reference;
    }
}
