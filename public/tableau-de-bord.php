<?php

declare(strict_types=1);

require __DIR__ . '/../src/bootstrap.php';

use CampusFrancePay\Auth;
use CampusFrancePay\Payment\PaymentService;
use CampusFrancePay\Settings;

Auth::requireCandidat();

$user = Auth::user();
$service = new PaymentService();
$dernier = $service->dernierPaiement((int) $user['id']);
$paiementApprouve = $service->paiementApprouve((int) $user['id']);
$historique = $service->historique((int) $user['id']);

$montant = Settings::montant();
$traitement = Settings::traitement();
$devise = Settings::devise();
$campagne = Settings::campagne();
$frais = format_fcfa($montant, $devise);
$fraisTraitement = format_fcfa($traitement, $devise);
$totalFormate = format_fcfa($montant + $traitement, $devise);

$enAttente = null;
if ($paiementApprouve === null && $dernier !== null && $dernier['statut'] === 'en_attente' && !empty($dernier['url_paiement'])) {
    $enAttente = $dernier;
}
$dernierEchec = null;
if ($paiementApprouve === null && $dernier !== null && in_array($dernier['statut'], ['refuse', 'annule', 'expire'], true)) {
    $dernierEchec = $dernier;
}

render_header('Mon tableau de bord', 'app', 'dashboard');
?>

