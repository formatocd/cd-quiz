<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('quizzes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('title', 200);
            $table->text('description')->nullable();
            $table->string('status', 20)->default('draft')->index();
            $table->string('visibility', 20)->default('private')->index();
            $table->unsignedSmallInteger('default_time')->default(20);
            $table->unsignedSmallInteger('default_clue_time')->default(10);
            $table->boolean('show_question_on_mobile')->default(false);
            $table->boolean('streak_enabled')->default(true);
            $table->timestamps();

            $table->index(['status', 'visibility']);
        });

        Schema::create('tags', function (Blueprint $table) {
            $table->id();
            $table->string('name', 60);
            $table->string('slug', 80)->unique();
            $table->timestamps();
        });

        Schema::create('quiz_tag', function (Blueprint $table) {
            $table->foreignId('quiz_id')->constrained()->cascadeOnDelete();
            $table->foreignId('tag_id')->constrained()->cascadeOnDelete();
            $table->primary(['quiz_id', 'tag_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('quiz_tag');
        Schema::dropIfExists('tags');
        Schema::dropIfExists('quizzes');
    }
};
