<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\Conversation;
use App\Services\AdminOnlyPhoneService;
use App\Support\Phone;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AdminPhoneSettingsController extends Controller
{
    public function __construct(
        protected AdminOnlyPhoneService $adminOnlyPhones
    ) {}

    public function edit(): View
    {
        $this->authorizeAdmin();

        $rows = $this->adminOnlyPhones->allOrdered();
        $textarea = $rows->map(function ($r) {
            return $r->label
                ? $r->phone.', '.$r->label
                : $r->phone;
        })->implode("\n");

        $restrictedSet = array_fill_keys($this->adminOnlyPhones->restrictedPhoneList(), true);

        // Existing chats admins can pick from (newest activity first).
        $chats = Conversation::query()
            ->select(['id', 'phone', 'customer_name', 'last_message_preview', 'last_message_at', 'status'])
            ->orderByDesc('last_message_at')
            ->orderByDesc('updated_at')
            ->limit(400)
            ->get()
            ->map(function (Conversation $c) use ($restrictedSet) {
                $phone = Phone::normalize((string) $c->phone);
                $name = trim((string) ($c->customer_name ?? ''));

                return [
                    'id' => (int) $c->id,
                    'phone' => $phone,
                    'name' => $name,
                    'label' => $name !== '' ? $name : ('+'.$phone),
                    'preview' => mb_substr(trim((string) ($c->last_message_preview ?? '')), 0, 80),
                    'restricted' => isset($restrictedSet[$phone]),
                    'archived' => (string) ($c->status ?? '') === 'archived',
                ];
            })
            ->filter(fn (array $row) => $row['phone'] !== '')
            ->unique('phone')
            ->values();

        return view('settings.admin-phones', [
            'phoneLines' => $textarea,
            'count' => $rows->count(),
            'existingChats' => $chats,
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $this->authorizeAdmin();

        $data = $request->validate([
            'phones' => ['nullable', 'string', 'max:65535'],
        ]);

        $lines = preg_split("/\r\n|\n|\r/", $data['phones'] ?? '') ?: [];
        $this->adminOnlyPhones->syncFromLines($lines);

        return redirect()
            ->route('settings.admin-phones')
            ->with('status', __('Restricted numbers saved.'));
    }

    protected function authorizeAdmin(): void
    {
        abort_unless(auth()->user()?->isAdmin(), 403);
    }
}
