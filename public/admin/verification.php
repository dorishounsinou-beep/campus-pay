<?php

declare(strict_types=1);

require __DIR__ . '/../../src/bootstrap.php';

use CampusFrancePay\Auth;
use CampusFrancePay\Database;

Auth::requireAdmin();

$pdo = Database::pdo();

$q = trim((string) ($_GET['q'] ?? ''));
$statut = (string) ($_GET['statut'] ?? '');
if (!array_key_exists($statut, statuts_labels())) {
    $statut = '';
}
$ref = trim((string) ($_GET['ref'] ?? ''));
$page = max(1, (int) ($_GET['page'] ?? 1));
$parPage = 15;

$where = '1 = 1';
$params = [];

if ($statut !== '') {
    $where .= ' AND p.statut = ?';
    $params[] = $statut;
}
if ($q !== '') {
    $where .= " AND (p.reference LIKE ? OR p.transaction_id LIKE ? OR p.recu_numero LIKE ?
                    OR u.nom LIKE ? OR u.prenom LIKE ? OR u.email LIKE ? OR u.numero_dossier LIKE ?
                    OR u.telephone LIKE ? OR CONCAT(u.prenom, ' ', u.nom) LIKE ?)";
    $like = '%' . $q . '%';
    for ($i = 0; $i < 9; $i++) {
        $params[] = $like;
    }
}

$stmt = $pdo->prepare(
    "SELECT COUNT(*) AS nb, COALESCE(SUM(CASE WHEN p.statut = 'approuve' THEN p.montant ELSE 0 END), 0) AS total
     FROM paiements p JOIN utilisateurs u ON u.id = p.utilisateur_id
     WHERE {$where}"
);
$stmt->execute($params);
$resume = $stmt->fetch();
$total = (int) $resume['nb'];
$totalFiltre = (int) $resume['total'];

$totalTous = (int) $pdo->query('SELECT COUNT(*) FROM paiements')->fetchColumn();
$compteursStatuts = [];
foreach ($pdo->query('SELECT statut, COUNT(*) AS nb FROM paiements GROUP BY statut')->fetchAll() as $row) {
    $compteursStatuts[$row['statut']] = (int) $row['nb'];
}

$pages = max(1, (int) ceil($total / $parPage));
$page = min($page, $pages);
$offset = ($page - 1) * $parPage;

$stmt = $pdo->prepare(
    "SELECT p.*, u.prenom, u.nom, u.email, u.telephone, u.numero_dossier
     FROM paiements p
     JOIN utilisateurs u ON u.id = p.utilisateur_id
     WHERE {$where}
     ORDER BY p.id DESC
     LIMIT {$parPage} OFFSET {$offset}"
);
$stmt->execute($params);
$paiements = $stmt->fetchAll();

$detail = null;
if ($ref !== '') {
    $stmtDetail = $pdo->prepare(
        'SELECT p.*, u.prenom, u.nom, u.email, u.telephone, u.numero_dossier
         FROM paiements p
         JOIN utilisateurs u ON u.id = p.utilisateur_id
         WHERE p.reference = ? LIMIT 1'
    );
    $stmtDetail->execute([$ref]);
    $detail = $stmtDetail->fetch() ?: null;
    if ($detail === null) {
        flash('warning', 'Aucun paiement trouvé pour la référence « ' . $ref . ' ».');
    }
}

function url_verification(array $overrides = []): string
{
    $params = [
        'q'      => $overrides['q'] ?? ($_GET['q'] ?? ''),
        'statut' => $overrides['statut'] ?? ($_GET['statut'] ?? ''),
        'ref'    => $overrides['ref'] ?? null,
        'page'   => $overrides['page'] ?? null,
    ];
    $params = array_filter($params, static fn ($v): bool => $v !== null && $v !== '');

    return 'admin/verification.php' . ($params !== [] ? '?' . http_build_query($params) : '');
}

render_header('Vérification des paiements', 'admin', 'verification');
?>

<div class="page-heading no-print">
    <div>
        <span class="section__eyebrow">Espace Campus France</span>
        <h1>Vérification des paiements</h1>
        <p>Recherchez un candidat, une référence, un numéro de dossier ou une transaction pour contrôler le statut et les dates du paiement.</p>
    </div>
    <a class="btn btn--ghost btn--sm" href="<?= e(url('admin/paiements.php')) ?>">Tous les paiements</a>
</div>

