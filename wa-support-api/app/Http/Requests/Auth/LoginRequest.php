<?php

namespace App\Http\Requests\Auth;

use App\Models\User;
use App\Services\MisStaffAuthService;
use App\Services\MisStaffUserProvisioner;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class LoginRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'max:190'],
            'password' => ['required', 'string'],
        ];
    }

    /**
     * @throws ValidationException
     */
    public function authenticate(): void
    {
        $this->ensureIsNotRateLimited();

        $login = trim((string) $this->input('email'));
        $password = (string) $this->input('password');

        /** @var MisStaffAuthService $misAuth */
        $misAuth = app(MisStaffAuthService::class);
        /** @var MisStaffUserProvisioner $provisioner */
        $provisioner = app(MisStaffUserProvisioner::class);

        // 1) HQ MIS admins table first (username or email) — same as cPanel.
        $mis = $misAuth->attempt($login, $password);
        if (! empty($mis['ok'])) {
            $user = $provisioner->provision($mis['staff'], $password);
            Auth::login($user, $this->boolean('remember'));
            RateLimiter::clear($this->throttleKey());

            return;
        }

        // 2) Local WA-only accounts fallback.
        /** @var User|null $local */
        $local = User::query()->where('email', $login)->first();
        if ($local && Hash::check($password, $local->password)) {
            Auth::login($local, $this->boolean('remember'));
            RateLimiter::clear($this->throttleKey());

            return;
        }

        RateLimiter::hit($this->throttleKey());

        throw ValidationException::withMessages([
            'email' => trans('auth.failed'),
        ]);
    }

    /**
     * @throws ValidationException
     */
    public function ensureIsNotRateLimited(): void
    {
        if (! RateLimiter::tooManyAttempts($this->throttleKey(), 5)) {
            return;
        }

        event(new Lockout($this));

        $seconds = RateLimiter::availableIn($this->throttleKey());

        throw ValidationException::withMessages([
            'email' => trans('auth.throttle', [
                'seconds' => $seconds,
                'minutes' => ceil($seconds / 60),
            ]),
        ]);
    }

    public function throttleKey(): string
    {
        return Str::transliterate(Str::lower($this->string('email')).'|'.$this->ip());
    }
}
