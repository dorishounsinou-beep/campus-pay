<?php

declare(strict_types=1);

require __DIR__ . '/../../src/bootstrap.php';

use CampusFrancePay\Auth;
use CampusFrancePay\Database;
use CampusFrancePay\Settings;

Auth::requireAdmin();

$pdo = Database::pdo();

$nbCandidats = (int) $pdo->query("SELECT COUNT(*) FROM utilisateurs WHERE role = 'candidat'")->fetchColumn();
$totalEncaisse = (int) $pdo->query("SELECT COALESCE(SUM(montant), 0) FROM paiements WHERE statut = 'approuve'")->fetchColumn();
$nbApprouves = (int) $pdo->query("SELECT COUNT(*) FROM paiements WHERE statut = 'approuve'")->fetchColumn();
$nbEnAttente = (int) $pdo->query("SELECT COUNT(*) FROM paiements WHERE statut = 'en_attente'")->fetchColumn();
$nbPayeurs = (int) $pdo->query("SELECT COUNT(DISTINCT utilisateur_id) FROM paiements WHERE statut = 'approuve'")->fetchColumn();
$taux = $nbCandidats > 0 ? (int) round($nbPayeurs / $nbCandidats * 100) : 0;

// Répartition par statut (toutes tentatives)
$repartition = [];
$totalTentatives = 0;
foreach ($pdo->query('SELECT statut, COUNT(*) AS nb FROM paiements GROUP BY statut')->fetchAll() as $row) {
    $repartition[$row['statut']] = (int) $row['nb'];
    $totalTentatives += (int) $row['nb'];
}

// Encaissements des 7 derniers jours
$stmt = $pdo->query(
    "SELECT DATE(paye_le) AS jour, SUM(montant) AS total
     FROM paiements
     WHERE statut = 'approuve' AND paye_le IS NOT NULL AND paye_le >= (CURDATE() - INTERVAL 6 DAY)
     GROUP BY DATE(paye_le)"
);
$parJour = [];
foreach ($stmt->fetchAll() as $row) {
    $parJour[$row['jour']] = (int) $row['total'];
}

$jours = [];
$maxJour = 0;
$joursSemaine = [1 => 'lun', 2 => 'mar', 3 => 'mer', 4 => 'jeu', 5 => 'ven', 6 => 'sam', 7 => 'dim'];
for ($i = 6; $i >= 0; $i--) {
    $date = date('Y-m-d', strtotime("-{$i} days"));
    $total = $parJour[$date] ?? 0;
    $maxJour = max($maxJour, $total);
    $jours[] = [
        'label' => $joursSemaine[(int) date('N', strtotime($date))] . ' ' . date('d/m', strtotime($date)),
        'total' => $total,
    ];
}

// Derniers paiements
$derniersPaiements = $pdo->query(
    'SELECT p.*, u.prenom, u.nom, u.email, u.numero_dossier
     FROM paiements p
     JOIN utilisateurs u ON u.id = p.utilisateur_id
     ORDER BY p.id DESC
     LIMIT 6'
)->fetchAll();

// Derniers candidats inscrits
$derniersCandidats = $pdo->query(
    "SELECT u.*,
        (SELECT COUNT(*) FROM paiements p WHERE p.utilisateur_id = u.id AND p.statut = 'approuve') AS nb_payes
     FROM utilisateurs u
     WHERE u.role = 'candidat'
     ORDER BY u.cree_le DESC, u.id DESC
     LIMIT 5"
)->fetchAll();

$montantFrais = Settings::montant();
$fraisTraitement = Settings::traitement();
$totalFrais = Settings::total();
$devise = Settings::devise();

render_header("Vue d'ensemble", 'admin', 'dashboard');
?>

<div class="stat-grid">
    <article class="stat-card stat-card--blue">
        <div class="stat-card__top">
            <span class="stat-card__label">Total encaissé</span>
            <span class="stat-card__ico">💰</span>
        </div>
        <strong class="stat-card__value"><?= e(format_fcfa($totalEncaisse, $devise)) ?></strong>
        <span class="stat-card__sub"><?= $nbApprouves ?> paiement<?= $nbApprouves > 1 ? 's' : '' ?> approuvé<?= $nbApprouves > 1 ? 's' : '' ?></span>
    </article>
    <article class="stat-card stat-card--green">
        <div class="stat-card__top">
            <span class="stat-card__label">Candidats inscrits</span>
            <span class="stat-card__ico">🎓</span>
        </div>
        <strong class="stat-card__value"><?= $nbCandidats ?></strong>
        <span class="stat-card__sub"><?= $nbPayeurs ?> ont réglé leurs frais</span>
    </article>
    <article class="stat-card stat-card--gold">
        <div class="stat-card__top">
            <span class="stat-card__label">Paiements en attente</span>
            <span class="stat-card__ico">⏳</span>
        </div>
        <strong class="stat-card__value"><?= $nbEnAttente ?></strong>
        <span class="stat-card__sub">Tentatives non finalisées</span>
    </article>
    <article class="stat-card stat-card--coral">
        <div class="stat-card__top">
            <span class="stat-card__label">Taux de recouvrement</span>
            <span class="stat-card__ico">📈</span>
        </div>
        <strong class="stat-card__value"><?= $taux ?>%</strong>
        <div class="progress"><span style="width: <?= min(100, $taux) ?>%"></span></div>
    </article>
</div>

