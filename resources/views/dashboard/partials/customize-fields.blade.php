{{-- Template and widget selection fields --}}
<section class="jn-panel p-4 sm:p-5">
                <div class="mb-4 flex items-center gap-3">
                    <span class="grid h-8 w-8 place-items-center rounded-lg bg-sky-500/10 text-sky-400"><i data-lucide="layout-dashboard" class="h-4 w-4"></i></span>
                    <div><h2 class="text-sm font-semibold text-slate-100">Dashboard template</h2><p class="mt-0.5 text-xs text-slate-500">Template yang tersedia untuk role akun ini.</p></div>
                </div>
                <select name="template_id" required class="h-11 w-full rounded-lg border border-white/10 bg-[#191919] px-3 text-sm text-slate-200 outline-none transition focus:border-emerald-500/50">
                    @forelse($allowedTemplates as $template)
                        <option value="{{ $template->id }}" @selected($selectedTemplate == $template->id)>{{ $template->name }}{{ $template->description ? ' — '.$template->description : '' }}</option>
                    @empty
                        <option value="">Belum ada template yang diizinkan</option>
                    @endforelse
                </select>
            </section>

            <section class="jn-panel p-4 sm:p-5">
                <div class="mb-4 flex items-center gap-3">
                    <span class="grid h-8 w-8 place-items-center rounded-lg bg-violet-500/10 text-violet-400"><i data-lucide="blocks" class="h-4 w-4"></i></span>
                    <div><h2 class="text-sm font-semibold text-slate-100">Widget dashboard</h2><p class="mt-0.5 text-xs text-slate-500">Widget wajib akan selalu ditampilkan dan tidak dapat dinonaktifkan.</p></div>
                </div>
                @php($selectedWidgets = old('widgets', json_decode($preference->widgets ?? '[]', true) ?: $allowedWidgets->keys()->all()))
                <div class="grid gap-2 sm:grid-cols-2">
                    @forelse($allowedWidgets as $key => $widget)
                        @php($isRequired = (bool) ($widget->required ?? false))
                        <label class="flex min-w-0 items-start gap-3 rounded-lg border border-white/[.08] bg-white/[.015] p-3 transition hover:border-white/15">
                            <input type="checkbox" name="widgets[]" value="{{ $key }}" class="mt-0.5 h-4 w-4 shrink-0 accent-emerald-500" @checked($isRequired || in_array($key, $selectedWidgets, true)) @disabled($isRequired)>
                            <span class="min-w-0">
                                <span class="block text-xs font-medium text-slate-200">{{ ucwords(str_replace('-', ' ', $key)) }}</span>
                                <span class="mt-1 block text-[11px] leading-4 text-slate-500">{{ $isRequired ? 'Wajib ditampilkan oleh administrator' : 'Tampilkan widget ini pada dashboard' }}</span>
                            </span>
                            @if($isRequired)<span class="ml-auto shrink-0 rounded-full border border-emerald-500/20 px-2 py-0.5 text-[9px] font-semibold uppercase tracking-wide text-emerald-400">Wajib</span>@endif
                        </label>
                    @empty
                        <p class="col-span-full rounded-lg border border-dashed border-white/10 px-4 py-8 text-center text-xs text-slate-500">Belum ada widget yang diizinkan untuk role akun ini.</p>
                    @endforelse
                </div>
            </section>