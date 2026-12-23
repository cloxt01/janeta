<x-layouts.dashboard title="Cari ONT">

    {{-- PAGE HEADER --}}
    <div class="mb-6">
        <div class="mb-3 text-[10px] font-semibold uppercase tracking-[0.12em] text-[#8a8a8a]">
            Workspace · Cari ONT
        </div>

        <h1 class="text-[26px] font-semibold leading-none tracking-tight text-[#f2f2f2]">
            Pencarian <span class="text-[#8a8a8a]">ONT.</span>
        </h1>

        <p class="mt-2.5 text-xs text-[#a0a0a0]">
            Tarik status, daya optik, WAN, dan informasi perangkat langsung dari OLT
        </p>
    </div>

    {{-- SEARCH --}}
    <form id="ontSearchForm"
          data-api-url="{{ route('api.v1.ont.lookup') }}"
          data-search-url="{{ route('api.v1.ont.search') }}"
          data-processing-url="{{ route('api.v1.ont.processing', ['uuid' => '__UUID__']) }}"
          class="mb-6 flex flex-col gap-2 sm:flex-row">

        <select id="ontSearchMode" aria-label="Metode pencarian" class="h-11 rounded-full border border-[#3a3a3a] bg-[#1c1c1c] px-4 text-sm text-[#e5e5e5]">
            <option value="description">By Description</option>
            <option value="serial">By Serial Number</option>
            <option value="location">By OLT / F/S/P / ONT ID</option>
        </select>

        <div id="ontLocationFields" class="hidden flex-1 flex-wrap gap-2">
            <select id="ontLocationOlt" aria-label="OLT" class="h-11 rounded-xl border border-[#3a3a3a] bg-[#1c1c1c] px-3 text-sm text-white">
                <option value="">Pilih OLT</option>
                @foreach ($olts as $olt)
                    <option value="{{ $olt->name }}">{{ $olt->name }}</option>
                @endforeach
            </select>
            @foreach (['frame' => 'Frame', 'slot' => 'Slot', 'port' => 'Port', 'ont_id' => 'ONT ID'] as $key => $label)
                <input id="ontLocation_{{ $key }}" type="number" min="0" step="1" placeholder="{{ $label }}" aria-label="{{ $label }}" class="h-11 w-20 rounded-xl border border-[#3a3a3a] bg-[#1c1c1c] px-3 text-sm text-white">
            @endforeach
        </div>

        <div id="ontTextField" class="relative flex-1">
            <span class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-4 text-[#777]">
                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                          d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/>
                </svg>
            </span>

            <input
                id="customerId"
                name="id"
                value="{{ request('id') }}"
                placeholder="Cari ID Customer, description, atau serial number..."
                required
                autocomplete="off"
                class="h-11 w-full rounded-full border border-[#3a3a3a] bg-[#1c1c1c] pl-11 pr-5 text-sm text-[#e5e5e5] outline-none transition placeholder:text-[#777] focus:border-[#5a5a5a]"
            >
            <div id="ontSuggestions" class="absolute left-0 right-0 top-full z-50 mt-2 hidden max-h-72 overflow-y-auto rounded-xl border border-[#3a3a3a] bg-[#1c1c1c] shadow-xl" role="listbox"></div>
        </div>

        <button id="searchButton" type="submit"
                class="h-11 rounded-full bg-[#164194] px-7 text-sm font-semibold text-white transition-colors hover:bg-[#1d50ad] disabled:cursor-not-allowed disabled:opacity-60">
            <span id="searchButtonText">Cari Perangkat</span>
        </button>
    </form>

    {{-- ERROR --}}
    <div id="ontError"
         role="alert"
         class="mb-6 hidden rounded-2xl border border-[#5e2b2b] bg-[#2a1717] px-5 py-3.5 text-sm text-[#f08a8a]">
    </div>

    {{-- EMPTY STATE (digantikan processing / result) --}}
    <div id="ontEmpty"
         class="rounded-2xl border border-dashed border-[#3a3a3a] bg-[#1c1c1c] px-6 py-14 text-center">

        <div class="mx-auto mb-3 grid h-11 w-11 place-items-center rounded-full border border-[#3a3a3a] bg-[#242424] text-[#777]">
            <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                <path stroke-linecap="round"
                      stroke-linejoin="round"
                      stroke-width="1.8"
                      d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/>
            </svg>
        </div>

        <h3 class="text-sm font-medium text-[#d0d0d0]">Cari perangkat ONT</h3>

        <p class="mt-1 text-xs text-[#8a8a8a]">
            Masukkan ID Customer, description, atau serial number ONT.
        </p>
    </div>

    {{-- HOST: partial processing & result ditampilkan di sini --}}
    <div id="ontStageHost" class="hidden"></div>

    <script>
        document.addEventListener('DOMContentLoaded', () => {

            const form = document.getElementById('ontSearchForm');
            const input = document.getElementById('customerId');
            const button = document.getElementById('searchButton');
            const buttonText = document.getElementById('searchButtonText');

            const errorBox = document.getElementById('ontError');
            const emptyBox = document.getElementById('ontEmpty');
            const host = document.getElementById('ontStageHost');

            const mode = document.getElementById('ontSearchMode');
            const locationFields = document.getElementById('ontLocationFields');
            const textField = document.getElementById('ontTextField');
            const locationKeys = ['frame', 'slot', 'port', 'ont_id'];
            const locationInputs = locationKeys.map(key => document.getElementById('ontLocation_' + key));
            const locationOlt = document.getElementById('ontLocationOlt');
            const suggestions = document.getElementById('ontSuggestions');
            let searchTimer;
            let searchAbort;
            let searchVersion = 0;

            function hideSuggestions() {
                searchVersion++;
                clearTimeout(searchTimer);
                searchAbort?.abort();
                suggestions.replaceChildren();
                suggestions.classList.add('hidden');
            }

            function updateMode() {
                hideSuggestions();
                input.value = '';
                const location = mode.value === 'location';
                textField.classList.toggle('hidden', location);
                locationFields.classList.toggle('hidden', !location);
                locationFields.classList.toggle('flex', location);
                input.required = !location;
                locationOlt.required = location;
                locationInputs.forEach(el => el.required = location);
                input.placeholder = mode.value === 'serial' ? 'Masukkan serial number ONT...' : 'Masukkan description ONT...';
            }
            mode.addEventListener('change', updateMode);
            input.placeholder = mode.value === 'serial' ? 'Masukkan serial number ONT...' : 'Masukkan description ONT...';
            input.addEventListener('input', () => {
                hideSuggestions();
                const q = input.value.trim();
                if (q.length < 3 || !form.dataset.searchUrl) return;
                const version = searchVersion;
                searchTimer = setTimeout(async () => {
                    searchAbort = new AbortController();
                    try {
                        const url = new URL(form.dataset.searchUrl, window.location.origin);
                        url.searchParams.set('q', q);
                        url.searchParams.set('mode', mode.value);
                        const response = await fetch(url, {
                            credentials: 'same-origin',
                            headers: { 'Accept': 'application/json' },
                            signal: searchAbort.signal
                        });
                        if (!response.ok) return;
                        const body = await response.json();
                        if (version !== searchVersion) return;
                        suggestions.replaceChildren();
                        for (const item of (body.data ?? [])) {
                            const row = document.createElement('button');
                            row.type = 'button';
                            row.className = 'block w-full border-b border-[#333] px-4 py-3 text-left text-sm text-[#eee] hover:bg-[#303030]';
                            const title = document.createElement('div');
                            title.textContent = item.description || item.customer_id || item.serial_number;
                            const detail = document.createElement('div');
                            detail.className = 'mt-1 text-xs text-[#aaa]';
                            detail.textContent = [item.serial_number, item.olt, item.position].filter(Boolean).join(' · ');
                            row.append(title, detail);
                            row.addEventListener('click', () => {
                                input.value = mode.value === 'serial' ? (item.serial_number || '') : (item.description || item.customer_id || '');
                                hideSuggestions();
                                form.requestSubmit();
                            });
                            suggestions.append(row);
                        }
                        suggestions.classList.toggle('hidden', !suggestions.childElementCount);
                    } catch (error) {
                        if (error.name !== 'AbortError') console.warn('[JANETA] Suggestion search failed:', error);
                    }
                }, 300);
            });
            document.addEventListener('click', event => {
                if (!form.contains(event.target)) hideSuggestions();
            });
            input.addEventListener('keydown', event => {
                if (event.key === 'Escape') hideSuggestions();
            });

            let requestSequence = 0;
            let mountSequence = 0;

            // --------------------------------------------------
            // UI HELPERS
            // --------------------------------------------------

            function setSearchLoading(loading) {
                button.disabled = loading;
                button.setAttribute('aria-busy', loading ? 'true' : 'false');

                buttonText.textContent = loading
                    ? 'Mencari Perangkat...'
                    : 'Cari Perangkat';

                button.classList.toggle('opacity-60', loading);
                button.classList.toggle('cursor-not-allowed', loading);
            }

            function showError(message) {
                errorBox.textContent =
                    message || 'Terjadi kesalahan yang tidak diketahui.';

                errorBox.classList.remove('hidden');
            }

            function clearError() {
                errorBox.classList.add('hidden');
                errorBox.textContent = '';
            }

            function getRequestId(body) {
                return (
                    body?.data?.request_id ??
                    body?.request_id ??
                    body?.data?.uuid ??
                    body?.uuid ??
                    null
                );
            }

            // --------------------------------------------------
            // MOUNT / UNMOUNT PARTIAL (processing & result)
            // --------------------------------------------------

            function unmountStage() {
                mountSequence++;

                try {
                    window.__ontCleanup?.();
                } catch (error) {
                    console.error('[JANETA] Cleanup error:', error);
                }

                window.__ontCleanup = null;

                host.innerHTML = '';
                host.classList.add('hidden');

                // jaga-jaga kalau popup result sedang terbuka
                document.body.style.overflow = '';
            }

            async function mountPartial(url) {
                const seq = ++mountSequence;

                const target = new URL(url, window.location.origin);

                const response = await fetch(target, {
                    method: 'GET',
                    credentials: 'same-origin',
                    headers: {
                        'Accept': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                });

                // dibatalkan oleh pencarian baru / tombol kembali
                if (seq !== mountSequence) return false;

                if (!response.ok) {
                    throw new Error(
                        `Gagal memuat tampilan (HTTP ${response.status}).`
                    );
                }

                const payload = await response.json();
                if (typeof payload.html !== 'string') {
                    throw new Error('Respons API tidak berisi tampilan ONT.');
                }
                const html = payload.html;

                if (seq !== mountSequence) return false;

                // bersihkan tampilan sebelumnya (processing -> result)
                unmountStage();

                clearError();
                emptyBox.classList.add('hidden');
                host.classList.remove('hidden');
                host.innerHTML = html;

                // <script> hasil innerHTML tidak dijalankan browser,
                // jadi dibuat ulang agar tereksekusi.
                host.querySelectorAll('script').forEach(old => {
                    const script = document.createElement('script');

                    [...old.attributes].forEach(attr => {
                        script.setAttribute(attr.name, attr.value);
                    });

                    script.textContent = old.textContent;
                    old.replaceWith(script);
                });

                window.lucide?.createIcons();

                return true;
            }

            function openProcessing(requestId) {
                if (!requestId) {
                    throw new Error('Requests ID tidak ditemukan.');
                }

                const template = form.dataset.processingUrl;

                if (!template) {
                    throw new Error('URL halaman processing belum dikonfigurasi.');
                }

                const url = template.replace(
                    '__UUID__',
                    encodeURIComponent(String(requestId))
                );

                return mountPartial(url);
            }

            window.addEventListener('ont:completed', async (event) => {
                event.preventDefault();

                try {
                    const mounted = await mountPartial(event.detail.resultUrl);

                    if (mounted) {
                        setSearchLoading(false);
                    }
                } catch (error) {
                    console.error('[JANETA] Result mount error:', error);
                    showError(error.message);
                    setSearchLoading(false);
                }
            });

            window.addEventListener('ont:back', (event) => {
                event.preventDefault();

                unmountStage();
                clearError();

                emptyBox.classList.remove('hidden');

                setSearchLoading(false);

                // Scroll kembali ke form pencarian
                form.scrollIntoView({
                    behavior: 'smooth',
                    block: 'center'
                });

                // Aktifkan input dan fokus
                input.disabled = false;

                setTimeout(() => {
                    input.focus({ preventScroll: true });
                    input.select();
                }, 350);
            });

            window.addEventListener('ont:processing-failed', () => {
                setSearchLoading(false);

                form.scrollIntoView({
                    behavior: 'smooth',
                    block: 'center'
                });

                input.focus({ preventScroll: true });
            });
            // --------------------------------------------------
            // SUBMIT
            // --------------------------------------------------

            form.addEventListener('submit', async (event) => {
                event.preventDefault();
                if (button.disabled) {
                    return;
                }
                hideSuggestions();
                const location = mode.value === 'location';
                const id = location ? 'location' : input.value.trim();

                if (!id) {
                    input.focus();
                    return;
                }

                const currentSequence = ++requestSequence;

                unmountStage();
                clearError();
                emptyBox.classList.add('hidden');

                setSearchLoading(true);

                try {
                    const apiUrl = form.dataset.apiUrl;

                    if (!apiUrl) {
                        throw new Error('URL API lookup belum dikonfigurasi.');
                    }

                    const url = new URL(apiUrl, window.location.origin);

                    url.searchParams.set('id', id);
                    url.searchParams.set('mode', mode.value);
                    if (location) {
                        url.searchParams.set('olt', locationOlt.value);
                        locationKeys.forEach((key, i) => url.searchParams.set(key, locationInputs[i].value));
                    }
                    url.searchParams.set('wifi', '1');

                    const response = await fetch(url, {
                        method: 'GET',
                        credentials: 'same-origin',

                        headers: {
                            'Accept': 'application/json',
                            'X-Requested-With': 'XMLHttpRequest'
                        }
                    });

                    if (currentSequence !== requestSequence) {
                        return;
                    }

                    const contentType =
                        response.headers.get('content-type') || '';

                    if (!contentType.includes('application/json')) {
                        const raw = await response.text();

                        console.error(
                            '[JANETA] Non-JSON response:',
                            raw.substring(0, 1000)
                        );

                        throw new Error(
                            `API tidak mengembalikan JSON. HTTP ${response.status}. Periksa autentikasi dan middleware.`
                        );
                    }

                    const body = await response.json();

                    console.log('[JANETA] API response:', body);

                    if (!response.ok) {
                        throw new Error(
                            body.message ||
                            `Request gagal dengan HTTP ${response.status}.`
                        );
                    }

                    if (response.status !== 202) {
                        throw new Error(
                            body.message ||
                            `Response lookup tidak sesuai. HTTP ${response.status}.`
                        );
                    }

                    const requestId = getRequestId(body);

                    if (!requestId) {
                        throw new Error(
                            body.message ||
                            'Requests ID lookup tidak ditemukan.'
                        );
                    }

                    await openProcessing(requestId);

                } catch (error) {
                    if (currentSequence !== requestSequence) {
                        return;
                    }

                    console.error('[JANETA] Lookup error:', error);

                    let message = error.message;

                    if (
                        error.name === 'TypeError' &&
                        message === 'Failed to fetch'
                    ) {
                        message =
                            'Tidak dapat menghubungi API. Periksa koneksi server dan autentikasi.';
                    }

                    showError(message);
                    emptyBox.classList.remove('hidden');

                } finally {

                }
            });

            const resumeId = new URLSearchParams(window.location.search).get('request');

            if (resumeId) {
                // refresh / buka link lama: muat ulang request yang sama
                emptyBox.classList.add('hidden');

                Promise.resolve()
                    .then(() => openProcessing(resumeId))
                    .catch(error => {
                        showError(error.message);
                        setSearchLoading(false);
                        emptyBox.classList.remove('hidden');
                    });
            } else if (input.value.trim()) {
                form.requestSubmit();
            }

        });
    </script>

</x-layouts.dashboard>
