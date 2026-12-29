<?php
/**
 * @var string $pageTitle
 * @var string $layout
 * @var string $active
 * @var array<int, array{type: string, message: string}> $flashes
 * @var array<string, mixed>|null $currentUser
 */
$isAdminLayout = $layout === 'admin';
$isPrintLayout = $layout === 'print';
$appName = (string) env('APP_NAME', 'Campus France Pay');
$campagne = \CampusFrancePay\Settings::campagne();
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#0b1f4b">
    <title><?= e($pageTitle) ?> · <?= e($appName) ?></title>
    <link rel="icon" type="image/svg+xml" href="<?= e(asset('assets/img/favicon.svg')) ?>">
    <link rel="stylesheet" href="<?= e(asset('assets/css/app.css')) ?>">
</head>
<body class="layout-<?= e($layout) ?>">

<?php if ($isAdminLayout): ?>
<div class="admin-shell">
    <aside class="admin-sidebar" id="adminSidebar">
        <a class="brand brand--light" href="<?= e(url('admin/index.php')) ?>">
            <img src="<?= e(asset('assets/img/logo.svg')) ?>" width="40" height="40" alt="">
            <span class="brand__text">Campus France<strong>Pay</strong><small>Campus France</small></span>
        </a>

        <nav class="admin-nav" aria-label="Navigation administration">
            <span class="admin-nav__label">Gestion</span>
            <a class="admin-nav__link<?= $active === 'dashboard' ? ' is-active' : '' ?>" href="<?= e(url('admin/index.php')) ?>">
                <span class="admin-nav__ico">▦</span> Vue d'ensemble
            </a>
            <a class="admin-nav__link<?= $active === 'candidats' ? ' is-active' : '' ?>" href="<?= e(url('admin/candidats.php')) ?>">
                <span class="admin-nav__ico">◉</span> Candidats
            </a>
            <a class="admin-nav__link<?= $active === 'paiements' ? ' is-active' : '' ?>" href="<?= e(url('admin/paiements.php')) ?>">
                <span class="admin-nav__ico">▤</span> Paiements
            </a>
            <a class="admin-nav__link<?= $active === 'verification' ? ' is-active' : '' ?>" href="<?= e(url('admin/verification.php')) ?>">
                <span class="admin-nav__ico">✓</span> Vérification
            </a>
            <span class="admin-nav__label">Configuration</span>
            <a class="admin-nav__link<?= $active === 'parametres' ? ' is-active' : '' ?>" href="<?= e(url('admin/parametres.php')) ?>">
                <span class="admin-nav__ico">⚙</span> Paramètres
            </a>
            <a class="admin-nav__link" href="<?= e(url('mot-de-passe.php')) ?>">
                <span class="admin-nav__ico">🔒</span> Mot de passe
            </a>
            <a class="admin-nav__link" href="<?= e(url('admin/export.php')) ?>">
                <span class="admin-nav__ico">⇩</span> Exporter (CSV)
            </a>
            <span class="admin-nav__label">Site</span>
            <a class="admin-nav__link" href="<?= e(url('index.php')) ?>">
                <span class="admin-nav__ico">↗</span> Voir le site
            </a>
            <a class="admin-nav__link admin-nav__link--danger" href="<?= e(url('deconnexion.php')) ?>">
                <span class="admin-nav__ico">⎋</span> Déconnexion
            </a>
        </nav>

        <div class="admin-sidebar__foot">
            <?php if (mode_local()): ?>
                <span class="pill pill--secure">Mobile Money</span>
            <?php else: ?>
                <span class="pill pill--live">FedaPay actif</span>
            <?php endif; ?>
            <span><?= e($campagne) ?></span>
        </div>
    </aside>

    <div class="admin-main">
        <header class="admin-topbar">
            <button type="button" class="icon-btn admin-menu-btn" data-sidebar-toggle aria-label="Ouvrir le menu">☰</button>
            <div>
                <p class="admin-topbar__eyebrow">Espace Campus France</p>
                <h1 class="admin-topbar__title"><?= e($pageTitle) ?></h1>
            </div>
            <div class="admin-topbar__user">
                <span class="avatar avatar--sm"><?= e(initiales((string) ($currentUser['prenom'] ?? ''), (string) ($currentUser['nom'] ?? ''))) ?></span>
                <div class="admin-topbar__userinfo">
                    <strong><?= e(($currentUser['prenom'] ?? '') . ' ' . ($currentUser['nom'] ?? '')) ?></strong>
                    <small>Administrateur</small>
                </div>
            </div>
        </header>

        <main class="admin-content">
            <div class="admin-flashes flashes-wrap">
                <?php render_flashes($flashes); ?>
            </div>

