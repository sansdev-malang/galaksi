<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Buyer;
use App\Models\Event;
use App\Models\Family;
use App\Models\Ticket;
use App\Models\TicketTier;
use App\Models\User;
use App\Models\VvipSeat;
use App\Services\Settings\SiteSettingService;
use App\Services\Ticketing\ParentTicketingService;
use Database\Seeders\GalaksiSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class GalaksiMultiEditionAndUnifiedAuthTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(GalaksiSeeder::class);
    }

    public function test_admin_can_create_and_switch_editions_with_isolated_data(): void
    {
        $admin = User::where('role', UserRole::SUPER_ADMIN->value)->firstOrFail();
        $event2027 = Event::where('is_active', true)->firstOrFail();

        // Mutate CMS setting on 2027 edition
        app(SiteSettingService::class)->saveCmsContent(['organizer_name' => 'SAANS Edisi 2027'], $event2027->id);

        // Create 2029 edition and activate immediately
        $this->actingAs($admin)->post('/admin/editions', [
            'edition_year' => 2029,
            'edition_label' => 'Edisi 2029',
            'name' => 'GALAKSI 2029',
            'venue_name' => 'Graha Cakrawala UM',
            'copy_tiers_and_rules' => true,
            'copy_hubs_and_tenants' => true,
            'copy_cms_and_sponsors' => true,
            'activate_now' => true,
        ])->assertRedirect();

        $event2029 = Event::where('edition_year', 2029)->firstOrFail();
        $this->assertTrue($event2029->is_active);
        $this->assertFalse($event2027->fresh()->is_active);

        // New edition has 200 inverted-triangle VVIP seats in rows A..F (full A..C = 44/row, F = 12) while G..J belong to VIP 1
        $this->assertSame(200, VvipSeat::where('event_id', $event2029->id)->where('status', 'AVAILABLE')->count());
        $this->assertSame(44, VvipSeat::where('event_id', $event2029->id)->where('row_label', 'A')->count());
        $this->assertSame(44, VvipSeat::where('event_id', $event2029->id)->where('row_label', 'C')->count());
        $this->assertSame(12, VvipSeat::where('event_id', $event2029->id)->where('row_label', 'F')->count());
        $this->assertSame(0, VvipSeat::where('event_id', $event2029->id)->whereIn('row_label', ['G', 'H', 'I', 'J'])->count());
        foreach (VvipSeat::where('event_id', $event2029->id)->get()->groupBy('row_label') as $rowSeats) {
            $leftCount = $rowSeats->where('side', 'LEFT')->count();
            $rightCount = $rowSeats->where('side', 'RIGHT')->count();
            $this->assertSame(0, $leftCount % 2);
            $this->assertSame(0, $rightCount % 2);
            $this->assertGreaterThanOrEqual(4, $leftCount);
            $this->assertGreaterThanOrEqual(4, $rightCount);
        }

        // Changing VVIP tier quota in admin dynamically resizes inverted-triangle seats to match the setting
        $vvip2029 = TicketTier::where('event_id', $event2029->id)->where('code', 'VVIP')->firstOrFail();
        $this->actingAs($admin)->post("/admin/tiers/{$vvip2029->id}", [
            'name' => $vvip2029->name,
            'price' => $vvip2029->price,
            'kk_upgrade_price' => $vvip2029->kk_upgrade_price,
            'public_price' => $vvip2029->public_price,
            'min_price' => $vvip2029->min_price,
            'quota' => 120,
            'default_hub_id' => $vvip2029->default_hub_id,
            'wristband_color' => 'amber',
            'wristband_label' => 'Gelang Gold Prioritas',
            'ticket_type_label' => 'Paket 2 Kursi VIP Khusus',
            'open_gate_label' => '06.45 WIB',
            'zone_label' => 'Zona Tengah Depan 2029',
            'benefits' => ['Akses VVIP 2029', 'Snack & Coffee Break'],
            'allow_checkin_upgrade' => $vvip2029->allow_checkin_upgrade,
            'is_public_purchasable' => $vvip2029->is_public_purchasable,
            'is_active' => $vvip2029->is_active,
        ])->assertRedirect();

        $vvip2029->refresh();
        $this->assertSame('amber', $vvip2029->wristband_color);
        $this->assertSame('Gelang Gold Prioritas', $vvip2029->wristband_label);
        $this->assertSame('Paket 2 Kursi VIP Khusus', $vvip2029->ticket_type_label);
        $this->assertSame('06.45 WIB', $vvip2029->open_gate_label);
        $this->assertSame('Zona Tengah Depan 2029', $vvip2029->zone_label);
        $this->assertSame(['Akses VVIP 2029', 'Snack & Coffee Break'], $vvip2029->benefits);

        $this->get('/e-ticket')->assertInertia(fn (Assert $page) => $page
            ->where('tiers.3.wristband_color', 'amber')
            ->where('tiers.3.wristband_label', 'Gelang Gold Prioritas')
            ->where('tiers.3.ticket_type_label', 'Paket 2 Kursi VIP Khusus')
            ->where('tiers.3.open_gate_label', '06.45 WIB')
            ->where('tiers.3.zone_label', 'Zona Tengah Depan 2029')
            ->where('tiers.3.benefits', ['Akses VVIP 2029', 'Snack & Coffee Break'])
        );

        $this->assertSame(120, VvipSeat::where('event_id', $event2029->id)->where('status', 'AVAILABLE')->count());
        $this->assertGreaterThan(
            VvipSeat::where('event_id', $event2029->id)->where('row_label', 'G')->count(),
            VvipSeat::where('event_id', $event2029->id)->where('row_label', 'A')->count(),
        );
        $this->assertSame(0, Family::where('event_id', $event2029->id)->count());
        $this->assertSame(0, (int) TicketTier::where('event_id', $event2029->id)->sum('sold_count'));

        // Import manual family for 2029 with NIS + birth_date without touching 2027 families
        $csv = implode("\n", [
            'no_kk,kode_akses,nama_wali,no_wa,nis,nama_siswa,tanggal_lahir,unit,kelas,kuota_tiket',
            '3573019999000001,KK-2029A,Bapak Budi Santoso,081288889999,29001,Rania Santoso,2021-06-15,PAUD,TK A,2',
            '3573019999000001,KK-2029A,Bapak Budi Santoso,081288889999,29002,Farel Santoso,2016-04-20,SD,SD 4,2',
        ]);
        $file = UploadedFile::fake()->createWithContent('siswa-2029.csv', $csv);

        $this->actingAs($admin)->post('/admin/families/import', [
            'file' => $file,
            'default_unit' => 'AUTO',
            'default_max_free_tickets' => 2,
        ])->assertRedirect();

        $fam2029 = Family::where('event_id', $event2029->id)->where('kk_number', '3573019999000001')->firstOrFail();
        $this->assertCount(2, $fam2029->children);
        $this->assertSame('29001', $fam2029->children[0]['nis']);
        $this->assertSame('2021-06-15', $fam2029->children[0]['birth_date']);
        $this->assertSame(4, Family::where('event_id', $event2027->id)->count());

        // Switching back to 2027 restores 2027 CMS settings & 2027 families
        $this->actingAs($admin)->post("/admin/editions/{$event2027->id}/activate")->assertRedirect();
        $this->assertTrue($event2027->fresh()->is_active);
        $this->assertSame('SAANS Edisi 2027', app(SiteSettingService::class)->getCmsContent()['organizer_name']);

        // Editing an edition updates year, label, name, venue, and schedule
        $this->actingAs($admin)->post("/admin/editions/{$event2029->id}/update", [
            'edition_year' => 2030,
            'edition_label' => 'Edisi 2030',
            'name' => 'GALAKSI 2030 REVISED',
            'tagline' => 'Harmoni Talenta',
            'venue_name' => 'Dome UMM',
            'start_at' => '2030-02-10T08:00',
            'end_at' => '2030-02-10T16:30',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $event2029->refresh();
        $this->assertSame(2030, $event2029->edition_year);
        $this->assertSame('Edisi 2030', $event2029->edition_label);
        $this->assertSame('GALAKSI 2030 REVISED', $event2029->name);
        $this->assertSame('Dome UMM', $event2029->venue_name);

        // Active edition cannot be deleted
        $this->actingAs($admin)->post("/admin/editions/{$event2027->id}/delete")
            ->assertRedirect()
            ->assertSessionHasErrors('edition');
        $this->assertNotNull(Event::find($event2027->id));

        // Archived edition can be deleted cleanly (along with its families/tiers/seats/cms)
        $this->actingAs($admin)->post("/admin/editions/{$event2029->id}/delete")
            ->assertRedirect()
            ->assertSessionHasNoErrors();
        $this->assertNull(Event::find($event2029->id));
        $this->assertSame(0, Family::where('event_id', $event2029->id)->count());
    }

    public function test_unified_registration_shows_parent_prompt_and_allows_mom_and_dad_shared_kk_quota(): void
    {
        // Demo family 1 in GalaksiSeeder: KK 3573011205120001, phone 081211110001, children NIS 20271001 (2021-05-12) & 20241002 (2017-08-19)
        $dadReg = $this->post('/register', [
            'name' => 'Ayah Ahmad',
            'phone' => '081211110001', // Matches family phone!
            'email' => 'ayah.ahmad@example.test',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ]);
        $dadReg->assertRedirect(route('dashboard', absolute: false));

        // Following /dashboard lands on Buyer Portal with auto-detected family prompt & hint
        $dadBuyer = Buyer::where('email', 'ayah.ahmad@example.test')->firstOrFail();
        $this->get('/dashboard')->assertRedirect(route('buyer.portal', $dadBuyer->portal_token));

        $this->get(route('buyer.portal', $dadBuyer->portal_token))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('buyer/Portal')
                ->where('showParentPrompt', true)
                ->where('canLinkFamily', true)
                ->has('matchingFamilies', 1)
                ->where('matchingFamilies.0.parent_name', 'Bapak Ahmad Fauzi')
            );

        // Wrong child birth date must fail verification
        $this->post('/portal/link-family', [
            'identifier' => '3573011205120001',
            'birth_date' => '2015-01-01',
        ])->assertSessionHasErrors('birth_date');

        // Dad verifies using NIS of second child (SD) + child's DOB -> 2 free Festival tickets are auto-claimed immediately!
        $this->post('/portal/link-family', [
            'identifier' => '20241002',
            'birth_date' => '2017-08-19',
            'relationship_label' => 'Ayah',
        ])->assertRedirect()->assertSessionHas('success', fn ($msg) => str_contains($msg, '2 tiket Festival gratis otomatis diklaim'));

        $family = Family::where('kk_number', '3573011205120001')->firstOrFail();
        $this->assertSame(2, $family->claimed_count);
        $this->assertSame(0, $family->remainingQuota());

        // Dad already received 2 active Festival tickets in his Beranda portal
        $this->get(route('buyer.portal', $dadBuyer->portal_token))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('linkedFamily.remaining_quota', 0)
                ->where('linkedFamily.max_free_tickets', 2)
                ->has('tickets', 2)
            );

        // Logout Dad, register Mom using a DIFFERENT phone/email (not in school CSV!)
        $this->post('/logout');

        $this->post('/register', [
            'name' => 'Ibu Fauzi',
            'phone' => '081999888777',
            'email' => 'ibu.fauzi@example.test',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ])->assertRedirect(route('dashboard', absolute: false));

        $momBuyer = Buyer::where('email', 'ibu.fauzi@example.test')->firstOrFail();

        // Mom links to same KK using KK number + first child's DOB -> shares the already claimed 2 Festival tickets cleanly
        $this->post('/portal/link-family', [
            'identifier' => '3573011205120001',
            'birth_date' => '2021-05-12',
            'relationship_label' => 'Ibu',
        ])->assertRedirect();

        // Mom opens her portal and sees shared quota (0/2) & Dad's 2 claimed tickets!
        $this->get(route('buyer.portal', $momBuyer->portal_token))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('linkedFamily.remaining_quota', 0)
                ->where('linkedFamily.max_free_tickets', 2)
                ->has('linkedFamily.children', 2)
                ->has('tickets', 2)
            );

        // Trying to claim more slots from Mom's account fails because total quota per KK is strictly 2!
        $this->post('/parent/redeem-festival', [
            'slots' => ['FESTIVAL'],
        ])->assertSessionHasErrors('slots');

        // Test partial remaining quota auto-claim on verification (1 claimed -> linking spouse auto-claims the last 1 with spouse's WA)
        $family2 = Family::where('kk_number', '!=', '3573011205120001')->firstOrFail();
        app(ParentTicketingService::class)->redeemSlots($family2, ['FESTIVAL']);
        $this->assertSame(1, $family2->fresh()->claimed_count);

        $this->post('/logout');
        $this->post('/register', [
            'name' => 'Ibu Keluarga Dua',
            'phone' => '081777666555',
            'email' => 'ibu.dua@example.test',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ])->assertRedirect();
        $momBuyer2 = Buyer::where('email', 'ibu.dua@example.test')->firstOrFail();

        $this->post('/portal/link-family', [
            'identifier' => $family2->kk_number,
            'birth_date' => $family2->children[0]['birth_date'],
            'relationship_label' => 'Ibu',
        ])->assertRedirect()->assertSessionHas('success', fn ($msg) => str_contains($msg, '1 tiket Festival gratis otomatis diklaim'));

        $momTicket = Ticket::where('buyer_id', $momBuyer2->id)->latest('id')->firstOrFail();
        $this->assertSame('081777666555', $momTicket->holder_phone);

        $this->assertSame(2, $family2->fresh()->claimed_count);
        $this->assertSame(0, $family2->fresh()->remainingQuota());

        // Logout Mom and log back in via Unified single login form (/masuk -> POST /login without intended_role)
        $this->post('/logout');

        $this->get('/masuk')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('auth/RoleSelect'));

        $this->post('/login', [
            'email' => '081777666555',
            'password' => 'password123',
        ])->assertRedirect(route('dashboard', absolute: false));

        // Linked family session is automatically restored on /dashboard -> /my/{token}
        $this->get('/dashboard')->assertRedirect(route('buyer.portal', $momBuyer2->portal_token));
        $this->assertSame($family2->id, session('parent_family_id'));
    }

    public function test_unified_login_routes_staff_accounts_directly_without_role_selector(): void
    {
        $tenant = User::where('role', UserRole::TENANT->value)->firstOrFail();

        $this->post('/login', [
            'email' => $tenant->email,
            'password' => 'password',
        ])->assertRedirect(route('tenant.index', absolute: false));
    }

    public function test_superadmin_can_toggle_and_curate_login_demo_accounts_excluding_superadmin(): void
    {
        $superAdmin = User::where('role', UserRole::SUPER_ADMIN->value)->firstOrFail();
        $regularAdmin = User::where('role', UserRole::ADMIN->value)->firstOrFail();
        $tenant = User::where('role', UserRole::TENANT->value)->firstOrFail();
        $runner = User::where('role', UserRole::RUNNER->value)->firstOrFail();
        $gate = User::where('role', UserRole::GATE_OFFICER->value)->firstOrFail();
        $buyer = User::where('role', UserRole::BUYER->value)->firstOrFail();

        // Regular admin cannot update login demo settings
        $this->actingAs($regularAdmin)->post('/admin/login-demo-settings', [
            'enabled' => false,
            'selection_mode' => 'auto',
            'demo_user_ids' => [],
            'show_parent_demo_families' => false,
            'show_buyer_demo_tickets' => false,
        ])->assertForbidden();

        // Superadmin turns OFF demo accounts globally
        $this->actingAs($superAdmin)->post('/admin/login-demo-settings', [
            'enabled' => false,
            'selection_mode' => 'auto',
            'demo_user_ids' => [],
            'show_parent_demo_families' => false,
            'show_buyer_demo_tickets' => false,
            'demo_password_hint' => '',
        ])->assertRedirect();

        $this->post('/logout');

        $this->get('/masuk')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('demoBuyerAccounts', 0)
            );
        $this->get('/login?role=tenant')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->has('demoAccounts', 0));
        $this->get('/parent/login')
            ->assertRedirect(route('login.roles'));
        $this->get('/buyer/login')
            ->assertRedirect(route('login.roles'));

        // Logged-in unlinked buyer hitting /parent/dashboard or /parent/login redirects to portal with link_family modal
        $this->actingAs($buyer)->get('/parent/dashboard')
            ->assertRedirectContains('link_family=1');
        $buyerPortal = Buyer::where('email', $buyer->email)->firstOrFail();
        $this->actingAs($buyer)->get(route('buyer.portal', ['token' => $buyerPortal->portal_token, 'link_family' => 1]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('autoOpenFamilyModal', true));

        // Superadmin enables custom picker selecting buyer, tenant, runner, gate, admin — and attempts to sneak in superAdmin ID
        $this->actingAs($superAdmin)->post('/admin/login-demo-settings', [
            'enabled' => true,
            'selection_mode' => 'custom',
            'demo_user_ids' => [$superAdmin->id, $regularAdmin->id, $tenant->id, $runner->id, $gate->id, $buyer->id],
            'show_parent_demo_families' => true,
            'show_buyer_demo_tickets' => false,
            'demo_password_hint' => 'password',
        ])->assertRedirect();

        $this->post('/logout');

        // /login?role=admin must show ONLY regularAdmin and NEVER superAdmin
        $this->get('/login?role=admin')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('demoAccounts', 1)
                ->where('demoAccounts.0.email', $regularAdmin->email)
            );

        // /login?role=tenant and /login?role=runner show only their respective role demo accounts
        $this->get('/login?role=tenant')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('demoAccounts', 1)
                ->where('demoAccounts.0.email', $tenant->email)
            );
        $this->get('/login?role=runner')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('demoAccounts', 1)
                ->where('demoAccounts.0.email', $runner->email)
            );

        // /masuk shows ONLY selected buyer demo accounts (staff demos stay on their respective /login?role= pages)
        $this->get('/masuk')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('demoBuyerAccounts', 1)
                ->where('demoBuyerAccounts.0.email', $buyer->email)
                ->missing('demoStaffAccounts')
            );
    }

    public function test_account_type_popup_reprompts_until_general_or_parent_choice_is_selected(): void
    {
        $this->post('/register', [
            'name' => 'Demo Pimpinan',
            'phone' => '081277776666',
            'email' => 'demo.pimpinan@example.test',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ])->assertRedirect(route('dashboard', absolute: false));

        $buyer = Buyer::where('email', 'demo.pimpinan@example.test')->firstOrFail();

        // 1. After register, popup appears
        $this->get(route('buyer.portal', $buyer->portal_token))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('showParentPrompt', true));

        // 2. Clicking close (X) / "Lewati Dulu" hides it ONLY for current session
        $this->post('/portal/dismiss-family-prompt', ['choice' => 'later'])->assertRedirect();
        $this->get(route('buyer.portal', $buyer->portal_token))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('showParentPrompt', false));

        // 3. After logout + login again (still hasn't chosen general or parent), popup reappears!
        $this->post('/logout');
        $this->post('/login', [
            'email' => '081277776666',
            'password' => 'password123',
        ])->assertRedirect(route('dashboard', absolute: false));

        $this->get(route('buyer.portal', $buyer->portal_token))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('showParentPrompt', true));

        // 4. Unlinked buyer whose account type was left as 'parent' (e.g. after family wipe) still sees the popup
        User::where('email', 'demo.pimpinan@example.test')->firstOrFail()->forceFill(['buyer_account_type' => 'parent'])->save();
        $this->post('/logout');
        $this->post('/login', [
            'email' => '081277776666',
            'password' => 'password123',
        ])->assertRedirect(route('dashboard', absolute: false));

        $this->get(route('buyer.portal', $buyer->portal_token))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('showParentPrompt', true));

        // 5. Choosing "Bukan, Lanjutkan Sebagai Pengunjung Umum" persists choice across logins
        $this->post('/portal/dismiss-family-prompt', ['choice' => 'general'])->assertRedirect();
        $this->post('/logout');
        $this->post('/login', [
            'email' => '081277776666',
            'password' => 'password123',
        ])->assertRedirect(route('dashboard', absolute: false));

        $this->get(route('buyer.portal', $buyer->portal_token))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('showParentPrompt', false));
    }

    public function test_admin_can_unlink_parent_family_from_user_row_in_user_management(): void
    {
        $admin = User::where('role', UserRole::ADMIN)->firstOrFail();
        $family = Family::where('kk_number', '3573011205120001')->firstOrFail();

        $this->post('/register', [
            'name' => 'Wali Uji Unlink',
            'phone' => '081211110001',
            'email' => 'wali.unlink@example.test',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ])->assertRedirect();

        $user = User::where('email', 'wali.unlink@example.test')->firstOrFail();
        $buyer = Buyer::where('email', 'wali.unlink@example.test')->firstOrFail();

        $this->post('/portal/link-family', [
            'identifier' => $family->kk_number,
            'birth_date' => '2021-05-12',
        ])->assertRedirect();

        $this->assertNotNull($user->fresh()->linkedFamilyForEvent($family->event_id));
        $this->assertSame('parent', $user->fresh()->buyer_account_type);

        // Non-admin buyer cannot call admin unlink endpoint
        $this->actingAs($user)
            ->post("/admin/users/{$user->id}/unlink-family")
            ->assertForbidden();

        // Admin unlinks user from family
        $this->actingAs($admin)
            ->post("/admin/users/{$user->id}/unlink-family")
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertNull($user->fresh()->linkedFamilyForEvent($family->event_id));
        $this->assertNull($user->fresh()->buyer_account_type);

        // Logging back in as the unlinked buyer restores the account prompt & clears stale linked family
        $this->post('/logout');
        $this->post('/login', [
            'email' => 'wali.unlink@example.test',
            'password' => 'password123',
        ])->assertRedirect(route('dashboard', absolute: false));

        $this->get(route('buyer.portal', $buyer->portal_token))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('linkedFamily', null)
                ->where('canLinkFamily', true)
                ->where('showParentPrompt', true)
            );
    }
}
