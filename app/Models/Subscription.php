<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

class Subscription extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id', 'subscription_plan_id', 'status',
        'starts_at', 'ends_at', 'cancelled_at',
    ];

    protected $casts = [
        'starts_at' => 'datetime',
        'ends_at' => 'datetime',
        'cancelled_at' => 'datetime',
    ];

    /** Starts a paid plan. Renewing the same plan early adds to the days that are left. */
    public static function start(int $userId, SubscriptionPlan $plan): self
    {
        $current = self::where('user_id', $userId)->where('subscription_plan_id', $plan->id)
            ->where('status', 'active')->where('ends_at', '>', now())->max('ends_at');
        $startsAt = $current ? Carbon::parse($current) : now();

        return self::create([
            'user_id' => $userId,
            'subscription_plan_id' => $plan->id,
            'status' => 'active',
            'starts_at' => $startsAt,
            'ends_at' => match ($plan->interval) {
                'termly' => $startsAt->copy()->addMonths(3),
                'annual' => $startsAt->copy()->addYear(),
                default => $startsAt->copy()->addMonthNoOverflow(),
            },
        ]);
    }

    /** Parents can renew in the last two weeks, while the plan is still sold. */
    public function canRenew(): bool
    {
        return $this->plan?->is_active && $this->ends_at?->lte(now()->addDays(14));
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function plan()
    {
        return $this->belongsTo(SubscriptionPlan::class, 'subscription_plan_id');
    }
}
