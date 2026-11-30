(() => {
    'use strict';

    const CLIENT_ERROR = 'client-error';

    /* Password visibility ------------------------------------------------- */
    const toggles = document.querySelectorAll('[data-password-toggle]');

    toggles.forEach((toggle) => {
        const input = document.getElementById(toggle.dataset.target || '');
        if (!input) return;

        toggle.addEventListener('click', () => {
            const show = input.type === 'password';
            input.type = show ? 'text' : 'password';
            toggle.setAttribute('aria-pressed', show ? 'true' : 'false');

            const label = toggle.getAttribute('aria-label') || 'Show password';
            toggle.setAttribute('aria-label', show
                ? label.replace(/^Show/, 'Hide')
                : label.replace(/^Hide/, 'Show'));

            const eyeShow = toggle.querySelector('[data-eye-show]');
            const eyeHide = toggle.querySelector('[data-eye-hide]');
            if (eyeShow) eyeShow.hidden = show;
            if (eyeHide) eyeHide.hidden = !show;

            input.focus({ preventScroll: true });
        });
    });

    /* Error helpers ------------------------------------------------------- */
    const summary = () => document.getElementById('error-summary');

    const summaryList = () => {
        const existing = summary();
        if (!existing) return null;
        return existing.querySelector('ul');
    };

    const ensureSummary = () => {
        let existing = summary();
        if (existing) return existing;

        existing = document.createElement('div');
        existing.className = 'error-summary';
        existing.id = 'error-summary';
        existing.setAttribute('role', 'alert');
        existing.tabIndex = -1;
        existing.setAttribute('aria-labelledby', 'error-summary-title');

        const heading = document.createElement('h2');
        heading.id = 'error-summary-title';
        heading.textContent = 'There is a problem';

        const list = document.createElement('ul');
        existing.append(heading, list);

        const form = document.querySelector('.auth-form');
        const card = form ? form.parentNode : document.querySelector('.auth-card');
        if (card && form) card.insertBefore(existing, form);
        else if (card) card.appendChild(existing);

        return existing;
    };

    const addSummaryItem = (input, message) => {
        const list = summaryList() || ensureSummary().querySelector('ul');
        if (!list) return;

        list.querySelectorAll(`[data-${CLIENT_ERROR}-for="${input.id}"]`).forEach((item) => item.remove());

        const item = document.createElement('li');
        item.setAttribute('data-client-error-for', input.id);

        const link = document.createElement('a');
        link.href = `#${input.id}`;
        link.textContent = message;
        link.addEventListener('click', (event) => {
            event.preventDefault();
            input.focus();
        });

        item.appendChild(link);
        list.appendChild(item);
    };

    const removeSummaryItem = (input) => {
        const list = summaryList();
        if (!list) return;
        list.querySelectorAll(`[data-${CLIENT_ERROR}-for="${input.id}"]`).forEach((item) => item.remove());

        if (!list.children.length) {
            summary()?.remove();
        }
    };

    const describedBy = (input) => {
        const value = input.getAttribute('aria-describedby') || '';
        return value.split(/\s+/).filter(Boolean);
    };

    const setDescribedBy = (input, tokens) => {
        if (tokens.length) input.setAttribute('aria-describedby', tokens.join(' '));
        else input.removeAttribute('aria-describedby');
    };

    const clearClientError = (input) => {
        input.dataset.clientError = 'false';

        const field = input.closest('.field');
        field?.querySelector('p[data-client-error="true"]')?.remove();

        const serverError = field?.querySelector('.field-error:not([data-client-error])');
        if (!serverError) input.removeAttribute('aria-invalid');

        const tokens = describedBy(input).filter((token) => token !== `${CLIENT_ERROR}-${input.id}`);
        setDescribedBy(input, tokens);
        removeSummaryItem(input);
    };

    const showClientError = (input, message) => {
        clearClientError(input);
        input.dataset.clientError = 'true';
        input.setAttribute('aria-invalid', 'true');

        const field = input.closest('.field');
        const serverError = field?.querySelector('.field-error:not([data-client-error])');

        if (serverError && serverError.textContent?.trim() === message) {
            if (serverError.id) {
                const tokens = describedBy(input);
                if (!tokens.includes(serverError.id)) tokens.push(serverError.id);
                setDescribedBy(input, tokens);
            }
            return;
        }

        const id = `${CLIENT_ERROR}-${input.id}`;
        const note = document.createElement('p');
        note.className = 'field-error';
        note.id = id;
        note.setAttribute('data-client-error', 'true');
        note.textContent = message;

        if (field) field.appendChild(note);

        const tokens = describedBy(input);
        if (!tokens.includes(id)) tokens.push(id);
        setDescribedBy(input, tokens);

        addSummaryItem(input, message);
    };

    const labelFor = (input) => {
        const label = input.id ? document.querySelector(`label[for="${input.id}"]`) : null;
        return label?.textContent?.trim() || 'this field';
    };

    const messageFor = (input) => {
        const value = input.value;

        if (input.required && value.trim() === '') {
            return input.dataset.requiredMessage || `Enter ${labelFor(input)}.`;
        }

        if (input.minLength > 0 && value.length > 0 && value.length < input.minLength) {
            return input.dataset.lengthMessage || `Use at least ${input.minLength} characters.`;
        }

        if (input.pattern && value !== '') {
            try {
                const matches = new RegExp(`^(?:${input.pattern})$`).test(value);
                if (!matches) {
                    return input.dataset.patternMessage || `${labelFor(input)} is not in the expected format.`;
                }
            } catch (error) {
                /* Ignore an invalid pattern instead of blocking the form. */
            }
        }

        if (input.dataset.match) {
            const other = document.getElementById(input.dataset.match);
            if (other && value !== other.value) {
                return input.dataset.matchMessage || 'The values do not match.';
            }
        }

        return '';
    };

    const validate = (input) => {
        const message = messageFor(input);
        if (message) {
            showClientError(input, message);
            return false;
        }
        clearClientError(input);
        return true;
    };

    const form = document.querySelector('.auth-form');

    if (form) {
        const fields = Array.from(form.querySelectorAll('input:not([type="hidden"])'));

        fields.forEach((input) => {
            input.addEventListener('input', () => {
                if (input.dataset.clientError === 'true') validate(input);
            });

            input.addEventListener('blur', () => {
                const field = input.closest('.field');
                const hasServerError = field?.querySelector('.field-error:not([data-client-error])');
                if (!hasServerError && (input.value !== '' || input.required)) validate(input);
            });
        });

        form.addEventListener('submit', (event) => {
            let firstInvalid = null;
            fields.forEach((input) => {
                const valid = validate(input);
                if (!valid && !firstInvalid) firstInvalid = input;
            });

            if (firstInvalid) {
                event.preventDefault();
                const box = summary();
                if (box) box.focus();
                else firstInvalid.focus();
            }
        });
    }

    /* Focus a server-rendered summary so assistive tech announces it. */
    const initialSummary = summary();
    if (initialSummary) {
        requestAnimationFrame(() => initialSummary.focus());
    }
})();