<?php if ($detail !== null): ?>
    <?php
    $detailMontants = detail_montants_paiement($detail);
    $estApprouve = $detail['statut'] === 'approuve';
    ?>
    <section class="card verification-detail" id="fiche-verification">
        <div class="card__head">
            <div>
                <h2>Fiche de vérification — <?= e($detail['reference']) ?></h2>
                <p class="card__sub">Contrôle du paiement et de ses dates respectives</p>
            </div>
            <div class="row-actions no-print">
                <?php if ($estApprouve): ?>
                    <a class="btn btn--primary btn--sm" href="<?= e(url('recu.php?ref=' . rawurlencode($detail['reference']))) ?>" target="_blank" rel="noopener">Voir la facture</a>
                <?php endif; ?>
                <button type="button" class="btn btn--ghost btn--sm" onclick="window.print()">Imprimer la fiche</button>
                <a class="btn btn--ghost btn--sm" href="<?= e(url(url_verification(['ref' => '']))) ?>">Fermer</a>
            </div>
        </div>

        <div class="verification-status">
            <span class="badge <?= e(statut_badge_class((string) $detail['statut'])) ?>"><?= e(statut_label((string) $detail['statut'])) ?></span>
            <?php if ($estApprouve): ?>
                <span class="verification-status__ok">Paiement confirmé — frais d'inscription réglés</span>
            <?php else: ?>
                <span class="muted">Paiement non validé</span>
            <?php endif; ?>
        </div>

        <dl class="detail-grid">
            <div><dt>Candidat</dt><dd><strong><?= e($detail['prenom'] . ' ' . $detail['nom']) ?></strong></dd></div>
            <div><dt>Numéro de dossier</dt><dd><code><?= e($detail['numero_dossier']) ?></code></dd></div>
            <div><dt>Email</dt><dd><?= e($detail['email']) ?></dd></div>
            <div><dt>Téléphone</dt><dd><?= e(format_telephone((string) $detail['telephone'])) ?></dd></div>
            <div><dt>Montant total</dt><dd><strong><?= e(format_fcfa((int) $detail['montant'], (string) $detail['devise'])) ?></strong></dd></div>
            <div><dt>Détail</dt><dd><?= e(format_fcfa($detailMontants['frais'], (string) $detail['devise'])) ?> + <?= e(format_fcfa($detailMontants['traitement'], (string) $detail['devise'])) ?></dd></div>
            <div><dt>Référence</dt><dd><code><?= e($detail['reference']) ?></code></dd></div>
            <div><dt>Transaction FedaPay</dt><dd><?= $detail['transaction_id'] ? '<code>' . e($detail['transaction_id']) . '</code>' : '<span class="muted">—</span>' ?></dd></div>
            <div><dt>Opérateur</dt><dd><?= e($detail['operateur'] ?: '—') ?></dd></div>
            <div><dt>Numéro de facture</dt><dd><?= $detail['recu_numero'] ? '<code>' . e($detail['recu_numero']) . '</code>' : '<span class="muted">—</span>' ?></dd></div>
            <div><dt>Date de création</dt><dd><?= e(format_datetime_sql($detail['cree_le'])) ?></dd></div>
            <div><dt>Date de paiement</dt><dd><strong><?= $detail['paye_le'] ? e(format_datetime_sql($detail['paye_le'])) : '<span class="muted">Non payé</span>' ?></strong></dd></div>
            <div><dt>Facture envoyée par e-mail le</dt><dd><?= $detail['email_envoye_le'] ? e(format_datetime_sql($detail['email_envoye_le'])) : '<span class="muted">—</span>' ?></dd></div>
            <div><dt>Dernière mise à jour</dt><dd><?= e(format_datetime_sql($detail['mis_a_jour_le'])) ?></dd></div>
        </dl>
    </section>
<?php endif; ?>

