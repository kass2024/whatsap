<x-app-layout>
    <x-slot name="header">
        <div class="min-w-0">
            <h1 class="text-base sm:text-lg font-bold text-slate-900 truncate">{{ __('Inbox') }}</h1>
            <p class="pcv-topbar-meta mt-0.5 hidden sm:block">{{ __('All conversations visible to your role.') }}</p>
        </div>
    </x-slot>

    <x-slot name="headerActions">
        <button
            type="button"
            onclick="openAddContactModal()"
            class="inline-flex shrink-0 items-center gap-2 rounded-xl bg-[#427431] px-3 py-2.5 sm:px-4 text-sm font-semibold text-white shadow-sm hover:bg-[#365f28] active:scale-[0.98]"
        >
            <i class="fas fa-user-plus"></i>
            <span class="hidden sm:inline">{{ __('Add contact') }}</span>
            <span class="sm:hidden">{{ __('Add') }}</span>
        </button>
    </x-slot>

    <style>
        /* Phone-first inbox + add-contact sheet */
        .inbox-search {
            display: flex;
            flex-direction: column;
            gap: 0.5rem;
        }
        @media (min-width: 640px) {
            .inbox-search { flex-direction: row; align-items: center; gap: 1rem; }
        }
        .inbox-search input {
            font-size: 16px; /* avoid iOS zoom */
            min-height: 44px;
        }
        .inbox-preview { display: none; }
        @media (min-width: 1024px) {
            .inbox-preview { display: flex; min-height: 0; }
        }

        /* Portaled to body — must sit above inbox stacking contexts */
        #addContactModal {
            position: fixed !important;
            inset: 0 !important;
            z-index: 10050 !important;
            display: none;
            align-items: flex-end;
            justify-content: center;
            padding: 0;
            margin: 0;
            background: rgba(15, 23, 42, 0.72) !important;
            backdrop-filter: blur(2px);
            -webkit-backdrop-filter: blur(2px);
            overscroll-behavior: contain;
            isolation: isolate;
        }
        #addContactModal.is-open {
            display: flex !important;
        }
        @media (min-width: 640px) {
            #addContactModal {
                align-items: center;
                padding: 1.25rem;
            }
        }
        #addContactModal .add-contact-sheet {
            position: relative;
            z-index: 1;
            width: 100%;
            max-width: 26rem;
            max-height: min(90dvh, 640px);
            display: flex;
            flex-direction: column;
            border-radius: 1.25rem 1.25rem 0 0;
            background: #ffffff !important;
            opacity: 1 !important;
            color: #0f172a;
            box-shadow: 0 24px 64px rgba(0, 0, 0, 0.45);
            border: 2px solid #1e3d18;
            overflow: hidden;
            isolation: isolate;
        }
        @media (min-width: 640px) {
            #addContactModal .add-contact-sheet {
                border-radius: 1rem;
            }
        }
        #addContactModal .sheet-handle {
            display: flex;
            justify-content: center;
            padding: 0.45rem 0 0;
            background: #1e3d18;
        }
        #addContactModal .sheet-handle span {
            width: 2.5rem;
            height: 0.28rem;
            border-radius: 999px;
            background: rgba(255,255,255,.45);
        }
        @media (min-width: 640px) {
            #addContactModal .sheet-handle { display: none; }
        }
        #addContactModal .sheet-head {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 0.75rem;
            padding: 0.85rem 1.1rem;
            background: #1e3d18 !important;
            color: #fff !important;
            border-bottom: 0;
        }
        #addContactModal .sheet-head h2 {
            margin: 0;
            font-size: 1.05rem;
            font-weight: 700;
            color: #fff !important;
        }
        #addContactModal .sheet-head .sheet-close {
            width: 2.5rem;
            height: 2.5rem;
            border-radius: 999px;
            border: 1px solid rgba(255,255,255,.25);
            background: rgba(255,255,255,.12);
            color: #fff;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
        }
        #addContactModal .sheet-head .sheet-close:hover {
            background: rgba(255,255,255,.22);
        }
        #addContactModal .sheet-body {
            overflow-y: auto;
            -webkit-overflow-scrolling: touch;
            padding: 1rem 1.1rem 1.15rem;
            padding-bottom: calc(1.15rem + env(safe-area-inset-bottom, 0px));
            background: #ffffff !important;
        }
        #addContactModal .help-banner {
            border-radius: 0.75rem;
            border: 1px solid #c4b5a0;
            background: #fbf6ee !important;
            color: #3f3a32;
            padding: 0.7rem 0.85rem;
            font-size: 0.8rem;
            line-height: 1.45;
        }
        #addContactModal input[type="text"],
        #addContactModal input[type="tel"] {
            font-size: 16px;
            min-height: 48px;
            width: 100%;
            border: 1.5px solid #cbd5e1 !important;
            border-radius: 0.75rem;
            background: #f8fafc !important;
            color: #0f172a !important;
            padding: 0.65rem 0.85rem;
        }
        #addContactModal input[type="text"]:focus,
        #addContactModal input[type="tel"]:focus {
            outline: none;
            border-color: #427431 !important;
            box-shadow: 0 0 0 3px rgba(66, 116, 49, 0.2);
            background: #fff !important;
        }
        #addContactModal .action-row {
            display: flex;
            flex-direction: column-reverse;
            gap: 0.55rem;
            padding-top: 0.85rem;
            margin-top: 0.25rem;
            border-top: 1px solid #e2e8f0;
        }
        @media (min-width: 480px) {
            #addContactModal .action-row {
                flex-direction: row;
                justify-content: stretch;
                align-items: center;
            }
        }
        #addContactModal .action-row button {
            min-height: 48px;
            width: 100%;
            border-radius: 0.75rem;
            font-weight: 700;
            font-size: 0.95rem;
            cursor: pointer;
            border: 0;
        }
        #addContactModal .btn-cancel {
            background: #e2e8f0 !important;
            color: #334155 !important;
        }
        #addContactModal .btn-cancel:hover { background: #cbd5e1 !important; }
        #addContactModal .btn-start {
            background: #427431 !important;
            color: #ffffff !important;
            box-shadow: 0 8px 18px rgba(66, 116, 49, 0.35);
        }
        #addContactModal .btn-start:hover { background: #365f28 !important; }
        #pickGoogleContactsBtn,
        #addContactModal .btn-import {
            width: 100%;
            justify-content: center;
            min-height: 48px;
            font-size: 0.95rem;
            font-weight: 700;
            border-radius: 0.75rem;
            cursor: pointer;
        }
        #pickGoogleContactsBtn {
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            border: 0 !important;
            background: #427431 !important;
            color: #ffffff !important;
            box-shadow: 0 6px 14px rgba(66, 116, 49, 0.3);
        }
        #pickGoogleContactsBtn:hover { background: #365f28 !important; }
        #addContactModal .btn-import {
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            border: 2px solid #427431 !important;
            background: #ffffff !important;
            color: #1e3d18 !important;
        }
        #addContactModal .btn-import:hover { background: #f0f7ed !important; }
        #addContactModal .hint-box {
            font-size: 0.75rem;
            line-height: 1.4;
            color: #92400e;
            background: #fffbeb !important;
            border: 1px solid #fcd34d;
            border-radius: 0.65rem;
            padding: 0.55rem 0.7rem;
        }
        body.add-contact-open { overflow: hidden !important; }
    </style>

    <div class="inbox-page">
        @if ($errors->any())
            <div class="inbox-flash rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">
                {{ $errors->first() }}
            </div>
        @endif

        <!-- Search Bar -->
        <div class="inbox-toolbar bg-white border border-gray-200 rounded-xl p-2.5 sm:p-3">
            <div class="inbox-search">
                <div class="flex-1 w-full">
                    <div class="relative">
                        <input
                            type="search"
                            id="searchInput"
                            enterkeyhint="search"
                            autocomplete="off"
                            placeholder="{{ __('Search name, phone, or message…') }}"
                            class="w-full px-4 py-2.5 pl-10 border border-gray-300 rounded-xl focus:ring-2 focus:ring-[#427431] focus:border-transparent"
                            onkeyup="filterConversations()"
                        >
                        <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none">
                            <i class="fas fa-search text-gray-400"></i>
                        </div>
                    </div>
                </div>
                <div class="flex items-center justify-between sm:justify-end gap-3 shrink-0">
                    <span class="text-sm text-gray-500">
                        {{ __('Found') }}: <span id="foundCount" class="font-semibold text-[#427431]">{{ $conversations->count() }}</span> / <span>{{ $conversations->count() }}</span>
                    </span>
                    <button
                        type="button"
                        onclick="clearSearch()"
                        class="text-sm text-gray-400 hover:text-gray-600 underline py-2 px-1"
                    >
                        {{ __('Clear') }}
                    </button>
                </div>
            </div>
        </div>

        <!-- Add contact modal (moved to document.body on open so chat list cannot paint over it) -->
        <div id="addContactModal" class="hidden" style="display:none;" role="dialog" aria-modal="true" aria-labelledby="addContactTitle">
            <div class="add-contact-sheet" onclick="event.stopPropagation()">
                <div class="sheet-handle" aria-hidden="true"><span></span></div>
                <div class="sheet-head">
                    <h2 id="addContactTitle">{{ __('Add contact') }}</h2>
                    <button type="button" onclick="closeAddContactModal()" class="sheet-close" aria-label="{{ __('Close') }}">
                        <i class="fas fa-times text-lg"></i>
                    </button>
                </div>
                <div class="sheet-body space-y-3">
                    <div class="help-banner" id="contactsHelpBanner">
                        {{ __('Tap “Browse phone contacts”. Pick a contact, then tap Done. If the list is empty: allow Contacts for Chrome (or Safari), then try again — or import a .vcf from your Contacts app.') }}
                    </div>

                    <div class="grid grid-cols-1 gap-2">
                        <button
                            type="button"
                            id="pickGoogleContactsBtn"
                            onclick="pickDeviceContacts()"
                        >
                            <i class="fas fa-address-book text-base"></i>
                            {{ __('Browse phone contacts') }}
                        </button>
                        <label class="btn-import cursor-pointer">
                            <i class="fas fa-file-import"></i>
                            {{ __('Import .vcf / .csv') }}
                            <input id="contactFileInput" type="file" accept=".vcf,.csv,text/vcard,text/csv,text/x-vcard" class="hidden" onchange="importContactFile(event)">
                        </label>
                        <input id="contactVcardInput" type="file" accept="text/vcard,.vcf,text/x-vcard" class="hidden" onchange="importContactFile(event)">
                    </div>
                    <p id="contactsPickerHint" class="hint-box hidden"></p>
                    <div id="contactsEmptyActions" class="hidden grid grid-cols-1 gap-2">
                        <button type="button" id="allowContactsBtn" onclick="openBrowserContactsSettings()" class="rounded-xl border border-amber-300 bg-amber-50 px-3 py-2.5 text-sm font-semibold text-amber-900">
                            {{ __('Allow Contacts in browser settings') }}
                        </button>
                        <button type="button" onclick="forceContactFileBrowse()" class="rounded-xl border-2 border-[#427431] bg-white px-3 py-2.5 text-sm font-bold text-[#1e3d18]">
                            {{ __('Pick contact file (.vcf)') }}
                        </button>
                        <button type="button" onclick="pickDeviceContacts()" class="rounded-xl border border-slate-300 bg-slate-50 px-3 py-2.5 text-sm font-semibold text-slate-800">
                            {{ __('Try contact list again') }}
                        </button>
                    </div>

                    <div id="pickedContactsList" class="hidden max-h-44 overflow-y-auto rounded-xl border border-gray-200 bg-white divide-y"></div>

                    <form method="POST" action="{{ route('conversations.store') }}" class="space-y-3" id="manualContactForm">
                        @csrf
                        <div>
                            <label class="block text-sm font-semibold text-slate-800 mb-1" for="customer_name">{{ __('Name') }}</label>
                            <input type="text" name="customer_name" id="customer_name" value="{{ old('customer_name') }}" autocomplete="name" placeholder="{{ __('Customer name') }}">
                        </div>
                        <div>
                            <label class="block text-sm font-semibold text-slate-800 mb-1" for="phone">{{ __('WhatsApp number') }}</label>
                            <input type="tel" name="phone" id="phone" value="{{ old('phone') }}" required inputmode="tel" autocomplete="tel" placeholder="{{ __('e.g. 2507xxxxxxx') }}">
                            <p class="mt-1 text-xs text-slate-500">{{ __('Include country code, digits only or with +.') }}</p>
                        </div>
                        <div class="action-row">
                            <button type="button" onclick="closeAddContactModal()" class="btn-cancel">{{ __('Cancel') }}</button>
                            <button type="submit" class="btn-start">{{ __('Start chat') }}</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <!-- Chat list (+ desktop preview) -->
        <div class="inbox-grid">
            <div class="inbox-chats-card min-h-0">
                <div class="inbox-chats-head bg-[#f0f2f5] px-4 py-3 border-b border-gray-200">
                    <div class="flex items-center justify-between gap-2 flex-wrap">
                        <h3 class="font-semibold text-gray-800">{{ !empty($showArchived) ? __('Archived') : __('Chats') }}</h3>
                        <div class="flex items-center gap-2 text-xs sm:text-sm">
                            @if(!empty($showArchived))
                                <a href="{{ route('conversations.index') }}" class="font-semibold text-[#427431] hover:underline">{{ __('Inbox') }}</a>
                            @else
                                @if(auth()->user()->canArchiveConversations())
                                    <a href="{{ route('conversations.index', ['archived' => 1]) }}" class="font-semibold text-slate-600 hover:text-[#427431] hover:underline">{{ __('Archived') }}</a>
                                @endif
                                <span class="inline-flex items-center gap-1 text-gray-500">
                                    <span class="inline-flex w-2 h-2 bg-green-500 rounded-full animate-pulse"></span>
                                    {{ __('Live') }}
                                </span>
                            @endif
                        </div>
                    </div>
                </div>
                <div class="inbox-chat-scroll">
                    @if($conversations->count() > 0)
                        <div id="conversationList">
                            @foreach($conversations as $c)
                                @php($isArchived = (string) ($c->status ?? '') === 'archived')
                                <div class="conversation-item group relative"
                                     data-name="{{ strtolower($c->customer_name ?: '+'.$c->phone) }}"
                                     data-phone="{{ $c->phone }}"
                                     data-message="{{ strtolower($c->last_message_preview ?: '') }}">
                                    <div class="flex items-stretch border-b border-gray-100 hover:bg-[#f5f5f5] active:bg-gray-100 transition-colors">
                                        <a href="{{ route('conversations.show', $c) }}"
                                           class="flex-1 min-w-0 block">
                                            <div class="p-3 sm:p-3.5 pr-2">
                                                <div class="flex items-start gap-3">
                                                    <div class="w-10 h-10 sm:w-11 sm:h-11 bg-gray-300 rounded-full flex items-center justify-center shrink-0">
                                                        <i class="fas fa-user text-gray-600"></i>
                                                    </div>
                                                    <div class="flex-1 min-w-0">
                                                        <div class="flex items-start justify-between gap-2">
                                                            <div class="font-semibold text-gray-900 truncate text-[15px]">
                                                                {{ $c->customer_name ?: '+'.$c->phone }}
                                                            </div>
                                                            @php($stamp = \App\Support\InboxTimestamp::format($c->last_message_at))
                                                            @if($stamp)
                                                                <div class="text-right shrink-0">
                                                                    <div class="text-[11px] font-semibold text-gray-500 whitespace-nowrap">{{ $stamp['primary'] }}</div>
                                                                    <div class="text-[11px] text-[#427431] whitespace-nowrap">{{ $stamp['relative'] }}</div>
                                                                </div>
                                                            @endif
                                                        </div>
                                                        @if($c->customer_name)
                                                            <div class="text-xs font-semibold text-[#427431] truncate">
                                                                +{{ ltrim((string) $c->phone, '+') }}
                                                            </div>
                                                        @endif
                                                        <div class="text-sm text-gray-500 truncate mt-0.5">
                                                            {{ $c->last_message_preview ?: '—' }}
                                                        </div>
                                                        @if($c->assigned_to)
                                                            <div class="mt-1 text-xs font-semibold text-indigo-700 truncate">
                                                                <i class="fas fa-user-check mr-1"></i>
                                                                {{ __('Transferred to') }}:
                                                                {{ $c->assignedAgent?->name ?: ($c->assignedAgent?->email ?: '#'.$c->assigned_to) }}
                                                            </div>
                                                        @endif
                                                        <div class="flex items-center justify-end mt-1">
                                                            @if($c->unread_count > 0)
                                                                <span class="bg-[#427431] text-white text-xs px-2 py-1 rounded-full">
                                                                    {{ $c->unread_count }}
                                                                </span>
                                                            @endif
                                                        </div>
                                                        @if($c->is_emergency)
                                                            <div class="mt-2 bg-red-100 border border-red-200 text-red-800 px-2 py-1 rounded text-xs font-semibold">
                                                                <i class="fas fa-exclamation-triangle mr-1"></i>
                                                                {{ __('EMERGENCY') }}
                                                            </div>
                                                        @endif
                                                    </div>
                                                </div>
                                            </div>
                                        </a>
                                        @if(auth()->user()->canArchiveConversations())
                                            <div class="shrink-0 flex items-center pr-2 sm:pr-3">
                                                @if($isArchived)
                                                    <form method="POST" action="{{ route('conversations.unarchive', $c) }}" class="m-0">
                                                        @csrf
                                                        <button
                                                            type="submit"
                                                            title="{{ __('Restore to inbox') }}"
                                                            aria-label="{{ __('Restore chat') }}"
                                                            class="h-10 w-10 inline-flex items-center justify-center rounded-full border border-emerald-200 bg-emerald-50 text-[#427431] hover:bg-emerald-100 hover:border-emerald-300 shadow-sm"
                                                        >
                                                            <i class="fas fa-box-open text-sm"></i>
                                                        </button>
                                                    </form>
                                                @else
                                                    <form method="POST" action="{{ route('conversations.archive', $c) }}" class="m-0" onsubmit="return confirm(@js(__('Archive this chat? You can restore it from Archived.')));">
                                                        @csrf
                                                        <button
                                                            type="submit"
                                                            title="{{ __('Archive chat') }}"
                                                            aria-label="{{ __('Archive chat') }}"
                                                            class="h-10 w-10 inline-flex items-center justify-center rounded-full border border-slate-200 bg-white text-slate-500 hover:text-[#427431] hover:border-[#427431]/40 hover:bg-emerald-50 shadow-sm"
                                                        >
                                                            <i class="fas fa-box-archive text-sm"></i>
                                                        </button>
                                                    </form>
                                                @endif
                                            </div>
                                        @endif
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    @else
                        <div class="p-8 text-center text-gray-500">
                            <i class="fas fa-comments text-5xl mb-3"></i>
                            <p class="text-base font-medium">{{ !empty($showArchived) ? __('No archived chats') : __('No conversations found') }}</p>
                            <p class="text-sm mt-2">{{ !empty($showArchived) ? __('Archived chats will appear here') : __('Tap Add to start a new chat') }}</p>
                        </div>
                    @endif
                </div>
            </div>

            <div class="inbox-preview inbox-preview-card">
                <div class="bg-[#f0f2f5] px-4 py-3 border-b border-gray-200 flex items-center justify-between shrink-0">
                    <h3 class="font-semibold text-gray-800">{{ __('Conversation Preview') }}</h3>
                    <div class="flex items-center space-x-2">
                        <span class="text-sm text-gray-500">{{ __('Total') }}: {{ $conversations->count() }}</span>
                        @if($conversations->count() > 0)
                            <span class="bg-red-100 text-red-800 px-2 py-1 rounded-full text-xs font-semibold">
                                {{ $conversations->sum('unread_count') }} {{ __('unread') }}
                            </span>
                        @endif
                    </div>
                </div>
                <div class="p-6 text-center text-gray-500 flex-1 flex flex-col items-center justify-center">
                    <i class="fas fa-comments text-6xl mb-4"></i>
                    <p class="text-lg font-medium">{{ __('Select a conversation to view details') }}</p>
                    <p class="text-sm mt-2">{{ __('Click on any chat in the list to open conversation') }}</p>
                </div>
            </div>
        </div>
    </div>

    <button type="button" class="inbox-add-fab lg:hidden" onclick="openAddContactModal()" aria-label="{{ __('Add contact') }}">
        <i class="fas fa-user-plus"></i>
        <span>{{ __('Add') }}</span>
    </button>

    <script>
        function filterConversations() {
            const searchTerm = document.getElementById('searchInput').value.toLowerCase();
            const conversationItems = document.querySelectorAll('.conversation-item');
            let visibleCount = 0;

            conversationItems.forEach(item => {
                const name = item.dataset.name || '';
                const phone = item.dataset.phone || '';
                const message = item.dataset.message || '';
                const matches = name.includes(searchTerm) || phone.includes(searchTerm) || message.includes(searchTerm);
                item.style.display = matches ? 'block' : 'none';
                if (matches) visibleCount++;
            });

            document.getElementById('foundCount').textContent = visibleCount;
        }

        function clearSearch() {
            document.getElementById('searchInput').value = '';
            filterConversations();
        }

        function contactsPickerSupported() {
            try {
                return !!(navigator.contacts && typeof navigator.contacts.select === 'function');
            } catch (e) {
                return false;
            }
        }

        function isAndroidPhone() {
            return /Android/i.test(navigator.userAgent || '');
        }

        function isIosPhone() {
            return /iPhone|iPad|iPod/i.test(navigator.userAgent || '')
                || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
        }

        function showContactHint(msg) {
            const hint = document.getElementById('contactsPickerHint');
            if (!hint) return;
            hint.classList.remove('hidden');
            hint.classList.add('hint-box');
            hint.textContent = msg;
        }

        function hideContactHint() {
            const hint = document.getElementById('contactsPickerHint');
            if (!hint) return;
            hint.classList.add('hidden');
            hint.textContent = '';
        }

        function showEmptyContactActions(show) {
            const box = document.getElementById('contactsEmptyActions');
            if (!box) return;
            box.classList.toggle('hidden', !show);
        }

        function forceContactFileBrowse() {
            const vcard = document.getElementById('contactVcardInput');
            const any = document.getElementById('contactFileInput');
            showContactHint(
                isIosPhone()
                    ? @js(__('In Contacts: open a person → Share Contact → Save to Files, then choose that .vcf here.'))
                    : @js(__('Choose a .vcf contact file (export/share from your Contacts app).'))
            );
            (vcard || any)?.click();
        }

        function openBrowserContactsSettings() {
            if (isAndroidPhone()) {
                showContactHint(@js(__('Chrome → Permissions → Contacts → Allow, then return and tap Browse phone contacts again.')));
                window.location.href =
                    'intent://settings/#Intent;action=android.settings.APPLICATION_DETAILS_SETTINGS;scheme=package;package=com.android.chrome;end';
                return;
            }
            if (isIosPhone()) {
                showContactHint(@js(__('iPhone: Settings → Apps → Safari → Advanced → Feature Flags → enable “Contact Picker API”, then reopen this page in Safari. Or share a contact as .vcf and import it.')));
                return;
            }
            showContactHint(@js(__('Allow Contacts for this browser in system settings, then try again.')));
        }

        async function selectContactsForced() {
            // Force open the system/browser contact UI. No awaits before first select()
            // so the user gesture stays valid.
            const attempts = [
                { props: ['name', 'tel'], opts: { multiple: false } },
                { props: ['tel'], opts: { multiple: false } },
                { props: ['name', 'tel'], opts: { multiple: true } },
                { props: ['tel'], opts: { multiple: true } },
            ];
            let lastErr = null;
            for (let i = 0; i < attempts.length; i++) {
                try {
                    const contacts = await navigator.contacts.select(attempts[i].props, attempts[i].opts);
                    if (contacts && contacts.length) {
                        return contacts;
                    }
                    // Empty array: either cancelled, empty device list, or Chrome bug.
                    // Do not burn the gesture on more select() calls after a successful open.
                    return contacts || [];
                } catch (err) {
                    lastErr = err;
                    const msg = String(err && err.message ? err.message : err);
                    if (/cancel|abort/i.test(msg)) {
                        throw err;
                    }
                    // Property unsupported → try next shape while gesture may still hold.
                }
            }
            if (lastErr) throw lastErr;
            return [];
        }

        function normalizeContactRows(contacts) {
            const rows = [];
            const seen = new Set();
            (contacts || []).forEach((c) => {
                const name = Array.isArray(c.name) ? (c.name[0] || '') : (c.name || '');
                const tels = Array.isArray(c.tel) ? c.tel : (c.tel ? [c.tel] : []);
                tels.forEach((tel) => {
                    const phone = String(tel || '').trim();
                    if (!phone) return;
                    const key = phone.replace(/\D+/g, '');
                    if (!key || key.length < 7 || seen.has(key)) return;
                    seen.add(key);
                    rows.push({ name: String(name || '').trim(), phone });
                });
            });
            return rows;
        }

        function renderPickedContacts(rows) {
            const list = document.getElementById('pickedContactsList');
            if (!rows.length) {
                list.classList.add('hidden');
                list.innerHTML = '';
                return;
            }
            hideContactHint();
            showEmptyContactActions(false);
            list.classList.remove('hidden');
            list.innerHTML = rows.map((r) => {
                const safeName = (r.name || '').replace(/&/g,'&amp;').replace(/"/g, '&quot;').replace(/</g,'&lt;');
                const safePhone = (r.phone || '').replace(/&/g,'&amp;').replace(/"/g, '&quot;').replace(/</g,'&lt;');
                return `<button type="button" class="w-full text-left px-3 py-3 text-sm hover:bg-emerald-50 active:bg-emerald-100" data-name="${safeName}" data-phone="${safePhone}" onclick="usePickedContact(this)">
                    <span class="font-semibold text-gray-900">${safeName || '—'}</span>
                    <span class="block text-xs text-[#427431] mt-0.5">${safePhone}</span>
                </button>`;
            }).join('');
            if (rows.length === 1) {
                document.getElementById('customer_name').value = rows[0].name;
                document.getElementById('phone').value = rows[0].phone;
            }
        }

        function mountAddContactModal() {
            const modal = document.getElementById('addContactModal');
            if (!modal) return null;
            // Escape overflow/stacking contexts so chat rows cannot paint through the dialog.
            if (modal.parentElement !== document.body) {
                document.body.appendChild(modal);
            }
            return modal;
        }

        function openAddContactModal() {
            const modal = mountAddContactModal();
            if (!modal) return;
            modal.classList.remove('hidden');
            modal.classList.add('is-open');
            modal.style.display = 'flex';
            document.body.classList.add('add-contact-open');
            localStorage.setItem('lastChatInteraction', Date.now().toString());
            showEmptyContactActions(false);
            if (!window.isSecureContext) {
                showContactHint(@js(__('Contacts require HTTPS. Open https://whatsapp.parrotcanada.site')));
            } else if (!contactsPickerSupported()) {
                showContactHint(
                    isIosPhone()
                        ? @js(__('This iPhone browser cannot open the contact list directly. Tap Browse — we will open a .vcf picker — or enable Contact Picker API in Safari Feature Flags.'))
                        : @js(__('This browser has no contact list API. Use Chrome on Android, or Import .vcf / type the number.'))
                );
            } else {
                hideContactHint();
            }
        }

        function closeAddContactModal() {
            const modal = document.getElementById('addContactModal');
            if (!modal) return;
            modal.classList.add('hidden');
            modal.classList.remove('is-open');
            modal.style.display = 'none';
            document.body.classList.remove('add-contact-open');
            showEmptyContactActions(false);
        }

        // Mount early so first paint never fights the inbox stacking context.
        mountAddContactModal();

        async function pickDeviceContacts() {
            try {
                hideContactHint();
                showEmptyContactActions(false);

                if (!window.isSecureContext) {
                    showContactHint(@js(__('Open this site with HTTPS to browse phone contacts.')));
                    return;
                }

                // Browser-only: force Contact Picker when the engine exposes it (Android Chrome).
                if (contactsPickerSupported()) {
                    showContactHint(@js(__('Opening phone contacts… After you pick someone, tap Done.')));
                    const started = Date.now();
                    const contacts = await selectContactsForced();
                    const elapsed = Date.now() - started;

                    if (!contacts || contacts.length === 0) {
                        showContactHint(
                            elapsed < 1800
                                ? @js(__('Contact list opened empty. Allow Contacts for Chrome (Permissions → Contacts → Allow), then tap Try contact list again. Or import a .vcf.'))
                                : @js(__('No contact shared. Select a contact, then tap Done (top right). Or import a .vcf / type the number.'))
                        );
                        showEmptyContactActions(true);
                        return;
                    }

                    const rows = normalizeContactRows(contacts);
                    if (rows.length === 0) {
                        showContactHint(@js(__('That contact has no phone number. Pick another or type the number.')));
                        showEmptyContactActions(true);
                        return;
                    }
                    renderPickedContacts(rows);
                    return;
                }

                // iOS Chrome / Safari without Contact Picker: force .vcf browse in the same tap.
                showContactHint(
                    isIosPhone()
                        ? @js(__('iPhone Chrome cannot show the full contact list. Opening file picker — share a contact as .vcf from Contacts, then choose it.'))
                        : @js(__('This browser cannot open the contact list. Opening .vcf / .csv picker instead.'))
                );
                showEmptyContactActions(true);
                forceContactFileBrowse();
            } catch (e) {
                const msg = String(e && e.message ? e.message : e);
                if (/cancel|abort/i.test(msg)) {
                    return;
                }
                showContactHint(@js(__('Could not open contacts. Allow Contacts in browser settings, import a .vcf, or type the number.')));
                showEmptyContactActions(true);
                forceContactFileBrowse();
            }
        }

        function applyContactFromQuery() {
            try {
                const params = new URLSearchParams(window.location.search);
                const phone = (params.get('add_phone') || '').trim();
                const name = (params.get('add_name') || '').trim();
                const want = params.get('add_contact') === '1' || phone !== '';
                if (!want) return;
                openAddContactModal();
                if (name) document.getElementById('customer_name').value = name;
                if (phone) document.getElementById('phone').value = phone;
                if (phone) {
                    renderPickedContacts([{ name, phone }]);
                    showContactHint(@js(__('Contact loaded. Tap Start chat to continue.')));
                }
                params.delete('add_contact');
                params.delete('add_name');
                params.delete('add_phone');
                const clean = window.location.pathname + (params.toString() ? '?' + params.toString() : '') + window.location.hash;
                window.history.replaceState({}, '', clean);
            } catch (e) {}
        }

        function parseVcf(text) {
            const rows = [];
            const cards = String(text || '').split(/BEGIN:VCARD/i);
            cards.forEach((card) => {
                if (!/END:VCARD/i.test(card)) return;
                let name = '';
                const fn = card.match(/FN[;:]([^\r\n]+)/i);
                if (fn) name = fn[1].replace(/^[:;]+/, '').trim();
                if (!name) {
                    const n = card.match(/N[;:]([^\r\n]+)/i);
                    if (n) {
                        const parts = n[1].replace(/^[:;]+/, '').split(';');
                        name = [parts[1], parts[0]].filter(Boolean).join(' ').trim();
                    }
                }
                const telMatches = card.matchAll(/TEL[^:]*:([^\r\n]+)/gi);
                for (const m of telMatches) {
                    const phone = String(m[1] || '').trim();
                    if (phone) rows.push({ name, phone });
                }
            });
            return rows;
        }

        function parseCsv(text) {
            const rows = [];
            const lines = String(text || '').split(/\r?\n/).filter(Boolean);
            if (!lines.length) return rows;
            const header = lines[0].toLowerCase();
            const hasHeader = /name|phone|mobile|tel/.test(header);
            const start = hasHeader ? 1 : 0;
            for (let i = start; i < lines.length; i++) {
                const cols = lines[i].split(',').map((c) => c.replace(/^"|"$/g, '').trim());
                if (cols.length === 1 && /\d{7,}/.test(cols[0])) {
                    rows.push({ name: '', phone: cols[0] });
                    continue;
                }
                if (cols.length >= 2) {
                    rows.push({ name: cols[0], phone: cols[1] });
                }
            }
            return rows;
        }

        async function importContactFile(event) {
            const file = event.target.files && event.target.files[0];
            event.target.value = '';
            if (!file) return;
            try {
                const text = await file.text();
                const lower = (file.name || '').toLowerCase();
                let rows = lower.endsWith('.csv') || /csv/i.test(file.type)
                    ? parseCsv(text)
                    : parseVcf(text);
                if (!rows.length && lower.endsWith('.csv') === false) {
                    rows = parseCsv(text);
                }
                const seen = new Set();
                rows = rows.filter((r) => {
                    const key = String(r.phone || '').replace(/\D+/g, '');
                    if (!key || key.length < 7 || seen.has(key)) return false;
                    seen.add(key);
                    return true;
                });
                if (!rows.length) {
                    showContactHint(@js(__('No phone numbers found in that file. Export contacts with phone numbers, or type one below.')));
                    return;
                }
                renderPickedContacts(rows);
            } catch (e) {
                showContactHint(@js(__('Could not read that file. Try another .vcf/.csv, or type the number.')));
            }
        }

        function usePickedContact(btn) {
            document.getElementById('customer_name').value = btn.dataset.name || '';
            document.getElementById('phone').value = btn.dataset.phone || '';
        }

        document.getElementById('addContactModal')?.addEventListener('click', (e) => {
            if (e.target.id === 'addContactModal') closeAddContactModal();
        });

        document.addEventListener('keydown', (e) => {
            if (e.key === 'Escape') closeAddContactModal();
        });

        @if ($errors->has('phone') || $errors->has('customer_name'))
            openAddContactModal();
        @endif

        applyContactFromQuery();

        setInterval(() => {
            const lastInteraction = localStorage.getItem('lastChatInteraction');
            const modalOpen = document.getElementById('addContactModal')?.style.display === 'flex';
            if (modalOpen) return;
            if (!lastInteraction || Date.now() - new Date(lastInteraction) > 30000) {
                window.location.reload();
            }
        }, 30000);

        document.addEventListener('click', () => {
            localStorage.setItem('lastChatInteraction', Date.now().toString());
        });
    </script>
</x-app-layout>
