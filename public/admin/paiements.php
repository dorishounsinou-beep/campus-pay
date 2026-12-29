<?php

declare(strict_types=1);

require __DIR__ . '/../../src/bootstrap.php';

use CampusFrancePay\Auth;
use CampusFrancePay\Csrf;
use CampusFrancePay\Database;
use CampusFrancePay\Payment\PaymentService;

Auth::requireAdmin();

$pdo = Database::pdo();

// --- Action : actualiser le statut d'un paiement auprès de FedaPay --------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'actualiser') {
    Csrf::verifyOrFail('admin/paiements.php');

    if (mode_local()) {
        flash('info', 'La vérification distante FedaPay est disponible uniquement lorsque PAYMENT_MODE=fedapay.');
        redirect('admin/paiements.php');
    }

    $paiementId = (int) ($_POST['paiement_id'] ?? 0);
    $stmt = $pdo->prepare('SELECT * FROM paiements WHERE id = ? LIMIT 1');
    $stmt->execute([$paiementId]);
    $paiement = $stmt->fetch();

    if (!$paiement) {
        flash('error', 'Paiement introuvable.');
        redirect('admin/paiements.php');
    }

    try {
        $service = new PaymentService();
        $avant = $paiement['statut'];
        $paiement = $service->verifierEtMettreAJour($paiement);
        $apres = $paiement['statut'];

        if ($avant === $apres) {
            flash('info', 'Statut vérifié auprès de FedaPay : ' . mb_strtolower(statut_label($apres)) . ' (inchangé).');
        } else {
            flash('success', 'Statut mis à jour : ' . mb_strtolower(statut_label($apres)) . '.');
        }
    } catch (Throwable $e) {
        error_log('[Campus France Pay] Actualisation statut : ' . $e->getMessage());
        flash('error', 'Impossible de vérifier le paiement auprès de FedaPay : ' . $e->getMessage());
    }

    redirect('admin/paiements.php');
}

// --- Filtres ---------------------------------------------------------------
$statut = (string) ($_GET['statut'] ?? '');
if (!array_key_exists($statut, statuts_labels())) {
    $statut = '';
}
$q = trim((string) ($_GET['q'] ?? ''));
$page = max(1, (int) ($_GET['page'] ?? 1));
$parPage = 15;

$where = '1 = 1';
$params = [];

