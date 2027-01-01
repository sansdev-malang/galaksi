<?php

use App\Enums\UserRole;
use App\Http\Controllers\AdminController;
use App\Http\Controllers\BazarController;
use App\Http\Controllers\BuyerPortalController;
use App\Http\Controllers\CoverageController;
use App\Http\Controllers\GateCheckInController;
use App\Http\Controllers\HubPortalController;
use App\Http\Controllers\InfoController;
use App\Http\Controllers\LandingController;
use App\Http\Controllers\NotificationFeedController;
use App\Http\Controllers\ParentPortalController;
use App\Http\Controllers\PushSubscriptionController;
use App\Http\Controllers\RunnerPortalController;
use App\Http\Controllers\SponsorController;
use App\Http\Controllers\TenantPortalController;
use App\Http\Controllers\TicketCheckoutController;
use App\Models\Buyer;
use App\Models\Hub;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

Route::get('/', [LandingController::class, 'index'])->name('home');

// Public Ticketing, e-Ticket Center, WINPAY, Bazar F&B, & Buyer Magic Portal
Route::middleware('public.feature:eticket')->group(function () {
    Route::get('/e-ticket', [TicketCheckoutController::class, 'showETicketCenter'])->name('tickets.center');
    Route::get('/tickets/seats', [TicketCheckoutController::class, 'seatsJson'])->name('tickets.seats');
    Route::post('/tickets/lookup', [TicketCheckoutController::class, 'lookupPublic'])
        ->middleware('throttle:lookup')
        ->name('tickets.lookup');
    Route::get('/tickets/public', [TicketCheckoutController::class, 'showPublic'])->name('tickets.public');
});

Route::middleware('visitor.auth')->group(function () {
    Route::middleware('public.feature:eticket')->group(function () {
        Route::post('/tickets/public/checkout', [TicketCheckoutController::class, 'storePublic'])
            ->middleware('throttle:checkout')
            ->name('tickets.public.checkout');
        Route::post('/tickets/public/cart', [TicketCheckoutController::class, 'storePublicCart'])
            ->middleware('throttle:checkout')
            ->name('tickets.public.cart');
        Route::post('/tickets/checkout', [TicketCheckoutController::class, 'store'])
            ->middleware('throttle:checkout')
            ->name('tickets.checkout');
    });
    Route::get('/payments/{paymentCode}', [TicketCheckoutController::class, 'showPayment'])->name('payments.show');
    Route::get('/payments/{paymentCode}/qr-image', [TicketCheckoutController::class, 'downloadQrImage'])->name('payments.qr-image');
    Route::post('/payments/{paymentCode}/check-status', [TicketCheckoutController::class, 'checkPaymentStatus'])
        ->middleware('throttle:checkout')
        ->name('payments.check-status');
    Route::post('/payments/{paymentCode}/cancel', [TicketCheckoutController::class, 'cancelPayment'])
        ->middleware('throttle:checkout')
        ->name('payments.cancel');
    Route::post('/payments/{paymentCode}/simulate-paid', [TicketCheckoutController::class, 'simulatePaid'])->name('payments.simulate-paid');
    Route::post('/bazar/checkout', [BazarController::class, 'checkout'])
        ->middleware(['public.feature:bazar', 'throttle:checkout'])
        ->name('bazar.checkout');
    Route::post('/my/{token}/cart/{ticketOrder}/checkout', [BuyerPortalController::class, 'checkoutCart'])
        ->middleware('throttle:checkout')
        ->name('buyer.cart-checkout');
    Route::post('/my/{token}/cart/{ticketOrder}/cancel', [BuyerPortalController::class, 'cancelCart'])->name('buyer.cart-cancel');
    Route::post('/my/{token}/tickets/{ticket}/upgrade', [BuyerPortalController::class, 'upgrade'])
        ->middleware('throttle:checkout')
        ->name('buyer.ticket-upgrade');
    Route::post('/my/{token}/orders/{foodOrder}/complete', [BuyerPortalController::class, 'completeOrder'])->name('buyer.order-complete');
    Route::get('/profil', [BuyerPortalController::class, 'showProfile'])->name('buyer.profile');
    Route::patch('/profil', [BuyerPortalController::class, 'updateProfile'])->name('buyer.profile.update');
});

