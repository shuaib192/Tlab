<?php

namespace Tests\Feature;

use App\Models\Assessment;
use App\Models\Assignment;
use App\Models\ChildProfile;
use App\Models\Cohort;
use App\Models\CommunicationLog;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\GalleryPhoto;
use App\Models\Lesson;
use App\Models\Module;
use App\Models\Payment;
use App\Models\Subscription;
use App\Models\SubscriptionPlan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;
use Unicodeveloper\Paystack\Facades\Paystack;

class AppApiTest extends TestCase
{
    use RefreshDatabase;

    private User $parent;

    private User $teacher;

    private ChildProfile $child;

    private Course $course;

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake(['*' => Http::response(['message' => 'no'], 401)]);
        Mail::fake();
        Storage::fake('local');
        Storage::fake('public');

        $this->teacher = User::factory()->create(['role' => 'teacher', 'name' => 'Mrs. Bello']);
        $this->parent = User::factory()->create(['role' => 'parent', 'email' => 'ada@example.com', 'password' => Hash::make('secret-pass')]);
        $this->child = ChildProfile::factory()->for($this->parent, 'parent')
            ->create(['username' => 'amara', 'pin' => Hash::make('2468'), 'pin_enabled' => true, 'xp' => 0, 'rank' => 'Explorer']);
        $this->course = Course::factory()->create(['teacher_id' => $this->teacher->id, 'fee' => 20000]);
        Enrollment::factory()->create(['child_profile_id' => $this->child->id, 'course_id' => $this->course->id, 'payment_status' => 'pending']);
    }

    private function lesson(int $order, array $extra = []): Lesson
    {
        $module = Module::where('course_id', $this->course->id)->first() ?? Module::factory()->create(['course_id' => $this->course->id]);

        return Lesson::factory()->create(['module_id' => $module->id, 'sort_order' => $order, 'duration' => '12 min'] + $extra);
    }

    /** Each call signs in fresh, the way a phone sends its token. */
    private function as(User|ChildProfile $who): static
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($who->createToken('test')->plainTextToken);
    }

    public function test_parent_signs_in_and_sees_only_their_own_children(): void
    {
        ChildProfile::factory()->create(['name' => 'Someone Else']);

        $this->postJson('/api/v1/login/parent', ['email' => 'ada@example.com', 'password' => 'wrong'])->assertStatus(422);
        $token = $this->postJson('/api/v1/login/parent', ['email' => 'ada@example.com', 'password' => 'secret-pass'])
            ->assertOk()->assertJsonPath('role', 'parent')->json('token');

        $this->withToken($token)->getJson('/api/v1/parent/home')->assertOk()
            ->assertJsonCount(1, 'children')
            ->assertJsonPath('children.0.name', $this->child->name)
            ->assertJsonPath('payments.due.0.amount', 20000)
            ->assertJsonPath('threads.0.name', 'Mrs. Bello')
            ->assertDontSee('Someone Else')
            ->assertDontSee('"pin"', false);
    }

    public function test_sign_in_is_refused_for_staff_suspended_and_repeated_guesses(): void
    {
        User::factory()->create(['role' => 'admin', 'email' => 'boss@example.com', 'password' => Hash::make('secret-pass')]);
        $this->postJson('/api/v1/login/parent', ['email' => 'boss@example.com', 'password' => 'secret-pass'])->assertForbidden();

        $token = $this->parent->createToken('test')->plainTextToken;
        $this->parent->update(['is_active' => false]);
        $this->withToken($token)->getJson('/api/v1/parent/home')->assertForbidden();
        $this->postJson('/api/v1/login/student', ['username' => 'amara', 'pin' => '2468'])->assertForbidden();

        for ($i = 0; $i < 7; $i++) {
            $this->postJson('/api/v1/login/student', ['username' => 'amara', 'pin' => '0000'])->assertStatus(422);
        }
        $this->postJson('/api/v1/login/student', ['username' => 'amara', 'pin' => '0000'])->assertStatus(429);
    }

    public function test_tokens_only_open_their_own_side(): void
    {
        $this->getJson('/api/v1/parent/home')->assertUnauthorized();
        $this->get('/api/v1/student/home')->assertUnauthorized();
        $this->as($this->child)->getJson('/api/v1/parent/home')->assertForbidden();
        $this->as($this->child)->getJson('/api/v1/student/home')->assertOk()->assertJsonMissingPath('child.feed');
        $this->as($this->parent)->getJson('/api/v1/student/home')->assertForbidden();
    }

    public function test_new_pin_signs_the_child_out(): void
    {
        $token = $this->child->createToken('test')->plainTextToken;
        $this->child->update(['pin' => Hash::make('1357')]);
        $this->withToken($token)->getJson('/api/v1/student/home')->assertUnauthorized();
    }

    public function test_parent_hands_the_phone_to_their_child(): void
    {
        $other = ChildProfile::factory()->create();
        $this->as($this->parent)->postJson("/api/v1/parent/children/{$other->id}/open")->assertNotFound();

        $parentToken = $this->parent->createToken('test')->plainTextToken;
        $this->app['auth']->forgetGuards();
        $childToken = $this->withToken($parentToken)->postJson("/api/v1/parent/children/{$this->child->id}/open")->assertOk()->json('token');
        $this->app['auth']->forgetGuards();
        $this->withToken($parentToken)->getJson('/api/v1/parent/home')->assertUnauthorized();
        $this->app['auth']->forgetGuards();
        $this->withToken($childToken)->getJson('/api/v1/student/home')->assertOk();
    }

    public function test_lessons_open_in_order_and_xp_is_earned_once(): void
    {
        $first = $this->lesson(1);
        $second = $this->lesson(2);
        $quiz = Assessment::create(['lesson_id' => $second->id, 'title' => 'Loops quiz', 'passing_score' => 60]);
        $q1 = $quiz->questions()->create(['question' => 'Loops do what?', 'type' => 'multiple_choice', 'options' => ['Repeat', 'Stop'], 'correct_answer' => 'Repeat', 'points' => 1]);
        $q2 = $quiz->questions()->create(['question' => 'Square sides?', 'type' => 'text', 'correct_answer' => '4', 'points' => 1]);

        $this->as($this->child)->getJson('/api/v1/student/home')->assertOk()
            ->assertJsonPath('child.courses.0.lessons.1.quiz.0.options', ['Repeat', 'Stop'])
            ->assertDontSee('correct_answer');

        $this->as($this->child)->postJson("/api/v1/student/lessons/{$second->id}/complete")->assertStatus(422);
        $this->as($this->child)->postJson("/api/v1/student/lessons/{$first->id}/complete")->assertOk()->assertJsonPath('xp', 20);
        $this->as($this->child)->postJson("/api/v1/student/lessons/{$first->id}/complete")->assertOk()->assertJsonPath('xp', 0);

        $half = ['answers' => [$q1->id => 'Repeat', $q2->id => '5']];
        $full = ['answers' => [$q1->id => 'Repeat', $q2->id => '4']];
        $this->as($this->child)->postJson("/api/v1/student/lessons/{$second->id}/complete", $half)
            ->assertOk()->assertJsonPath('passed', false)->assertJsonPath('correct', 1)->assertJsonPath('xp', 0);
        $this->assertNotContains($second->id, $this->child->completedLessonIds());
        $this->as($this->child)->postJson("/api/v1/student/lessons/{$second->id}/complete", $full)
            ->assertOk()->assertJsonPath('passed', true)->assertJsonPath('xp', 20);
        $this->as($this->child)->postJson("/api/v1/student/lessons/{$second->id}/complete", $full)->assertOk()->assertJsonPath('xp', 0);

        $home = $this->as($this->parent)->getJson('/api/v1/parent/home')->assertOk();
        $this->assertSame(24, array_sum($home->json('children.0.minutes')));
        $this->assertSame(100, $home->json('children.0.courses.0.quiz_average'));

        // The website shows the same progress.
        $this->withSession(['active_child_id' => $this->child->id, 'child_authenticated' => true]);
        $this->get(route('child.course', $this->child->enrollments()->first()))->assertOk()->assertViewHas('progress', 100.0);
        $this->get(route('child.dashboard'))->assertOk();
    }

    public function test_a_child_cannot_use_a_course_they_are_not_in(): void
    {
        $lesson = Lesson::factory()->create();
        $this->as($this->child)->postJson("/api/v1/student/lessons/{$lesson->id}/complete")->assertNotFound();
    }

    public function test_project_goes_to_the_parent_before_the_teacher(): void
    {
        $assignment = Assignment::factory()->create(['lesson_id' => $this->lesson(1)->id, 'is_published' => true]);
        $url = "/api/v1/student/assignments/{$assignment->id}/submit";

        $this->as($this->child)->postJson($url)->assertStatus(422);
        $this->as($this->child)->postJson($url, ['link' => 'https://bad.example.com/x'])->assertStatus(422);
        $this->as($this->child)->postJson($url, ['link' => 'https://scratch.mit.edu/projects/1'])->assertCreated();
        $submission = $this->child->assignmentSubmissions()->first();

        $this->actingAs($this->teacher)->get(route('teacher.grade', $assignment))->assertOk()->assertDontSee($this->child->name);
        $this->actingAs($this->teacher)->post(route('teacher.grade.submit', $submission), ['score' => 90, 'status' => 'graded'])->assertForbidden();

        $stranger = User::factory()->create(['role' => 'parent']);
        $review = "/api/v1/parent/submissions/{$submission->id}/review";
        $this->as($stranger)->postJson($review, ['approve' => true])->assertNotFound();
        $this->as($this->parent)->postJson($review, ['approve' => false])->assertNoContent();
        $this->as($this->child)->postJson($url, ['text' => 'Second try'])->assertCreated();
        $this->as($this->parent)->postJson($review, ['approve' => true])->assertNoContent();
        $this->as($this->child)->postJson($url, ['text' => 'Too late'])->assertStatus(422);

        $this->app['auth']->forgetGuards();
        $this->actingAs($this->teacher)->get(route('teacher.grade', $assignment))->assertOk()->assertSee($this->child->name);
        $this->assertSame(1, $this->child->xpLogs()->where('activity', "Submitted project: {$assignment->title}")->count());
    }

    public function test_parent_and_teacher_can_write_to_each_other(): void
    {
        $other = User::factory()->create(['role' => 'teacher']);
        $send = fn ($teacher) => $this->as($this->parent)->postJson('/api/v1/parent/messages', [
            'child_id' => $this->child->id, 'teacher_id' => $teacher->id, 'text' => 'She practised at home.']);
        $send($other)->assertNotFound();
        $send($this->teacher)->assertCreated()->assertJsonPath('mine', true);

        CommunicationLog::create(['teacher_id' => $this->teacher->id, 'parent_id' => $this->parent->id, 'child_profile_id' => $this->child->id,
            'subject' => 'Well done', 'message' => 'Great work.', 'type' => 'general']);
        $this->as($this->parent)->getJson('/api/v1/parent/home')->assertJsonPath('threads.0.unread', 1)->assertJsonCount(2, 'threads.0.messages');
        $this->as($this->parent)->postJson('/api/v1/parent/messages/read', ['child_id' => $this->child->id, 'teacher_id' => $this->teacher->id])->assertNoContent();
        $this->as($this->parent)->getJson('/api/v1/parent/home')->assertJsonPath('threads.0.unread', 0);

        $this->app['auth']->forgetGuards();
        $this->actingAs($this->teacher)->get(route('teacher.communications'))->assertOk()->assertSee('She practised at home.');
        $this->assertTrue(CommunicationLog::where('from_parent', true)->first()->is_read);
        $this->actingAs($this->parent)->get(route('communications.index'))->assertOk();

        $log = CommunicationLog::where('from_parent', false)->first();
        $this->actingAs(User::factory()->create(['role' => 'parent']))->post(route('communications.read', $log))->assertForbidden();
    }

    public function test_photos_are_only_served_to_the_tagged_childs_parent(): void
    {
        Storage::disk('local')->put('gallery/a.jpg', 'picture');
        $photo = GalleryPhoto::create(['course_id' => $this->course->id, 'path' => 'gallery/a.jpg']);
        $photo->children()->attach($this->child);

        $this->as($this->parent)->get("/api/v1/parent/photos/{$photo->id}")->assertOk();
        $this->as(User::factory()->create(['role' => 'parent']))->get("/api/v1/parent/photos/{$photo->id}")->assertNotFound();
        $this->as($this->child)->get("/api/v1/parent/photos/{$photo->id}")->assertForbidden();
    }

    public function test_attendance_and_classes_reach_the_parent(): void
    {
        $cohort = Cohort::factory()->create(['course_id' => $this->course->id]);
        $this->child->enrollments()->update(['cohort_id' => $cohort->id]);
        $past = $cohort->sessions()->create(['course_id' => $this->course->id, 'title' => 'Past', 'date' => now()->subDays(2), 'start_time' => '10:00', 'end_time' => '11:00']);
        $cohort->sessions()->create(['course_id' => $this->course->id, 'title' => 'Next', 'date' => now()->addDays(2), 'start_time' => '10:00', 'end_time' => '11:30', 'status' => 'scheduled']);
        $this->actingAs($this->teacher)->get(route('teacher.session', $past))->assertOk();
        $this->actingAs($this->teacher)->post(route('teacher.session.attendance', $past), ['attendance' => [$this->child->id => ['status' => 'late']]])->assertRedirect();

        $this->as($this->parent)->getJson('/api/v1/parent/home')->assertOk()
            ->assertJsonPath('children.0.attendance.0.status', 'late')
            ->assertJsonPath('children.0.classes.0.title', 'Next')
            ->assertJsonPath('children.0.classes.0.end', '11:30');
    }

    public function test_app_payment_is_fulfilled_once(): void
    {
        config(['services.paystack.secret' => 'test-key']);
        $plan = SubscriptionPlan::create(['name' => 'Builder', 'slug' => 'builder', 'price' => 54000, 'interval' => 'monthly', 'is_active' => true]);
        Paystack::shouldReceive('getAuthorizationUrl')->andReturn((object) ['url' => 'https://checkout.paystack.com/abc']);
        $this->as($this->parent)->postJson('/api/v1/parent/checkout', ['plan_id' => $plan->id])->assertOk()->assertJsonPath('url', 'https://checkout.paystack.com/abc');
        $payment = Payment::first();

        $data = ['id' => 991, 'channel' => 'card', 'status' => 'success', 'reference' => $payment->reference];
        $body = json_encode(['event' => 'charge.success', 'data' => $data]);
        $this->app['auth']->forgetGuards();
        $hook = fn ($signature) => $this->call('POST', '/payment/webhook', [], [], [], ['HTTP_X_PAYSTACK_SIGNATURE' => $signature, 'CONTENT_TYPE' => 'application/json'], $body);
        $hook('wrong')->assertForbidden();
        $hook(hash_hmac('sha512', $body, 'test-key'))->assertOk();

        Paystack::shouldReceive('getPaymentData')->andReturn(['data' => $data]);
        $this->get("/payment/callback?trxref={$payment->reference}&reference={$payment->reference}")->assertOk()->assertSee('Payment received')->assertDontSee('Back to Teehive');
        $this->assertSame('paid', $payment->fresh()->status);
        $this->assertSame(1, Subscription::count());

        $due = $this->child->enrollments()->first();
        $this->as($this->parent)->postJson('/api/v1/parent/checkout', ['enrollment_id' => $due->id, 'web' => true])->assertOk();
        $reference = Payment::latest('id')->first()->reference;
        $this->get("/payment/callback?trxref={$reference}&reference={$reference}")->assertOk()->assertSee('Back to Teehive');
        $this->as(User::factory()->create(['role' => 'parent']))->postJson('/api/v1/parent/checkout', ['enrollment_id' => $due->id])->assertNotFound();
    }
}
