{{-- One role's template and widget permissions form --}}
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