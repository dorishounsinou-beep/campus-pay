<?php

declare(strict_types=1);

require __DIR__ . '/../src/bootstrap.php';

use CampusFrancePay\Auth;
use CampusFrancePay\Csrf;
use CampusFrancePay\Settings;

Auth::guestOnly();

$error = null;
$email = '';

// Anti brute-force simple : 5 tentatives échouées => blocage 60 secondes
$attempts = (int) ($_SESSION['login_attempts'] ?? 0);
$lockedUntil = (int) ($_SESSION['login_locked_until'] ?? 0);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    Csrf::verifyOrFail('connexion.php');

    $email = mb_strtolower(trim((string) ($_POST['email'] ?? '')));
    $password = (string) ($_POST['mot_de_passe'] ?? '');

    if ($lockedUntil > time()) {
        $error = 'Trop de tentatives échouées. Réessayez dans ' . ($lockedUntil - time()) . ' secondes.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL) || $password === '') {
        $error = 'Veuillez saisir votre email et votre mot de passe.';
    } elseif (Auth::attempt($email, $password)) {
        unset($_SESSION['login_attempts'], $_SESSION['login_locked_until']);
        $user = Auth::user();
        flash('success', 'Content de vous revoir, ' . $user['prenom'] . ' !');
        redirect($user['role'] === 'admin' ? 'admin/index.php' : 'tableau-de-bord.php');
    } else {
        $attempts++;
        if ($attempts >= 5) {
            $_SESSION['login_locked_until'] = time() + 60;
            $_SESSION['login_attempts'] = 0;
            $error = 'Trop de tentatives échouées. Votre connexion est bloquée pendant 60 secondes.';
        } else {
            $_SESSION['login_attempts'] = $attempts;
            $error = 'Email ou mot de passe incorrect.';
        }
    }
}

$frais = format_fcfa(Settings::montant(), Settings::devise());
$fraisTraitement = format_fcfa(Settings::traitement(), Settings::devise());
$total = format_fcfa(Settings::total(), Settings::devise());
$campagne = Settings::campagne();

render_header('Connexion', 'app');
?>

<div class="container">
    <div class="auth auth--login">
        <aside class="auth__aside">
            <div>
                <span class="eyebrow eyebrow--light">Espace candidat</span>
                <h2>Retrouvez votre dossier et réglez vos frais en ligne.</h2>
                <p>Accédez à votre tableau de bord pour régler vos frais d'inscription Campus France Bénin et recevoir votre facture par e-mail.</p>
            </div>
            <ul class="auth__list">
                <li><span class="check-dot check-dot--gold" aria-hidden="true">✓</span> Paiement Mobile Money sécurisé</li>
                <li><span class="check-dot check-dot--gold" aria-hidden="true">✓</span> Facture envoyée par e-mail et imprimable</li>
                <li><span class="check-dot check-dot--gold" aria-hidden="true">✓</span> Historique de vos paiements</li>
            </ul>
            <div class="auth__note">
                <strong><?= e($campagne) ?></strong>
                <span>Frais d'inscription : <?= e($total) ?></span>
                <span>dont <?= e($frais) ?> + <?= e($fraisTraitement) ?> de traitement</span>
            </div>
        </aside>

        <section class="auth__form">
            <div class="auth__head">
                <h1>Connexion</h1>
                <p>Pas encore de compte&nbsp;? <a href="<?= e(url('inscription.php')) ?>">Créez votre compte</a></p>
            </div>

            <?php if ($error !== null): ?>
                <div class="form-alert" role="alert">
                    <strong><?= e($error) ?></strong>
                </div>
            <?php endif; ?>

            <form method="post" action="<?= e(url('connexion.php')) ?>" novalidate>
                <?= csrf_field() ?>

                <div class="field">
                    <label for="email">Adresse email</label>
                    <input type="email" id="email" name="email" value="<?= e($email) ?>" placeholder="vous@exemple.com" autocomplete="email" required autofocus>
                </div>

                <div class="field">
                    <label for="mot_de_passe">Mot de passe</label>
                    <input type="password" id="mot_de_passe" name="mot_de_passe" placeholder="Votre mot de passe" autocomplete="current-password" required>
                </div>

                <button type="submit" class="btn btn--primary btn--lg btn--block">Se connecter</button>
            </form>

            <p class="auth__foot">
                <a href="<?= e(url('index.php')) ?>">← Retour à l'accueil</a>
            </p>
        </section>
    </div>
</div>

<?php render_footer('app'); ?>