Route::post('/webhooks/winpay/{path?}', [TicketCheckoutController::class, 'winpayWebhook'])->where('path', '.*')->name('webhooks.winpay');
Route::post('/v1.0/qr/qr-mpm-notify', [TicketCheckoutController::class, 'winpayWebhook'])->name('webhooks.winpay.snap-notify');
Route::post('/v1.0/transfer-va/payment', [TicketCheckoutController::class, 'winpayWebhook'])->name('webhooks.winpay.snap-va-notify');

// Jalur Internal Wali Murid (KK) & War Ticket VVIP Seat Map
Route::prefix('parent')
    ->name('parent.')
    ->middleware('public.feature:parent_portal')
    ->group(function () {
        Route::get('/login', [ParentPortalController::class, 'showLogin'])->name('login');
        Route::post('/login', [ParentPortalController::class, 'login'])
            ->middleware('throttle:parent-verify')
            ->name('login.submit');
        Route::post('/logout', [ParentPortalController::class, 'logout'])->name('logout');
        Route::get('/dashboard', [ParentPortalController::class, 'dashboard'])->name('dashboard');
        Route::post('/redeem-festival', [ParentPortalController::class, 'redeemFestival'])->name('redeem-festival');
        Route::get('/vvip', [ParentPortalController::class, 'vvipSeatMap'])->name('vvip');
        Route::post('/vvip/hold', [ParentPortalController::class, 'holdVvip'])
            ->middleware('throttle:checkout')
            ->name('vvip.hold');
    });

Route::get('/bazar', [BazarController::class, 'index'])
    ->middleware('public.feature:bazar')
    ->name('bazar.index');
Route::middleware('public.feature:info_booth')->group(function () {
    Route::get('/info-booth', [BazarController::class, 'infoBooth'])->name('bazar.info-booth');
    Route::get('/daftar-tenant', [BazarController::class, 'showTenantRegister'])->name('tenant.register');
    Route::post('/daftar-tenant', [BazarController::class, 'storeTenantRegister'])
        ->middleware('throttle:public-submit')
        ->name('tenant.register.store');
});
Route::middleware('public.feature:informasi')->group(function () {
    Route::get('/informasi', [InfoController::class, 'index'])->name('info.index');
    Route::get('/informasi/{slug}', [InfoController::class, 'show'])->name('info.show');
});
Route::get('/liputan', [CoverageController::class, 'index'])
    ->middleware('public.feature:liputan')
    ->name('coverage.index');
Route::middleware('public.feature:sponsor')->group(function () {
    Route::get('/sponsor', [SponsorController::class, 'index'])->name('sponsor.index');
    Route::post('/sponsor/inquiries', [SponsorController::class, 'store'])
        ->middleware('throttle:public-submit')
        ->name('sponsor.inquiries.store');
});

Route::get('/buyer/login', [BuyerPortalController::class, 'showLogin'])->name('buyer.login');
Route::post('/buyer/logout', [BuyerPortalController::class, 'logout'])->name('buyer.logout');
Route::post('/portal/lookup', [BuyerPortalController::class, 'lookup'])
    ->middleware('throttle:lookup')
    ->name('buyer.lookup');
Route::get('/my/{token}', [BuyerPortalController::class, 'show'])->name('buyer.portal');
Route::post('/presence/ping', fn () => response()->noContent())->name('presence.ping');

Route::middleware('auth')->group(function () {
    Route::get('/verifikasi-wali', [BuyerPortalController::class, 'showVerifyFamily'])->name('buyer.family.verify');
    Route::post('/portal/link-family', [BuyerPortalController::class, 'linkFamily'])
        ->middleware('throttle:parent-verify')
        ->name('buyer.family.link');
    Route::post('/portal/dismiss-family-prompt', [BuyerPortalController::class, 'dismissFamilyPrompt'])->name('buyer.family.dismiss');
    Route::post('/portal/unlink-family', [BuyerPortalController::class, 'unlinkFamily'])->name('buyer.family.unlink');
});

Route::post('/push/subscribe', [PushSubscriptionController::class, 'store'])
    ->middleware('throttle:push-subscribe')
    ->name('push.subscribe');
Route::get('/notifications/feed', NotificationFeedController::class)
    ->name('notifications.feed');

