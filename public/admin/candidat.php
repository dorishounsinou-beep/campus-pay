<?php

declare(strict_types=1);

require __DIR__ . '/../../src/bootstrap.php';

use CampusFrancePay\Auth;
use CampusFrancePay\Database;

Auth::requireAdmin();

$pdo = Database::pdo();
$id = (int) ($_GET['id'] ?? 0);

$stmt = $pdo->prepare("SELECT * FROM utilisateurs WHERE id = ? AND role = 'candidat' LIMIT 1");
$stmt->execute([$id]);
$candidat = $stmt->fetch();

if (!$candidat) {
    flash('error', 'Candidat introuvable.');
    redirect('admin/candidats.php');
}

$stmt = $pdo->prepare('SELECT * FROM paiements WHERE utilisateur_id = ? ORDER BY cree_le DESC, id DESC');
$stmt->execute([$id]);
$paiements = $stmt->fetchAll();

$totalPaye = 0;
foreach ($paiements as $p) {
    if ($p['statut'] === 'approuve') {
        $totalPaye += (int) $p['montant'];
    }
}
$aPaye = $totalPaye > 0;

render_header('Fiche candidat', 'admin', 'candidats');
?>

<div class="toolbar">
    <a class="btn btn--ghost btn--sm" href="<?= e(url('admin/candidats.php')) ?>">← Tous les candidats</a>
</div>

<div class="admin-grid">
    <section class="card admin-col-2">
        <div class="card__head">
            <div class="profile-card profile-card--row">
                <span class="avatar avatar--lg"><?= e(initiales((string) $candidat['prenom'], (string) $candidat['nom'])) ?></span>
                <div>
                    <strong class="profile-card__name"><?= e($candidat['prenom'] . ' ' . $candidat['nom']) ?></strong>
                    <span class="muted">Inscrit le <?= e(date_fr($candidat['cree_le'], true)) ?></span>
                </div>
            </div>
            <?php if ($aPaye): ?>
                <span class="badge badge--success">Frais réglés</span>
            <?php else: ?>
                <span class="badge badge--warning">Frais non réglés</span>
            <?php endif; ?>
        </div>

        <dl class="detail-grid">
            <div><dt>Email</dt><dd><?= e($candidat['email']) ?></dd></div>
            <div><dt>Téléphone</dt><dd><?= e(format_telephone((string) $candidat['telephone'])) ?></dd></div>
            <div><dt>Numéro de dossier</dt><dd><code><?= e($candidat['numero_dossier']) ?></code></dd></div>
            <div><dt>Total réglé</dt><dd><strong><?= e(format_fcfa($totalPaye)) ?></strong></dd></div>
            <div><dt>Nombre de tentatives</dt><dd><?= count($paiements) ?></dd></div>
            <div><dt>Identifiant</dt><dd>#<?= (int) $candidat['id'] ?></dd></div>
        </dl>
    </section>

    <section class="card">
        <div class="card__head">
            <h2>Résumé</h2>
        </div>
        <div class="mini-summary">
            <div>
                <span>Statut du dossier</span>
                <strong><?= $aPaye ? 'À jour' : 'En attente de paiement' ?></strong>
            </div>
            <div>
                <span>Campagne</span>
                <strong><?= e(\CampusFrancePay\Settings::campagne()) ?></strong>
            </div>
            <div>
                <span>Dernière activité</span>
                <strong><?= $paiements !== [] ? e(format_datetime_sql($paiements[0]['cree_le'])) : '—' ?></strong>
            </div>
        </div>
    </section>
</div>

<section class="card">
    <div class="card__head">
        <h2>Historique des paiements</h2>
        <span class="badge badge--soft"><?= count($paiements) ?> tentative<?= count($paiements) > 1 ? 's' : '' ?></span>
    </div>

    <?php if ($paiements === []): ?>
        <div class="empty-state">
            <span class="empty-state__ico">🧾</span>
            <p>Ce candidat n'a encore lancé aucun paiement.</p>
        </div>
    <?php else: ?>
        <div class="table-wrap">
            <table class="table">
                <thead>
                    <tr>
                        <th>Référence</th>
                        <th>Montant</th>
                        <th>Statut</th>
                        <th>Opérateur</th>
                        <th>Transaction FedaPay</th>
                        <th>Créé le</th>
                        <th>Payé le</th>
                        <th class="text-right">Facture</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($paiements as $p): ?>
                        <tr>
                            <td><code class="code-ref"><?= e($p['reference']) ?></code></td>
                            <td>
                                <strong><?= e(format_fcfa((int) $p['montant'], $p['devise'])) ?></strong>
                                <?php $detail = detail_montants_paiement($p); ?>
                                <?php if ($detail['traitement'] > 0): ?>
                                    <small class="muted"><?= e(format_fcfa($detail['frais'], $p['devise'])) ?> + <?= e(format_fcfa($detail['traitement'], $p['devise'])) ?></small>
                                <?php endif; ?>
                            </td>
                            <td><span class="badge <?= e(statut_badge_class($p['statut'])) ?>"><?= e(statut_label($p['statut'])) ?></span></td>
                            <td><?= e($p['operateur'] ?: '—') ?></td>
                            <td><?= $p['transaction_id'] ? '<code class="code-ref">' . e($p['transaction_id']) . '</code>' : '<span class="muted">—</span>' ?></td>
                            <td><?= e(format_datetime_sql($p['cree_le'])) ?></td>
                            <td><?= e(format_datetime_sql($p['paye_le'])) ?></td>
                            <td class="text-right">
                                <?php if ($p['statut'] === 'approuve'): ?>
                                    <a class="link-arrow" href="<?= e(url('recu.php?ref=' . rawurlencode($p['reference']))) ?>" target="_blank" rel="noopener">Voir →</a>
                                <?php else: ?>
                                    <span class="muted">—</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>

<?php render_footer('admin'); ?>
