<?php

declare(strict_types=1);

/**
 * Rendu des gabarits (header / footer) partagés par toutes les pages.
 */
function render_header(string $title, string $layout = 'app', string $active = ''): void
{
    $pageTitle = $title;
    $layout = $layout;
    $active = $active;
    $flashes = pull_flashes();
    $currentUser = \CampusFrancePay\Auth::user();

    require BASE_PATH . '/src/views/header.php';
}

function render_footer(string $layout = 'app'): void
{
    $currentUser = \CampusFrancePay\Auth::user();
    $layout = $layout;

    require BASE_PATH . '/src/views/footer.php';
}

/**
 * Fournit les messages flash à afficher sous forme de notifications JavaScript.
 * Ils sont sérialisés en JSON puis rendus (toasts animés) par assets/js/app.js.
 *
 * @param array<int, array{type: string, message: string}> $flashes
 */
function render_flashes(array $flashes): void
{
    if ($flashes === []) {
        return;
    }

    $payload = [];
    foreach ($flashes as $flash) {
        $type = in_array($flash['type'], ['success', 'error', 'warning', 'info'], true) ? $flash['type'] : 'info';
        $payload[] = ['type' => $type, 'message' => (string) $flash['message']];
    }

    $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
    echo '<div class="toast-stack" id="toastStack" aria-live="polite"></div>';
    echo '<script type="application/json" id="flashData">' . $json . '</script>';
}
