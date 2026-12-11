/**
 * Incident Availability realtime updates + critical NOC alarm.
 * Place the operator-provided MP3 at public/audio/alarm/file.mp3.
 */
(() => {
    if (window.__janetaIncidentRealtimeBound) return;
    window.__janetaIncidentRealtimeBound = true;

    const ALARM_URL = '/audio/alarm/file.mp3';
    const STORAGE_KEY = 'janeta.incident-alarm.enabled';
    const activeIncidents = new Set();
    const silencedIncidents = new Set();
    let alarmAudio = null;
    let audioEnabled = localStorage.getItem(STORAGE_KEY) !== 'false';
    let audioUnlocked = false;

    const getAudio = () => {
        if (!alarmAudio) {
            alarmAudio = new Audio(ALARM_URL);
            alarmAudio.loop = true;
            alarmAudio.preload = 'auto';
            alarmAudio.volume = 0.82;
            alarmAudio.addEventListener('error', () => console.warn('[JANETA] Alarm MP3 belum tersedia:', ALARM_URL));
        }
        return alarmAudio;
    };

    const hasUnacknowledgedAlarm = () => [...activeIncidents].some(id => !silencedIncidents.has(id));

    const updateControls = () => {
        const toggle = document.querySelector('[data-ia-audio-toggle]');
        const ack = document.querySelector('[data-ia-audio-ack]');
        const count = document.querySelector('[data-ia-audio-count]');
        if (toggle) {
            toggle.textContent = audioEnabled ? '♫ Alarm ON' : '♫ Alarm OFF';
            toggle.setAttribute('aria-pressed', String(audioEnabled));
            toggle.classList.toggle('is-enabled', audioEnabled);
            toggle.classList.toggle('is-disabled', !audioEnabled);
            toggle.setAttribute('aria-label', audioEnabled ? 'Alarm audio aktif. Klik untuk mematikan.' : 'Alarm audio mati. Klik untuk mengaktifkan.');
        }
        if (ack) ack.disabled = !hasUnacknowledgedAlarm();
        if (count) count.textContent = activeIncidents.size ? activeIncidents.size + ' incident aktif' : 'No active alarm';
        document.documentElement.classList.toggle('ia-alarm-active', hasUnacknowledgedAlarm());
    };

    const startAlarm = async () => {
        updateControls();
        if (!audioEnabled || !hasUnacknowledgedAlarm()) return;
        try {
            const audio = getAudio();
            if (audio.paused) { audio.currentTime = 0; await audio.play(); }
            audioUnlocked = true;
        } catch (error) {
            console.warn('[JANETA] Browser menahan autoplay alarm. Klik Alarm ON untuk mengaktifkan.', error);
        }
    };

    const stopAlarm = () => {
        if (alarmAudio && !alarmAudio.paused) { alarmAudio.pause(); alarmAudio.currentTime = 0; }
        updateControls();
    };

    const playRecoveredChime = () => {
        if (!audioEnabled) return;
        try {
            const AudioContext = window.AudioContext || window.webkitAudioContext;
            if (!AudioContext) return;
            const context = new AudioContext();
            [660, 880].forEach((frequency, index) => {
                const oscillator = context.createOscillator();
                const gain = context.createGain();
                const start = context.currentTime + index * 0.16;
                oscillator.type = 'sine';
                oscillator.frequency.value = frequency;
                gain.gain.setValueAtTime(0.0001, start);
                gain.gain.exponentialRampToValueAtTime(0.12, start + 0.025);
                gain.gain.exponentialRampToValueAtTime(0.0001, start + 0.24);
                oscillator.connect(gain);
                gain.connect(context.destination);
                oscillator.start(start);
                oscillator.stop(start + 0.25);
            });
            window.setTimeout(() => context.close(), 700);
        } catch (error) { console.warn('[JANETA] Recovered chime unavailable:', error); }
    };

    const refreshIncidentView = async () => {
        const current = document.querySelector('.ia-page');
        if (!current || !window.Echo) return;
        try {
            const response = await fetch(window.location.href, {
                method: 'GET', credentials: 'same-origin',
                headers: { Accept: 'text/html', 'X-Requested-With': 'XMLHttpRequest', 'X-Incident-Realtime': '1' },
            });
            if (!response.ok) throw new Error('Incident refresh failed: HTTP ' + response.status);
            const parsed = new DOMParser().parseFromString(await response.text(), 'text/html');
            const updated = parsed.querySelector('.ia-page');
            if (!updated || !current.isConnected) return;
            current.replaceWith(updated);
            updateControls();
            window.dispatchEvent(new CustomEvent('janeta:incidents-refreshed'));
        } catch (error) { console.error('[JANETA] Incident realtime refresh failed:', error); }
    };

    const handleIncident = (payload) => {
        const incident = payload && payload.incident ? payload.incident : {};
        const id = String(incident.id || '');
        if (!id) return;

        if (incident.action === 'created' || incident.action === 'reopened') {
            activeIncidents.add(id);
            silencedIncidents.delete(id);
            startAlarm();
        } else if (incident.action === 'recovered' || incident.status === 'recovered') {
            const wasActive = activeIncidents.delete(id);
            silencedIncidents.delete(id);
            if (wasActive) playRecoveredChime();
            if (hasUnacknowledgedAlarm()) startAlarm();
            else stopAlarm();
        }
        updateControls();
        refreshIncidentView();
    };

    const bind = () => {
        const root = document.querySelector('.ia-page');
        if (!root) return;

        try {
            const ids = JSON.parse(root.getAttribute('data-active-incidents') || '[]');
            ids.forEach(id => activeIncidents.add(String(id)));
        } catch (_) {}

        document.addEventListener('click', (event) => {
            const toggle = event.target.closest('[data-ia-audio-toggle]');
            if (toggle) {
                if (!audioEnabled) {
                    audioEnabled = true;
                    localStorage.setItem(STORAGE_KEY, 'true');
                    startAlarm();
                } else if (!audioUnlocked) {
                    startAlarm();
                } else {
                    audioEnabled = false;
                    localStorage.setItem(STORAGE_KEY, 'false');
                    stopAlarm();
                }
                updateControls();
                return;
            }

            const ack = event.target.closest('[data-ia-audio-ack]');
            if (ack) {
                activeIncidents.forEach(id => silencedIncidents.add(id));
                stopAlarm();
            }
        });

        updateControls();
        if (audioEnabled && hasUnacknowledgedAlarm()) startAlarm();
        if (window.Echo) window.Echo.private('network-intelligence').listen('.incident.updated', handleIncident);
    };

    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', bind, { once: true });
    else bind();
})();
