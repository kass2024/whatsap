<x-app-layout>
    <x-slot name="header">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between w-full">
            <div class="min-w-0">
                <a href="{{ route('conversations.index') }}" class="text-sm font-medium text-[#427431] hover:underline">← {{ __('Inbox') }}</a>
                <h1 class="text-lg font-bold text-slate-900 mt-1 truncate">
                    {{ $conversation->customer_name ?: '+'.$conversation->phone }}
                </h1>
                @if($conversation->is_emergency)
                    <div class="inline-flex mt-2 bg-red-600 text-white px-3 py-1 rounded-full text-sm font-semibold">
                        <i class="fas fa-exclamation-triangle mr-2"></i>
                        {{ __('EMERGENCY CONVERSATION') }}
                    </div>
                @endif
                @if(auth()->user()->isAdmin() && $isAdminOnlyPhone)
                    <span class="inline-flex mt-2 pcv-badge pcv-badge-admin"><i class="fas fa-shield-halved text-[10px]" aria-hidden="true"></i> {{ __('Admin-only conversation — hidden from staff') }}</span>
                @endif
            </div>
            <p class="text-sm text-slate-600 shrink-0">
                @if($session['active'])
                    <span class="text-emerald-700 font-semibold">{{ __('24h session active') }}</span>
                @else
                    <span class="text-amber-700 font-semibold">{{ __('You can message & attach now — delivered via business template') }}</span>
                @endif
            </p>
        </div>
    </x-slot>

    <div
        class="py-2"
        x-data="{
            auto: true,
            busy: false,
            markBusy() { this.busy = true; },
            markIdle() {
                // Delay so clicking Transfer (focus leaves textarea → button) does not resume refresh mid-submit.
                clearTimeout(this._idleTimer);
                this._idleTimer = setTimeout(() => {
                    if (!this.$el.querySelector('form[data-transfer-form] :focus')) {
                        this.busy = false;
                    }
                }, 800);
            }
        }"
        x-init="setInterval(() => { if (auto && !busy) window.location.reload(); }, 20000)"
        @focusin="markBusy()"
        @focusout="markIdle()"
        @transfer-busy.window="busy = true; auto = false"
    >
        <div class="max-w-6xl mx-auto">
            @if (session('status'))
                <div class="p-4 rounded-lg border border-green-200 bg-green-50 text-green-800 text-sm">{{ session('status') }}</div>
            @endif
            @if ($errors->any())
                <div class="p-4 rounded-lg border border-red-200 bg-red-50 text-red-800 text-sm">
                    {{ $errors->first() }}
                </div>
            @endif

            @if(auth()->user()->isAdmin() && $isAdminOnlyPhone)
                <div class="rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-950">
                    {{ __('This number is on the restricted list. Regular staff cannot see this thread — administrators only.') }}
                    <a href="{{ route('settings.admin-phones') }}" class="font-semibold text-[#427431] hover:underline ml-1">{{ __('Edit list') }}</a>
                </div>
            @endif

            <div class="grid grid-cols-1 lg:grid-cols-3 gap-4">
                <!-- Chat Messages Area -->
                <div class="lg:col-span-2">
                    <div class="bg-white rounded-lg shadow-sm border border-gray-200">
                        <!-- Chat Header -->
                        <div class="bg-[#f0f2f5] px-4 py-3 border-b border-gray-200 rounded-t-lg flex items-center justify-between">
                            <div class="flex items-center">
                                <div class="w-10 h-10 bg-gray-300 rounded-full flex items-center justify-center mr-3">
                                    <i class="fas fa-user text-gray-600"></i>
                                </div>
                                <div>
                                    <div class="font-semibold text-gray-900">
                                        {{ $conversation->customer_name ?: '+'.$conversation->phone }}
                                    </div>
                                    <div class="text-sm text-gray-500">
                                        @if($conversation->is_emergency)
                                            <span class="text-red-600 font-semibold">
                                                <i class="fas fa-exclamation-triangle mr-1"></i>
                                                {{ __('Emergency Priority') }}
                                            </span>
                                        @else
                                            {{ __('Normal Priority') }}
                                        @endif
                                    </div>
                                </div>
                            </div>
                            <div class="flex items-center gap-2 text-sm text-gray-500">
                                <label class="inline-flex items-center gap-2">
                                    <input type="checkbox" x-model="auto" checked class="rounded border-gray-300">
                                    {{ __('Auto-refresh every 20s') }}
                                </label>
                                <button type="button" @click="if (!busy) window.location.reload()" class="text-indigo-600 hover:underline">{{ __('Refresh now') }}</button>
                            </div>
                        </div>

                        <!-- Messages Area -->
                        <div class="p-4 space-y-3 overflow-y-auto" style="max-height: calc(100vh - 300px);" id="thread">
                            @foreach ($messages as $m)
                                <div class="flex {{ $m->sender_type === 'agent' ? 'justify-end' : 'justify-start' }} mb-4">
                                    <div class="flex {{ $m->sender_type === 'agent' ? 'flex-row-reverse' : 'flex-row' }} items-end max-w-[85%]">
                                        <!-- Avatar -->
                                        <div class="flex-shrink-0 w-8 h-8 rounded-full flex items-center justify-center {{ $m->sender_type === 'agent' ? 'ml-3' : 'mr-3' }} {{ $m->sender_type === 'agent' ? 'bg-indigo-600' : 'bg-gray-400' }}">
                                            <i class="fas fa-user text-white text-sm"></i>
                                        </div>
                                        
                                        <!-- Message Bubble -->
                                        <div class="max-w-full {{ $m->sender_type === 'agent' ? 'mr-3' : 'ml-3' }}">
                                            <div class="rounded-lg px-4 py-2 {{ $m->sender_type === 'agent' ? 'bg-indigo-600 text-white' : 'bg-gray-100 text-gray-900' }} shadow-sm">
                                                @if($m->message_type === 'image' && $m->media_path)
                                                    <img src="{{ Storage::disk($m->media_disk)->url($m->media_path) }}" alt="" class="max-w-full rounded max-h-48 object-contain mb-2">
                                                @elseif($m->message_type === 'audio' && $m->media_path)
                                                    <audio controls class="max-w-full mb-2" src="{{ Storage::disk($m->media_disk)->url($m->media_path) }}"></audio>
                                                @elseif(in_array($m->message_type, ['video','document']) && $m->media_path)
                                                    <a href="{{ Storage::disk($m->media_disk)->url($m->media_path) }}" class="underline mb-2 block" target="_blank">{{ $m->file_name ?: __('Download') }}</a>
                                                @endif
                                                @if($m->sender_type === 'agent' && !empty($m->agent_name))
                                                    <p class="text-[11px] font-semibold mb-1 {{ $m->sender_type === 'agent' ? 'text-indigo-100' : 'text-gray-500' }}">{{ $m->agent_name }}</p>
                                                @endif
                                                @if($m->content)
                                                    <p class="text-sm whitespace-pre-wrap">{{ $m->content }}</p>
                                                @endif
                                                @if($m->message_type === 'template')
                                                    <p class="text-xs opacity-90 mt-1">{{ __('Template') }}: {{ $m->template_name }} ({{ $m->template_language }})</p>
                                                @endif
                                                <p class="text-xs mt-1 {{ $m->sender_type === 'agent' ? 'text-indigo-200' : 'text-gray-400' }}">
                                                    {{ $m->created_at->format('Y-m-d H:i') }} · {{ $m->sender_type }}@if($m->sender_type === 'agent' && !empty($m->agent_name)) · {{ $m->agent_name }}@endif
                                                </p>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            @endforeach
                        </div>

                        <!-- Message Input Area -->
                        @if(!($canReply ?? true))
                            <div class="bg-slate-50 border-t border-gray-200 p-4">
                                <p class="text-sm text-slate-700">{{ __('This chat was transferred to another staff member. Only that staff member or an administrator can reply.') }}</p>
                                @if($conversation->transfer_reason)
                                    <p class="mt-2 text-xs text-slate-600"><span class="font-semibold">{{ __('Reason') }}:</span> {{ $conversation->transfer_reason }}</p>
                                @endif
                            </div>
                        @else
                            <div class="bg-white border-t border-gray-200 p-4 space-y-4">
                                @if(!($session['active'] ?? false))
                                    <div class="rounded-lg border border-emerald-200 bg-emerald-50 px-3 py-2 text-sm text-emerald-900">
                                        {{ __('Start chatting normally — type a message or attach a file. Delivery uses your approved WhatsApp business templates automatically (no template name needed).') }}
                                    </div>
                                @endif
                                <h3 class="font-medium text-gray-900">{{ __('Send message') }}</h3>
                                <form method="POST" action="{{ route('conversations.send-text', $conversation) }}" class="space-y-3">
                                    @csrf
                                    <div class="flex gap-3">
                                        <textarea name="text" rows="2" class="flex-1 rounded-md border-gray-300 shadow-sm" placeholder="{{ __('Type a message…') }}" required>{{ old('text') }}</textarea>
                                        <x-primary-button type="submit" class="flex-shrink-0">{{ __('Send') }}</x-primary-button>
                                    </div>
                                    <x-input-error :messages="$errors->get('text')" />
                                </form>
                                <form method="POST" action="{{ route('conversations.send-media', $conversation) }}" enctype="multipart/form-data" class="space-y-3 border-t pt-4">
                                    <div class="flex gap-3 items-end">
                                        <div class="flex-1">
                                            <label class="block text-sm font-medium text-gray-700">{{ __('Image / audio / video / document') }}</label>
                                            <input type="file" name="file" required class="block w-full text-sm text-gray-500 file:mr-4 file:py-2 file:px-4 file:rounded-md file:border-0 file:text-sm file:font-semibold file:bg-indigo-50 file:text-indigo-700">
                                        </div>
                                        <div class="flex-1">
                                            <label class="block text-sm font-medium text-gray-700">{{ __('Caption (optional)') }}</label>
                                            <input type="text" name="caption" value="{{ old('caption') }}" placeholder="{{ __('Caption (optional)') }}" class="w-full rounded-md border-gray-300 shadow-sm text-sm">
                                        </div>
                                        <x-secondary-button type="submit" class="flex-shrink-0">{{ __('Send file') }}</x-secondary-button>
                                    </div>
                                    <x-input-error :messages="$errors->get('media')" />
                                </form>
                            </div>
                        @endif
                    </div>
                </div>

                <!-- Side Panel -->
                <div class="lg:col-span-1 space-y-4">
                    <!-- Transfer Chat Panel -->
                    <div
                        class="bg-white rounded-lg shadow-sm border border-gray-200 p-4"
                        x-data="{
                            q: '',
                            open: false,
                            submitting: false,
                            selected: @js(old('assigned_to', $conversation->assigned_to ? (string) $conversation->assigned_to : '')),
                            label: @js($conversation->assignedAgent?->name
                                ? ($conversation->assignedAgent->name.($conversation->assignedAgent->mis_role ? ' ('.$conversation->assignedAgent->mis_role.')' : ''))
                                : __('Unassigned (all staff)')),
                            staff: @js($agents->map(fn ($a) => [
                                'id' => (string) $a->id,
                                'name' => $a->name,
                                'role' => $a->mis_role ?: 'staff',
                                'label' => $a->name.($a->mis_role ? ' ('.$a->mis_role.')' : ''),
                            ])->values()),
                            get filtered() {
                                const needle = (this.q || '').toLowerCase().trim();
                                if (!needle) return this.staff;
                                return this.staff.filter(s =>
                                    (s.name + ' ' + s.role + ' ' + s.label).toLowerCase().includes(needle)
                                );
                            },
                            pick(id, label) {
                                this.selected = id === null || id === undefined ? '' : String(id);
                                this.label = label;
                                this.open = false;
                                this.q = '';
                            }
                        }"
                    >
                        <h3 class="font-medium text-gray-900 mb-3">{{ __('Transfer Chat') }}</h3>
                        <p class="text-xs text-slate-500 mb-3">{{ __('Search HQ staff, pick who should handle this chat, add a reason, then tap Transfer Chat. Auto-refresh pauses while you work here.') }}</p>
                        <form
                            method="POST"
                            action="{{ route('conversations.assign', $conversation) }}"
                            class="space-y-3"
                            data-transfer-form
                            @submit="
                                $dispatch('transfer-busy');
                                if (selected && !(document.getElementById('transfer_reason')?.value || '').trim()) {
                                    $event.preventDefault();
                                    alert(@js(__('Please enter a transfer reason.')));
                                    return;
                                }
                                submitting = true;
                            "
                        >
                            @csrf
                            @method('PATCH')
                            <input type="hidden" name="assigned_to" x-model="selected">
                            <x-input-error :messages="$errors->get('assigned_to')" class="mt-0" />
                            <div class="relative">
                                <label class="block text-sm font-medium text-gray-700">{{ __('Transfer to') }}</label>
                                <button
                                    type="button"
                                    @click="open = !open"
                                    class="mt-1 w-full rounded-md border border-gray-300 bg-white px-3 py-2 text-left text-sm shadow-sm focus:border-[#427431] focus:ring-[#427431] flex items-center justify-between gap-2"
                                >
                                    <span class="truncate" x-text="label"></span>
                                    <i class="fas fa-search text-[#427431]"></i>
                                </button>
                                <div
                                    x-show="open"
                                    x-cloak
                                    @click.outside="open = false"
                                    class="absolute z-40 mt-1 w-full rounded-lg border border-slate-200 bg-white shadow-lg overflow-hidden"
                                >
                                    <div class="p-2 border-b border-slate-100">
                                        <input
                                            type="search"
                                            x-model="q"
                                            x-ref="transferSearch"
                                            x-init="$watch('open', v => { if (v) $nextTick(() => $refs.transferSearch.focus()) })"
                                            placeholder="{{ __('Search by name or role…') }}"
                                            class="w-full rounded-md border-gray-300 text-sm focus:border-[#427431] focus:ring-[#427431]"
                                            autocomplete="off"
                                        >
                                    </div>
                                    <ul class="max-h-56 overflow-y-auto text-sm">
                                        <li>
                                            <button type="button" class="w-full text-left px-3 py-2 hover:bg-emerald-50" @click="pick('', '{{ __('Unassigned (all staff)') }}')">
                                                {{ __('Unassigned (all staff)') }}
                                            </button>
                                        </li>
                                        <template x-for="s in filtered" :key="s.id">
                                            <li>
                                                <button type="button" class="w-full text-left px-3 py-2 hover:bg-emerald-50" @click="pick(s.id, s.label)">
                                                    <span class="font-medium" x-text="s.name"></span>
                                                    <span class="text-slate-500" x-text="' (' + s.role + ')'"></span>
                                                </button>
                                            </li>
                                        </template>
                                        <li x-show="filtered.length === 0" class="px-3 py-3 text-slate-500">{{ __('No matching staff') }}</li>
                                    </ul>
                                </div>
                            </div>
                            <div>
                                <label for="transfer_reason" class="block text-sm font-medium text-gray-700">{{ __('Reason') }}</label>
                                <textarea
                                    id="transfer_reason"
                                    name="transfer_reason"
                                    rows="3"
                                    maxlength="500"
                                    class="mt-1 w-full rounded-md border-gray-300 shadow-sm text-sm focus:border-[#427431] focus:ring-[#427431]"
                                    placeholder="{{ __('Why are you transferring this chat?') }}"
                                >{{ old('transfer_reason', $conversation->transfer_reason) }}</textarea>
                                <x-input-error :messages="$errors->get('transfer_reason')" />
                            </div>
                            <button
                                type="submit"
                                class="inline-flex w-full items-center justify-center rounded-md bg-[#427431] px-4 py-2.5 text-sm font-bold uppercase tracking-wide text-white shadow-sm hover:bg-[#365f28] disabled:opacity-60"
                                :disabled="submitting"
                                x-text="submitting ? @js(__('Transferring…')) : @js(__('Transfer Chat'))"
                            ></button>
                        </form>
                    </div>

                    <!-- Conversation Info -->
                    <div class="bg-white rounded-lg shadow-sm border border-gray-200 p-4">
                        <h3 class="font-medium text-gray-900 mb-3">{{ __('Conversation Details') }}</h3>
                        <div class="space-y-2 text-sm">
                            <div class="flex justify-between">
                                <span class="text-gray-600">{{ __('Status') }}:</span>
                                <span class="font-medium">{{ $conversation->status }}</span>
                            </div>
                            <div class="flex justify-between">
                                <span class="text-gray-600">{{ __('Phone') }}:</span>
                                <span class="font-medium">{{ $conversation->phone }}</span>
                            </div>
                            @if($conversation->customer_name)
                                <div class="flex justify-between">
                                    <span class="text-gray-600">{{ __('Customer') }}:</span>
                                    <span class="font-medium">{{ $conversation->customer_name }}</span>
                                </div>
                            @endif
                            @if($conversation->assignedAgent)
                                <div class="flex justify-between gap-2">
                                    <span class="text-gray-600 shrink-0">{{ __('Transferred to') }}:</span>
                                    <span class="font-medium text-right">{{ $conversation->assignedAgent->name }}</span>
                                </div>
                            @endif
                            @if($conversation->transfer_reason)
                                <div class="rounded-md bg-indigo-50 border border-indigo-100 px-2 py-2 text-xs text-indigo-900">
                                    <span class="font-semibold">{{ __('Transfer reason') }}:</span>
                                    {{ $conversation->transfer_reason }}
                                </div>
                            @endif
                            @if($conversation->is_emergency)
                                <div class="bg-red-50 border border-red-200 rounded p-2 mt-3">
                                    <div class="text-red-800 font-semibold text-sm">
                                        <i class="fas fa-exclamation-triangle mr-2"></i>
                                        {{ __('Emergency Priority Detected') }}
                                    </div>
                                    <div class="text-xs text-red-600 mt-1">
                                        {{ __('Reason') }}: {{ $conversation->emergency_reason }}
                                    </div>
                                </div>
                            @endif
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</x-app-layout>
