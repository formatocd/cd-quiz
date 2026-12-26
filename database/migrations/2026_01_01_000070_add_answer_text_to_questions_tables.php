<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('questions', function (Blueprint $table) {
            $table->string('answer_text', 500)->nullable()->after('accepted_answers');
        });

        Schema::table('game_session_questions', function (Blueprint $table) {
            $table->string('answer_text', 500)->nullable()->after('accepted_answers');
        });
    }

    public function down(): void
    {
        Schema::table('game_session_questions', function (Blueprint $table) {
            $table->dropColumn('answer_text');
        });

        Schema::table('questions', function (Blueprint $table) {
            $table->dropColumn('answer_text');
        });
    }
};
