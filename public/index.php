<?php

declare(strict_types=1);

require __DIR__ . '/../src/bootstrap.php';

use CampusFrancePay\Auth;
use CampusFrancePay\Settings;

$user = Auth::user();
$montant = Settings::montant();
$traitement = Settings::traitement();
$devise = Settings::devise();
$campagne = Settings::campagne();
$frais = format_fcfa($montant, $devise);
$fraisTraitement = format_fcfa($traitement, $devise);
$totalFormate = format_fcfa($montant + $traitement, $devise);

render_header('Accueil', 'app', 'accueil');
?>

<!-- ======================= HERO ======================= -->
<section class="hero">
    <div class="hero__bg" aria-hidden="true">
        <span class="hero__blob hero__blob--1"></span>
        <span class="hero__blob hero__blob--2"></span>
        <span class="hero__grid"></span>
    </div>

    <div class="container hero__inner">
        <div class="hero__content">
            <span class="eyebrow">
                <span class="eyebrow__dot"></span>
                Campus France Bénin · <?= e($campagne) ?>
            </span>
            <h1 class="hero__title">
                Payez vos frais d'inscription <span class="text-gradient">Campus France</span> en quelques minutes.
            </h1>
            <p class="hero__lead">
                Fini les files d'attente et les déplacements. Créez votre compte, réglez vos frais
                d'inscription par <strong>Mobile Money</strong> et recevez votre facture par e-mail,
                prête à imprimer.
            </p>

            <div class="hero__actions">
                <?php if ($user === null): ?>
                    <a class="btn btn--primary btn--lg" href="<?= e(url('inscription.php')) ?>">
                        Créer mon compte
                        <span aria-hidden="true">→</span>
                    </a>
                    <a class="btn btn--outline btn--lg" href="<?= e(url('connexion.php')) ?>">J'ai déjà un compte</a>
                <?php elseif ($user['role'] === 'admin'): ?>
                    <a class="btn btn--primary btn--lg" href="<?= e(url('admin/index.php')) ?>">Espace administration <span aria-hidden="true">→</span></a>
                <?php else: ?>
                    <a class="btn btn--primary btn--lg" href="<?= e(url('tableau-de-bord.php')) ?>">
                        Accéder à mon tableau de bord
                        <span aria-hidden="true">→</span>
                    </a>
                <?php endif; ?>
            </div>

            <ul class="hero__points">
                <li>
                    <span class="check-dot" aria-hidden="true">✓</span>
                    Paiement Mobile Money uniquement
                </li>
                <li>
                    <span class="check-dot" aria-hidden="true">✓</span>
                    Facture envoyée par e-mail et imprimable
                </li>
                <li>
                    <span class="check-dot" aria-hidden="true">✓</span>
                    Transactions sécurisées par FedaPay
                </li>
            </ul>
        </div>

        <div class="hero__visual" aria-hidden="true">
            <div class="mock-card mock-card--receipt">
                <span class="mock-receipt__icon">✓</span>
                <strong>Paiement confirmé</strong>
                <span>Facture n° REC-2026-000128</span>
            </div>

            <div class="mock-card mock-card--checkout">
                <div class="mock-card__head">
                    <div class="mock-card__brand">
                        <span class="mock-card__logo">CP</span>
                        <div>
                            <strong>Campus France Pay</strong>
                            <small><?= e($campagne) ?></small>
                        </div>
                    </div>
                    <span class="pill pill--secure">Sécurisé</span>
                </div>

                <div class="mock-card__amount">
                    <span>Frais d'inscription</span>
                    <strong><?= e($frais) ?></strong>
                </div>
                <div class="mock-card__breakdown">
                    <span>Frais de traitement</span>
                    <strong>+ <?= e($fraisTraitement) ?></strong>
                </div>

                <div class="mock-card__label">Choisissez votre opérateur</div>
                <div class="mock-operators">
                    <span class="mock-op mock-op--mtn"><i></i> MTN Mobile Money</span>
                    <span class="mock-op mock-op--moov"><i></i> Moov Money</span>
                    <span class="mock-op mock-op--celtiis"><i></i> Celtiis Cash</span>
                </div>

                <div class="mock-card__field">
                    <span>Numéro Mobile Money</span>
                    <strong>+229 01 97 00 00 00</strong>
                </div>

                <div class="mock-card__btn">Payer <?= e($totalFormate) ?></div>

                <div class="mock-card__foot">
                    <span>🔒</span> Paiement traité par FedaPay
                </div>
            </div>

            <div class="mock-card mock-card--dossier">
                <span class="mock-dossier__ico">🎓</span>
                <div>
                    <small>Dossier Campus France</small>
                    <strong>BJ-2026-04821 · Payé</strong>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- ======================= ÉTAPES ======================= -->