<?php elseif ($isPrintLayout): ?>
    <main class="print-page">
        <div class="flashes-wrap no-print">
            <?php render_flashes($flashes); ?>
        </div>
<?php else: ?>
    <a class="skip-link" href="#contenu">Aller au contenu</a>

    <header class="site-header">
        <div class="container site-header__inner">
            <a class="brand" href="<?= e(url('index.php')) ?>" aria-label="<?= e($appName) ?> — accueil">
                <img src="<?= e(asset('assets/img/logo.svg')) ?>" width="42" height="42" alt="">
                <span class="brand__text">Campus France<strong>Pay</strong><small>Bénin</small></span>
            </a>

            <button type="button" class="icon-btn nav-toggle" data-nav-toggle aria-label="Ouvrir le menu" aria-expanded="false">
                <span></span><span></span><span></span>
            </button>

            <nav class="site-nav" id="siteNav" aria-label="Navigation principale">
                <?php if ($currentUser === null): ?>
                    <a class="site-nav__link<?= $active === 'accueil' ? ' is-active' : '' ?>" href="<?= e(url('index.php')) ?>">Accueil</a>
                    <a class="site-nav__link" href="<?= e(url('index.php#comment-ca-marche')) ?>">Comment ça marche</a>
                    <a class="site-nav__link" href="<?= e(url('index.php#faq')) ?>">Questions fréquentes</a>
                    <span class="site-nav__sep" aria-hidden="true"></span>
                    <a class="btn btn--ghost btn--sm" href="<?= e(url('connexion.php')) ?>">Se connecter</a>
                    <a class="btn btn--primary btn--sm" href="<?= e(url('inscription.php')) ?>">Créer mon compte</a>
                <?php elseif ($currentUser['role'] === 'admin'): ?>
                    <a class="site-nav__link" href="<?= e(url('admin/index.php')) ?>">Administration</a>
                    <span class="site-nav__sep" aria-hidden="true"></span>
                    <a class="btn btn--ghost btn--sm" href="<?= e(url('deconnexion.php')) ?>">Déconnexion</a>
                <?php else: ?>
                    <a class="site-nav__link<?= $active === 'accueil' ? ' is-active' : '' ?>" href="<?= e(url('index.php')) ?>">Accueil</a>
                    <a class="site-nav__link<?= $active === 'dashboard' ? ' is-active' : '' ?>" href="<?= e(url('tableau-de-bord.php')) ?>">Mon tableau de bord</a>
                    <a class="site-nav__link" href="<?= e(url('mot-de-passe.php')) ?>">Mot de passe</a>
                    <span class="site-nav__sep" aria-hidden="true"></span>
                    <span class="site-nav__user">
                        <span class="avatar avatar--sm"><?= e(initiales((string) $currentUser['prenom'], (string) $currentUser['nom'])) ?></span>
                        <?= e($currentUser['prenom']) ?>
                    </span>
                    <a class="btn btn--ghost btn--sm" href="<?= e(url('deconnexion.php')) ?>">Déconnexion</a>
                <?php endif; ?>
            </nav>
        </div>
    </header>

    <main id="contenu" class="page">
        <div class="container flashes-wrap">
            <?php render_flashes($flashes); ?>
        </div>
<?php endif; ?>
