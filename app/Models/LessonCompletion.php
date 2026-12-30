<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LessonCompletion extends Model
{
    protected $fillable = ['child_profile_id', 'lesson_id', 'minutes'];

    public function lesson()
    {
        return $this->belongsTo(Lesson::class);
    }
}
