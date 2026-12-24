<?php

namespace Tests\Feature\Auth;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class PasswordResetTest extends TestCase
{
    use RefreshDatabase;

    public function test_reset_password_link_screen_can_be_rendered()
    {
        $response = $this->get('/forgot-password');

        $response->assertStatus(200);
    }

    public function test_reset_password_link_can_be_requested()
    {
        Notification::fake();

        $user = User::factory()->create();

        $this->post('/forgot-password', ['email' => $user->email]);

        Notification::assertSentTo($user, ResetPassword::class);
    }

    public function test_reset_password_screen_can_be_rendered()
    {
        Notification::fake();

        $user = User::factory()->create();

        $this->post('/forgot-password', ['email' => $user->email]);

        Notification::assertSentTo($user, ResetPassword::class, function ($notification) {
            $response = $this->get('/reset-password/'.$notification->token);

            $response->assertStatus(200);

            return true;
        });
    }

    public function test_password_can_be_reset_with_valid_token()
    {
        Notification::fake();

        $user = User::factory()->create();

        $this->post('/forgot-password', ['email' => $user->email]);

        Notification::assertSentTo($user, ResetPassword::class, function ($notification) use ($user) {
            $response = $this->post('/reset-password', [
                'token' => $notification->token,
                'email' => $user->email,
                'password' => 'password',
                'password_confirmation' => 'password',
            ]);

            $response
                ->assertSessionHasNoErrors()
                ->assertRedirect(route('login'));

            return true;
        });

        $buyer = User::factory()->create([
            'role' => UserRole::BUYER,
            'phone' => '081244445555',
        ]);

        $this->post('/forgot-password', ['email' => $buyer->phone]);

        Notification::assertSentTo($buyer, ResetPassword::class, function ($notification) use ($buyer) {
            $this->post('/reset-password', [
                'token' => $notification->token,
                'email' => $buyer->email,
                'password' => 'new-password-123',
                'password_confirmation' => 'new-password-123',
            ])
                ->assertSessionHasNoErrors()
                ->assertRedirect(route('login.roles'));

            return true;
        });
    }

    public function test_password_reset_link_can_be_requested_with_whatsapp_phone_and_sends_via_fonnte(): void
    {
        Notification::fake();

        $user = User::factory()->create([
            'phone' => '081255556666',
        ]);

        $this->post('/forgot-password', ['email' => '6281255556666'])
            ->assertRedirect();

        Notification::assertSentTo($user, ResetPassword::class);

        $this->assertDatabaseHas('notification_logs', [
            'channel' => 'fonnte',
            'event_key' => 'auth.password_reset',
            'target' => '6281255556666',
        ]);
    }

    public function test_whatsapp_reset_link_still_sends_when_email_delivery_fails(): void
    {
        Mail::shouldReceive('mailer')->andThrow(new \RuntimeException('SMTP connection failed'));

        $user = User::factory()->create([
            'email' => 'smtp-fail@galaksi.test',
            'phone' => '081266667777',
        ]);

        $this->post('/forgot-password', ['email' => $user->email])
            ->assertRedirect()
            ->assertSessionHas('status');

        $this->assertDatabaseHas('notification_logs', [
            'channel' => 'fonnte',
            'event_key' => 'auth.password_reset',
            'target' => '6281266667777',
        ]);
    }
}
