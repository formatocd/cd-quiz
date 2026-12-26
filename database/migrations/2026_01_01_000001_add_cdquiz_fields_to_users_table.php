<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('password')->nullable()->change();
            $table->string('role', 20)->default('creator')->index()->after('password');
            $table->string('locale', 5)->default('es')->after('role');
            $table->boolean('is_active')->default(true)->after('locale');
            $table->string('oauth_provider', 30)->nullable()->after('is_active');
            $table->string('oauth_id', 191)->nullable()->after('oauth_provider');
            $table->index(['oauth_provider', 'oauth_id']);
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex(['oauth_provider', 'oauth_id']);
            $table->dropIndex(['role']);
            $table->dropColumn(['role', 'locale', 'is_active', 'oauth_provider', 'oauth_id']);
        });
    }
};
