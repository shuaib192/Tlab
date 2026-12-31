<?php

namespace Tests\Feature;

use App\Mail\SignupCode;
use App\Models\User;
use App\Services\SmsSender;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class SmsCodesTest extends TestCase
{
    use RefreshDatabase;

    private const PHONE = '+2348031234567';

    private array $texts = [];

    private array $central = [];

    private bool $smsWorks = true;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        config(['services.sms.driver' => 'termii', 'services.sms.termii' => ['url' => 'https://sms.test', 'key' => 'k', 'sender' => 'Teehive']]);
        Http::preventStrayRequests();
        Http::fake([
            'sms.test/*' => function ($request) {
                $this->texts[] = $request->data();

                return Http::response(['code' => $this->smsWorks ? 'ok' : 'error']);
            },
            '*/api/register' => fn ($request) => Http::response(['user' => ['id' => 7, 'role' => 'parent'] + $request->data()], 201),
            '*/api/login' => fn ($request) => ($this->central[$request['email']] ?? null) === $request['password']
                ? Http::response(['user' => ['id' => 7, 'name' => 'Ada', 'email' => $request['email'], 'role' => 'parent']])
                : Http::response(['message' => 'no'], 401),
            '*/api/reset-password' => Http::response(['message' => 'Password reset successfully.']),
            '*/api/forgot-password' => Http::response(['message' => 'ok']),
        ]);
    }

    private function signUp(array $changes = [])
    {
        return $this->post('/signup', $changes + [
            'name' => 'Ada', 'email' => 'ada@example.com', 'phone' => '0803 123 4567', 'send_by' => 'sms',
            'password' => 'password123', 'password_confirmation' => 'password123', 'terms' => '1',
        ]);
    }

    private function code(): string
    {
        preg_match('/\d{6}/', end($this->texts)['sms'], $match);

        return $match[0];
    }

    private function reset(string $contact, string $code, string $password = 'new-password')
    {
        return $this->post('/reset-password', ['contact' => $contact, 'code' => $code, 'password' => $password, 'password_confirmation' => $password]);
    }

    private function parent(array $changes = []): User
    {
        $user = User::factory()->create(['email' => 'ada@example.com', 'role' => 'parent', 'password' => Hash::make('old-password')]);
        $user->forceFill($changes + ['verified_phone' => self::PHONE, 'edfrica_id' => 7])->save();
        $this->central['ada@example.com'] = 'old-password';

        return $user;
    }

    public function test_only_nigerian_mobile_numbers_are_accepted(): void
    {
        foreach (['08031234567', '0803 123 4567', '+234 803 123 4567', '2348031234567', '+23408031234567'] as $phone) {
            $this->assertSame(self::PHONE, SmsSender::normalise($phone), $phone);
        }
        foreach (['', '0803123456', '012345678', '+14155552671', '080312345678', 'abc'] as $phone) {
            $this->assertNull(SmsSender::normalise($phone), $phone);
        }
    }

    public function test_sign_up_by_sms_creates_the_account_after_the_code(): void
    {
        $this->get('/signup')->assertSee('Send my sign-up code by');
        $this->signUp()->assertRedirect(route('register.verify'));
        $this->assertSame('2348031234567', $this->texts[0]['to']);
        $this->assertSame('dnd', $this->texts[0]['channel']);
        $this->get('/signup/verify')->assertOk()->assertSee(self::PHONE);

        $this->post('/signup/verify', ['code' => $this->code() === '111111' ? '222222' : '111111'])->assertSessionHasErrors('code');
        $this->assertDatabaseCount('users', 0);

        $this->post('/signup/verify', ['code' => $this->code()])->assertRedirect(route('parent.dashboard'));
        $this->assertDatabaseHas('users', ['email' => 'ada@example.com', 'verified_phone' => self::PHONE, 'edfrica_id' => 7]);
        $this->assertAuthenticated();
    }

    public function test_sign_up_by_email_does_not_confirm_the_phone(): void
    {
        $this->signUp(['send_by' => 'email']);
        $this->assertSame([], $this->texts);
        $this->post('/signup/verify', ['code' => Mail::sent(SignupCode::class)->first()->code]);
        $this->assertDatabaseHas('users', ['phone' => self::PHONE, 'verified_phone' => null]);
    }

    public function test_taken_or_bad_numbers_and_failed_sms_are_reported(): void
    {
        $this->signUp(['phone' => '+14155552671'])->assertSessionHasErrors('phone');
        $this->smsWorks = false;
        $this->signUp()->assertSessionHasErrors('code');
        $this->smsWorks = true;
        $this->parent();
        $this->signUp(['email' => 'other@example.com'])->assertSessionHasErrors('phone');
        $this->assertCount(1, $this->texts);
    }

    public function test_five_wrong_tries_kill_a_code(): void
    {
        $this->signUp();
        $wrong = $this->code() === '111111' ? '222222' : '111111';
        foreach (range(1, 5) as $_) {
            $this->post('/signup/verify', ['code' => $wrong]);
        }
        $this->post('/signup/verify', ['code' => $this->code()])->assertSessionHasErrors('code');
        $this->assertDatabaseCount('users', 0);
    }

    public function test_sending_is_limited_per_number_and_per_day(): void
    {
        $this->signUp();
        $this->post('/signup/resend')->assertSessionHasNoErrors();
        $this->post('/signup/resend')->assertSessionHasNoErrors();
        $this->post('/signup/resend')->assertSessionHasErrors('code');
        $this->assertCount(3, $this->texts);

        config(['services.sms.daily_limit' => 3]);
        $this->signUp(['phone' => '08039999999'])->assertSessionHasErrors('code');
        $this->assertCount(3, $this->texts);
    }

    public function test_reset_by_sms_stops_the_old_password(): void
    {
        $user = $this->parent();
        $user->createToken('app-parent');
        $this->post('/forgot-password', ['contact' => '08031234567'])->assertRedirect(route('password.reset'));
        $this->assertCount(1, $this->texts);
        $this->get('/reset-password')->assertOk()->assertSee(self::PHONE);
        // Tests share one app between requests, so the after-response send repeats: use the newest code.
        $code = $this->code();

        $this->reset('08031234567', $code)->assertRedirect(route('login'));
        $this->assertSame(0, $user->tokens()->count());
        $this->reset('08031234567', $code, 'another-one')->assertSessionHasErrors('code');

        $this->post('/login', ['email' => 'ada@example.com', 'password' => 'old-password'])->assertSessionHasErrors('email');
        $this->assertGuest();
        $this->post('/login', ['email' => 'ada@example.com', 'password' => 'new-password'])->assertRedirect(route('parent.dashboard'));
    }

    public function test_reset_by_email_also_replaces_the_copy_kept_here(): void
    {
        $user = $this->parent(['password_is_local' => true]);
        $this->reset('ada@example.com', '123456')->assertRedirect(route('login'));
        $user->refresh();
        $this->assertFalse($user->password_is_local);
        $this->assertTrue(Hash::check('new-password', $user->password));
    }

    public function test_forgot_password_does_not_reveal_accounts_or_text_staff(): void
    {
        $this->parent(['role' => 'admin']);
        foreach (['08031234567', '08039999999'] as $phone) {
            $this->post('/forgot-password', ['contact' => $phone])
                ->assertRedirect(route('password.reset'))->assertSessionHasNoErrors();
        }
        $this->assertSame([], $this->texts);
    }

    public function test_only_email_is_offered_while_sms_is_not_set_up(): void
    {
        config(['services.sms.driver' => null]);
        $this->get('/signup')->assertDontSee('Send my sign-up code by');
        $this->get('/forgot-password')->assertDontSee('Phone Number');
        $this->post('/forgot-password', ['contact' => '08031234567'])->assertSessionHasErrors('contact');
        $this->signUp();
        Mail::assertSent(SignupCode::class, 1);
        $this->assertSame([], $this->texts);
    }

    public function test_twilio_can_be_used_instead(): void
    {
        config(['services.sms.driver' => 'twilio', 'services.sms.twilio' => ['sid' => 'AC1', 'token' => 't', 'from' => 'Teehive']]);
        Http::fake(['api.twilio.com/*' => Http::response(['sid' => 'SM1'], 201)]);
        app(SmsSender::class)->send(self::PHONE, 'Hello');
        Http::assertSent(fn ($r) => str_contains($r->url(), 'AC1/Messages.json') && $r['To'] === self::PHONE && $r->hasHeader('Authorization'));
    }
}
