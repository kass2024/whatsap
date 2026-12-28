<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\MisStaffAuthService;
use App\Services\MisStaffUserProvisioner;
use BackedEnum;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    /** Role may be a UserRole enum or a raw string from DB if cast is bypassed. */
    private static function roleForJson(User $user): string
    {
        $role = $user->getAttribute('role');
        if ($role instanceof BackedEnum) {
            return $role->value;
        }

        return (string) $role;
    }

    public function login(
        Request $request,
        MisStaffAuthService $misAuth,
        MisStaffUserProvisioner $provisioner
    ) {
        $data = $request->validate([
            // Accept MIS username or email (field name kept as "email" for the mobile app).
            'email' => ['required', 'string', 'max:190'],
            'password' => ['required', 'string'],
            'device_name' => ['nullable', 'string', 'max:255'],
        ]);

        $login = trim($data['email']);
        $password = $data['password'];

        // 1) HQ MIS admins table is the source of truth (username or email).
        $mis = $misAuth->attempt($login, $password);
        if (! empty($mis['ok'])) {
            $user = $provisioner->provision($mis['staff'], $password);
        } else {
            // 2) Fallback: local WA-only accounts (seeded agents, etc.).
            /** @var User|null $user */
            $user = User::query()->where('email', $login)->first();
            if (! $user || ! Hash::check($password, $user->password)) {
                throw ValidationException::withMessages([
                    'email' => __('auth.failed'),
                ]);
            }
        }

        $device = $data['device_name'] ?? 'mobile';
        $token = $user->createToken($device)->plainTextToken;

        return response()->json([
            'token' => $token,
            'user' => self::userPayload($user),
        ]);
    }

    public function logout(Request $request)
    {
        $user = $request->user();
        // Stop pushing this account's chats to a device that has signed out.
        $user?->forceFill(['fcm_token' => null])->save();
        $user?->currentAccessToken()?->delete();

        return response()->json(['ok' => true]);
    }

    public function me(Request $request)
    {
        return response()->json(self::userPayload($request->user()));
    }

    /**
     * @return array<string,mixed>
     */
    private static function userPayload(User $user): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'role' => self::roleForJson($user),
            'mis_role' => $user->mis_role,
            'mis_admin_id' => $user->mis_admin_id,
            'is_superadmin' => $user->isMisSuperadmin(),
            'can_access_transferred' => $user->canAccessTransferredChats(),
        ];
    }
}
