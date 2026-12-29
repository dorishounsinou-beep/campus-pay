<?php
/**
 * @var string $layout
 * @var array<string, mixed>|null $currentUser
 */
$isAdminLayout = $layout === 'admin';
$isPrintLayout = $layout === 'print';
$appName = (string) env('APP_NAME', 'Campus France Pay');
$campagne = \CampusFrancePay\Settings::campagne();
$annee = date('Y');
?>
<?php if ($isAdminLayout): ?>
        </main>
        <footer class="admin-foot">
            <span>&copy; <?= e($annee) ?> <?= e($appName) ?> — <?= e($campagne) ?></span>
            <span><?= mode_local() ? 'Paiement Mobile Money sécurisé' : 'Paiements sécurisés via FedaPay' ?></span>
        </footer>
    </div><!-- /.admin-main -->
    <div class="admin-overlay" data-sidebar-close></div>
</div><!-- /.admin-shell -->

<?php elseif ($isPrintLayout): ?>
    </main>
<?php else: ?>
    </main>

    <footer class="site-footer">
        <div class="container site-footer__grid">
            <div class="site-footer__brand">
                <a class="brand brand--light" href="<?= e(url('index.php')) ?>">
                    <img src="<?= e(asset('assets/img/logo.svg')) ?>" width="40" height="40" alt="">
                    <span class="brand__text">Campus France<strong>Pay</strong><small>Bénin</small></span>
                </a>
                <p>La plateforme de paiement en ligne des frais d'inscription Campus France Bénin, simple, rapide et sécurisée via Mobile Money.</p>
            </div>
            <div class="site-footer__col">
                <h3>Navigation</h3>
                <a href="<?= e(url('index.php')) ?>">Accueil</a>
                <a href="<?= e(url('index.php#comment-ca-marche')) ?>">Comment ça marche</a>
                <a href="<?= e(url('index.php#faq')) ?>">Questions fréquentes</a>
                <?php if ($currentUser === null): ?>
                    <a href="<?= e(url('inscription.php')) ?>">Créer mon compte</a>
                    <a href="<?= e(url('connexion.php')) ?>">Se connecter</a>
                <?php elseif ($currentUser['role'] === 'admin'): ?>
                    <a href="<?= e(url('admin/index.php')) ?>">Administration</a>
                <?php else: ?>
                    <a href="<?= e(url('tableau-de-bord.php')) ?>">Mon tableau de bord</a>
                <?php endif; ?>
            </div>
            <div class="site-footer__col">
                <h3>Paiement</h3>
                <span>Mobile Money (MTN, Moov, Celtiis…)</span>
                <span>Paiement sécurisé par FedaPay</span>
                <span><?= e($campagne) ?></span>
                <span class="site-footer__badge">Paiement sécurisé par FedaPay</span>
            </div>
        </div>
        <div class="container site-footer__bottom">
            <span>&copy; <?= e($annee) ?> <?= e($appName) ?>. Tous droits réservés.</span>
            <span>Paiement sécurisé par FedaPay · Mobile Money (MTN, Moov, Celtiis, Coris, BMO)</span>
        </div>
    </footer>
<?php endif; ?>

<script src="<?= e(asset('assets/js/app.js')) ?>" defer></script>
</body>
</html>