<div class="toolbar toolbar--stack no-print">
    <div class="filter-pills">
        <a class="filter-pill<?= $statut === '' ? ' is-active' : '' ?>" href="<?= e(url(url_verification(['statut' => '', 'page' => null]))) ?>">
            Tous <span><?= $totalTous ?></span>
        </a>
        <?php foreach (statuts_labels() as $code => $label): ?>
            <a class="filter-pill<?= $statut === $code ? ' is-active' : '' ?>" href="<?= e(url(url_verification(['statut' => $code, 'page' => null]))) ?>">
                <?= e($label) ?> <span><?= $compteursStatuts[$code] ?? 0 ?></span>
            </a>
        <?php endforeach; ?>
    </div>

    <form method="get" action="<?= e(url('admin/verification.php')) ?>" class="toolbar__search">
        <?php if ($statut !== ''): ?>
            <input type="hidden" name="statut" value="<?= e($statut) ?>">
        <?php endif; ?>
        <input type="search" name="q" value="<?= e($q) ?>" placeholder="Référence, dossier, email, téléphone, transaction…" aria-label="Rechercher un paiement à vérifier">
        <button type="submit" class="btn btn--primary btn--sm">Vérifier</button>
        <?php if ($q !== '' || $statut !== ''): ?>
            <a class="btn btn--ghost btn--sm" href="<?= e(url('admin/verification.php')) ?>">Réinitialiser</a>
        <?php endif; ?>
    </form>
</div>

<section class="card">
    <div class="card__head">
        <div>
            <h2><?= $statut === '' ? 'Paiements à vérifier' : 'Paiements — ' . e(statut_label($statut)) ?></h2>
            <p class="card__sub">
                <?= $total ?> résultat<?= $total > 1 ? 's' : '' ?> —
                Total approuvé : <strong><?= e(format_fcfa($totalFiltre)) ?></strong>
            </p>
        </div>
        <span class="pill pill--secure">Espace Campus France</span>
    </div>

    <?php if ($paiements === []): ?>
        <div class="empty-state">
            <span class="empty-state__ico">🔍</span>
            <p>Aucun paiement ne correspond à ces critères.</p>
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
                        <th>Opérateur</th>
                        <th>Dates respectives</th>
                        <th class="text-right">Vérification</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($paiements as $p): ?>
                        <tr<?= $detail !== null && $detail['reference'] === $p['reference'] ? ' style="background: #f0f6ff;"' : '' ?>>
                            <td>
                                <div class="table-user">
                                    <span class="avatar avatar--sm"><?= e(initiales((string) $p['prenom'], (string) $p['nom'])) ?></span>
                                    <div>
                                        <strong><?= e($p['prenom'] . ' ' . $p['nom']) ?></strong>
                                        <small><code><?= e($p['numero_dossier']) ?></code> · <?= e($p['email']) ?></small>
                                    </div>
                                </div>
                            </td>
                            <td>
                                <code class="code-ref"><?= e($p['reference']) ?></code>
                                <?php if (!empty($p['transaction_id'])): ?>
                                    <small class="muted">Tx : <?= e($p['transaction_id']) ?></small>
                                <?php endif; ?>
                            </td>
                            <td><strong><?= e(format_fcfa((int) $p['montant'], (string) $p['devise'])) ?></strong></td>
                            <td><span class="badge <?= e(statut_badge_class((string) $p['statut'])) ?>"><?= e(statut_label((string) $p['statut'])) ?></span></td>
                            <td><?= e($p['operateur'] ?: '—') ?></td>
                            <td>
                                <small><strong>Créé :</strong> <?= e(format_datetime_sql($p['cree_le'])) ?></small>
                                <?php if (!empty($p['paye_le'])): ?>
                                    <br><small><strong>Payé :</strong> <?= e(format_datetime_sql($p['paye_le'])) ?></small>
                                <?php endif; ?>
                                <?php if (!empty($p['email_envoye_le'])): ?>
                                    <br><small><strong>Facture e-mail :</strong> <?= e(format_datetime_sql($p['email_envoye_le'])) ?></small>
                                <?php endif; ?>
                            </td>
                            <td class="text-right">
                                <a class="btn btn--ghost btn--xs" href="<?= e(url(url_verification(['ref' => $p['reference']]))) ?>#fiche-verification">Vérifier</a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <?php if ($pages > 1): ?>
            <nav class="pagination no-print" aria-label="Pagination de la vérification">
                <?php if ($page > 1): ?>
                    <a class="pagination__link" href="<?= e(url(url_verification(['page' => $page - 1]))) ?>">← Précédent</a>
                <?php endif; ?>
                <span class="pagination__info">Page <?= $page ?> sur <?= $pages ?></span>
                <?php if ($page < $pages): ?>
                    <a class="pagination__link" href="<?= e(url(url_verification(['page' => $page + 1]))) ?>">Suivant →</a>
                <?php endif; ?>
            </nav>
        <?php endif; ?>
    <?php endif; ?>
</section>

<?php render_footer('admin'); ?>