<section class="section" id="comment-ca-marche">
    <div class="container">
        <div class="section__head">
            <span class="section__eyebrow">Simple comme 1, 2, 3</span>
            <h2 class="section__title">Comment ça marche&nbsp;?</h2>
            <p class="section__lead">Trois étapes suffisent pour régler vos frais d'inscription Campus France Bénin.</p>
        </div>

        <div class="steps">
            <article class="step-card">
                <span class="step-card__num">01</span>
                <div class="step-card__ico">👤</div>
                <h3>Créez votre compte</h3>
                <p>Renseignez vos informations et votre numéro de dossier Campus France. Votre espace candidat est créé instantanément.</p>
            </article>
            <article class="step-card">
                <span class="step-card__num">02</span>
                <div class="step-card__ico">📱</div>
                <h3>Payez par Mobile Money</h3>
                <p>Depuis votre tableau de bord, lancez le paiement de <strong><?= e($totalFormate) ?></strong> (<?= e($frais) ?> de frais d'inscription + <?= e($fraisTraitement) ?> de frais de traitement) et validez sur la page sécurisée FedaPay avec MTN, Moov ou Celtiis.</p>
            </article>
            <article class="step-card">
                <span class="step-card__num">03</span>
                <div class="step-card__ico">🧾</div>
                <h3>Recevez votre facture</h3>
                <p>Dès confirmation du paiement, votre facture est envoyée automatiquement par e-mail (PDF) et disponible dans votre espace : imprimez-la ou enregistrez-la en PDF.</p>
            </article>
        </div>
    </div>
</section>

<!-- ======================= AVANTAGES ======================= -->
<section class="section section--tinted">
    <div class="container">
        <div class="section__head">
            <span class="section__eyebrow">Pourquoi Campus France Pay&nbsp;?</span>
            <h2 class="section__title">Un paiement pensé pour les candidats béninois</h2>
            <p class="section__lead">Une plateforme dédiée aux frais d'inscription Campus France Bénin, rapide et sans complication.</p>
        </div>

        <div class="features">
            <article class="feature-card">
                <div class="feature-card__ico feature-card__ico--blue">📲</div>
                <h3>100&nbsp;% Mobile Money</h3>
                <p>Un seul moyen de paiement : le Mobile Money, via les principaux opérateurs du Bénin (MTN, Moov, Celtiis…).</p>
            </article>
            <article class="feature-card">
                <div class="feature-card__ico feature-card__ico--green">🛡️</div>
                <h3>Sécurisé par FedaPay</h3>
                <p>Vos transactions sont traitées par FedaPay, acteur de référence du paiement en ligne en Afrique de l'Ouest. Aucune donnée bancaire n'est stockée sur notre site.</p>
            </article>
            <article class="feature-card">
                <div class="feature-card__ico feature-card__ico--gold">⚡</div>
                <h3>Facture immédiate</h3>
                <p>Un numéro de facture unique est généré dès la confirmation du paiement. Recevez-la par e-mail et imprimez-la à tout moment.</p>
            </article>
            <article class="feature-card">
                <div class="feature-card__ico feature-card__ico--coral">🔎</div>
                <h3>Suivi en temps réel</h3>
                <p>Consultez à tout moment l'historique de vos paiements et leur statut depuis votre tableau de bord personnel.</p>
            </article>
        </div>
    </div>
</section>

<!-- ======================= OPÉRATEURS ======================= -->
<section class="section">
    <div class="container">
        <div class="operator-band">
            <div>
                <span class="section__eyebrow">Moyens de paiement</span>
                <h2 class="operator-band__title">Payez avec votre compte Mobile Money</h2>
                <p>Sur la page de paiement sécurisée FedaPay, choisissez votre opérateur, saisissez votre numéro et validez la demande de paiement reçue sur votre téléphone.</p>
            </div>
            <div class="operator-band__logos" aria-label="Opérateurs Mobile Money disponibles au Bénin">
                <span class="operator-pill operator-pill--mtn"><i></i> MTN Mobile Money</span>
                <span class="operator-pill operator-pill--moov"><i></i> Moov Money</span>
                <span class="operator-pill operator-pill--celtiis"><i></i> Celtiis Cash</span>
                <span class="operator-pill operator-pill--coris"><i></i> Coris Money</span>
                <span class="operator-pill operator-pill--bmo"><i></i> BMO</span>
            </div>
        </div>
    </div>
</section>

<!-- ======================= FAQ ======================= -->
<section class="section section--tinted" id="faq">
    <div class="container container--narrow">
        <div class="section__head">
            <span class="section__eyebrow">Questions fréquentes</span>
            <h2 class="section__title">Vous avez une question&nbsp;?</h2>
        </div>

        <div class="faq">
            <details class="faq__item" open>
                <summary>Quel est le montant des frais d'inscription&nbsp;?</summary>
                <p>Le montant total à régler est de <strong><?= e($totalFormate) ?></strong> (<?= e($campagne) ?>), soit <strong><?= e($frais) ?></strong> de frais d'inscription et <strong><?= e($fraisTraitement) ?></strong> de frais de traitement. Le détail est affiché sur votre tableau de bord avant chaque paiement.</p>
            </details>
            <details class="faq__item">
                <summary>Quels moyens de paiement sont acceptés&nbsp;?</summary>
                <p>Uniquement le <strong>Mobile Money</strong> : MTN Mobile Money, Moov Money, Celtiis Cash (et les autres opérateurs disponibles sur la page de paiement FedaPay au Bénin).</p>
            </details>
            <details class="faq__item">
                <summary>Comment obtenir ma facture de paiement&nbsp;?</summary>
                <p>Dès que votre paiement est confirmé, votre facture est envoyée automatiquement par e-mail (PDF) et reste disponible dans votre espace candidat. Vous pouvez l'imprimer ou l'enregistrer en PDF à tout moment, ou la renvoyer par e-mail en un clic.</p>
            </details>
            <details class="faq__item">
                <summary>Mon paiement a échoué ou a été annulé, que faire&nbsp;?</summary>
                <p>Rien de grave : aucune somme n'est débitée en cas d'échec. Rendez-vous sur votre tableau de bord et relancez simplement le paiement. Vous pouvez aussi vérifier que votre compte Mobile Money est suffisamment approvisionné.</p>
            </details>
            <details class="faq__item">
                <summary>Mes informations personnelles sont-elles protégées&nbsp;?</summary>
                <p>Oui. Vos données sont chiffrées et hébergées de manière sécurisée. Le paiement est traité directement par FedaPay : aucune information bancaire ni code Mobile Money n'est stocké sur notre plateforme.</p>
            </details>
        </div>
    </div>
</section>

<!-- ======================= CTA ======================= -->
<section class="cta-band">
    <div class="container cta-band__inner">
        <div>
            <h2>Prêt à régler vos frais d'inscription&nbsp;?</h2>
            <p>Créez votre espace candidat et payez en quelques minutes par Mobile Money.</p>
        </div>
        <?php if ($user === null): ?>
            <div class="cta-band__actions">
                <a class="btn btn--gold btn--lg" href="<?= e(url('inscription.php')) ?>">Créer mon compte</a>
                <a class="btn btn--white-outline btn--lg" href="<?= e(url('connexion.php')) ?>">Se connecter</a>
            </div>
        <?php elseif ($user['role'] === 'admin'): ?>
            <div class="cta-band__actions">
                <a class="btn btn--gold btn--lg" href="<?= e(url('admin/index.php')) ?>">Espace administration</a>
            </div>
        <?php else: ?>
            <div class="cta-band__actions">
                <a class="btn btn--gold btn--lg" href="<?= e(url('tableau-de-bord.php')) ?>">Payer mes frais</a>
            </div>
        <?php endif; ?>
    </div>
</section>

<?php render_footer('app'); ?>
