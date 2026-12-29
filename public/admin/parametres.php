<?php

declare(strict_types=1);

require __DIR__ . '/../../src/bootstrap.php';

use CampusFrancePay\Auth;
use CampusFrancePay\Csrf;
use CampusFrancePay\Settings;

Auth::requireAdmin();

$errors = [];

// --- Envoi d'un e-mail de test (vérification de la configuration SMTP) ------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'test_email') {
    Csrf::verifyOrFail('admin/parametres.php');

    $destinataire = trim((string) ($_POST['email_test'] ?? ''));
    if (!filter_var($destinataire, FILTER_VALIDATE_EMAIL)) {
        flash('error', 'Veuillez saisir une adresse e-mail de test valide.');
    } else {
        try {
            \CampusFrancePay\Mailer::envoyer(
                $destinataire,
                'Test',
                "Test d'envoi — Campus France Pay",
                "<p>Ceci est un e-mail de test envoyé depuis <strong>Campus France Pay</strong>.</p>"
                . "<p>Si vous recevez ce message, la configuration d'envoi des factures par e-mail fonctionne.</p>",
                "Ceci est un e-mail de test envoyé depuis Campus France Pay.\n"
                . "Si vous recevez ce message, la configuration d'envoi des factures par e-mail fonctionne."
            );
            if (\CampusFrancePay\Mailer::mode() === 'log') {
                flash('info', 'E-mail de test enregistré dans le journal local (storage/mails) pour ' . $destinataire . '. Aucun e-mail réel n\'a été expédié : configurez MAIL_MAILER=smtp pour un envoi réel.');
            } else {
                flash('success', 'E-mail de test envoyé à ' . $destinataire . ' (mode : ' . \CampusFrancePay\Mailer::mode() . ').');
            }
        } catch (Throwable $e) {
            error_log('[Campus France Pay] Test e-mail : ' . $e->getMessage());
            flash('error', "L'envoi de l'e-mail de test a échoué : " . $e->getMessage());
        }
    }

    redirect('admin/parametres.php');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    Csrf::verifyOrFail('admin/parametres.php');

    $montant = filter_var($_POST['frais_montant'] ?? null, FILTER_VALIDATE_INT, [
        'options' => ['min_range' => 100, 'max_range' => 10000000],
    ]);
    $traitement = filter_var($_POST['frais_traitement'] ?? null, FILTER_VALIDATE_INT, [
        'options' => ['min_range' => 0, 'max_range' => 1000000],
    ]);
    $campagne = trim((string) ($_POST['campagne'] ?? ''));
    $libelle = trim((string) ($_POST['libelle_frais'] ?? ''));

    if ($montant === false) {
        $errors[] = "Le montant des frais d'inscription doit être un nombre entier compris entre 100 et 10 000 000 FCFA.";
    }
    if ($traitement === false) {
        $errors[] = 'Les frais de traitement doivent être un nombre entier compris entre 0 et 1 000 000 FCFA.';
    }
    if (mb_strlen($campagne) < 3 || mb_strlen($campagne) > 100) {
        $errors[] = 'La campagne doit contenir entre 3 et 100 caractères.';
    }
    if (mb_strlen($libelle) < 3 || mb_strlen($libelle) > 120) {
        $errors[] = 'Le libellé des frais doit contenir entre 3 et 120 caractères.';
    }

    if ($errors === []) {
        Settings::set('frais_montant', (string) $montant);
        Settings::set('frais_traitement', (string) $traitement);
        Settings::set('frais_devise', 'XOF');
        Settings::set('campagne', $campagne);
        Settings::set('libelle_frais', $libelle);

        flash('success', 'Les paramètres ont été enregistrés. Les nouveaux montants s\'appliquent aux prochains paiements.');
        redirect('admin/parametres.php');
    }
}

