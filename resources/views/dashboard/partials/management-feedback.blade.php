{{-- Dashboard management validation and success feedback --}}
@if(session('success'))
            <div class="mb-4 rounded-lg border border-emerald-500/20 bg-emerald-500/[.07] px-4 py-3 text-xs text-emerald-300">{{ session('success') }}</div>
        @endif
        @if($errors->any())
            <div class="mb-4 rounded-lg border border-rose-500/20 bg-rose-500/[.07] px-4 py-3 text-xs text-rose-300">{{ $errors->first() }}</div>
        @endif