<div class="container dashboard">
    <div class="page-heading">
        <div>
            <span class="section__eyebrow">Espace candidat</span>
            <h1>Bonjour <?= e($user['prenom']) ?> 👋</h1>
            <p>Gérez le paiement de vos frais d'inscription <?= e($campagne) ?>.</p>
        </div>
        <span class="badge badge--soft">Dossier <?= e($user['numero_dossier']) ?></span>
    </div>

    <div class="dashboard__grid">
        <div class="dashboard__main">

            <?php if ($paiementApprouve !== null): ?>
                <!-- Paiement confirmé -->
                <section class="status-card status-card--success">
                    <span class="status-card__icon" aria-hidden="true">
                        <svg viewBox="0 0 24 24" width="36" height="36" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6 9 17l-5-5"/></svg>
                    </span>
                    <div class="status-card__body">
                        <span class="status-card__eyebrow">Paiement confirmé</span>
                        <h2>Vos frais d'inscription sont réglés 🎉</h2>
                        <p>
                            Votre paiement de <strong><?= e(format_fcfa((int) $paiementApprouve['montant'], $paiementApprouve['devise'])) ?></strong>
                            a été reçu le <strong><?= e(date_fr($paiementApprouve['paye_le'], true)) ?></strong>.
                            Votre facture n° <strong><?= e($paiementApprouve['recu_numero']) ?></strong> est disponible<?= !empty($paiementApprouve['email_envoye_le']) ? ' et vous a été envoyée par e-mail' : '' ?>.
                        </p>
                        <div class="status-card__actions">
                            <a class="btn btn--primary" href="<?= e(url('recu.php?ref=' . rawurlencode($paiementApprouve['reference']))) ?>">
                                Voir / imprimer ma facture
                            </a>
                        </div>
                    </div>
                </section>
            <?php else: ?>
                <!-- Frais à régler / paiement en attente -->
                <section class="status-card status-card--pay">
                    <div class="status-card__top">
                        <div>
                            <span class="status-card__eyebrow">Frais d'inscription · <?= e($campagne) ?></span>
                            <h2>Il vous reste une étape pour être à jour</h2>
                            <p>Réglez vos frais d'inscription par <strong>Mobile Money</strong>. Le paiement est traité en toute sécurité par FedaPay.</p>
                        </div>
                        <div class="price-tag">
                            <span>Montant à payer</span>
                            <strong><?= e($totalFormate) ?></strong>
                            <small class="price-tag__detail"><?= e($frais) ?> frais d'inscription<br>+ <?= e($fraisTraitement) ?> frais de traitement</small>
                        </div>
                    </div>

                    <?php if ($enAttente !== null): ?>
                        <div class="notice notice--warning">
                            <strong>Un paiement est en attente.</strong>
                            Référence <code><?= e($enAttente['reference']) ?></code>, initié le <?= e(date_fr($enAttente['cree_le'], true)) ?>.
                            Si vous n'avez pas terminé la validation sur votre téléphone, vous pouvez reprendre le paiement ou en lancer un nouveau.
                        </div>
                        <div class="status-card__actions">
                            <a class="btn btn--primary btn--lg" href="<?= e($enAttente['url_paiement']) ?>">Reprendre le paiement</a>
                            <form method="post" action="<?= e(url('payer.php')) ?>" class="inline-form">
                                <?= csrf_field() ?>
                                <button type="submit" class="btn btn--ghost btn--lg">Recommencer un paiement</button>
                            </form>
                        </div>
                    <?php else: ?>
                        <?php if ($dernierEchec !== null): ?>
                            <div class="notice notice--info">
                                Votre dernière tentative (<code><?= e($dernierEchec['reference']) ?></code>) a été
                                <strong><?= e(mb_strtolower(statut_label($dernierEchec['statut']))) ?></strong>.
                                Aucun montant n'a été débité : vous pouvez réessayer en toute sécurité.
                            </div>
                        <?php endif; ?>

                        <div class="status-card__actions">
                            <form method="post" action="<?= e(url('payer.php')) ?>" class="inline-form">
                                <?= csrf_field() ?>
                                <button type="submit" class="btn btn--primary btn--lg">
                                    Payer <?= e($totalFormate) ?> maintenant
                                    <span aria-hidden="true">→</span>
                                </button>
                            </form>
                        </div>
                        <p class="status-card__hint">
                            💡 Vous serez redirigé vers la page de paiement sécurisée pour choisir votre opérateur Mobile Money. Votre facture vous sera envoyée par e-mail dès confirmation.
                        </p>
                    <?php endif; ?>
                </section>
            <?php endif; ?>

            <!-- Historique -->
            <section class="card">
                <div class="card__head">
                    <h2>Historique de mes paiements</h2>
                    <?php if ($historique !== []): ?>
                        <span class="badge badge--soft"><?= count($historique) ?> tentative<?= count($historique) > 1 ? 's' : '' ?></span>
                    <?php endif; ?>
                </div>

                <?php if ($historique === []): ?>
                    <div class="empty-state">
                        <span class="empty-state__ico">🧾</span>
                        <p>Aucun paiement pour le moment.</p>
                        <small>Vos tentatives de paiement apparaîtront ici.</small>
                    </div>
                <?php else: ?>
                    <div class="table-wrap">
                        <table class="table">
                            <thead>
                                <tr>
                                    <th>Référence</th>
                                    <th>Date</th>
                                    <th>Montant</th>
                                    <th>Statut</th>
                                    <th class="text-right">Facture</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($historique as $p): ?>
                                    <tr>
                                        <td><code class="code-ref"><?= e($p['reference']) ?></code></td>
                                        <td><?= e(date_fr($p['cree_le'], true)) ?></td>
                                        <td>
                                            <strong><?= e(format_fcfa((int) $p['montant'], $p['devise'])) ?></strong>
                                            <?php $detail = detail_montants_paiement($p); ?>
                                            <?php if ($detail['traitement'] > 0): ?>
                                                <small class="muted"><?= e(format_fcfa($detail['frais'], $p['devise'])) ?> + <?= e(format_fcfa($detail['traitement'], $p['devise'])) ?></small>
                                            <?php endif; ?>
                                        </td>
                                        <td><span class="badge <?= e(statut_badge_class($p['statut'])) ?>"><?= e(statut_label($p['statut'])) ?></span></td>
                                        <td class="text-right">
                                            <?php if ($p['statut'] === 'approuve'): ?>
                                                <a class="link-arrow" href="<?= e(url('recu.php?ref=' . rawurlencode($p['reference']))) ?>">Voir la facture →</a>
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
        </div>

        <aside class="dashboard__side">
            <!-- Infos candidat -->
            <section class="card">
                <div class="card__head">
                    <h2>Mes informations</h2>
                </div>
                <div class="profile-card">
                    <span class="avatar avatar--lg"><?= e(initiales((string) $user['prenom'], (string) $user['nom'])) ?></span>
                    <div>
                        <strong class="profile-card__name"><?= e($user['prenom'] . ' ' . $user['nom']) ?></strong>
                        <span class="badge badge--soft">Candidat</span>
                    </div>
                </div>
                <dl class="detail-list">
                    <div>
                        <dt>Email</dt>
                        <dd><?= e($user['email']) ?></dd>
                    </div>
                    <div>
                        <dt>Téléphone</dt>
                        <dd><?= e(format_telephone((string) $user['telephone'])) ?></dd>
                    </div>
                    <div>
                        <dt>N° de dossier</dt>
                        <dd><code><?= e($user['numero_dossier']) ?></code></dd>
                    </div>
                    <div>
                        <dt>Campagne</dt>
                        <dd><?= e($campagne) ?></dd>
                    </div>
                </dl>
                <a class="btn btn--ghost btn--sm btn--block" href="<?= e(url('mot-de-passe.php')) ?>">Changer mon mot de passe</a>
            </section>

            <!-- Aide / moyens de paiement -->
            <section class="card card--tinted">
                <div class="card__head">
                    <h2>Paiement Mobile Money</h2>
                </div>
                <p class="card__text">Le paiement se fait uniquement par Mobile Money, via la page sécurisée FedaPay. Opérateurs disponibles au Bénin :</p>
                <div class="operator-mini">
                    <span class="operator-pill operator-pill--mtn"><i></i> MTN</span>
                    <span class="operator-pill operator-pill--moov"><i></i> Moov</span>
                    <span class="operator-pill operator-pill--celtiis"><i></i> Celtiis</span>
                    <span class="operator-pill operator-pill--coris"><i></i> Coris</span>
                </div>
                <hr class="sep">
                <ul class="tips">
                    <li>Vérifiez que votre compte Mobile Money est suffisamment approvisionné.</li>
                    <li>Validez la demande de paiement reçue sur votre téléphone.</li>
                    <li>En cas d'échec, aucun montant n'est débité : relancez simplement le paiement.</li>
                </ul>
                <a class="link-arrow" href="<?= e(url('index.php#faq')) ?>">Consulter la FAQ →</a>
            </section>
        </aside>
    </div>
</div>

<?php render_footer('app'); ?>
