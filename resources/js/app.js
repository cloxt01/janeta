import './bootstrap';

import 'flowbite';

import { createIcons, icons } from 'lucide';
import Alpine from 'alpinejs';
import Swal from 'sweetalert2';

import 'sweetalert2/dist/sweetalert2.min.css';

createIcons({ icons });

// Global UI
window.Swal = Swal;
window.Alpine = Alpine;

Alpine.start();

document.addEventListener('submit', async (event) => {
    if (event.defaultPrevented) return;

    const form = event.target;
    if (!(form instanceof HTMLFormElement)) return;

    const action = new URL(form.action, window.location.href);
    if (!action.pathname.startsWith('/api/v1/')) return;

    event.preventDefault();
    const submitter = event.submitter;
    const formData = new FormData(form);
    if (submitter?.name && !formData.has(submitter.name)) {
        formData.append(submitter.name, submitter.value);
    }

    let message = form.querySelector('[data-api-form-error]');
    if (!message) {
        message = document.createElement('div');
        message.dataset.apiFormError = '';
        message.className = 'mb-4 rounded border border-rose-900/50 bg-rose-950/40 px-3 py-2.5 text-xs text-rose-300';
        message.setAttribute('role', 'alert');
        message.setAttribute('aria-live', 'polite');
        form.prepend(message);
    }
    message.hidden = true;

    const submitButtons = [...form.querySelectorAll('button[type="submit"], button:not([type])')];
    submitButtons.forEach((button) => { button.disabled = true; });

    try {
        const response = await fetch(action, {
            method: 'POST',
            body: formData,
            credentials: 'same-origin',
            headers: {
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
            },
        });
        const payload = await response.json();

        if (!response.ok) {
            const errors = Object.values(payload.errors || {}).flat();
            throw new Error(errors.join('\n') || payload.message || `Request gagal (HTTP ${response.status}).`);
        }

        if (payload.redirect) {
            window.location.assign(payload.redirect);
            return;
        }

        if (payload.success === true) {
            window.location.reload();
            return;
        }

        throw new Error(payload.message || 'Respons API tidak memiliki tindakan lanjutan.');
    } catch (error) {
        message.textContent = error instanceof Error ? error.message : 'Request API gagal.';
        message.hidden = false;
        submitButtons.forEach((button) => { button.disabled = false; });
    }
});
