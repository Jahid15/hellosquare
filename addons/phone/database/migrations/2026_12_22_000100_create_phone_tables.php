<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Office phone (PBX) calling, D-057.
 *  - phone_extensions: each staff member's own line (extension) on the shop's PBX. The
 *    SIP password is encrypted (model cast) and only ever sent to that staff member's own browser.
 *  - phone_calls: every call made or received, from the admin browser phone or reported by the
 *    PBX itself (call record webhook), linked to the customer and order when known.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('phone_extensions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('extension', 32);
            $table->string('sip_username', 64);
            $table->text('sip_password')->nullable(); // encrypted
            $table->boolean('enabled')->default(true);
            $table->timestamp('last_seen_at')->nullable(); // last time this browser phone signed in to the PBX
            $table->timestamps();
            $table->unique('extension');
        });

        Schema::create('phone_calls', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('pbx_call_id', 191)->nullable()->unique(); // the PBX's own id (call record webhook)
            $table->string('direction', 8); // in | out
            $table->string('status', 16); // ringing | answered | no_answer | busy | failed | cancelled | missed
            $table->string('phone', 20)->index(); // the customer's number, 01XXXXXXXXX when it is a BD mobile
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete(); // staff member on the call
            $table->string('extension', 32)->nullable();
            $table->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('order_id')->nullable()->constrained()->nullOnDelete();
            $table->string('source', 8)->default('browser'); // browser | pbx
            $table->timestamp('started_at');
            $table->timestamp('answered_at')->nullable();
            $table->timestamp('ended_at')->nullable();
            $table->unsignedInteger('talk_seconds')->default(0);
            $table->string('end_reason', 64)->nullable();
            $table->string('recording_url', 500)->nullable();
            $table->foreignId('called_back_by_id')->nullable()->references('id')->on('phone_calls')->nullOnDelete();
            $table->timestamps();
            $table->index(['started_at', 'direction']);
            $table->index(['user_id', 'started_at']);
            $table->index(['order_id', 'started_at']);
            $table->index(['status', 'started_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('phone_calls');
        Schema::dropIfExists('phone_extensions');
    }
};
