<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Two ways to call side by side (an IP number and a PBX), and recordings made by the browser phone.
 * One IP number may be shared by several staff, so a line's number is no longer unique in the table;
 * PBX extensions are kept unique by the settings page.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('phone_extensions', function (Blueprint $table) {
            $table->string('connection', 8)->default('pbx')->after('user_id'); // pbx | ip
            $table->dropUnique(['extension']);
            $table->index(['connection', 'extension']);
        });

        Schema::table('phone_calls', function (Blueprint $table) {
            $table->string('connection', 8)->nullable()->after('extension'); // pbx | ip; empty for older calls
            $table->string('recording_path', 191)->nullable()->after('recording_url'); // on the private disk
            $table->unsignedInteger('recording_parts')->default(0)->after('recording_path');
            $table->unsignedInteger('recording_bytes')->default(0)->after('recording_parts');
        });
    }

    public function down(): void
    {
        Schema::table('phone_calls', function (Blueprint $table) {
            $table->dropColumn(['connection', 'recording_path', 'recording_parts', 'recording_bytes']);
        });
        Schema::table('phone_extensions', function (Blueprint $table) {
            $table->dropIndex(['connection', 'extension']);
            $table->dropColumn('connection');
            $table->unique('extension');
        });
    }
};
