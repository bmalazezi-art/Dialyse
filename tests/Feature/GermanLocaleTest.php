<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class GermanLocaleTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_validation_messages_in_german(): void
    {
        $admin = User::where('email', 'admin@dialyse.test')->first();
        $admin->update(['locale' => 'de']);

        $this->actingAs($admin)->post('/employees', ['email' => 'kaputt'])
            ->assertSessionHasErrors([
                'first_name' => 'Vorname muss ausgefüllt werden.',
                'email' => 'E-Mail muss eine gültige E-Mail-Adresse sein.',
            ]);
    }

    public function test_failed_login_in_german_for_guests(): void
    {
        config(['app.locale' => 'de']);

        $this->post('/login', ['email' => 'admin@dialyse.test', 'password' => 'falsch'])
            ->assertSessionHasErrors(['email' => 'E-Mail oder Passwort ist falsch.']);

        $this->get('/login')->assertInertia(fn (Assert $page) => $page
            ->where('locale', 'de')
            ->where('translations', fn ($t) => $t['login.submit'] === 'Anmelden'));
    }

    public function test_password_reset_email_uses_the_persons_language(): void
    {
        Notification::fake();
        $anna = User::where('email', 'anna.keller@dialyse.test')->first();
        $anna->update(['locale' => 'de']);

        $this->post('/forgot-password', ['email' => $anna->email]);

        Notification::assertSentTo($anna, ResetPassword::class, function (ResetPassword $n, $channels, $notifiable, $locale) use ($anna) {
            app()->setLocale($locale);
            $mail = $n->toMail($anna);

            return $locale === 'de' && $mail->subject === 'Passwort zurücksetzen – Dienstplan Dialyse NSU' && $mail->actionText === 'Passwort zurücksetzen';
        });
    }

    public function test_app_defaults_to_german(): void
    {
        // tests themselves run in English (phpunit.xml); new installations start in German
        $this->assertStringContainsString('APP_LOCALE=de', file_get_contents(base_path('.env.example')));
    }
}
