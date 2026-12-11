{{-- Save and cancel actions --}}
<div class="flex flex-wrap items-center justify-end gap-2">
                <a href="{{ route('dashboard') }}" class="inline-flex h-10 items-center rounded-lg border border-white/10 px-4 text-xs font-medium text-slate-400 hover:text-slate-200">Batal</a>
                <button type="submit" @disabled($allowedTemplates->isEmpty()) class="inline-flex h-10 items-center gap-2 rounded-lg bg-emerald-600 px-5 text-xs font-semibold text-white transition hover:bg-emerald-500 disabled:cursor-not-allowed disabled:opacity-40"><i data-lucide="save" class="h-3.5 w-3.5"></i> Simpan preferensi</button>
            </div>