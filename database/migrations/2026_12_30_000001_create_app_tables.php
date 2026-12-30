<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('lesson_completions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('child_profile_id')->constrained()->cascadeOnDelete();
            $table->foreignId('lesson_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('minutes')->default(0);
            $table->timestamps();
            $table->unique(['child_profile_id', 'lesson_id']);
        });

        Schema::create('child_check_ins', function (Blueprint $table) {
            $table->id();
            $table->foreignId('child_profile_id')->constrained()->cascadeOnDelete();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('type', 3); // in, out
            $table->string('person')->nullable(); // who brought or collected the child
            $table->timestamp('happened_at')->useCurrent();
            $table->timestamps();
            $table->index(['child_profile_id', 'happened_at']);
        });

        Schema::create('daily_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('child_profile_id')->constrained()->cascadeOnDelete();
            $table->foreignId('course_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('teacher_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('body');
            $table->timestamps();
        });

        Schema::create('gallery_photos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('course_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('path');
            $table->string('caption')->nullable();
            $table->timestamps();
        });

        Schema::create('child_gallery_photo', function (Blueprint $table) {
            $table->foreignId('gallery_photo_id')->constrained()->cascadeOnDelete();
            $table->foreignId('child_profile_id')->constrained()->cascadeOnDelete();
            $table->primary(['gallery_photo_id', 'child_profile_id']);
        });

        Schema::table('communication_logs', function (Blueprint $table) {
            $table->boolean('from_parent')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('communication_logs', function (Blueprint $table) {
            $table->dropColumn('from_parent');
        });
        Schema::dropIfExists('child_gallery_photo');
        Schema::dropIfExists('gallery_photos');
        Schema::dropIfExists('daily_reports');
        Schema::dropIfExists('child_check_ins');
        Schema::dropIfExists('lesson_completions');
    }
};
