<x-layouts.dashboard title="Dashboard Management">
    <div class="mb-7">
        <p class="text-xs font-semibold uppercase tracking-[.2em] text-sky-500">JANETA / ADMINISTRATION</p>
        <h1 class="mt-2 text-3xl font-bold">Dashboard Management</h1>
        <p class="mt-1 text-sm text-slate-500">Atur template, widget, dan tingkat kustomisasi dashboard berdasarkan role.</p>
    </div>
    @if(session('success'))<div class="mb-4 rounded-lg border border-emerald-500/30 bg-emerald-500/10 p-3 text-sm text-emerald-300">{{ session('success') }}</div>@endif
    <div class="space-y-5">
        @foreach($roles as $role)
            <form method="POST" action="{{ route('dashboard-management.roles.update', $role) }}" class="rounded-xl border border-slate-500/20 bg-slate-900/50 p-5">
                @csrf @method('PUT')
                <div class="mb-4 flex items-center justify-between"><div><h2 class="font-semibold">{{ $role->display_name }}</h2><p class="text-xs text-slate-500">{{ $role->users->count() }} pengguna · {{ $role->name }}</p></div>@if($role->name === 'super-admin')<span class="text-xs text-sky-400">Full access</span>@else<button class="rounded-lg bg-sky-600 px-4 py-2 text-xs font-semibold text-white">Simpan Role</button>@endif</div>
                @if($role->name !== 'super-admin')
                    <div class="grid gap-5 lg:grid-cols-2">
                        <section><h3 class="mb-2 text-xs font-semibold uppercase tracking-wider text-slate-400">Template yang diizinkan</h3>
                            <div class="space-y-2">@foreach($templates as $template)<label class="flex items-center gap-2 text-sm"><input type="checkbox" name="templates[]" value="{{ $template->id }}" @checked(($roleTemplates->get($role->id, collect())->contains('template_id', $template->id)))>{{ $template->name }}</label>@endforeach</div>
                            <label class="mt-4 block text-xs text-slate-400">Default template<select name="default_template" required class="mt-1 block w-full rounded-lg border border-slate-500/30 bg-slate-950 p-2 text-sm">@foreach($templates as $template)<option value="{{ $template->id }}" @selected($roleTemplates->get($role->id, collect())->firstWhere('is_default', true)?->template_id == $template->id)>{{ $template->name }}</option>@endforeach</select></label>
                        </section>
                        <section><h3 class="mb-2 text-xs font-semibold uppercase tracking-wider text-slate-400">Widget permissions</h3><div class="grid gap-2 sm:grid-cols-2">@foreach($widgets as $key => $widget)@php($setting = $roleWidgets->get($role->id, collect())->firstWhere('widget_key', $key))<div class="rounded-lg border border-slate-500/15 p-2"><label class="flex items-center gap-2 text-sm"><input type="checkbox" name="widgets[{{ $key }}][allowed]" value="1" @checked($setting?->allowed)>{{ $widget['title'] }}</label><label class="mt-1 flex items-center gap-2 pl-5 text-xs text-slate-500"><input type="checkbox" name="widgets[{{ $key }}][required]" value="1" @checked($setting?->required)>Wajib ditampilkan</label></div>@endforeach</div></section>
                    </div>
                @endif
            </form>
        @endforeach
    </div>
</x-layouts.dashboard>