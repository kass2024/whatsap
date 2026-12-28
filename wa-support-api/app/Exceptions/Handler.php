<?php

namespace App\Exceptions;

use Illuminate\Foundation\Exceptions\Handler as ExceptionHandler;
use Illuminate\Http\Request;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

class Handler extends ExceptionHandler
{
    /**
     * The list of the inputs that are never flashed to the session on validation exceptions.
     *
     * @var array<int, string>
     */
    protected $dontFlash = [
        'current_password',
        'password',
        'password_confirmation',
    ];

    /**
     * Register the exception handling callbacks for the application.
     */
    public function register(): void
    {
        $this->reportable(function (Throwable $e) {
            //
        });

        $this->renderable(function (TokenMismatchException $e, Request $request) {
            if ($request->expectsJson() || $request->is('api/*')) {
                return response()->json([
                    'message' => 'Page expired. Refresh and try again.',
                ], 419);
            }

            return redirect()
                ->to('/login')
                ->with('status', 'Your login session expired. Please sign in again.');
        });

        // Mobile / API clients: always return a short message — never a debug stack dump.
        $this->renderable(function (Throwable $e, Request $request) {
            if (! $request->expectsJson() && ! $request->is('api/*')) {
                return null;
            }

            if ($e instanceof ValidationException) {
                return null; // Laravel already returns {message, errors}
            }

            if ($e instanceof \Illuminate\Auth\AuthenticationException) {
                return response()->json(['message' => 'Please sign in again.'], 401);
            }

            if ($e instanceof \Illuminate\Auth\Access\AuthorizationException) {
                return response()->json(['message' => 'You do not have access to this chat.'], 403);
            }

            if ($e instanceof HttpExceptionInterface) {
                $status = $e->getStatusCode();
                $message = trim((string) $e->getMessage());
                if ($message === '') {
                    $message = match ($status) {
                        401 => 'Please sign in again.',
                        403 => 'You do not have access to this chat.',
                        404 => 'Not found.',
                        429 => 'Too many requests. Try again shortly.',
                        default => 'Request failed.',
                    };
                }

                return response()->json(['message' => $message], $status);
            }

            // Unexpected errors: never leak stack traces to the app.
            return response()->json([
                'message' => 'Something went wrong. Please try again.',
            ], 500);
        });
    }
}

