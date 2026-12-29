<?php

declare(strict_types=1);

require __DIR__ . '/../src/bootstrap.php';

use CampusFrancePay\Auth;
use CampusFrancePay\Csrf;
use CampusFrancePay\Database;
use CampusFrancePay\PasswordPolicy;
use CampusFrancePay\Settings;

Auth::guestOnly();

$errors = [];
$old = get_old();
$values = [
    'nom'            => (string) ($old['nom'] ?? ''),
    'prenom'         => (string) ($old['prenom'] ?? ''),
    'email'          => (string) ($old['email'] ?? ''),
    'telephone'      => (string) ($old['telephone'] ?? ''),
    'numero_dossier' => (string) ($old['numero_dossier'] ?? ''),
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    Csrf::verifyOrFail('inscription.php');

    $values['nom']            = trim((string) ($_POST['nom'] ?? ''));
    $values['prenom']         = trim((string) ($_POST['prenom'] ?? ''));
    $values['email']          = mb_strtolower(trim((string) ($_POST['email'] ?? '')));
    $values['telephone']      = trim((string) ($_POST['telephone'] ?? ''));
    $values['numero_dossier'] = mb_strtoupper(trim((string) ($_POST['numero_dossier'] ?? '')));

    $motDePasse   = (string) ($_POST['mot_de_passe'] ?? '');
    $confirmation = (string) ($_POST['mot_de_passe_confirmation'] ?? '');
    $conditions   = isset($_POST['conditions']);

    // --- Validation ---------------------------------------------------------
    if (!preg_match("/^[\\p{L}\\s'’-]{2,80}$/u", $values['nom'])) {
        $errors['nom'] = 'Veuillez saisir votre nom (2 à 80 lettres).';
    }
    if (!preg_match("/^[\\p{L}\\s'’-]{2,80}$/u", $values['prenom'])) {
        $errors['prenom'] = 'Veuillez saisir votre prénom (2 à 80 lettres).';
    }
    if (!filter_var($values['email'], FILTER_VALIDATE_EMAIL) || mb_strlen($values['email']) > 190) {
        $errors['email'] = 'Veuillez saisir une adresse email valide.';
    }

    $telephoneNormalise = normaliser_telephone($values['telephone']);
    if (!telephone_valide($telephoneNormalise)) {
        $errors['telephone'] = 'Numéro béninois invalide (8 à 10 chiffres, ex. 01 97 00 00 00).';
    }

    if (!preg_match('#^[A-Z0-9][A-Z0-9/-]{3,29}$#', $values['numero_dossier'])) {
        $errors['numero_dossier'] = 'Numéro de dossier invalide (ex. BJ-2026-04821).';
    }

    if (strlen($motDePasse) < 8) {
        $errors['mot_de_passe'] = 'Le mot de passe doit contenir au moins 8 caractères.';
    } elseif ($motDePasse !== $confirmation) {
        $errors['mot_de_passe_confirmation'] = 'Les deux mots de passe ne correspondent pas.';
    } elseif (PasswordPolicy::dejaUtilise($motDePasse)) {
        $errors['mot_de_passe'] = 'Ce mot de passe a déjà été utilisé. Choisissez un mot de passe différent.';
    }

    if (!$conditions) {
        $errors['conditions'] = "Vous devez accepter les conditions d'utilisation.";
    }

    $pdo = Database::pdo();

    if (!isset($errors['email'])) {
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM utilisateurs WHERE email = ?');
        $stmt->execute([$values['email']]);
        if ((int) $stmt->fetchColumn() > 0) {
            $errors['email'] = 'Cette adresse email est déjà utilisée. Connectez-vous plutôt.';
        }
    }

    if (!isset($errors['numero_dossier'])) {
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM utilisateurs WHERE numero_dossier = ?');
        $stmt->execute([$values['numero_dossier']]);
        if ((int) $stmt->fetchColumn() > 0) {
            $errors['numero_dossier'] = 'Ce numéro de dossier est déjà enregistré.';
        }
    }

    // --- Enregistrement -----------------------------------------------------
    if ($errors === []) {
        try {
            $pdo->beginTransaction();

            $stmt = $pdo->prepare(
                'INSERT INTO utilisateurs (nom, prenom, email, telephone, numero_dossier, mot_de_passe, role)
                 VALUES (?, ?, ?, ?, ?, ?, ?)'
            );
            $stmt->execute([
                $values['nom'],
                $values['prenom'],
                $values['email'],
                $telephoneNormalise,
                $values['numero_dossier'],
                password_hash($motDePasse, PASSWORD_DEFAULT),
                'candidat',
            ]);

            $userId = (int) $pdo->lastInsertId();

            // Un mot de passe ne peut jamais être réutilisé (même par un autre compte)
            PasswordPolicy::reserver($motDePasse, $userId);

            $stmt = $pdo->prepare('SELECT * FROM utilisateurs WHERE id = ?');
            $stmt->execute([$userId]);
            $user = $stmt->fetch();

            $pdo->commit();

            Auth::login($user);
            flash('success', 'Bienvenue ' . $values['prenom'] . ' ! Votre compte a bien été créé. Vous pouvez maintenant régler vos frais d\'inscription.');
            redirect('tableau-de-bord.php');
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('[Campus France Pay] Inscription : ' . $e->getMessage());
            if ($e instanceof RuntimeException && str_contains($e->getMessage(), 'déjà été utilisé')) {
                $errors['mot_de_passe'] = $e->getMessage();
            } else {
                $errors['general'] = "Une erreur est survenue lors de la création du compte. Merci de réessayer.";
            }
        }
    }
}

