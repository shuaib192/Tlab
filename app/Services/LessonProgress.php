<?php

namespace App\Services;

use App\Models\Assessment;
use App\Models\AssessmentAttempt;
use App\Models\ChildProfile;
use App\Models\Lesson;

/** Quiz marking and lesson completion, shared by the website and the app. */
class LessonProgress
{
    public const LESSON_XP = 20;

    /**
     * Mark a quiz. The pass mark is a percentage, as shown to the child, and
     * XP is only given for the first pass.
     *
     * @param  array<int|string, mixed>  $answers  answers keyed by question id
     */
    public function submitQuiz(ChildProfile $child, Assessment $assessment, array $answers): array
    {
        $score = $total = $correct = 0;
        $results = [];

        foreach ($assessment->questions as $question) {
            $points = $question->points ?? 1;
            $answer = is_scalar($answers[$question->id] ?? null) ? (string) $answers[$question->id] : '';
            $isCorrect = $answer !== '' && strcasecmp(trim($answer), trim($question->correct_answer)) === 0;
            $total += $points;
            if ($isCorrect) {
                $score += $points;
                $correct++;
            }
            $results[$question->id] = [
                'correct' => $isCorrect,
                'user_answer' => $answer,
                'correct_answer' => $question->correct_answer,
            ];
        }

        $passed = $total > 0 && ($score / $total) * 100 >= $assessment->passing_score;
        $firstPass = $passed && ! $child->assessmentAttempts()
            ->where('assessment_id', $assessment->id)->where('status', 'passed')->exists();

        AssessmentAttempt::create([
            'assessment_id' => $assessment->id,
            'child_profile_id' => $child->id,
            'answers' => $results,
            'score' => $score,
            'total' => $total,
            'status' => $passed ? 'passed' : 'failed',
            'completed_at' => now(),
        ]);

        $xp = $firstPass ? $score * 10 : 0;
        if ($xp > 0) {
            $child->awardXp($xp, "Passed assessment: {$assessment->title}");
        }

        return compact('score', 'total', 'correct', 'passed', 'xp', 'results');
    }

    /** Record a finished lesson. Returns the XP given, 0 when it was already done. */
    public function complete(ChildProfile $child, Lesson $lesson, bool $giveXp): int
    {
        $alreadyDone = in_array($lesson->id, $child->completedLessonIds());
        $record = $child->lessonCompletions()->firstOrCreate(
            ['lesson_id' => $lesson->id],
            ['minutes' => self::minutes($lesson)],
        );

        if (! $record->wasRecentlyCreated || $alreadyDone || ! $giveXp) {
            return 0;
        }
        $child->awardXp(self::LESSON_XP, "Finished lesson: {$lesson->title}");

        return self::LESSON_XP;
    }

    /** Lesson length is free text on the website, for example "12 min" or "12:30". */
    public static function minutes(Lesson $lesson): int
    {
        return preg_match('/\d+/', (string) $lesson->duration, $m) ? min(600, (int) $m[0]) : 0;
    }
}
