<?php

declare(strict_types=1);

require __DIR__ . '/../src/bootstrap.php';

use CampusFrancePay\Auth;
use CampusFrancePay\Csrf;
use CampusFrancePay\Database;
use CampusFrancePay\InvoiceMailer;
use CampusFrancePay\Payment\PaymentService;
use CampusFrancePay\Settings;

Auth::requireLogin();

$reference = trim((string) ($_GET['ref'] ?? ''));
$service = new PaymentService();
$paiement = $reference !== '' ? $service->trouverParReference($reference) : null;

if ($paiement === null) {
    flash('error', 'Facture introuvable.');
    redirect(Auth::isAdmin() ? 'admin/paiements.php' : 'tableau-de-bord.php');
}

$estProprietaire = (int) Auth::id() === (int) $paiement['utilisateur_id'];
if (!$estProprietaire && !Auth::isAdmin()) {
    http_response_code(403);
    exit('Accès refusé.');
}

if ($paiement['statut'] !== 'approuve') {
    flash('warning', 'La facture n\'est disponible que pour un paiement confirmé.');
    redirect(Auth::isAdmin() ? 'admin/paiements.php' : 'tableau-de-bord.php');
}

$stmt = Database::pdo()->prepare('SELECT * FROM utilisateurs WHERE id = ?');
$stmt->execute([(int) $paiement['utilisateur_id']]);
$candidat = $stmt->fetch();

if (!$candidat) {
    http_response_code(404);
    exit('Candidat introuvable.');
}

// --- Renvoi de la facture par e-mail ---------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'envoyer_email') {
    Csrf::verifyOrFail('recu.php?ref=' . rawurlencode($reference));

    try {
        (new InvoiceMailer())->envoyerFacture($paiement, $candidat);
        flash('success', 'Facture envoyée par e-mail à ' . $candidat['email'] . '.');
    } catch (Throwable $e) {
        error_log('[Campus France Pay] Envoi facture : ' . $e->getMessage());
        flash('error', "L'envoi de la facture par e-mail a échoué. Merci de réessayer.");
    }

    redirect('recu.php?ref=' . rawurlencode($reference));
}

$retourUrl = Auth::isAdmin()
    ? url('admin/paiements.php')
    : url('tableau-de-bord.php');
$montant = (int) $paiement['montant'];
$devise = (string) $paiement['devise'];
$detail = detail_montants_paiement($paiement);
$campagne = Settings::campagne();

render_header('Facture ' . $paiement['recu_numero'], 'print');
?>

<div class="receipt-toolbar no-print">
    <a class="btn btn--ghost btn--sm" href="<?= e($retourUrl) ?>">← Retour</a>
    <div class="receipt-toolbar__actions">
        <form method="post" action="<?= e(url('recu.php?ref=' . rawurlencode($reference))) ?>" class="receipt-toolbar__form">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="envoyer_email">
            <button type="submit" class="btn btn--ghost btn--sm">✉ Recevoir la facture par e-mail</button>
        </form>
        <button type="button" class="btn btn--primary btn--sm" onclick="window.print()">🖨 Imprimer / Enregistrer en PDF</button>
    </div>
    <?php if (!empty($paiement['email_envoye_le'])): ?>
        <span class="receipt-toolbar__note">Dernière facture envoyée par e-mail le <?= e(date_fr($paiement['email_envoye_le'], true)) ?> à <?= e($candidat['email']) ?>.</span>
    <?php else: ?>
        <span class="receipt-toolbar__note">Votre facture est envoyée automatiquement par e-mail à la confirmation du paiement.</span>
    <?php endif; ?>
</div>

<article class="receipt">
    <header class="receipt__header">
        <div class="receipt__brand">
            <img src="<?= e(asset('assets/img/logo.svg')) ?>" width="52" height="52" alt="">
            <div>
                <strong>Campus France<em>Pay</em></strong>
                <span>Plateforme de paiement des frais d'inscription Campus France Bénin</span>
            </div>
        </div>
        <div class="receipt__title">
            <span>Facture / Reçu de paiement</span>
            <strong><?= e($paiement['recu_numero']) ?></strong>
            <span class="badge badge--success">Payé</span>
        </div>
    </header>

    <section class="receipt__infos">
        <div>
            <h3>Candidat</h3>
            <dl>
                <div><dt>Nom complet</dt><dd><?= e($candidat['prenom'] . ' ' . $candidat['nom']) ?></dd></div>
                <div><dt>Email</dt><dd><?= e($candidat['email']) ?></dd></div>
                <div><dt>Téléphone</dt><dd><?= e(format_telephone((string) $candidat['telephone'])) ?></dd></div>
                <div><dt>N° de dossier</dt><dd><strong><?= e($candidat['numero_dossier']) ?></strong></dd></div>
            </dl>
        </div>
        <div>
            <h3>Paiement</h3>
            <dl>
                <div><dt>Référence</dt><dd><code><?= e($paiement['reference']) ?></code></dd></div>
                <div><dt>Date du paiement</dt><dd><?= e(date_fr($paiement['paye_le'], true)) ?></dd></div>
                <div><dt>Moyen de paiement</dt><dd>Mobile Money<?= !empty($paiement['operateur']) ? ' — ' . e($paiement['operateur']) : '' ?></dd></div>
                <div><dt>Transaction</dt><dd><code><?= e((string) $paiement['transaction_id']) ?></code></dd></div>
            </dl>
        </div>
    </section>

    <table class="receipt__table">
        <thead>
            <tr>
                <th>Désignation</th>
                <th class="text-right">Montant</th>
            </tr>
        </thead>
        <tbody>
            <tr>
                <td>
                    <strong>Frais d'inscription Campus France Bénin</strong>
                    <span><?= e($paiement['description']) ?></span>
                </td>
                <td class="text-right"><?= e(format_fcfa($detail['frais'], $devise)) ?></td>
            </tr>
            <?php if ($detail['traitement'] > 0): ?>
                <tr>
                    <td>
                        <strong>Frais de traitement</strong>
                        <span>Frais de traitement de l'inscription en ligne</span>
                    </td>
                    <td class="text-right"><?= e(format_fcfa($detail['traitement'], $devise)) ?></td>
                </tr>
            <?php endif; ?>
            <tr class="receipt__total">
                <td>Total réglé</td>
                <td class="text-right"><?= e(format_fcfa($montant, $devise)) ?></td>
            </tr>
        </tbody>
    </table>

    <p class="receipt__words">
        Arrêtée la présente facture à la somme de : <strong><?= e(montant_en_lettres($montant, $devise)) ?></strong>.
    </p>

    <footer class="receipt__footer">
        <div class="receipt__mention">
            <p>La présente facture / reçu atteste du règlement en ligne des frais d'inscription au titre de la <strong><?= e($campagne) ?></strong>.</p>
            <p>Paiement traité de manière sécurisée par <strong>FedaPay</strong> via Mobile Money.</p>
        </div>
        <div class="receipt__signature">
            <span>Fait à Cotonou, le <?= e(date_fr($paiement['paye_le'])) ?></span>
            <div class="receipt__stamp">
                <strong>Service des paiements</strong>
                <span>Campus France Pay</span>
            </div>
        </div>
    </footer>
</article>

<?php render_footer('print'); ?>
