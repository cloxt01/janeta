{{-- Dashboard feedback messages --}}
@if(session('success'))
            <div class="mb-4 rounded-lg border border-emerald-500/20 bg-emerald-500/[.06] px-4 py-3 text-xs text-emerald-300">{{ session('success') }}</div>
        @endif