$fraisMontant = Settings::montant();
$fraisTraitement = Settings::traitement();
$totalFrais = Settings::total();
$devise = Settings::devise();
$campagne = Settings::campagne();
$libelle = Settings::libelleFrais();
$afficherMontant = (string) ($_POST['frais_montant'] ?? $fraisMontant);
$afficherTraitement = (string) ($_POST['frais_traitement'] ?? $fraisTraitement);

$modeActuel = mode_local() ? 'local' : 'fedapay';
$fedapayEnv = (string) env('FEDAPAY_ENVIRONMENT', 'sandbox');
$cleConfiguree = (string) env('FEDAPAY_API_KEY', '') !== '';
$secretWebhook = (string) env('FEDAPAY_WEBHOOK_SECRET', '') !== '';
$mailMode = \CampusFrancePay\Mailer::mode();
$mailFrom = \CampusFrancePay\Mailer::fromAddress();
$mailModeLabel = match ($mailMode) {
    'smtp' => 'SMTP (envoi réel)',
    'mail' => 'Fonction mail()',
    default => 'Journal local (non expédié)',
};

render_header('Paramètres', 'admin', 'parametres');
?>

<div class="admin-grid">
    <section class="card admin-col-2">
        <div class="card__head">
            <div>
                <h2>Tarifs de l'inscription</h2>
                <p class="card__sub">Le montant total réglé par le candidat est la somme des frais d'inscription et des frais de traitement. Ces informations sont affichées aux candidats et utilisées pour les nouveaux paiements.</p>
            </div>
        </div>

        <?php if ($errors !== []): ?>
            <div class="form-alert" role="alert">
                <ul>
                    <?php foreach ($errors as $error): ?>
                        <li><?= e($error) ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <form method="post" action="<?= e(url('admin/parametres.php')) ?>" class="form-grid" novalidate>
            <?= csrf_field() ?>

            <div class="field">
                <label for="frais_montant">Frais d'inscription (<?= e(devise_affichage($devise)) ?>)</label>
                <input type="number" id="frais_montant" name="frais_montant" value="<?= e((string) (int) $afficherMontant) ?>" min="100" max="10000000" step="1" required>
                <p class="field__hint">Part principale du paiement. Montant actuel : <strong><?= e(format_fcfa($fraisMontant, $devise)) ?></strong>.</p>
            </div>

            <div class="field">
                <label for="frais_traitement">Frais de traitement (<?= e(devise_affichage($devise)) ?>)</label>
                <input type="number" id="frais_traitement" name="frais_traitement" value="<?= e((string) (int) $afficherTraitement) ?>" min="0" max="1000000" step="1" required>
                <p class="field__hint">Frais de traitement de l'inscription en ligne. Montant actuel : <strong><?= e(format_fcfa($fraisTraitement, $devise)) ?></strong>.</p>
            </div>

            <div class="field field--full">
                <div class="notice notice--info" style="margin-top: 0;">
                    <strong>Montant total facturé au candidat : <?= e(format_fcfa($totalFrais, $devise)) ?></strong>
                    (<?= e(format_fcfa($fraisMontant, $devise)) ?> de frais d'inscription + <?= e(format_fcfa($fraisTraitement, $devise)) ?> de frais de traitement). Devise : FCFA, non modifiable.
                </div>
            </div>

            <div class="field">
                <label for="campagne">Campagne / année académique</label>
                <input type="text" id="campagne" name="campagne" value="<?= e((string) ($_POST['campagne'] ?? $campagne)) ?>" maxlength="100" required>
            </div>

            <div class="field field--full">
                <label for="libelle_frais">Libellé des frais</label>
                <input type="text" id="libelle_frais" name="libelle_frais" value="<?= e((string) ($_POST['libelle_frais'] ?? $libelle)) ?>" maxlength="120" required>
                <p class="field__hint">Exemple : « Frais d'inscription Campus France Bénin ».</p>
            </div>

            <div class="field--full">
                <button type="submit" class="btn btn--primary">Enregistrer les paramètres</button>
            </div>
        </form>
    </section>

    <section class="card">
        <div class="card__head">
            <h2>Configuration du paiement</h2>
        </div>
        <ul class="config-list">
            <li>
                <span>Mode de paiement</span>
                <?php if ($modeActuel === 'fedapay'): ?>
                    <span class="badge badge--success">FedaPay (réel)</span>
                <?php else: ?>
                    <span class="badge badge--warning">Mode local (sans débit réel)</span>
                <?php endif; ?>
            </li>
            <li>
                <span>Environnement FedaPay</span>
                <strong><?= e($fedapayEnv === 'live' ? 'Live (production)' : 'Sandbox (tests)') ?></strong>
            </li>
            <li>
                <span>Clé API FedaPay</span>
                <?php if ($cleConfiguree): ?>
                    <span class="badge badge--success">Configurée</span>
                <?php else: ?>
                    <span class="badge badge--danger">Manquante</span>
                <?php endif; ?>
            </li>
            <li>
                <span>Secret webhook</span>
                <?php if ($secretWebhook): ?>
                    <span class="badge badge--success">Configuré</span>
                <?php else: ?>
                    <span class="badge badge--muted">Non configuré</span>
                <?php endif; ?>
            </li>
            <li>
                <span>Envoi des factures par e-mail</span>
                <span class="badge <?= $mailMode === 'log' ? 'badge--muted' : 'badge--success' ?>"><?= e($mailModeLabel) ?></span>
            </li>
            <li>
                <span>Expéditeur des e-mails</span>
                <strong><?= e($mailFrom) ?></strong>
            </li>
        </ul>

        <hr class="sep">

        <?php if ($mailMode === 'log'): ?>
            <div class="notice notice--warning" style="margin-top: 0;">
                <strong>Les factures ne partent pas réellement.</strong>
                Le mode <code>log</code> enregistre uniquement les e-mails dans <code>storage/mails/</code>.
                Pour que les candidats reçoivent leur facture dans leur boîte de réception, configurez un serveur SMTP
                (<code>MAIL_MAILER=smtp</code>, <code>MAIL_HOST</code>, <code>MAIL_USERNAME</code>, <code>MAIL_PASSWORD</code>,
                <code>MAIL_FROM_ADDRESS</code>) puis envoyez un e-mail de test ci-dessous.
            </div>
        <?php endif; ?>

        <p class="card__text">Vérifier l'envoi réel des factures :</p>
        <form method="post" action="<?= e(url('admin/parametres.php')) ?>" class="toolbar__search" style="margin-bottom: 1rem;">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="test_email">
            <input type="email" name="email_test" placeholder="adresse@exemple.com" aria-label="Adresse e-mail de test" required>
            <button type="submit" class="btn btn--ghost btn--sm">Envoyer un e-mail de test</button>
        </form>

        <hr class="sep">

        <p class="card__text">En production, renseignez dans le fichier <code>.env</code> :</p>
        <pre class="code-block">PAYMENT_MODE=fedapay
FEDAPAY_ENVIRONMENT=live
FEDAPAY_API_KEY=sk_live_...
FEDAPAY_WEBHOOK_SECRET=wh_live_...

MAIL_MAILER=smtp
MAIL_HOST=smtp.votre-domaine.tld
MAIL_PORT=587
MAIL_USERNAME=no-reply@votre-domaine.tld
MAIL_PASSWORD=...
MAIL_ENCRYPTION=tls
MAIL_FROM_ADDRESS=no-reply@votre-domaine.tld</pre>
        <p class="card__text">Puis configurez les URL suivantes dans votre tableau de bord FedaPay :</p>
        <ul class="url-list">
            <li><span>Callback</span><code><?= e(url('callback.php')) ?></code></li>
            <li><span>Webhook</span><code><?= e(url('webhook.php')) ?></code></li>
        </ul>
    </section>
</div>

<?php render_footer('admin'); ?>
