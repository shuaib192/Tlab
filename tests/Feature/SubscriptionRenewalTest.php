<?php

namespace Tests\Feature;

use App\Mail\ExpiryWarning;
use App\Models\Payment;
use App\Models\Subscription;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Services\PaymentFulfilment;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class SubscriptionRenewalTest extends TestCase
{
    use RefreshDatabase;

    private User $parent;

    private SubscriptionPlan $plan;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->travelTo('2027-01-10 07:00:00');
        $this->parent = User::factory()->create(['role' => 'parent']);
        $this->plan = SubscriptionPlan::create(['name' => 'Monthly', 'slug' => 'monthly-test', 'price' => 5000, 'interval' => 'monthly']);
    }

    private function subscription(string $endsAt): Subscription
    {
        return Subscription::create([
            'user_id' => $this->parent->id, 'subscription_plan_id' => $this->plan->id,
            'status' => 'active', 'starts_at' => now()->subMonth(), 'ends_at' => $endsAt,
        ]);
    }

    private function pay(): void
    {
        $payment = Payment::create([
            'user_id' => $this->parent->id, 'reference' => uniqid(), 'amount' => 5000,
            'status' => 'pending', 'metadata' => ['plan_id' => $this->plan->id],
        ]);
        app(PaymentFulfilment::class)->fulfil($payment, ['id' => uniqid()]);
    }

    public function test_the_job_never_renews_or_records_a_payment(): void
    {
        $subscription = $this->subscription('2027-01-10 20:00:00');
        $this->artisan('subscriptions:process')->assertSuccessful();
        $this->travelTo('2027-01-11 07:00:00');
        $this->artisan('subscriptions:process')->assertSuccessful();

        $this->assertSame('expired', $subscription->refresh()->status);
        $this->assertSame(1, Subscription::count());
        $this->assertSame(0, Payment::count());
        $this->assertNull($this->parent->activeSubscription()->first());
    }

    public function test_parents_get_two_reminders_not_one_every_day(): void
    {
        $this->subscription('2027-01-20 12:00:00');
        foreach (range(10, 21) as $day) {
            $this->travelTo("2027-01-{$day} 07:00:00");
            $this->artisan('subscriptions:process');
        }
        Mail::assertSent(ExpiryWarning::class, 2);
    }

    public function test_renewing_early_keeps_the_days_left_and_stops_reminders(): void
    {
        $this->subscription('2027-01-15 12:00:00');
        $this->pay();

        $this->assertSame('2027-02-15', $this->parent->activeSubscription()->first()->ends_at->toDateString());
        $this->artisan('subscriptions:process');
        Mail::assertNothingSent();
    }

    public function test_the_renew_button_shows_only_near_the_end(): void
    {
        $subscription = $this->subscription('2027-02-05 12:00:00');
        $this->actingAs($this->parent)->get(route('parent.subscription'))->assertOk()->assertDontSee('Renew');
        $this->assertFalse($subscription->canRenew());

        $this->travelTo('2027-01-25 12:00:00');
        $this->get(route('parent.subscription'))->assertOk()->assertSee('Renew');
        $token = $this->parent->createToken('app-parent', ['parent'])->plainTextToken;
        $this->withToken($token)->getJson('/api/v1/parent/home')->assertOk()
            ->assertJsonPath('payments.plan.renew_plan_id', $this->plan->id);
    }

    public function test_renewing_after_the_end_starts_today(): void
    {
        $this->subscription('2027-01-05 12:00:00');
        $this->assertNull($this->parent->activeSubscription()->first());
        $this->pay();
        $this->assertSame('2027-02-10', $this->parent->activeSubscription()->first()->ends_at->toDateString());
    }

    public function test_the_reminder_email_renders_and_cleanup_is_not_scheduled(): void
    {
        $this->assertStringContainsString('Monthly', (new ExpiryWarning($this->subscription('2027-01-15 12:00:00')))->render());
        $commands = collect(app(Schedule::class)->events())->pluck('command')->implode(' ');
        $this->assertStringContainsString('subscriptions:process', $commands);
        $this->assertStringNotContainsString('retention', $commands);
    }
}
