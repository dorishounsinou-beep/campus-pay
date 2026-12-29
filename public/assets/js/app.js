/* Campus France Pay — interactions légères (navigation mobile, notifications) */
(function () {
    'use strict';

    // -----------------------------------------------------------------------
    // Notifications JavaScript (messages flash)
    // -----------------------------------------------------------------------
    var ICONES = { success: '✓', error: '✕', warning: '!', info: 'i' };
    var DUREES = { success: 7000, info: 7000, warning: 9000, error: 10000 };

    function creerPileNotifications() {
        var pile = document.getElementById('toastStack');
        if (!pile) {
            pile = document.createElement('div');
            pile.id = 'toastStack';
            pile.className = 'toast-stack';
            pile.setAttribute('aria-live', 'polite');
            document.body.appendChild(pile);
        }
        return pile;
    }

    function retirerNotification(toast) {
        if (!toast || toast.dataset.leaving === '1') {
            return;
        }
        toast.dataset.leaving = '1';
        toast.classList.remove('is-visible');
        toast.classList.add('is-leaving');
        window.setTimeout(function () {
            if (toast.parentNode) {
                toast.parentNode.removeChild(toast);
            }
        }, 280);
    }

    function afficherNotification(pile, type, message, index) {
        var duree = DUREES[type] || DUREES.info;
        var toast = document.createElement('div');
        toast.className = 'toast toast--' + type;
        toast.setAttribute('role', type === 'error' ? 'alert' : 'status');

        var icone = document.createElement('span');
        icone.className = 'toast__icon';
        icone.setAttribute('aria-hidden', 'true');
        icone.textContent = ICONES[type] || ICONES.info;

        var corps = document.createElement('div');
        corps.className = 'toast__body';

        var texte = document.createElement('p');
        texte.className = 'toast__text';
        texte.textContent = message;
        corps.appendChild(texte);

        var fermer = document.createElement('button');
        fermer.type = 'button';
        fermer.className = 'toast__close';
        fermer.setAttribute('aria-label', 'Fermer la notification');
        fermer.innerHTML = '&times;';
        fermer.addEventListener('click', function () {
            window.clearTimeout(toast._timer);
            retirerNotification(toast);
        });

        var progression = document.createElement('span');
        progression.className = 'toast__progress';
        progression.setAttribute('aria-hidden', 'true');
        progression.style.animationDuration = duree + 'ms';

        toast.appendChild(icone);
        toast.appendChild(corps);
        toast.appendChild(fermer);
        toast.appendChild(progression);

        // Pause du minuteur au survol / focus
        var reste = duree;
        var debut = 0;
        function demarrer() {
            debut = Date.now();
            toast._timer = window.setTimeout(function () {
                retirerNotification(toast);
            }, reste);
        }
        function mettreEnPause() {
            if (!toast._timer) {
                return;
            }
            window.clearTimeout(toast._timer);
            toast._timer = null;
            reste = Math.max(0, reste - (Date.now() - debut));
            progression.style.animationPlayState = 'paused';
        }
        function reprendre() {
            if (toast._timer || toast.dataset.leaving === '1') {
                return;
            }
            progression.style.animationPlayState = 'running';
            demarrer();
        }
        toast.addEventListener('mouseenter', mettreEnPause);
        toast.addEventListener('mouseleave', reprendre);
        toast.addEventListener('focusin', mettreEnPause);
        toast.addEventListener('focusout', reprendre);

        pile.appendChild(toast);
        // Force un reflow pour déclencher la transition d'entrée
        void toast.offsetWidth;
        window.setTimeout(function () {
            toast.classList.add('is-visible');
            demarrer();
        }, 60 + index * 110);
    }

    function rendreNotifications() {
        var source = document.getElementById('flashData');
        if (!source) {
            return;
        }
        var elements = [];
        try {
            elements = JSON.parse(source.textContent || '[]');
        } catch (e) {
            elements = [];
        }
        source.remove();

        if (!Array.isArray(elements) || elements.length === 0) {
            return;
        }

        var pile = creerPileNotifications();
        elements.forEach(function (element, index) {
            var type = ['success', 'error', 'warning', 'info'].indexOf(element && element.type) !== -1
                ? element.type
                : 'info';
            var message = element && typeof element.message === 'string' ? element.message : '';
            if (message !== '') {
                afficherNotification(pile, type, message, index);
            }
        });
    }

    rendreNotifications();

    // Permet d'afficher une notification depuis n'importe quel script
    window.CampusFrancePayNotify = function (type, message) {
        afficherNotification(creerPileNotifications(), type || 'info', String(message || ''), 0);
    };

    // Menu de navigation mobile
    var navToggle = document.querySelector('[data-nav-toggle]');
    var siteNav = document.getElementById('siteNav');

    if (navToggle && siteNav) {
        navToggle.addEventListener('click', function () {
            var isOpen = siteNav.classList.toggle('is-open');
            navToggle.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
        });

        // Fermer le menu après un clic sur un lien
        siteNav.addEventListener('click', function (event) {
            if (event.target.closest('a')) {
                siteNav.classList.remove('is-open');
                navToggle.setAttribute('aria-expanded', 'false');
            }
        });

        // Fermer avec la touche Échap
        document.addEventListener('keydown', function (event) {
            if (event.key === 'Escape' && siteNav.classList.contains('is-open')) {
                siteNav.classList.remove('is-open');
                navToggle.setAttribute('aria-expanded', 'false');
                navToggle.focus();
            }
        });
    }

    // Barre latérale d'administration sur mobile
    var sidebar = document.getElementById('adminSidebar');
    var sidebarToggle = document.querySelector('[data-sidebar-toggle]');
    var overlay = document.querySelector('.admin-overlay');

    function closeSidebar() {
        if (sidebar) {
            sidebar.classList.remove('is-open');
        }
        if (overlay) {
            overlay.classList.remove('is-visible');
        }
    }

    if (sidebar && sidebarToggle) {
        sidebarToggle.addEventListener('click', function () {
            var isOpen = sidebar.classList.toggle('is-open');
            if (overlay) {
                overlay.classList.toggle('is-visible', isOpen);
            }
        });
    }

    if (overlay) {
        overlay.addEventListener('click', closeSidebar);
    }

    // Reformatage léger du numéro de téléphone (chiffres uniquement, espaces)
    document.querySelectorAll('input[type="tel"]').forEach(function (input) {
        input.addEventListener('blur', function () {
            var digits = input.value.replace(/\D+/g, '');
            if (digits.indexOf('229') === 0 && digits.length > 8) {
                digits = digits.slice(3);
            }
            if (digits.length === 10 || digits.length === 8) {
                input.value = digits.replace(/(\d{2})(?=\d)/g, '$1 ').trim();
            }
        });
    });
})();
