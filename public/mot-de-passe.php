<?php

declare(strict_types=1);

require __DIR__ . '/../src/bootstrap.php';

use CampusFrancePay\Auth;
use CampusFrancePay\Csrf;
use CampusFrancePay\Database;
use CampusFrancePay\PasswordPolicy;

Auth::requireLogin();

$user = Auth::user();
$errors = [];
$retour = Auth::isAdmin() ? 'admin/index.php' : 'tableau-de-bord.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    Csrf::verifyOrFail('mot-de-passe.php');

    $actuel = (string) ($_POST['mot_de_passe_actuel'] ?? '');
    $nouveau = (string) ($_POST['nouveau_mot_de_passe'] ?? '');
    $confirmation = (string) ($_POST['nouveau_mot_de_passe_confirmation'] ?? '');

    if ($actuel === '' || !password_verify($actuel, (string) $user['mot_de_passe'])) {
        $errors['mot_de_passe_actuel'] = 'Le mot de passe actuel est incorrect.';
    }

    if (strlen($nouveau) < 8) {
        $errors['nouveau_mot_de_passe'] = 'Le nouveau mot de passe doit contenir au moins 8 caractères.';
    } elseif ($nouveau !== $confirmation) {
        $errors['nouveau_mot_de_passe_confirmation'] = 'Les deux mots de passe ne correspondent pas.';
    } elseif (password_verify($nouveau, (string) $user['mot_de_passe'])) {
        $errors['nouveau_mot_de_passe'] = "Le nouveau mot de passe doit être différent de l'actuel.";
    } elseif (PasswordPolicy::dejaUtilise($nouveau)) {
        $errors['nouveau_mot_de_passe'] = 'Ce mot de passe a déjà été utilisé. Choisissez un mot de passe différent.';
    }

    if ($errors === []) {
        $pdo = Database::pdo();

        try {
            $pdo->beginTransaction();

            // On enregistre aussi le mot de passe actuel s'il n'était pas encore référencé
            PasswordPolicy::memoriser($actuel, (int) $user['id']);
            PasswordPolicy::reserver($nouveau, (int) $user['id']);

            $stmt = $pdo->prepare('UPDATE utilisateurs SET mot_de_passe = ? WHERE id = ?');
            $stmt->execute([password_hash($nouveau, PASSWORD_DEFAULT), (int) $user['id']]);

            $pdo->commit();

            flash('success', 'Votre mot de passe a bien été modifié.');
            redirect($retour);
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('[Campus France Pay] Changement mot de passe : ' . $e->getMessage());
            if ($e instanceof RuntimeException && str_contains($e->getMessage(), 'déjà été utilisé')) {
                $errors['nouveau_mot_de_passe'] = $e->getMessage();
            } else {
                $errors['general'] = 'Impossible de modifier le mot de passe pour le moment. Merci de réessayer.';
            }
        }
    }
}

$isAdmin = Auth::isAdmin();
render_header('Mon mot de passe', $isAdmin ? 'admin' : 'app');
?>

<div class="<?= $isAdmin ? '' : 'container dashboard' ?>">
    <div class="page-heading">
        <div>
            <span class="section__eyebrow">Sécurité du compte</span>
            <h1>Changer mon mot de passe</h1>
            <p>Un mot de passe ne peut jamais être réutilisé, ni sur ce compte ni sur un autre compte.</p>
        </div>
        <a class="btn btn--ghost btn--sm" href="<?= e(url($retour)) ?>">← Retour</a>
    </div>

    <section class="card" style="max-width: 640px; min-width: 0;">
        <?php if (isset($errors['general'])): ?>
            <div class="form-alert" role="alert"><?= e($errors['general']) ?></div>
        <?php endif; ?>

        <form method="post" action="<?= e(url('mot-de-passe.php')) ?>" novalidate>
            <?= csrf_field() ?>

            <div class="field">
                <label for="mot_de_passe_actuel">Mot de passe actuel</label>
                <input type="password" id="mot_de_passe_actuel" name="mot_de_passe_actuel" autocomplete="current-password" required class="<?= isset($errors['mot_de_passe_actuel']) ? 'is-invalid' : '' ?>">
                <?php if (isset($errors['mot_de_passe_actuel'])): ?><p class="field__error"><?= e($errors['mot_de_passe_actuel']) ?></p><?php endif; ?>
            </div>

            <div class="field">
                <label for="nouveau_mot_de_passe">Nouveau mot de passe</label>
                <input type="password" id="nouveau_mot_de_passe" name="nouveau_mot_de_passe" autocomplete="new-password" minlength="8" required class="<?= isset($errors['nouveau_mot_de_passe']) ? 'is-invalid' : '' ?>">
                <?php if (isset($errors['nouveau_mot_de_passe'])): ?>
                    <p class="field__error"><?= e($errors['nouveau_mot_de_passe']) ?></p>
                <?php else: ?>
                    <p class="field__hint">Au moins 8 caractères, différent de l'actuel et jamais utilisé auparavant.</p>
                <?php endif; ?>
            </div>

            <div class="field">
                <label for="nouveau_mot_de_passe_confirmation">Confirmer le nouveau mot de passe</label>
                <input type="password" id="nouveau_mot_de_passe_confirmation" name="nouveau_mot_de_passe_confirmation" autocomplete="new-password" minlength="8" required class="<?= isset($errors['nouveau_mot_de_passe_confirmation']) ? 'is-invalid' : '' ?>">
                <?php if (isset($errors['nouveau_mot_de_passe_confirmation'])): ?><p class="field__error"><?= e($errors['nouveau_mot_de_passe_confirmation']) ?></p><?php endif; ?>
            </div>

            <button type="submit" class="btn btn--primary">Enregistrer le nouveau mot de passe</button>
        </form>
    </section>
</div>

<?php render_footer($isAdmin ? 'admin' : 'app'); ?>
