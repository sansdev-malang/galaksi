<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Notification\FonnteWhatsappService;
use App\Support\PhoneNumber;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class PasswordResetLinkController extends Controller
{
    /**
     * Show the password reset link request page.
     */
    public function create(Request $request): Response
    {
        return Inertia::render('auth/ForgotPassword', [
            'status' => $request->session()->get('status'),
        ]);
    }

    /**
     * Handle an incoming password reset link request via WhatsApp (Fonnte) and Email.
     *
     * @throws ValidationException
     */
    public function store(Request $request, FonnteWhatsappService $fonnte): RedirectResponse
    {
        $request->validate([
            'email' => ['required', 'string', 'max:255'],
        ]);

        $identifier = trim((string) $request->input('email'));
        $user = null;

        if (str_contains($identifier, '@')) {
            $user = User::where('email', strtolower($identifier))->first();
        } else {
            $candidates = PhoneNumber::candidates($identifier);
            if ($candidates !== []) {
                $user = User::whereIn('phone', $candidates)->first();
            }
        }

        if ($user && $user->is_active !== false) {
            $throttleKey = 'pw-reset-user:'.$user->id;
            if (! RateLimiter::tooManyAttempts($throttleKey, 3)) {
                RateLimiter::hit($throttleKey, 300);

                $token = Password::broker()->createToken($user);

                if ($user->email) {
                    try {
                        $user->sendPasswordResetNotification($token);
                    } catch (\Throwable $e) {
                        Log::warning('Gagal mengirim email reset password; lanjut kirim via WhatsApp bila tersedia.', [
                            'user_id' => $user->id,
                            'email' => $user->email,
                            'error' => $e->getMessage(),
                        ]);
                    }
                }

                if ($user->phone) {
                    $resetUrl = route('password.reset', [
                        'token' => $token,
                        'email' => $user->email,
                    ]);
                    $msg = "Halo {$user->name},\n\n"
                        ."Kami menerima permintaan atur ulang kata sandi akun *GALAKSI 2027* Anda.\n"
                        ."Klik tautan berikut untuk membuat kata sandi baru (berlaku 60 menit):\n"
                        ."{$resetUrl}\n\n"
                        .'Abaikan pesan ini jika Anda tidak meminta perubahan sandi.';

                    $fonnte->send(
                        $user->phone,
                        $msg,
                        'auth.password_reset',
                        $user,
                        ['email' => $user->email],
                        true
                    );
                }
            }
        }

        return back()->with('status', 'Jika akun terdaftar, tautan atur ulang kata sandi telah dikirim ke WhatsApp & email Anda.');
    }
}
