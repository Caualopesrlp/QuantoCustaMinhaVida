import './bootstrap';

import Alpine from 'alpinejs';

window.Alpine = Alpine;

Alpine.start();

// Protecao global contra duplo clique / reenvio acidental em formularios POST/PUT/PATCH/DELETE.
// Roda na fase de bubble para respeitar `onsubmit="return confirm(...)"` e `@submit.prevent` do Alpine.
const resetFormSubmitGuard = (form) => {
    delete form.dataset.submitting;
    form.querySelectorAll('button[type="submit"], button:not([type]), input[type="submit"]').forEach((btn) => {
        btn.disabled = false;
        btn.removeAttribute('aria-busy');
        btn.classList.remove('opacity-60', 'cursor-not-allowed', 'pointer-events-none');
    });
};

document.addEventListener('submit', (event) => {
    const form = event.target;
    if (!(form instanceof HTMLFormElement)) {
        return;
    }

    if (event.defaultPrevented || form.hasAttribute('data-no-submit-guard')) {
        return;
    }

    const method = (form.getAttribute('method') || 'get').toLowerCase();
    if (method === 'get') {
        return;
    }

    if (form.dataset.submitting === 'true') {
        event.preventDefault();
        return;
    }

    if (!form.checkValidity()) {
        return;
    }

    form.dataset.submitting = 'true';

    const buttons = form.querySelectorAll('button[type="submit"], button:not([type]), input[type="submit"]');
    buttons.forEach((btn) => {
        btn.setAttribute('aria-busy', 'true');
        btn.classList.add('opacity-60', 'cursor-not-allowed', 'pointer-events-none');
    });

    // Desabilita apos a serializacao do submit para preservar eventuais campos name/value do botao
    window.setTimeout(() => {
        buttons.forEach((btn) => {
            btn.disabled = true;
        });
    }, 0);
});

// Reabilita formularios se o usuario voltar pelo historico (bfcache)
window.addEventListener('pageshow', (event) => {
    if (event.persisted) {
        document.querySelectorAll('form[data-submitting="true"]').forEach(resetFormSubmitGuard);
    }
});
