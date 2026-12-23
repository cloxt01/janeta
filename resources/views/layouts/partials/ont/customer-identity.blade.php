<div class="customer-identity mb-5 rounded-xl border border-[#294333] bg-[#14281d] p-4">
    <div class="mb-3 flex items-center gap-2">
        <div class="grid h-8 w-8 shrink-0 place-items-center rounded-lg bg-[#1b3a28] text-[#4cd286]">
            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                <path stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"
                    d="M16 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2m16 0v-2a4 4 0 0 0-3-3.87M10 7a4 4 0 1 1-8 0 4 4 0 0 1 8 0zm10 4a4 4 0 1 0-4-4"/>
            </svg>
        </div>

        <div>
            <h3 class="text-xs font-semibold text-[#4cd286]">Informasi Pelanggan</h3>
            <p class="mt-0.5 text-[10px] text-[#8a8a8a]">Identitas pelanggan terhubung</p>
        </div>
    </div>

    <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
        <div class="min-w-0 rounded-lg border border-[#294333] bg-[#17291e] p-3">
            <p class="text-[10px] font-semibold uppercase tracking-wider text-[#8a8a8a]">
                Customer ID
            </p>

            <div class="mt-1 flex items-center justify-between gap-2">
                <p class="min-w-0 truncate text-sm font-semibold text-[#f2f2f2]">
                    {{ $customerId ?: '-' }}
                </p>

                @if(filled($customerId) && $customerId !== '-')
                    <button type="button"
                        data-copy="{{ $customerId }}"
                        class="copy-value shrink-0 text-[#8a8a8a] hover:text-[#4cd286]"
                        title="Salin Customer ID">
                        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <rect x="8" y="8" width="13" height="13" rx="2" stroke-width="1.7"/>
                            <path stroke-linecap="round" stroke-width="1.7"
                                d="M16 8V5a2 2 0 0 0-2-2H5a2 2 0 0 0-2 2v9a2 2 0 0 0 2 2h3"/>
                        </svg>
                    </button>
                @endif
            </div>
        </div>

        <div class="min-w-0 rounded-lg border border-[#294333] bg-[#17291e] p-3">
            <p class="text-[10px] font-semibold uppercase tracking-wider text-[#8a8a8a]">
                Nama Pelanggan
            </p>

            <div class="mt-1 flex items-center justify-between gap-2">
                <p class="min-w-0 truncate text-sm font-semibold text-[#f2f2f2]">
                    {{ $customerName ?: '-' }}
                </p>

                @if(filled($customerName) && $customerName !== '-')
                    <button type="button"
                        data-copy="{{ $customerName }}"
                        class="copy-value shrink-0 text-[#8a8a8a] hover:text-[#4cd286]"
                        title="Salin nama pelanggan">
                        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <rect x="8" y="8" width="13" height="13" rx="2" stroke-width="1.7"/>
                            <path stroke-linecap="round" stroke-width="1.7"
                                d="M16 8V5a2 2 0 0 0-2-2H5a2 2 0 0 0-2 2v9a2 2 0 0 0 2 2h3"/>
                        </svg>
                    </button>
                @endif
            </div>
        </div>
        <div class="min-w-0 rounded-lg border border-[#294333] bg-[#17291e] p-3">
            <p class="text-[10px] font-semibold uppercase tracking-wider text-[#8a8a8a]">
                Serial Number (ONT)
            </p>

            <div class="mt-1 flex items-center justify-between gap-2">
                <p class="min-w-0 truncate font-mono text-xs font-semibold text-[#f2f2f2]">
                    {{ $sn ?: '-' }}
                </p>

                @if(filled($sn) && $sn !== '-')
                    <button type="button"
                        data-copy="{{ $sn }}"
                        class="copy-value shrink-0 text-[#8a8a8a] hover:text-[#4cd286]"
                        title="Salin Serial Number">
                        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <rect x="8" y="8" width="13" height="13" rx="2" stroke-width="1.7"/>
                            <path stroke-linecap="round" stroke-width="1.7"
                                d="M16 8V5a2 2 0 0 0-2-2H5a2 2 0 0 0-2 2v9a2 2 0 0 0 2 2h3"/>
                        </svg>
                    </button>
                @endif
            </div>
        </div>
    </div>
</div>