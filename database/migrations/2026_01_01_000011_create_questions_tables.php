<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('questions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('quiz_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('order')->default(0);
            $table->string('type', 20);
            $table->text('prompt');
            $table->unsignedSmallInteger('time_limit')->nullable();
            $table->string('clues_mode', 20)->nullable();
            $table->boolean('auto_eval_enabled')->default(false);
            $table->json('accepted_answers')->nullable();
            $table->string('media_type', 20)->default('none');
            $table->string('media_path', 500)->nullable();
            $table->unsignedInteger('media_start')->nullable();
            $table->unsignedInteger('media_end')->nullable();
            $table->timestamps();

            $table->index(['quiz_id', 'order']);
        });

        Schema::create('question_options', function (Blueprint $table) {
            $table->id();
            $table->foreignId('question_id')->constrained()->cascadeOnDelete();
            $table->string('label', 1);
            $table->string('text', 1000);
            $table->boolean('is_correct')->default(false);

            $table->unique(['question_id', 'label']);
        });

        Schema::create('question_clues', function (Blueprint $table) {
            $table->id();
            $table->foreignId('question_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('order')->default(0);
            $table->text('text')->nullable();
            $table->string('media_type', 20)->default('none');
            $table->string('media_path', 500)->nullable();
            $table->unsignedInteger('media_start')->nullable();
            $table->unsignedInteger('media_end')->nullable();

            $table->index(['question_id', 'order']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('question_clues');
        Schema::dropIfExists('question_options');
        Schema::dropIfExists('questions');
    }
};