if ($statut !== '') {
    $where .= ' AND p.statut = ?';
    $params[] = $statut;
}
if ($q !== '') {
    $where .= " AND (p.reference LIKE ? OR p.transaction_id LIKE ? OR p.recu_numero LIKE ? OR u.nom LIKE ? OR u.prenom LIKE ? OR u.email LIKE ? OR u.numero_dossier LIKE ? OR CONCAT(u.prenom, ' ', u.nom) LIKE ?)";
    $like = '%' . $q . '%';
    for ($i = 0; $i < 8; $i++) {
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

$pages = max(1, (int) ceil($total / $parPage));
$page = min($page, $pages);
$offset = ($page - 1) * $parPage;

$stmt = $pdo->prepare(
    "SELECT p.*, u.prenom, u.nom, u.email, u.numero_dossier
     FROM paiements p
     JOIN utilisateurs u ON u.id = p.utilisateur_id
     WHERE {$where}
     ORDER BY p.id DESC
     LIMIT {$parPage} OFFSET {$offset}"
);
$stmt->execute($params);
$paiements = $stmt->fetchAll();

// Compteurs par statut (pour les onglets)
$compteurs = [];
foreach ($pdo->query('SELECT statut, COUNT(*) AS nb FROM paiements GROUP BY statut')->fetchAll() as $row) {
    $compteurs[$row['statut']] = (int) $row['nb'];
}
$totalTous = array_sum($compteurs);

function url_paiements(array $overrides = []): string
{
    $params = [
        'statut' => $overrides['statut'] ?? ($_GET['statut'] ?? ''),
        'q'      => $overrides['q'] ?? ($_GET['q'] ?? ''),
        'page'   => $overrides['page'] ?? null,
    ];
    $params = array_filter($params, static fn ($v): bool => $v !== null && $v !== '');

    return 'admin/paiements.php' . ($params !== [] ? '?' . http_build_query($params) : '');
}

render_header('Paiements', 'admin', 'paiements');
?>

<div class="toolbar toolbar--stack">
    <div class="filter-pills">
        <a class="filter-pill<?= $statut === '' ? ' is-active' : '' ?>" href="<?= e(url(url_paiements(['statut' => '', 'page' => null]))) ?>">
            Tous <span><?= $totalTous ?></span>
        </a>
        <?php foreach (statuts_labels() as $code => $label): ?>
            <a class="filter-pill<?= $statut === $code ? ' is-active' : '' ?>" href="<?= e(url(url_paiements(['statut' => $code, 'page' => null]))) ?>">
                <?= e($label) ?> <span><?= $compteurs[$code] ?? 0 ?></span>
            </a>
        <?php endforeach; ?>
    </div>

    <form method="get" action="<?= e(url('admin/paiements.php')) ?>" class="toolbar__search">
        <?php if ($statut !== ''): ?>
            <input type="hidden" name="statut" value="<?= e($statut) ?>">
        <?php endif; ?>
        <input type="search" name="q" value="<?= e($q) ?>" placeholder="Référence, transaction, candidat, dossier…" aria-label="Rechercher un paiement">
        <button type="submit" class="btn btn--primary btn--sm">Rechercher</button>
        <?php if ($q !== ''): ?>
            <a class="btn btn--ghost btn--sm" href="<?= e(url(url_paiements(['q' => '', 'page' => null]))) ?>">Réinitialiser</a>
        <?php endif; ?>
    </form>
</div>

<section class="card">
    <div class="card__head">
        <div>
            <h2><?= $statut === '' ? 'Tous les paiements' : 'Paiements — ' . e(statut_label($statut)) ?></h2>
            <p class="card__sub">
                <?= $total ?> résultat<?= $total > 1 ? 's' : '' ?> ·
                Total approuvé : <strong><?= e(format_fcfa($totalFiltre)) ?></strong>
            </p>
        </div>
        <?php if (!mode_local()): ?>
            <span class="pill pill--live">FedaPay actif</span>
        <?php else: ?>
            <span class="pill pill--secure">Mobile Money</span>
        <?php endif; ?>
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
                        <th>Référence</th>
                        <th>Candidat</th>
                        <th>Montant</th>
                        <th>Statut</th>
                        <th>Opérateur</th>
                        <th>Dates</th>
                        <th class="text-right">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($paiements as $p): ?>
                        <tr>
                            <td>
                                <code class="code-ref"><?= e($p['reference']) ?></code>
                                <?php if (!empty($p['transaction_id'])): ?>
                                    <small class="muted">Tx : <?= e($p['transaction_id']) ?></small>
                                <?php endif; ?>
                            </td>
                            <td>
                                <div class="table-user">
                                    <span class="avatar avatar--sm"><?= e(initiales((string) $p['prenom'], (string) $p['nom'])) ?></span>
                                    <div>
                                        <strong><?= e($p['prenom'] . ' ' . $p['nom']) ?></strong>
                                        <small><?= e($p['numero_dossier']) ?> · <?= e($p['email']) ?></small>
                                    </div>
                                </div>
                            </td>
                            <td>
                                <strong><?= e(format_fcfa((int) $p['montant'], $p['devise'])) ?></strong>
                                <?php $detail = detail_montants_paiement($p); ?>
                                <?php if ($detail['traitement'] > 0): ?>
                                    <small class="muted"><?= e(format_fcfa($detail['frais'], $p['devise'])) ?> + <?= e(format_fcfa($detail['traitement'], $p['devise'])) ?></small>
                                <?php endif; ?>
                            </td>
                            <td><span class="badge <?= e(statut_badge_class($p['statut'])) ?>"><?= e(statut_label($p['statut'])) ?></span></td>
                            <td><?= e($p['operateur'] ?: '—') ?></td>
                            <td>
                                <small>Créé : <?= e(format_datetime_sql($p['cree_le'])) ?></small>
                                <?php if (!empty($p['paye_le'])): ?>
                                    <br><small>Payé : <?= e(format_datetime_sql($p['paye_le'])) ?></small>
                                <?php endif; ?>
                                <?php if (!empty($p['email_envoye_le'])): ?>
                                    <br><small>Facture e-mail : <?= e(format_datetime_sql($p['email_envoye_le'])) ?></small>
                                <?php endif; ?>
                            </td>
                            <td class="text-right">
                                <div class="row-actions">
                                    <?php if ($p['statut'] === 'approuve'): ?>
                                        <a class="link-arrow" href="<?= e(url('recu.php?ref=' . rawurlencode($p['reference']))) ?>" target="_blank" rel="noopener">Facture →</a>
                                    <?php endif; ?>
                                    <?php if ($p['statut'] === 'en_attente' && !mode_local() && !empty($p['transaction_id'])): ?>
                                        <form method="post" action="<?= e(url('admin/paiements.php')) ?>" class="inline-form">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="actualiser">
                                            <input type="hidden" name="paiement_id" value="<?= (int) $p['id'] ?>">
                                            <button type="submit" class="btn btn--ghost btn--xs">Actualiser</button>
                                        </form>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <?php if ($pages > 1): ?>
            <nav class="pagination" aria-label="Pagination des paiements">
                <?php if ($page > 1): ?>
                    <a class="pagination__link" href="<?= e(url(url_paiements(['page' => $page - 1]))) ?>">← Précédent</a>
                <?php endif; ?>
                <span class="pagination__info">Page <?= $page ?> sur <?= $pages ?></span>
                <?php if ($page < $pages): ?>
                    <a class="pagination__link" href="<?= e(url(url_paiements(['page' => $page + 1]))) ?>">Suivant →</a>
                <?php endif; ?>
            </nav>
        <?php endif; ?>
    <?php endif; ?>
</section>

<?php render_footer('admin'); ?>
