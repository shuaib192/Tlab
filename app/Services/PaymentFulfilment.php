<?php

namespace App\Services;

use App\Models\Enrollment;
use App\Models\Payment;
use App\Models\Subscription;
use App\Models\SubscriptionPlan;

/**
 * Paystack tells us about a payment twice: when the parent returns to the site
 * and through the webhook. Whichever comes first claims it, so a parent never
 * gets two subscriptions for one payment.
 */
class PaymentFulfilment
{
    /** @return bool true when this call was the one that fulfilled the payment */
    public function fulfil(Payment $payment, array $paystack): bool
    {
        $claimed = Payment::whereKey($payment->id)->where('status', '!=', 'paid')->update([
            'transaction_id' => $paystack['id'],
            'channel' => $paystack['channel'] ?? null,
            'status' => 'paid',
            'paid_at' => now(),
        ]);
        $payment->refresh();
        if (! $claimed) {
            return false;
        }

        $metadata = $payment->metadata ?? [];
        if (! empty($metadata['enrollment_id'])) {
            Enrollment::whereKey($metadata['enrollment_id'])->update(['payment_status' => 'paid']);

            return true;
        }

        if ($plan = SubscriptionPlan::find($metadata['plan_id'] ?? null)) {
            Subscription::create([
                'user_id' => $payment->user_id,
                'subscription_plan_id' => $plan->id,
                'status' => 'active',
                'starts_at' => now(),
                'ends_at' => match ($plan->interval) {
                    'termly' => now()->addMonths(3),
                    'annual' => now()->addYear(),
                    default => now()->addMonth(),
                },
            ]);
        }

        return true;
    }
}