$montant = Settings::montant();
$traitement = Settings::traitement();
$devise = Settings::devise();
$campagne = Settings::campagne();
$frais = format_fcfa($montant, $devise);
$fraisTraitement = format_fcfa($traitement, $devise);
$total = format_fcfa($montant + $traitement, $devise);

render_header('Créer mon compte', 'app');
?>

<div class="container">
    <div class="auth">
        <aside class="auth__aside">
            <div>
                <span class="eyebrow eyebrow--light">Campus France Bénin</span>
                <h2>Vos frais d'inscription réglés en quelques minutes.</h2>
                <p>Créez votre espace candidat pour payer <strong><?= e($total) ?></strong> par Mobile Money et recevoir votre facture par e-mail.</p>
            </div>
            <ul class="auth__list">
                <li><span class="check-dot check-dot--gold" aria-hidden="true">✓</span> Paiement 100&nbsp;% Mobile Money via FedaPay</li>
                <li><span class="check-dot check-dot--gold" aria-hidden="true">✓</span> Facture envoyée par e-mail et imprimable</li>
                <li><span class="check-dot check-dot--gold" aria-hidden="true">✓</span> Suivi de vos paiements en temps réel</li>
            </ul>
            <div class="auth__note">
                <strong><?= e($campagne) ?></strong>
                <span>Frais d'inscription : <?= e($total) ?></span>
                <span>dont <?= e($frais) ?> + <?= e($fraisTraitement) ?> de traitement</span>
            </div>
        </aside>

        <section class="auth__form">
            <div class="auth__head">
                <h1>Créer mon compte</h1>
                <p>Déjà inscrit&nbsp;? <a href="<?= e(url('connexion.php')) ?>">Connectez-vous</a></p>
            </div>

            <?php if ($errors !== []): ?>
                <div class="form-alert" role="alert">
                    <strong>Merci de corriger les points suivants :</strong>
                    <ul>
                        <?php foreach ($errors as $error): ?>
                            <li><?= e($error) ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>

            <form method="post" action="<?= e(url('inscription.php')) ?>" novalidate>
                <?= csrf_field() ?>

                <div class="form-row">
                    <div class="field">
                        <label for="prenom">Prénom</label>
                        <input type="text" id="prenom" name="prenom" value="<?= e($values['prenom']) ?>" placeholder="Ex. Aïcha" autocomplete="given-name" required class="<?= isset($errors['prenom']) ? 'is-invalid' : '' ?>">
                        <?php if (isset($errors['prenom'])): ?><p class="field__error"><?= e($errors['prenom']) ?></p><?php endif; ?>
                    </div>
                    <div class="field">
                        <label for="nom">Nom</label>
                        <input type="text" id="nom" name="nom" value="<?= e($values['nom']) ?>" placeholder="Ex. HOUNKPATIN" autocomplete="family-name" required class="<?= isset($errors['nom']) ? 'is-invalid' : '' ?>">
                        <?php if (isset($errors['nom'])): ?><p class="field__error"><?= e($errors['nom']) ?></p><?php endif; ?>
                    </div>
                </div>

                <div class="field">
                    <label for="email">Adresse email</label>
                    <input type="email" id="email" name="email" value="<?= e($values['email']) ?>" placeholder="vous@exemple.com" autocomplete="email" required class="<?= isset($errors['email']) ? 'is-invalid' : '' ?>">
                    <?php if (isset($errors['email'])): ?><p class="field__error"><?= e($errors['email']) ?></p><?php endif; ?>
                </div>

                <div class="form-row">
                    <div class="field">
                        <label for="telephone">Téléphone (Mobile Money)</label>
                        <div class="input-prefix">
                            <span>+229</span>
                            <input type="tel" id="telephone" name="telephone" value="<?= e($values['telephone']) ?>" placeholder="01 97 00 00 00" autocomplete="tel" inputmode="tel" required class="<?= isset($errors['telephone']) ? 'is-invalid' : '' ?>">
                        </div>
                        <?php if (isset($errors['telephone'])): ?><p class="field__error"><?= e($errors['telephone']) ?></p><?php endif; ?>
                    </div>
                    <div class="field">
                        <label for="numero_dossier">Numéro de dossier Campus France</label>
                        <input type="text" id="numero_dossier" name="numero_dossier" value="<?= e($values['numero_dossier']) ?>" placeholder="BJ-2026-04821" required class="<?= isset($errors['numero_dossier']) ? 'is-invalid' : '' ?>">
                        <?php if (isset($errors['numero_dossier'])): ?><p class="field__error"><?= e($errors['numero_dossier']) ?></p><?php endif; ?>
                    </div>
                </div>

                <div class="form-row">
                    <div class="field">
                        <label for="mot_de_passe">Mot de passe</label>
                        <input type="password" id="mot_de_passe" name="mot_de_passe" placeholder="8 caractères minimum" autocomplete="new-password" minlength="8" required class="<?= isset($errors['mot_de_passe']) ? 'is-invalid' : '' ?>">
                        <?php if (isset($errors['mot_de_passe'])): ?><p class="field__error"><?= e($errors['mot_de_passe']) ?></p><?php else: ?><p class="field__hint">Au moins 8 caractères. Un mot de passe déjà utilisé ne peut pas être réutilisé.</p><?php endif; ?>
                    </div>
                    <div class="field">
                        <label for="mot_de_passe_confirmation">Confirmer le mot de passe</label>
                        <input type="password" id="mot_de_passe_confirmation" name="mot_de_passe_confirmation" placeholder="Ressaisissez le mot de passe" autocomplete="new-password" minlength="8" required class="<?= isset($errors['mot_de_passe_confirmation']) ? 'is-invalid' : '' ?>">
                        <?php if (isset($errors['mot_de_passe_confirmation'])): ?><p class="field__error"><?= e($errors['mot_de_passe_confirmation']) ?></p><?php endif; ?>
                    </div>
                </div>

                <div class="checkbox">
                    <input type="checkbox" id="conditions" name="conditions" value="1" <?= isset($_POST['conditions']) ? 'checked' : '' ?> required>
                    <label for="conditions">
                        J'accepte que mes informations soient utilisées pour le traitement de mon inscription et de mon paiement.
                        <?php if (isset($errors['conditions'])): ?><span class="field__error"><?= e($errors['conditions']) ?></span><?php endif; ?>
                    </label>
                </div>

                <button type="submit" class="btn btn--primary btn--lg btn--block">Créer mon compte</button>
            </form>

            <p class="auth__foot">
                Une question&nbsp;? <a href="<?= e(url('index.php#faq')) ?>">Consultez la FAQ</a>
            </p>
        </section>
    </div>
</div>

<?php render_footer('app'); ?>
