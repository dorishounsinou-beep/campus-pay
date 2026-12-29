<?php

declare(strict_types=1);

require __DIR__ . '/../../src/bootstrap.php';

use CampusFrancePay\Auth;
use CampusFrancePay\Database;

Auth::requireAdmin();

$pdo = Database::pdo();

$q = trim((string) ($_GET['q'] ?? ''));
$page = max(1, (int) ($_GET['page'] ?? 1));
$parPage = 15;

$where = "u.role = 'candidat'";
$params = [];

if ($q !== '') {
    $where .= " AND (u.nom LIKE ? OR u.prenom LIKE ? OR u.email LIKE ? OR u.numero_dossier LIKE ? OR u.telephone LIKE ? OR CONCAT(u.prenom, ' ', u.nom) LIKE ?)";
    $params = array_fill(0, 6, '%' . $q . '%');
}

$stmt = $pdo->prepare("SELECT COUNT(*) FROM utilisateurs u WHERE {$where}");
$stmt->execute($params);
$total = (int) $stmt->fetchColumn();
$pages = max(1, (int) ceil($total / $parPage));
$page = min($page, $pages);
$offset = ($page - 1) * $parPage;

$sql = "SELECT u.*,
        (SELECT COUNT(*) FROM paiements p WHERE p.utilisateur_id = u.id) AS nb_tentatives,
        (SELECT COUNT(*) FROM paiements p WHERE p.utilisateur_id = u.id AND p.statut = 'approuve') AS nb_payes,
        (SELECT p.statut FROM paiements p WHERE p.utilisateur_id = u.id ORDER BY p.cree_le DESC, p.id DESC LIMIT 1) AS dernier_statut
        FROM utilisateurs u
        WHERE {$where}
        ORDER BY u.cree_le DESC, u.id DESC
        LIMIT {$parPage} OFFSET {$offset}";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$candidats = $stmt->fetchAll();

function url_candidats(array $overrides = []): string
{
    $params = array_merge($_GET, $overrides);
    unset($params['page']); // nettoyage
    if (isset($overrides['page'])) {
        $params['page'] = $overrides['page'];
    }

    return 'admin/candidats.php' . ($params !== [] ? '?' . http_build_query($params) : '');
}

render_header('Candidats', 'admin', 'candidats');
?>

<div class="toolbar">
    <form method="get" action="<?= e(url('admin/candidats.php')) ?>" class="toolbar__search">
        <input type="search" name="q" value="<?= e($q) ?>" placeholder="Rechercher un nom, un email, un numéro de dossier…" aria-label="Rechercher un candidat">
        <button type="submit" class="btn btn--primary btn--sm">Rechercher</button>
        <?php if ($q !== ''): ?>
            <a class="btn btn--ghost btn--sm" href="<?= e(url('admin/candidats.php')) ?>">Réinitialiser</a>
        <?php endif; ?>
    </form>
    <span class="toolbar__count"><strong><?= $total ?></strong> candidat<?= $total > 1 ? 's' : '' ?></span>
</div>

<section class="card">
    <?php if ($candidats === []): ?>
        <div class="empty-state">
            <span class="empty-state__ico">🔍</span>
            <p><?= $q !== '' ? 'Aucun candidat ne correspond à votre recherche.' : 'Aucun candidat inscrit pour le moment.' ?></p>
        </div>
    <?php else: ?>
        <div class="table-wrap">
            <table class="table">
                <thead>
                    <tr>
                        <th>Candidat</th>
                        <th>Téléphone</th>
                        <th>N° de dossier</th>
                        <th>Inscription</th>
                        <th>Paiement</th>
                        <th class="text-right">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($candidats as $c): ?>
                        <tr>
                            <td>
                                <div class="table-user">
                                    <span class="avatar avatar--sm"><?= e(initiales((string) $c['prenom'], (string) $c['nom'])) ?></span>
                                    <div>
                                        <strong><?= e($c['prenom'] . ' ' . $c['nom']) ?></strong>
                                        <small><?= e($c['email']) ?></small>
                                    </div>
                                </div>
                            </td>
                            <td><?= e(format_telephone((string) $c['telephone'])) ?></td>
                            <td><code class="code-ref"><?= e($c['numero_dossier']) ?></code></td>
                            <td><?= e(format_datetime_sql($c['cree_le'])) ?></td>
                            <td>
                                <?php if ((int) $c['nb_payes'] > 0): ?>
                                    <span class="badge badge--success">Payé</span>
                                <?php elseif ($c['dernier_statut'] === 'en_attente'): ?>
                                    <span class="badge badge--warning">En attente</span>
                                <?php elseif ($c['dernier_statut'] !== null): ?>
                                    <span class="badge <?= e(statut_badge_class((string) $c['dernier_statut'])) ?>"><?= e(statut_label((string) $c['dernier_statut'])) ?></span>
                                <?php else: ?>
                                    <span class="badge badge--muted">Non payé</span>
                                <?php endif; ?>
                                <?php if ((int) $c['nb_tentatives'] > 1): ?>
                                    <small class="muted"><?= (int) $c['nb_tentatives'] ?> tentatives</small>
                                <?php endif; ?>
                            </td>
                            <td class="text-right">
                                <a class="link-arrow" href="<?= e(url('admin/candidat.php?id=' . (int) $c['id'])) ?>">Voir →</a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <?php if ($pages > 1): ?>
            <nav class="pagination" aria-label="Pagination des candidats">
                <?php if ($page > 1): ?>
                    <a class="pagination__link" href="<?= e(url(url_candidats(['page' => $page - 1]))) ?>">← Précédent</a>
                <?php endif; ?>
                <span class="pagination__info">Page <?= $page ?> sur <?= $pages ?></span>
                <?php if ($page < $pages): ?>
                    <a class="pagination__link" href="<?= e(url(url_candidats(['page' => $page + 1]))) ?>">Suivant →</a>
                <?php endif; ?>
            </nav>
        <?php endif; ?>
    <?php endif; ?>
</section>

<?php render_footer('admin'); ?>
