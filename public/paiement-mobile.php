<?php

declare(strict_types=1);

require __DIR__ . '/../src/bootstrap.php';

use CampusFrancePay\Auth;
use CampusFrancePay\Csrf;
use CampusFrancePay\Payment\PaymentService;

if (!mode_local()) {
    redirect('index.php');
}

Auth::requireCandidat();

$user = Auth::user();
$service = new PaymentService();

$reference = (string) ($_POST['reference'] ?? $_GET['ref'] ?? '');
$token = (string) ($_POST['token'] ?? $_GET['token'] ?? '');

$tokenAttendu = hash_hmac('sha256', $reference, (string) env('APP_SECRET', 'secret'));

if ($reference === '' || !hash_equals($tokenAttendu, $token)) {
    flash('error', 'Lien de paiement invalide ou expiré.');
    redirect('tableau-de-bord.php');
}

$paiement = $service->trouverParReference($reference);

if ($paiement === null || (int) $paiement['utilisateur_id'] !== (int) $user['id']) {
    flash('error', 'Paiement introuvable.');
    redirect('tableau-de-bord.php');
}

if ($paiement['statut'] === 'approuve') {
    redirect('recu.php?ref=' . rawurlencode($reference));
}

if ($paiement['statut'] !== 'en_attente') {
    flash('info', 'Cette tentative de paiement n\'est plus valide. Vous pouvez en lancer une nouvelle.');
    redirect('tableau-de-bord.php');
}

$operateurs = [
    'mtn'     => 'MTN Mobile Money',
    'moov'    => 'Moov Money',
    'celtiis' => 'Celtiis Cash',
    'coris'   => 'Coris Money',
    'bmo'     => 'BMO',
];

$erreurs = [];
$operateurChoisi = (string) ($_POST['operateur'] ?? 'mtn');
$telephone = (string) ($_POST['telephone'] ?? format_telephone_local((string) $user['telephone']));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    Csrf::verifyOrFail('tableau-de-bord.php');
    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'annuler') {
        $service->appliquerStatut($paiement, 'annule', null, ['mode' => 'mobile_money', 'annule_le' => date('c')]);
        flash('warning', 'Paiement annulé. Aucun montant n\'a été débité.');
        redirect('tableau-de-bord.php');
    }

    if ($action === 'succes') {
        if (!array_key_exists($operateurChoisi, $operateurs)) {
            $erreurs[] = 'Veuillez choisir un opérateur Mobile Money.';
        }
        if (!telephone_valide(normaliser_telephone($telephone))) {
            $erreurs[] = 'Veuillez saisir un numéro Mobile Money valide (8 à 10 chiffres).';
        }

        if ($erreurs === []) {
            $service->confirmerPaiementLocal($paiement, $operateurs[$operateurChoisi]);
            flash('success', 'Paiement confirmé ! Votre reçu est disponible.');
            redirect('recu.php?ref=' . rawurlencode($reference));
        }
    }
}

$campagne = \CampusFrancePay\Settings::campagne();
$detail = detail_montants_paiement($paiement);

render_header('Paiement Mobile Money', 'app');
?>

<div class="container checkout-page">
    <div class="checkout">
        <div class="checkout__merchant">
            <a class="brand brand--light" href="<?= e(url('tableau-de-bord.php')) ?>">
                <img src="<?= e(asset('assets/img/logo.svg')) ?>" width="40" height="40" alt="">
                <span class="brand__text">Campus France<strong>Pay</strong><small>Bénin</small></span>
            </a>
            <div class="checkout__amount">
                <span>Montant à payer</span>
                <strong><?= e(format_fcfa($detail['total'], $paiement['devise'])) ?></strong>
            </div>
            <div class="checkout__breakdown">
                <div>
                    <span>Frais d'inscription</span>
                    <strong><?= e(format_fcfa($detail['frais'], $paiement['devise'])) ?></strong>
                </div>
                <div>
                    <span>Frais de traitement</span>
                    <strong><?= e(format_fcfa($detail['traitement'], $paiement['devise'])) ?></strong>
                </div>
            </div>
            <dl class="checkout__meta">
                <div><dt>Candidat</dt><dd><?= e($user['prenom'] . ' ' . $user['nom']) ?></dd></div>
                <div><dt>Dossier</dt><dd><?= e($user['numero_dossier']) ?></dd></div>
                <div><dt>Référence</dt><dd><code><?= e($paiement['reference']) ?></code></dd></div>
                <div><dt>Objet</dt><dd><?= e($campagne) ?> — frais d'inscription</dd></div>
            </dl>
            <p class="checkout__secure">🔒 Paiement sécurisé par FedaPay</p>
        </div>

        <div class="checkout__panel">
            <span class="pill pill--secure">Mobile Money</span>
            <h1>Choisissez votre opérateur</h1>
            <p class="checkout__intro">Sélectionnez votre opérateur Mobile Money, saisissez votre numéro puis confirmez le paiement de <?= e(format_fcfa($detail['total'], $paiement['devise'])) ?>.</p>

            <?php if ($erreurs !== []): ?>
                <div class="form-alert" role="alert">
                    <ul>
                        <?php foreach ($erreurs as $erreur): ?>
                            <li><?= e($erreur) ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>

            <form method="post" action="<?= e(url('paiement-mobile.php')) ?>" class="checkout-form">
                <?= csrf_field() ?>
                <input type="hidden" name="reference" value="<?= e($reference) ?>">
                <input type="hidden" name="token" value="<?= e($token) ?>">

                <fieldset class="operator-grid">
                    <legend class="sr-only">Opérateur Mobile Money</legend>
                    <?php foreach ($operateurs as $code => $label): ?>
                        <label class="operator-option operator-option--<?= e($code) ?>">
                            <input type="radio" name="operateur" value="<?= e($code) ?>" <?= $operateurChoisi === $code ? 'checked' : '' ?>>
                            <span class="operator-option__body">
                                <i aria-hidden="true"></i>
                                <span><?= e($label) ?></span>
                                <em>Mobile Money</em>
                            </span>
                        </label>
                    <?php endforeach; ?>
                </fieldset>

                <div class="field">
                    <label for="telephone">Numéro Mobile Money</label>
                    <div class="input-prefix">
                        <span>+229</span>
                        <input type="tel" id="telephone" name="telephone" value="<?= e($telephone) ?>" placeholder="01 97 00 00 00" inputmode="tel" autocomplete="tel" required>
                    </div>
                    <p class="field__hint">Une demande de validation vous sera envoyée sur ce numéro.</p>
                </div>

                <div class="checkout-form__actions">
                    <button type="submit" name="action" value="succes" class="btn btn--primary btn--lg btn--block">
                        Confirmer le paiement de <?= e(format_fcfa($detail['total'], $paiement['devise'])) ?>
                    </button>
                    <button type="submit" name="action" value="annuler" class="btn btn--ghost btn--block" formnovalidate>
                        Annuler le paiement
                    </button>
                </div>
            </form>

            <p class="checkout__foot">
                Paiement traité de manière sécurisée par FedaPay via Mobile Money. Votre facture vous sera envoyée par e-mail dès confirmation.
            </p>
        </div>
    </div>
</div>

<?php render_footer('app'); ?>
