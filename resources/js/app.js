import './bootstrap';

import Alpine from 'alpinejs';

window.Alpine = Alpine;

Alpine.start();

const submitButtonSelector = 'button[type="submit"], button:not([type]), input[type="submit"]';

const restoreSubmitButton = (button) => {
    if (button.dataset.originalDisabled === undefined) {
        return;
    }

    if (button.dataset.originalHtml !== undefined) {
        button.innerHTML = button.dataset.originalHtml;
        delete button.dataset.originalHtml;
    }

    if (button.dataset.originalValue !== undefined) {
        button.value = button.dataset.originalValue;
        delete button.dataset.originalValue;
    }

    if (button.dataset.hadAriaLabel === 'true') {
        button.setAttribute('aria-label', button.dataset.originalAriaLabel);
    } else {
        button.removeAttribute('aria-label');
    }

    button.disabled = button.dataset.originalDisabled === 'true';
    delete button.dataset.originalDisabled;
    delete button.dataset.originalAriaLabel;
    delete button.dataset.hadAriaLabel;
    button.removeAttribute('aria-busy');
    button.classList.remove('request-pending');
};

const resetFormSubmitGuard = (form) => {
    delete form.dataset.submitting;
    form.querySelectorAll('input[data-submit-guard-hidden]').forEach((input) => input.remove());
    form.querySelectorAll(submitButtonSelector).forEach(restoreSubmitButton);
};

const setSubmitButtonPending = (button) => {
    const loadingText = button.dataset.loadingText || 'Processando...';
    button.dataset.originalDisabled = String(button.disabled);
    button.dataset.hadAriaLabel = String(button.hasAttribute('aria-label'));

    if (button.hasAttribute('aria-label')) {
        button.dataset.originalAriaLabel = button.getAttribute('aria-label');
    }

    if (button instanceof HTMLInputElement) {
        button.dataset.originalValue = button.value;
        button.value = loadingText;
        button.setAttribute('aria-label', loadingText);
    } else {
        button.dataset.originalHtml = button.innerHTML;

        const spinner = document.createElement('span');
        spinner.className = 'inline-block h-4 w-4 shrink-0 animate-spin rounded-full border-2 border-current border-t-transparent';
        spinner.setAttribute('aria-hidden', 'true');

        const label = document.createElement('span');
        label.textContent = loadingText;

        button.replaceChildren(spinner, label);
    }

    button.setAttribute('aria-busy', 'true');
    button.classList.add('request-pending');
    button.disabled = true;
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

    const submitter = event.submitter;
    if (submitter instanceof HTMLButtonElement || submitter instanceof HTMLInputElement) {
        const name = submitter.getAttribute('name');
        if (name) {
            const value = submitter instanceof HTMLInputElement
                ? submitter.value
                : submitter.getAttribute('value') || '';
            const hidden = document.createElement('input');
            hidden.type = 'hidden';
            hidden.name = name;
            hidden.value = value;
            hidden.dataset.submitGuardHidden = 'true';
            form.appendChild(hidden);
        }
    }

    form.querySelectorAll(submitButtonSelector).forEach((button) => {
        if (!button.disabled) {
            setSubmitButtonPending(button);
        }
    });
});

// Reabilita formularios se o usuario voltar pelo historico (bfcache)
window.addEventListener('pageshow', (event) => {
    if (event.persisted) {
        document.querySelectorAll('form[data-submitting="true"]').forEach(resetFormSubmitGuard);
    }
});
