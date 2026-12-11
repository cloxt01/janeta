<x-layouts.dashboard title="Dashboard Management">
    <div class="mx-auto max-w-6xl">
        <header class="mb-6">
            <p class="text-[10px] font-semibold uppercase tracking-[.2em] text-emerald-400">JANETA / ADMINISTRATION</p>
            <h1 class="mt-2 text-2xl font-semibold tracking-tight text-slate-100">Dashboard Management</h1>
            <p class="mt-1 text-sm text-slate-500">Atur template dan hak penggunaan widget berdasarkan role.</p>
        </header>

        @if(session('success'))
            <div class="mb-4 rounded-lg border border-emerald-500/20 bg-emerald-500/[.07] px-4 py-3 text-xs text-emerald-300">{{ session('success') }}</div>
        @endif
        @if($errors->any())
            <div class="mb-4 rounded-lg border border-rose-500/20 bg-rose-500/[.07] px-4 py-3 text-xs text-rose-300">{{ $errors->first() }}</div>
        @endif

        <div class="space-y-4">
            @foreach($roles as $role)
                <form method="POST" action="{{ route('dashboard-management.roles.update', $role) }}" class="jn-panel overflow-hidden">
                    @csrf
                    @method('PUT')
                    <div class="flex flex-wrap items-center justify-between gap-3 border-b border-white/[.07] px-4 py-4 sm:px-5">
                        <div class="flex min-w-0 items-center gap-3">
                            <span class="grid h-9 w-9 shrink-0 place-items-center rounded-lg bg-white/[.05] text-slate-300"><i data-lucide="users" class="h-4 w-4"></i></span>
                            <div class="min-w-0"><h2 class="text-sm font-semibold text-slate-100">{{ $role->display_name }}</h2><p class="mt-0.5 text-[11px] text-slate-500">{{ $role->users->count() }} pengguna <span class="px-1 text-slate-700">·</span> {{ $role->name }}</p></div>
                        </div>
                        @if($role->name === 'super-admin')
                            <span class="rounded-full border border-emerald-500/20 bg-emerald-500/[.06] px-3 py-1 text-[10px] font-semibold text-emerald-400">Full access</span>
                        @else
                            <button type="submit" class="inline-flex h-9 items-center gap-2 rounded-lg bg-emerald-600 px-4 text-xs font-semibold text-white transition hover:bg-emerald-500"><i data-lucide="save" class="h-3.5 w-3.5"></i> Simpan role</button>
                        @endif
                    </div>

                    @if($role->name !== 'super-admin')
                        <div class="grid gap-6 p-4 sm:p-5 lg:grid-cols-2">
                            <section>
                                <div class="mb-3"><h3 class="text-xs font-semibold text-slate-200">Template yang diizinkan</h3><p class="mt-1 text-[11px] text-slate-500">Pengguna dengan role ini dapat memilih template berikut.</p></div>
                                <div class="space-y-2">
                                    @foreach($templates as $template)
                                        <label class="flex items-start gap-2.5 rounded-lg border border-white/[.06] px-3 py-2.5 text-xs text-slate-300 hover:bg-white/[.02]">
                                            <input type="checkbox" name="templates[]" value="{{ $template->id }}" class="mt-0.5 h-3.5 w-3.5 accent-emerald-500" @checked($roleTemplates->get($role->id, collect())->contains('template_id', $template->id))>
                                            <span><span class="block font-medium">{{ $template->name }}</span>@if($template->description)<span class="mt-0.5 block text-[10px] text-slate-500">{{ $template->description }}</span>@endif</span>
                                        </label>
                                    @endforeach
                                </div>
                                <label class="mt-4 block text-[11px] font-medium text-slate-400">Default template
                                    <select name="default_template" required class="mt-1.5 h-10 w-full rounded-lg border border-white/10 bg-[#191919] px-3 text-xs text-slate-200 outline-none focus:border-emerald-500/50">
                                        @foreach($templates as $template)
                                            <option value="{{ $template->id }}" @selected($roleTemplates->get($role->id, collect())->firstWhere('is_default', true)?->template_id == $template->id)>{{ $template->name }}</option>
                                        @endforeach
                                    </select>
                                </label>
                            </section>

                            <section>
                                <div class="mb-3"><h3 class="text-xs font-semibold text-slate-200">Widget permissions</h3><p class="mt-1 text-[11px] text-slate-500">Tentukan widget yang boleh digunakan dan widget wajib.</p></div>
                                <div class="grid gap-2 sm:grid-cols-2">
                                    @foreach($widgets as $key => $widget)
                                        @php($setting = $roleWidgets->get($role->id, collect())->firstWhere('widget_key', $key))
                                        <div class="rounded-lg border border-white/[.07] p-3">
                                            <label class="flex items-start gap-2 text-xs text-slate-300"><input type="checkbox" name="widgets[{{ $key }}][allowed]" value="1" class="mt-0.5 h-3.5 w-3.5 accent-emerald-500" @checked($setting?->allowed)><span class="font-medium">{{ $widget['title'] }}</span></label>
                                            <label class="mt-2 flex items-center gap-2 pl-5 text-[10px] text-slate-500"><input type="checkbox" name="widgets[{{ $key }}][required]" value="1" class="h-3 w-3 accent-emerald-500" @checked($setting?->required) @disabled(! $setting?->allowed)>Wajib ditampilkan</label>
                                            <p class="mt-1 pl-5 text-[10px] text-slate-600">{{ $widget['group'] }}</p>
                                        </div>
                                    @endforeach
                                </div>
                            </section>
                        </div>
                    @else
                        <div class="px-5 py-4 text-xs text-slate-500">Role super-admin tidak dapat dibatasi melalui konfigurasi ini.</div>
                    @endif
                </form>
            @endforeach
        </div>
    </div>
</x-layouts.dashboard>