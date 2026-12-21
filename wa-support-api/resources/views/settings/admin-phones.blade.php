<x-app-layout>
    <x-slot name="header">
        <div>
            <h1 class="text-lg font-bold text-slate-900">{{ __('Admin-only numbers') }}</h1>
            <p class="pcv-topbar-meta mt-0.5">{{ __('Private WhatsApp lines visible only to administrators — never shown to regular staff.') }}</p>
        </div>
    </x-slot>

    <div
        class="max-w-4xl space-y-6"
        x-data="{
            q: '',
            lines: @js(old('phones', $phoneLines) ?? ''),
            chats: @js($existingChats),
            get selectedPhones() {
                const set = {};
                String(this.lines || '').split(/\r?\n/).forEach((line) => {
                    const t = line.trim();
                    if (!t || t.startsWith('#')) return;
                    const raw = t.includes(',') ? t.split(',')[0].trim() : t;
                    const digits = raw.replace(/\D+/g, '');
                    if (digits) set[digits] = true;
                });
                return set;
            },
            get filtered() {
                const needle = (this.q || '').toLowerCase().trim();
                if (!needle) return this.chats;
                return this.chats.filter((c) =>
                    (c.label + ' ' + c.phone + ' ' + (c.preview || '')).toLowerCase().includes(needle)
                );
            },
            isChecked(phone) {
                return !!this.selectedPhones[String(phone || '').replace(/\D+/g, '')];
            },
            toggleChat(chat) {
                const phone = String(chat.phone || '').replace(/\D+/g, '');
                if (!phone) return;
                const selected = { ...this.selectedPhones };
                if (selected[phone]) {
                    delete selected[phone];
                } else {
                    selected[phone] = true;
                }
                // Rebuild textarea: keep labels from chats when possible, preserve custom labels for phones still listed.
                const labelByPhone = {};
                String(this.lines || '').split(/\r?\n/).forEach((line) => {
                    const t = line.trim();
                    if (!t || t.startsWith('#')) return;
                    if (!t.includes(',')) return;
                    const [raw, ...rest] = t.split(',');
                    const digits = String(raw || '').replace(/\D+/g, '');
                    const lab = rest.join(',').trim();
                    if (digits && lab) labelByPhone[digits] = lab;
                });
                this.chats.forEach((c) => {
                    const p = String(c.phone || '').replace(/\D+/g, '');
                    if (p && c.name) labelByPhone[p] = c.name;
                });
                const out = Object.keys(selected).sort().map((p) => {
                    const lab = labelByPhone[p];
                    return lab ? (p + ', ' + lab) : p;
                });
                this.lines = out.join('\n');
            },
            selectedCount() {
                return Object.keys(this.selectedPhones).length;
            }
        }"
    >
        <div class="rounded-xl border border-emerald-200 bg-gradient-to-br from-emerald-50 to-white px-5 py-4 shadow-sm">
            <div class="flex gap-3">
                <div class="mt-0.5 flex h-10 w-10 shrink-0 items-center justify-center rounded-full bg-[#427431] text-white">
                    <i class="fas fa-shield-halved"></i>
                </div>
                <div>
                    <p class="text-sm font-semibold text-slate-900">{{ __('Restricted inbox access') }}</p>
                    <p class="mt-1 text-sm text-slate-600 leading-relaxed">
                        {{ __('Numbers on this list are exclusive to administrators. Regular staff cannot open, transfer, or reply to these chats in the web app or mobile app.') }}
                    </p>
                </div>
            </div>
        </div>

        <div class="pcv-panel">
            <div class="pcv-panel-head">
                <h2>{{ __('Pick from existing chats') }}</h2>
                <span class="text-xs font-medium text-slate-500" x-text="selectedCount() + ' {{ __('selected') }}'"></span>
            </div>
            <div class="p-4 sm:p-5 space-y-3">
                <p class="text-sm text-slate-600 leading-relaxed">
                    {{ __('Tick a chat to add it to the admin-only list. Untick to remove. You can still edit the list manually below.') }}
                </p>
                <div class="relative">
                    <input
                        type="search"
                        x-model="q"
                        placeholder="{{ __('Search name, phone, or message…') }}"
                        class="w-full rounded-xl border border-slate-300 pl-10 pr-3 py-2.5 text-sm focus:border-[#427431] focus:ring-[#427431]"
                        autocomplete="off"
                    >
                    <i class="fas fa-search absolute left-3.5 top-1/2 -translate-y-1/2 text-slate-400 text-sm"></i>
                </div>
                <div class="rounded-xl border border-slate-200 overflow-hidden bg-white">
                    <div class="max-h-72 overflow-y-auto divide-y divide-slate-100">
                        <template x-for="chat in filtered" :key="chat.phone">
                            <label class="flex items-start gap-3 px-3 py-3 hover:bg-emerald-50/60 cursor-pointer">
                                <input
                                    type="checkbox"
                                    class="mt-1 rounded border-slate-300 text-[#427431] focus:ring-[#427431]"
                                    :checked="isChecked(chat.phone)"
                                    @change="toggleChat(chat)"
                                >
                                <div class="min-w-0 flex-1">
                                    <div class="flex items-start justify-between gap-2">
                                        <div class="font-semibold text-slate-900 truncate" x-text="chat.label"></div>
                                        <div class="flex items-center gap-1.5 shrink-0">
                                            <span
                                                x-show="chat.archived"
                                                class="text-[10px] font-semibold uppercase tracking-wide text-slate-500 bg-slate-100 px-1.5 py-0.5 rounded"
                                            >{{ __('Archived') }}</span>
                                            <span
                                                x-show="isChecked(chat.phone)"
                                                class="text-[10px] font-semibold uppercase tracking-wide text-emerald-800 bg-emerald-100 px-1.5 py-0.5 rounded"
                                            >{{ __('Admin-only') }}</span>
                                        </div>
                                    </div>
                                    <div class="text-xs font-semibold text-[#427431] truncate" x-text="'+' + chat.phone"></div>
                                    <div class="text-sm text-slate-500 truncate mt-0.5" x-text="chat.preview || '—'"></div>
                                </div>
                            </label>
                        </template>
                        <div x-show="filtered.length === 0" class="px-4 py-8 text-center text-sm text-slate-500">
                            {{ __('No matching chats') }}
                        </div>
                    </div>
                </div>
                <p class="text-xs text-slate-500">
                    {{ __('Showing up to 400 recent chats.') }}
                    <span x-text="'(' + chats.length + ')'"></span>
                </p>
            </div>
        </div>

        <div class="pcv-panel">
            <div class="pcv-panel-head">
                <h2>{{ __('Restricted phone list') }}</h2>
                <span class="text-xs font-medium text-slate-500">{{ trans_choice(':count number|:count numbers', $count) }}</span>
            </div>
            <div class="p-5 space-y-4">
                <p class="text-sm text-slate-600 leading-relaxed">
                    {{ __('Or type numbers manually — one per line. Optional label after a comma:') }}
                    <code class="text-xs bg-slate-100 px-1.5 py-0.5 rounded">447911123456, VIP line</code>
                </p>
                <form method="POST" action="{{ route('settings.admin-phones.update') }}" class="space-y-4">
                    @csrf
                    @method('PUT')
                    <div>
                        <label for="phones" class="block text-sm font-medium text-slate-700 mb-1.5">{{ __('Numbers') }}</label>
                        <textarea
                            id="phones"
                            name="phones"
                            rows="12"
                            x-model="lines"
                            class="w-full rounded-lg border border-slate-300 shadow-sm focus:border-[#427431] focus:ring-[#427431] font-mono text-sm p-3"
                            placeholder="{{ __('447700900001') }}&#10;447700900002, {{ __('Finance') }}"
                        ></textarea>
                        <x-input-error class="mt-2" :messages="$errors->get('phones')" />
                    </div>
                    <div class="flex flex-wrap items-center gap-3">
                        <x-primary-button type="submit">{{ __('Save restricted list') }}</x-primary-button>
                        <a href="{{ route('dashboard') }}" class="text-sm font-medium text-slate-600 hover:text-[#427431]">{{ __('Back to dashboard') }}</a>
                    </div>
                </form>
            </div>
        </div>

        <div class="rounded-xl border border-slate-200 bg-white px-5 py-4 text-sm text-slate-700 shadow-sm">
            <p class="font-semibold text-slate-900">{{ __('How it works') }}</p>
            <ul class="mt-2 list-disc list-inside space-y-1.5 text-slate-600">
                <li>{{ __('Pick chats above or type numbers — then save.') }}</li>
                <li>{{ __('Regular staff will not see these chats in the inbox or API.') }}</li>
                <li>{{ __('Administrators can open, transfer, and reply as usual.') }}</li>
                <li>{{ __('Lines starting with # are treated as comments.') }}</li>
            </ul>
        </div>
    </div>
</x-app-layout>
