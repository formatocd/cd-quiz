<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('username', 50)->nullable()->unique()->after('name');
        });

        // Backfill existing accounts with a unique username derived from email prefix
        $existing = DB::table('users')->select('id', 'email', 'name')->get();
        $used = [];

        foreach ($existing as $row) {
            $seed = explode('@', (string) $row->email)[0] ?: (string) $row->name;
            $base = Str::lower(Str::slug($seed, '_')) ?: 'user';
            $base = substr($base, 0, 40);

            $candidate = $base;
            $suffix = 1;
            while (in_array($candidate, $used, true)) {
                $candidate = "{$base}_{$suffix}";
                $suffix++;
            }

            $used[] = $candidate;
            DB::table('users')->where('id', $row->id)->update(['username' => $candidate]);
        }
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['username']);
            $table->dropColumn('username');
        });
    }
};
