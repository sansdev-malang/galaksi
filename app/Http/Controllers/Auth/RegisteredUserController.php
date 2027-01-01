<?php

namespace App\Http\Controllers\Auth;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\Buyer;
use App\Models\Event;
use App\Models\Hub;
use App\Models\User;
use App\Services\Ticketing\TicketPurchaseService;
use App\Support\AuthRedirect;
use App\Support\PhoneNumber;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class RegisteredUserController extends Controller
{
    /**
     * Show the registration page.
     */
    public function create(): Response
    {
        return Inertia::render('auth/Register');
    }

    /**
     * Handle an incoming registration request.
     *
     * @throws ValidationException
     */
    public function store(Request $request): RedirectResponse
    {
        $request->validate([
            'name' => 'required|string|max:255',
            'phone' => 'required|string|min:9|max:30',
            'email' => 'required|string|lowercase|email|max:255|unique:'.User::class,
            'password' => ['required', 'confirmed', Rules\Password::defaults()],
            'account_type' => 'nullable|string|in:general,parent',
        ], [
            'phone.required' => 'Nomor WhatsApp wajib diisi.',
            'phone.min' => 'Nomor WhatsApp minimal 9 digit angka.',
        ]);

        $rawDigits = PhoneNumber::normalize((string) $request->phone);
        if (strlen($rawDigits) < 9) {
            throw ValidationException::withMessages([
                'phone' => 'Masukkan nomor WhatsApp aktif minimal 9 digit angka.',
            ]);
        }

        $phoneCandidates = PhoneNumber::candidates($rawDigits);
        if (User::whereIn('phone', $phoneCandidates)->exists()) {
            throw ValidationException::withMessages([
                'phone' => 'Nomor WhatsApp ini sudah terdaftar. Silakan login menggunakan nomor WA tersebut.',
            ]);
        }

        $accountType = $request->input('account_type');
        $email = strtolower(trim($request->email));
        $user = User::create([
            'name' => trim($request->name),
            'phone' => $rawDigits,
            'email' => $email,
            'password' => Hash::make($request->password),
            'role' => UserRole::BUYER,
            'buyer_account_type' => $accountType === 'general' ? 'general' : null,
            'is_active' => true,
        ]);

        $buyer = Buyer::where('email', $email)->first() ?? Buyer::whereIn('phone', $phoneCandidates)->first();
        if (! $buyer) {
            $buyer = Buyer::create([
                'name' => trim($request->name),
                'phone' => $rawDigits,
                'email' => $email,
                'portal_token' => 'BYR-'.strtoupper(Str::random(12)),
                'default_hub_id' => Hub::where('is_active', true)->value('id'),
            ]);
        } else {
            $buyer->update([
                'name' => trim($request->name),
                'phone' => $rawDigits,
                'email' => $buyer->email ?: $email,
            ]);
        }

        event(new Registered($user));

        Auth::login($user);
        $request->session()->forget(['parent_family_id', 'parent_login_direct']);
        $request->session()->put('buyer_portal_id', $buyer->id);
        if ($accountType !== 'general') {
            $request->session()->flash('show_family_welcome_prompt', true);
        }

        $pendingCart = $request->input('pending_cart');
        if (is_array($pendingCart) && ! empty($pendingCart['quantities']) && is_array($pendingCart['quantities'])) {
            $event = Event::where('is_active', true)->first();
            if ($event) {
                try {
                    $holdPayload = [
                        'name' => $pendingCart['name'] ?? $buyer->name,
                        'phone' => $pendingCart['phone'] ?? $buyer->phone,
                    ];
                    if (array_key_exists('seat_codes', $pendingCart) && is_array($pendingCart['seat_codes'])) {
                        $holdPayload['seat_codes'] = $pendingCart['seat_codes'];
                    }
                    app(TicketPurchaseService::class)->createCartHold($event, $pendingCart['quantities'], $buyer, $holdPayload);

                    return redirect()->route('buyer.portal', $buyer->portal_token)
                        ->with('success', 'Akun berhasil dibuat! Tiket pilihan Anda masuk keranjang dan ditahan selama 5 menit.');
                } catch (\Throwable $e) {
                    return redirect()->route('buyer.portal', $buyer->portal_token)
                        ->with('error', $e->getMessage() ?: 'Tidak dapat menahan tiket di keranjang.');
                }
            }
        }

        if ($accountType === 'parent') {
            $request->session()->forget('show_family_welcome_prompt');

            return redirect()->route('buyer.family.verify');
        }

        return AuthRedirect::resolvePostAuthRedirect($request, $user, route('dashboard', absolute: false), $buyer);
    }
}
