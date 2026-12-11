/**
 * Incident Availability realtime updates + critical NOC alarm.
 * Operator adds the MP3 at public/audio/alarm/file.mp3.
 */
(() => {
    if (window.__janetaIncidentRealtimeBound) return;
    window.__janetaIncidentRealtimeBound = true;

    const ALARM_URL = '/audio/alarm/file.mp3';
    const STORAGE_KEY = 'janeta.incident-alarm.enabled';
    const ACK_KEY = 'janeta.incident-alarm.acknowledged';
    const activeIncidents = new Set();
    let alarmAudio = null;
    let audioEnabled = localStorage.getItem(STORAGE_KEY) !== 'false';
    let acknowledged = new Set();

    try { acknowledged = new Set(JSON.parse(sessionStorage.getItem(ACK_KEY) || '[]')); } catch (_) {}

    const saveAcknowledged = () => sessionStorage.setItem(ACK_KEY, JSON.stringify([...acknowledged]));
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

    const updateControls = () => {
        const toggle = document.querySelector('[data-ia-audio-toggle]');
        const ack = document.querySelector('[data-ia-audio-ack]');
        const count = document.querySelector('[data-ia-audio-count]');
        if (toggle) {
            toggle.textContent = audioEnabled ? '♫ Alarm ON' : '♫ Alarm OFF';
            toggle.setAttribute('aria-pressed', String(audioEnabled));
            toggle.classList.toggle('is-muted', !audioEnabled);
        }
        if (ack) ack.disabled = activeIncidents.size === 0;
        if (count) count.textContent = activeIncidents.size ? activeIncidents.size + ' critical active' : 'No active alarm';
        document.documentElement.classList.toggle('ia-alarm-active', activeIncidents.size > 0);
    };

    const startAlarm = async () => {
        updateControls();
        if (!audioEnabled || activeIncidents.size === 0) return;
        try {
            const audio = getAudio();
            if (audio.paused) { audio.currentTime = 0; await audio.play(); }
        } catch (error) {
            console.warn('[JANETA] Browser menahan autoplay alarm. Klik Alarm ON untuk mengaktifkan.', error);
        }
    };

    const stopAlarm = () => {
        if (alarmAudio && !alarmAudio.paused) { alarmAudio.pause(); alarmAudio.currentTime = 0; }
        updateControls();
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
            const html = await response.text();
            const parsed = new DOMParser().parseFromString(html, 'text/html');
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
            acknowledged.delete(id);
            saveAcknowledged();
            startAlarm();
        } else if (incident.action === 'recovered' || incident.status === 'recovered') {
            const wasActive = activeIncidents.delete(id);
            acknowledged.delete(id);
            saveAcknowledged();
            if (wasActive) playRecoveredChime();
            if (activeIncidents.size === 0) stopAlarm();
            else updateControls();
        } else {
            updateControls();
        }
        refreshIncidentView();
    };

    const bind = () => {
        document.addEventListener('click', (event) => {
            const toggle = event.target.closest('[data-ia-audio-toggle]');
            if (toggle) {
                audioEnabled = !audioEnabled;
                localStorage.setItem(STORAGE_KEY, String(audioEnabled));
                if (audioEnabled) startAlarm(); else stopAlarm();
                updateControls();
                return;
            }
            const ack = event.target.closest('[data-ia-audio-ack]');
            if (ack) {
                activeIncidents.forEach(id => acknowledged.add(id));
                saveAcknowledged();
                activeIncidents.clear();
                stopAlarm();
            }
        });
        updateControls();
        if (!document.querySelector('.ia-page') || !window.Echo) return;
        window.Echo.private('network-intelligence').listen('.incident.updated', handleIncident);
    };

    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', bind, { once: true });
    else bind();
})();