// Authenticated Operator Portals
Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('dashboard', function (Request $request) {
        $user = $request->user();

        if ($user?->hasRole(UserRole::GATE_OFFICER)) {
            return redirect()->route('gate.index');
        }
        if ($user?->hasRole(UserRole::HUB_OFFICER)) {
            return redirect()->route('hub.index');
        }
        if ($user?->hasRole(UserRole::TENANT)) {
            return redirect()->route('tenant.index');
        }
        if ($user?->hasRole(UserRole::RUNNER)) {
            return redirect()->route('runner.index');
        }
        if ($user?->hasRole(UserRole::BUYER)) {
            if ($request->session()->has('show_family_welcome_prompt')) {
                $request->session()->keep(['show_family_welcome_prompt']);
            }
            if ($linkedFamily = $user->linkedFamilyForEvent()) {
                $request->session()->put('parent_family_id', $linkedFamily->id);
            }
            $buyer = Buyer::where('email', strtolower((string) $user->email))->first();
            if (! $buyer) {
                $buyer = Buyer::create([
                    'name' => $user->name,
                    'phone' => $user->phone ?: '0800'.random_int(10000000, 99999999),
                    'email' => strtolower((string) $user->email),
                    'portal_token' => 'BYR-'.strtoupper(Str::random(12)),
                    'default_hub_id' => Hub::where('is_active', true)->value('id'),
                ]);
            }
            $request->session()->put('buyer_portal_id', $buyer->id);

            return redirect()->route('buyer.portal', $buyer->portal_token);
        }

        return app(AdminController::class)->dashboard($request);
    })->name('dashboard');

    Route::middleware(['role:super_admin,admin'])
        ->prefix('admin')
        ->name('admin.')
        ->group(function () {
            Route::get('/', [AdminController::class, 'index'])->name('index');
            Route::get('/online-users', [AdminController::class, 'onlineUsers'])->name('online-users');
            Route::get('/online-users/feed', [AdminController::class, 'onlineUsersFeed'])->name('online-users.feed');
            Route::post('/event', [AdminController::class, 'updateEvent'])->name('event.update');
            Route::post('/editions', [AdminController::class, 'storeEdition'])->name('editions.store');
            Route::post('/editions/{event}/update', [AdminController::class, 'updateEdition'])->name('editions.update');
            Route::post('/editions/{event}/activate', [AdminController::class, 'activateEdition'])->name('editions.activate');
            Route::post('/editions/{event}/delete', [AdminController::class, 'destroyEdition'])->name('editions.destroy');
            Route::post('/tiers/{tier}', [AdminController::class, 'updateTier'])->name('tiers.update');
            Route::post('/ticket-orders/manual', [AdminController::class, 'storeManualTicketOrder'])->name('ticket-orders.manual.store');
            Route::post('/ticket-orders/{ticketOrder}/update', [AdminController::class, 'updateTicketOrder'])->name('ticket-orders.update');
            Route::post('/ticket-orders/{ticketOrder}/delete', [AdminController::class, 'destroyTicketOrder'])->name('ticket-orders.destroy');
            Route::post('/tickets/{ticket}/update', [AdminController::class, 'updateTicket'])->name('tickets.update');
            Route::post('/tickets/{ticket}/delete', [AdminController::class, 'destroyTicket'])->name('tickets.destroy');
            Route::post('/tickets/{ticket}/assign-vvip-seat', [AdminController::class, 'assignVvipSeat'])->name('tickets.assign-vvip-seat');
            Route::post('/upgrade-rules/{rule}', [AdminController::class, 'updateUpgradeRule'])->name('upgrade-rules.update');
            Route::post('/hubs', [AdminController::class, 'storeHub'])->name('hubs.store');
            Route::post('/hubs/{hub}/update', [AdminController::class, 'updateHub'])->name('hubs.update');
            Route::post('/hubs/{hub}/toggle', [AdminController::class, 'toggleHub'])->name('hubs.toggle');
            Route::post('/hubs/{hub}/delete', [AdminController::class, 'destroyHub'])->name('hubs.delete');
            Route::post('/tenants', [AdminController::class, 'storeTenant'])->name('tenants.store');
            Route::post('/tenants/{tenant}/update', [AdminController::class, 'updateTenant'])->name('tenants.update');
            Route::post('/tenants/{tenant}/toggle-open', [AdminController::class, 'toggleTenantOpen'])->name('tenants.toggle-open');
            Route::post('/tenants/{tenant}/approve', [AdminController::class, 'approveTenant'])->name('tenants.approve');
            Route::post('/tenants/{tenant}/reject', [AdminController::class, 'rejectTenant'])->name('tenants.reject');
            Route::post('/tenants/{tenant}/menu-items', [AdminController::class, 'storeMenuItem'])->name('tenants.menu.store');
            Route::post('/menu-items/{menuItem}/update', [AdminController::class, 'updateMenuItem'])->name('menu.update');
            Route::post('/menu-items/{menuItem}/toggle', [AdminController::class, 'toggleMenuItem'])->name('menu.toggle');
            Route::post('/runners', [AdminController::class, 'storeRunner'])->name('runners.store');
            Route::post('/families', [AdminController::class, 'storeFamily'])->name('families.store');
            Route::post('/families/import', [AdminController::class, 'importFamilies'])->name('families.import');
            Route::get('/families/template', [AdminController::class, 'downloadFamilyTemplate'])->name('families.template');
            Route::post('/families/{family}/toggle', [AdminController::class, 'toggleFamily'])->name('families.toggle');
            Route::post('/families/{family}/delete', [AdminController::class, 'destroyFamily'])->name('families.destroy');
            Route::post('/users', [AdminController::class, 'storeUser'])->name('users.store');
            Route::post('/users/{managedUser}/update', [AdminController::class, 'updateUser'])->name('users.update');
            Route::post('/users/{managedUser}/toggle', [AdminController::class, 'toggleUser'])->name('users.toggle');
            Route::post('/users/{managedUser}/unlink-family', [AdminController::class, 'unlinkUserFamily'])->name('users.unlink-family');
            Route::post('/users/{managedUser}/delete', [AdminController::class, 'destroyUser'])->name('users.destroy');
            Route::post('/login-demo-settings', [AdminController::class, 'updateLoginDemoSettings'])->name('login-demo-settings.update');
            Route::post('/cms', [AdminController::class, 'updateCms'])->name('cms.update');
            Route::post('/cms/upload', [AdminController::class, 'uploadMedia'])->name('cms.upload');
            Route::post('/info-pages', [AdminController::class, 'updateInfoPages'])->name('info-pages.update');
            Route::post('/visibility', [AdminController::class, 'updatePublicVisibility'])->name('visibility.update');
            Route::post('/ticket-price-mask', [AdminController::class, 'updateTicketPriceMask'])->name('ticket-price-mask.update');
            Route::post('/notification-sounds', [AdminController::class, 'updateNotificationSounds'])->name('notification-sounds.update');
            Route::post('/notification-sounds/upload', [AdminController::class, 'uploadNotificationAudio'])->name('notification-sounds.upload');
            Route::post('/sponsors', [AdminController::class, 'storeSponsor'])->name('sponsors.store');
            Route::post('/sponsors/{sponsor}/update', [AdminController::class, 'updateSponsor'])->name('sponsors.update');
            Route::post('/sponsors/{sponsor}/delete', [AdminController::class, 'destroySponsor'])->name('sponsors.destroy');
            Route::post('/sponsors/inquiries/{sponsorInquiry}/status', [AdminController::class, 'updateSponsorStatus'])->name('sponsors.status');
            Route::post('/coverages', [AdminController::class, 'storeCoverage'])->name('coverages.store');
            Route::post('/coverages/{coverage}/update', [AdminController::class, 'updateCoverage'])->name('coverages.update');
            Route::post('/coverages/{coverage}/delete', [AdminController::class, 'destroyCoverage'])->name('coverages.destroy');
            Route::middleware(['role:super_admin'])->group(function () {
                Route::post('/env-settings', [AdminController::class, 'updateEnvSettings'])->name('env.update');
                Route::post('/env-settings/payment-mode', [AdminController::class, 'switchPaymentMode'])->name('env.payment-mode');
                Route::post('/env-settings/payment-channels', [AdminController::class, 'updatePaymentChannels'])->name('env.payment-channels');
                Route::post('/env-settings/test-winpay', [AdminController::class, 'testWinpayConfig'])->name('env.test-winpay');
                Route::post('/env-settings/test-wa', [AdminController::class, 'sendTestWhatsapp'])->name('env.test-wa');
                Route::post('/data-reset', [AdminController::class, 'resetSelectiveData'])->name('data-reset.execute');
                Route::post('/reset-simulation-transactions', [AdminController::class, 'resetSimulationTransactions'])->name('reset-transactions');
            });
            Route::post('/payment-tests', [AdminController::class, 'storePaymentTest'])->name('payment-tests.store');
            Route::get('/payment-tests/{paymentTest}/qr-image', [AdminController::class, 'downloadPaymentTestQrImage'])->name('payment-tests.qr-image');
            Route::post('/payment-tests/{paymentTest}/check-status', [AdminController::class, 'checkPaymentTestStatus'])->name('payment-tests.check-status');
            Route::post('/payment-tests/{paymentTest}/cancel', [AdminController::class, 'cancelPaymentTest'])->name('payment-tests.cancel');
            Route::post('/payment-tests/{paymentTest}/simulate-paid', [AdminController::class, 'simulatePaymentTestPaid'])->name('payment-tests.simulate-paid');
            Route::post('/payment-tests/{paymentTest}/reimburse', [AdminController::class, 'togglePaymentTestReimburse'])->name('payment-tests.reimburse');
            Route::post('/payment-tests/{paymentTest}/delete', [AdminController::class, 'destroyPaymentTest'])->name('payment-tests.destroy');
        });

    Route::middleware(['role:super_admin,admin,gate_officer,hub_officer'])
        ->prefix('gate')
        ->name('gate.')
        ->group(function () {
            Route::get('/', [GateCheckInController::class, 'index'])->name('index');
            Route::post('/lookup', [GateCheckInController::class, 'lookup'])->name('lookup');
            Route::post('/verify', [GateCheckInController::class, 'verify'])->name('verify');
        });

    Route::middleware(['role:super_admin,admin,hub_officer,gate_officer'])
        ->prefix('hub')
        ->name('hub.')
        ->group(function () {
            Route::get('/', [HubPortalController::class, 'index'])->name('index');
            Route::post('/orders/{foodOrder}/handover', [HubPortalController::class, 'handover'])->name('orders.handover');
        });

    Route::middleware(['role:super_admin,admin,tenant'])
        ->prefix('tenant')
        ->name('tenant.')
        ->group(function () {
            Route::get('/', [TenantPortalController::class, 'index'])->name('index');
            Route::post('/toggle-open', [TenantPortalController::class, 'toggleOpen'])->name('toggle-open');
            Route::post('/profile', [TenantPortalController::class, 'updateProfile'])->name('profile.update');
            Route::post('/orders/{foodOrder}/confirm', [TenantPortalController::class, 'confirm'])->name('orders.confirm');
            Route::post('/orders/{foodOrder}/reject', [TenantPortalController::class, 'reject'])->name('orders.reject');
            Route::post('/orders/{foodOrder}/ready', [TenantPortalController::class, 'ready'])->name('orders.ready');
            Route::post('/menu-items', [TenantPortalController::class, 'storeMenuItem'])->name('menu.store');
            Route::post('/menu-items/{menuItem}/update', [TenantPortalController::class, 'updateMenuItem'])->name('menu.update');
            Route::post('/menu-items/{menuItem}/toggle', [TenantPortalController::class, 'toggleMenuAvailability'])->name('menu.toggle');
            Route::delete('/menu-items/{menuItem}', [TenantPortalController::class, 'destroyMenuItem'])->name('menu.destroy');
        });

    Route::middleware(['role:super_admin,admin,runner'])
        ->prefix('runner')
        ->name('runner.')
        ->group(function () {
            Route::get('/', [RunnerPortalController::class, 'index'])->name('index');
            Route::post('/toggle-status', [RunnerPortalController::class, 'toggleStatus'])->name('toggle-status');
            Route::post('/orders/{foodOrder}/claim', [RunnerPortalController::class, 'claim'])->name('orders.claim');
            Route::post('/orders/{foodOrder}/pickup', [RunnerPortalController::class, 'pickup'])->name('orders.pickup');
            Route::post('/orders/{foodOrder}/arrive', [RunnerPortalController::class, 'arrive'])->name('orders.arrive');
            Route::post('/batches/{foodPaymentBatch}/claim', [RunnerPortalController::class, 'claimBatch'])->name('batches.claim');
            Route::post('/batches/{foodPaymentBatch}/pickup', [RunnerPortalController::class, 'pickupBatch'])->name('batches.pickup');
            Route::post('/batches/{foodPaymentBatch}/arrive', [RunnerPortalController::class, 'arriveBatch'])->name('batches.arrive');
        });
});

require __DIR__.'/settings.php';
require __DIR__.'/auth.php';
