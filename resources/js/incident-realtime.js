/**
 * Incident Availability realtime updates and optional audio alerts.
 * Audio is opt-in because browsers block autoplay until the user interacts.
 */
(() => {
    if (window.__janetaIncidentRealtimeBound) return;
    window.__janetaIncidentRealtimeBound = true;

    const AUDIO_KEY = 'janeta.incidents.audio.enabled';
    let audioContext = null;

    const audioEnabled = () => {
        try { return localStorage.getItem(AUDIO_KEY) === '1'; }
        catch (_) { return false; }
    };

    const updateAudioButton = () => {
        const button = document.querySelector('[data-ia-audio-toggle]');
        if (!button) return;
        const enabled = audioEnabled();
        button.textContent = enabled ? '♫ Suara aktif' : '♫ Aktifkan suara';
        button.setAttribute('aria-pressed', enabled ? 'true' : 'false');
        button.title = enabled ? 'Matikan notifikasi suara incident' : 'Aktifkan notifikasi suara incident';
        button.classList.toggle('is-enabled', enabled);
    };

    const playTone = async (action) => {
        if (!audioEnabled()) return;
        try {
            const AudioContextClass = window.AudioContext || window.webkitAudioContext;
            if (!AudioContextClass) return;
            audioContext ||= new AudioContextClass();
            if (audioContext.state === 'suspended') await audioContext.resume();

            const notes = action === 'recovered'
                ? [{ frequency: 660, start: 0 }, { frequency: 880, start: 0.16 }]
                : [{ frequency: 880, start: 0 }, { frequency: 660, start: 0.18 }, { frequency: 880, start: 0.36 }];
            const now = audioContext.currentTime;

            notes.forEach(({ frequency, start }) => {
                const oscillator = audioContext.createOscillator();
                const gain = audioContext.createGain();
                oscillator.type = 'sine';
                oscillator.frequency.setValueAtTime(frequency, now + start);
                gain.gain.setValueAtTime(0.0001, now + start);
                gain.gain.exponentialRampToValueAtTime(0.12, now + start + 0.025);
                gain.gain.exponentialRampToValueAtTime(0.0001, now + start + 0.14);
                oscillator.connect(gain);
                gain.connect(audioContext.destination);
                oscillator.start(now + start);
                oscillator.stop(now + start + 0.15);
            });
        } catch (error) {
            console.warn('[JANETA] Incident audio notification unavailable:', error);
        }
    };

    document.addEventListener('click', async (event) => {
        const button = event.target.closest('[data-ia-audio-toggle]');
        if (!button) return;
        const nextEnabled = !audioEnabled();
        try { localStorage.setItem(AUDIO_KEY, nextEnabled ? '1' : '0'); }
        catch (_) { button.dataset.audioSessionEnabled = nextEnabled ? '1' : '0'; }

        if (nextEnabled) {
            try {
                const AudioContextClass = window.AudioContext || window.webkitAudioContext;
                if (AudioContextClass) {
                    audioContext ||= new AudioContextClass();
                    if (audioContext.state === 'suspended') await audioContext.resume();
                    await playTone('recovered');
                }
            } catch (error) {
                console.warn('[JANETA] Could not enable incident audio:', error);
            }
        }
        updateAudioButton();
    });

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
            if (!response.ok) throw new Error(`Incident refresh failed: HTTP ${response.status}`);
            const html = await response.text();
            const parsed = new DOMParser().parseFromString(html, 'text/html');
            const updated = parsed.querySelector('.ia-page');
            if (!updated || !current.isConnected) return;
            current.replaceWith(updated);
            updateAudioButton();
            window.dispatchEvent(new CustomEvent('janeta:incidents-refreshed'));
        } catch (error) {
            console.error('[JANETA] Incident realtime refresh failed:', error);
        }
    };

    const bind = () => {
        if (!document.querySelector('.ia-page') || !window.Echo) return;
        updateAudioButton();
        window.Echo.private('network-intelligence')
            .listen('.incident.updated', (payload) => {
                const action = payload?.incident?.action;
                console.info('[JANETA] Incident update received:', payload?.incident);
                if (action === 'created' || action === 'reopened') playTone('created');
                else if (action === 'recovered') playTone('recovered');
                refreshIncidentView();
            });
    };

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', bind, { once: true });
    } else {
        bind();
    }
})();
