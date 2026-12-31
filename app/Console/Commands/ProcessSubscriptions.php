<?php

namespace App\Console\Commands;

use App\Mail\ExpiryWarning;
use App\Models\Subscription;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Ends unpaid plans and reminds parents to renew. It never renews a plan or
 * records a payment: only a payment confirmed by Paystack or an admin does that.
 */
class ProcessSubscriptions extends Command
{
    protected $signature = 'subscriptions:process';

    protected $description = 'End finished subscriptions and remind parents to renew';

    public function handle()
    {
        $now = now();

        $expired = Subscription::where('status', 'active')->where('ends_at', '<=', $now)->update(['status' => 'expired']);
        $this->info("Expired {$expired} subscriptions.");

        $cancelled = Subscription::where('status', 'cancelled')
            ->where('cancelled_at', '<=', $now->copy()->subDays(3))
            ->update(['status' => 'expired']);
        $this->info("Finalised {$cancelled} cancelled subscriptions.");

        $sent = 0;
        $endingSoon = Subscription::where('status', 'active')
            ->whereBetween('ends_at', [$now, $now->copy()->addDays(7)])
            ->with('user', 'plan')->get();

        foreach ($endingSoon as $subscription) {
            $renewed = Subscription::where('user_id', $subscription->user_id)->where('status', 'active')
                ->where('ends_at', '>', $subscription->ends_at)->exists();
            if ($renewed || ! $subscription->user || ! $subscription->plan) {
                continue;
            }

            // One reminder in the last week and one on the last day.
            $stage = $subscription->ends_at->lte($now->copy()->addDay()) ? 'last-day' : 'last-week';
            $key = "expiry-warning:{$subscription->id}:{$stage}";
            if (! Cache::add($key, true, $now->copy()->addDays(8))) {
                continue;
            }

            try {
                Mail::to($subscription->user->email)->send(new ExpiryWarning($subscription));
                $sent++;
            } catch (Throwable $e) {
                Cache::forget($key);
                report($e);
                $this->error("A reminder for subscription {$subscription->id} could not be sent.");
            }
        }
        $this->info("Sent {$sent} reminders.");

        return Command::SUCCESS;
    }
}
