<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\Events\NotificationSending;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mailer\Exception\TransportException;
use Tests\TestCase;

class RegistrationTest extends TestCase
{
    use RefreshDatabase;

    private const FORM = [
        'name' => 'Test User',
        'email' => 'listener@example.com',
        'password' => 'example-password',
        'password_confirmation' => 'example-password',
    ];

    public function test_registration_sends_one_verification_email(): void
    {
        $this->post('/register', self::FORM)
            ->assertRedirect('/email/verify')
            ->assertSessionHas('verificationFailed', false);

        $messages = Mail::mailer()->getSymfonyTransport()->messages();
        $this->assertCount(1, $messages);
        $this->get('/email/verify')->assertOk()->assertSee('We sent a verification link');

        $html = $messages->first()->getOriginalMessage()->getHtmlBody();
        $this->assertSame(1, preg_match('~href="([^"]+/email/verify/[^"]+)"~', $html, $matches));
        $this->get(html_entity_decode($matches[1]))->assertRedirect('/');
        $this->assertTrue(User::sole()->hasVerifiedEmail());
    }

    public function test_mail_failure_keeps_account_unverified_and_allows_retry(): void
    {
        $offline = true;
        Event::listen(NotificationSending::class, function () use (&$offline) {
            if ($offline) {
                throw new TransportException('Simulated mail failure');
            }
        });

        $this->post('/register', self::FORM)
            ->assertRedirect('/email/verify')
            ->assertSessionHas('verificationFailed', true);

        $this->get('/email/verify')->assertOk()->assertSee('Your account is saved');
        $this->post('/email/verification-notification')->assertSessionHas('verificationFailed', true);

        $offline = false;
        $this->post('/email/verification-notification')->assertSessionHas('verificationFailed', false);
        $this->assertCount(1, Mail::mailer()->getSymfonyTransport()->messages());
        $this->assertFalse(User::sole()->hasVerifiedEmail());
    }

    public function test_repeat_registration_cannot_sign_in_as_existing_user_on_mail_failure(): void
    {
        User::factory()->unverified()->create(['email' => self::FORM['email']]);
        Event::listen(NotificationSending::class, function () {
            throw new TransportException('Simulated mail failure');
        });

        $this->from('/signup')->post('/register', self::FORM)
            ->assertRedirect('/signup')
            ->assertSessionHasErrors('email')
            ->assertSessionMissing('_old_input.password');

        $this->assertGuest();
        $this->assertDatabaseCount('users', 1);
    }
}
