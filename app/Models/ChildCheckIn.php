<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ChildCheckIn extends Model
{
    protected $fillable = ['child_profile_id', 'recorded_by', 'type', 'person', 'happened_at'];

    protected $casts = ['happened_at' => 'datetime'];

    public function child()
    {
        return $this->belongsTo(ChildProfile::class, 'child_profile_id');
    }

    public function recorder()
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }
}
