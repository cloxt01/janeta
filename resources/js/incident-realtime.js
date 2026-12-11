/**
 * Incident Availability realtime updates.
 *
 * Incident lifecycle events are pushed by Laravel/Reverb. Refresh only the
 * incident page fragment so metrics, timeline and event list stay consistent
 * with the server-side filters and calculations; the browser page is not
 * reloaded and the current URL/query string is preserved.
 */
(() => {
    if (window.__janetaIncidentRealtimeBound) return;
    window.__janetaIncidentRealtimeBound = true;

    const refreshIncidentView = async () => {
        const current = document.querySelector('.ia-page');
        if (!current || !window.Echo) return;

        try {
            const response = await fetch(window.location.href, {
                method: 'GET',
                credentials: 'same-origin',
                headers: {
                    Accept: 'text/html',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-Incident-Realtime': '1',
                },
            });

            if (!response.ok) {
                throw new Error(`Incident refresh failed: HTTP ${response.status}`);
            }

            const html = await response.text();
            const parsed = new DOMParser().parseFromString(html, 'text/html');
            const updated = parsed.querySelector('.ia-page');

            if (!updated || !current.isConnected) return;

            current.replaceWith(updated);
            window.dispatchEvent(new CustomEvent('janeta:incidents-refreshed'));
        } catch (error) {
            console.error('[JANETA] Incident realtime refresh failed:', error);
        }
    };

    const bind = () => {
        if (!document.querySelector('.ia-page') || !window.Echo) return;

        window.Echo.private('network-intelligence')
            .listen('.incident.updated', (payload) => {
                console.info('[JANETA] Incident update received:', payload?.incident);
                refreshIncidentView();
            });
    };

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', bind, { once: true });
    } else {
        bind();
    }
})();