<div class="admin-grid">
    <section class="card admin-col-2">
        <div class="card__head">
            <div>
                <h2>Encaissements des 7 derniers jours</h2>
                <p class="card__sub">Montants approuvés par jour (<?= e(devise_affichage($devise)) ?>)</p>
            </div>
            <span class="badge badge--soft" title="<?= e(format_fcfa($montantFrais, $devise) . " de frais d'inscription + " . format_fcfa($fraisTraitement, $devise) . ' de frais de traitement') ?>">Frais : <?= e(format_fcfa($totalFrais, $devise)) ?></span>
        </div>
        <div class="bars" role="img" aria-label="Graphique des encaissements des 7 derniers jours">
            <?php foreach ($jours as $jour): ?>
                <?php
                $hauteur = $maxJour > 0 && $jour['total'] > 0 ? max(6, (int) round($jour['total'] / $maxJour * 100)) : 3;
                ?>
                <div class="bars__col" title="<?= e($jour['label'] . ' : ' . format_fcfa($jour['total'], $devise)) ?>">
                    <span class="bars__value"><?= $jour['total'] > 0 ? e(number_format($jour['total'], 0, ',', ' ')) : '' ?></span>
                    <div class="bars__track">
                        <span class="bars__bar" style="height: <?= $hauteur ?>%"></span>
                    </div>
                    <span class="bars__label"><?= e($jour['label']) ?></span>
                </div>
            <?php endforeach; ?>
        </div>
    </section>

    <section class="card">
        <div class="card__head">
            <h2>Répartition des paiements</h2>
        </div>
        <?php if ($totalTentatives === 0): ?>
            <div class="empty-state">
                <span class="empty-state__ico">📊</span>
                <p>Aucun paiement enregistré pour le moment.</p>
            </div>
        <?php else: ?>
            <ul class="breakdown">
                <?php foreach (statuts_labels() as $statut => $label): ?>
                    <?php
                    $nb = $repartition[$statut] ?? 0;
                    $pct = (int) round($nb / $totalTentatives * 100);
                    ?>
                    <li>
                        <div class="breakdown__head">
                            <span><span class="badge <?= e(statut_badge_class($statut)) ?>"><?= e($label) ?></span></span>
                            <strong><?= $nb ?> <small>(<?= $pct ?>%)</small></strong>
                        </div>
                        <div class="progress progress--thin"><span class="progress__<?= e($statut) ?>" style="width: <?= $pct ?>%"></span></div>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </section>
</div>

<div class="admin-grid">
    <section class="card admin-col-2">
        <div class="card__head">
            <h2>Derniers paiements</h2>
            <div class="row-actions">
                <a class="link-arrow" href="<?= e(url('admin/verification.php')) ?>">Vérifier un paiement →</a>
                <a class="link-arrow" href="<?= e(url('admin/paiements.php')) ?>">Tout voir →</a>
            </div>
        </div>
        <?php if ($derniersPaiements === []): ?>
            <div class="empty-state">
                <span class="empty-state__ico">🧾</span>
                <p>Aucun paiement pour le moment.</p>
            </div>
        <?php else: ?>
            <div class="table-wrap">
                <table class="table">
                    <thead>
                        <tr>
                            <th>Candidat</th>
                            <th>Référence</th>
                            <th>Montant</th>
                            <th>Statut</th>
                            <th>Date</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($derniersPaiements as $p): ?>
                            <tr>
                                <td>
                                    <div class="table-user">
                                        <span class="avatar avatar--sm"><?= e(initiales((string) $p['prenom'], (string) $p['nom'])) ?></span>
                                        <div>
                                            <strong><?= e($p['prenom'] . ' ' . $p['nom']) ?></strong>
                                            <small><?= e($p['numero_dossier']) ?></small>
                                        </div>
                                    </div>
                                </td>
                                <td><code class="code-ref"><?= e($p['reference']) ?></code></td>
                                <td><strong><?= e(format_fcfa((int) $p['montant'], $p['devise'])) ?></strong></td>
                                <td><span class="badge <?= e(statut_badge_class($p['statut'])) ?>"><?= e(statut_label($p['statut'])) ?></span></td>
                                <td><?= e(format_datetime_sql($p['cree_le'])) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>

    <section class="card">
        <div class="card__head">
            <h2>Nouveaux candidats</h2>
            <a class="link-arrow" href="<?= e(url('admin/candidats.php')) ?>">Tout voir →</a>
        </div>
        <?php if ($derniersCandidats === []): ?>
            <div class="empty-state">
                <span class="empty-state__ico">👥</span>
                <p>Aucun candidat inscrit.</p>
            </div>
        <?php else: ?>
            <ul class="people-list">
                <?php foreach ($derniersCandidats as $c): ?>
                    <li>
                        <span class="avatar avatar--sm"><?= e(initiales((string) $c['prenom'], (string) $c['nom'])) ?></span>
                        <div class="people-list__info">
                            <strong><?= e($c['prenom'] . ' ' . $c['nom']) ?></strong>
                            <small><?= e($c['email']) ?> · <?= e(format_datetime_sql($c['cree_le'])) ?></small>
                        </div>
                        <?php if ((int) $c['nb_payes'] > 0): ?>
                            <span class="badge badge--success">Payé</span>
                        <?php else: ?>
                            <span class="badge badge--muted">Non payé</span>
                        <?php endif ?>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </section>
</div>

<?php render_footer('admin'); ?>
