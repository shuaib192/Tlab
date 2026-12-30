<?php

namespace Tests\Feature;

use App\Models\ChildProfile;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\GalleryPhoto;
use App\Models\Lesson;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DailyUpdatesTest extends TestCase
{
    use RefreshDatabase;

    private User $teacher;

    private Course $course;

    private ChildProfile $child;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->teacher = User::factory()->create(['role' => 'teacher']);
        $this->course = Course::factory()->create(['teacher_id' => $this->teacher->id]);
        $this->child = ChildProfile::factory()->create();
        Enrollment::factory()->create(['child_profile_id' => $this->child->id, 'course_id' => $this->course->id]);
    }

    public function test_check_in_and_out_reach_the_parent(): void
    {
        $this->actingAs($this->teacher)->get(route('teacher.daily'))->assertOk()->assertSee($this->child->name)->assertSee('Check in');
        $post = fn ($type) => $this->post(route('teacher.daily.check-in', $this->course), ['child_id' => $this->child->id, 'type' => $type, 'person' => 'Ada']);
        $post('in')->assertRedirect();
        $post('in')->assertRedirect(); // a second tap changes nothing
        $post('out')->assertRedirect();
        $this->assertSame(['in', 'out'], $this->child->checkIns()->pluck('type')->all());

        $feed = app(\App\Services\ChildReport::class)->build($this->child->fresh(), true)['feed'];
        $this->assertStringContainsString('Collected by Ada.', collect($feed)->firstWhere('kind', 'check_out')['body']);
        $this->assertSame(2, $this->child->parent->notifications()->count());
    }

    public function test_report_and_photo_are_shared_and_removed(): void
    {
        $this->actingAs($this->teacher)
            ->post(route('teacher.daily.report', $this->course), ['child_id' => $this->child->id, 'body' => 'Curious and focused.'])->assertRedirect();
        $this->post(route('teacher.daily.photo', $this->course), ['photo' => UploadedFile::fake()->image('class.jpg', 2400, 1200)])
            ->assertSessionHasErrors('children');
        $this->post(route('teacher.daily.photo', $this->course), [
            'photo' => UploadedFile::fake()->image('class.jpg', 2400, 1200), 'caption' => 'Robot day', 'children' => [$this->child->id],
        ])->assertRedirect();

        $photo = GalleryPhoto::first();
        [$width, $height] = getimagesizefromstring(Storage::disk('local')->get($photo->path));
        $this->assertSame([1600, 800], [$width, $height]);
        $this->get(route('teacher.daily.photo.show', $photo))->assertOk();
        $this->get(route('teacher.daily'))->assertOk()->assertSee('Robot day')->assertSee('Curious and focused.');

        $this->delete(route('teacher.daily.photo.destroy', $photo))->assertRedirect();
        Storage::disk('local')->assertMissing($photo->path);
        $this->delete(route('teacher.daily.report.destroy', $this->child->dailyReports()->first()))->assertRedirect();
        $this->assertSame(0, $this->child->dailyReports()->count());
    }

    public function test_teachers_cannot_post_for_other_classes(): void
    {
        $other = User::factory()->create(['role' => 'teacher']);
        $this->actingAs($other)->get(route('teacher.daily', ['course' => $this->course->id]))->assertForbidden();
        $this->post(route('teacher.daily.report', $this->course), ['child_id' => $this->child->id, 'body' => 'x'])->assertForbidden();

        $stranger = ChildProfile::factory()->create();
        $this->actingAs($this->teacher)->post(route('teacher.daily.check-in', $this->course), ['child_id' => $stranger->id, 'type' => 'in'])
            ->assertSessionHasErrors('child_id');
    }

    public function test_admin_can_build_a_quiz(): void
    {
        $lesson = Lesson::factory()->create();
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $this->get(route('admin.curriculum.assessments', $lesson))->assertOk();
        $this->post(route('admin.curriculum.assessments.store', $lesson), ['title' => 'Quiz', 'passing_score' => 50])->assertSessionHasNoErrors();
        $this->post(route('admin.curriculum.questions.store', $lesson->fresh()->assessment), [
            'question_text' => 'What repeats?', 'type' => 'multiple_choice', 'options' => '["A loop","A stop"]', 'correct_answer' => 'A loop', 'points' => 1,
        ])->assertSessionHasNoErrors();
        $this->assertSame(['A loop', 'A stop'], $lesson->fresh()->assessment->questions->first()->options);
        $this->get(route('admin.curriculum.assessments', $lesson))->assertOk()->assertSee('What repeats?');
    }
}
