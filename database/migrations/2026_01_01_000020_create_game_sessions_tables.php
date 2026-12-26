<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('game_sessions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('quiz_id')->nullable()->constrained()->nullOnDelete();
            $table->string('quiz_title_snapshot', 200);
            $table->foreignId('host_user_id')->constrained('users')->cascadeOnDelete();
            $table->char('pin', 6)->index();
            $table->char('stage_token_hash', 64)->nullable();
            $table->string('status', 20)->default('lobby')->index();
            $table->string('screen_mode', 10)->default('dual');
            $table->boolean('offline_mode')->default(false);
            $table->boolean('show_question_on_mobile')->default(false);
            $table->boolean('streak_enabled')->default(true);
            $table->string('phase', 30)->default('LOBBY');
            $table->unsignedSmallInteger('current_question_index')->default(0);
            $table->unsignedSmallInteger('current_clue_index')->default(0);
            $table->dateTime('phase_started_at', 3)->nullable();
            $table->unsignedInteger('phase_duration_ms')->nullable();
            $table->unsignedBigInteger('phase_version')->default(1);
            $table->unsignedBigInteger('live_version')->default(1);
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();

            $table->index(['pin', 'status']);
        });

        Schema::create('game_session_questions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('game_session_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('original_question_id')->nullable();
            $table->unsignedSmallInteger('order')->default(0);
            $table->string('type', 20);
            $table->text('prompt');
            $table->unsignedSmallInteger('time_limit');
            $table->string('clues_mode', 20)->nullable();
            $table->boolean('auto_eval_enabled')->default(false);
            $table->json('accepted_answers')->nullable();
            $table->json('media_json')->nullable();
            $table->json('options_json')->nullable();
            $table->json('clues_json')->nullable();

            $table->index(['game_session_id', 'order']);
        });

        Schema::create('session_players', function (Blueprint $table) {
            $table->id();
            $table->foreignId('game_session_id')->constrained()->cascadeOnDelete();
            $table->string('nickname', 60);
            $table->string('nickname_normalized', 60);
            $table->char('reconnect_token_hash', 64)->nullable()->index();
            $table->unsignedInteger('score')->default(0);
            $table->unsignedSmallInteger('current_streak')->default(0);
            $table->boolean('is_banned')->default(false);
            $table->timestamp('last_seen_at')->nullable();
            $table->timestamps();

            $table->unique(['game_session_id', 'nickname_normalized']);
        });

        Schema::create('player_answers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('game_session_id')->constrained()->cascadeOnDelete();
            $table->foreignId('session_player_id')->constrained()->cascadeOnDelete();
            $table->foreignId('session_question_id')->constrained('game_session_questions')->cascadeOnDelete();
            $table->json('selected_option_ids')->nullable();
            $table->text('text_answer')->nullable();
            $table->string('normalized_text', 255)->nullable()->index();
            $table->unsignedSmallInteger('clue_index_at_submit')->nullable();
            $table->unsignedInteger('elapsed_ms')->default(0);
            $table->boolean('is_correct')->nullable();
            $table->string('evaluated_by', 10)->nullable();
            $table->unsignedSmallInteger('points_base')->default(0);
            $table->unsignedSmallInteger('points_streak')->default(0);
            $table->timestamps();

            $table->unique(['session_player_id', 'session_question_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('player_answers');
        Schema::dropIfExists('session_players');
        Schema::dropIfExists('game_session_questions');
        Schema::dropIfExists('game_sessions');
    }
};
