<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('phones', function (Blueprint $table) {
            $table->id();
            $table->string('uuid', 64)->unique();
            $table->string('name', 80);
            $table->foreignId('user_id');              // entries from the phone are made in this user's name
            $table->text('secret');                    // encryption key shared with the phone, stored encrypted
            $table->string('app_version', 20)->nullable();
            $table->timestamp('last_seen_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();
        });
        // Every entry sent by a phone, exactly as it was made there. The unique id stops anything being added twice
        Schema::create('phone_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('phone_id')->index();
            $table->string('uuid', 64)->unique();
            $table->string('type', 30);
            $table->string('local_ref', 64)->nullable()->index();
            $table->longText('payload');
            $table->string('status', 10);              // done | failed
            $table->text('result')->nullable();
            $table->text('error')->nullable();
            $table->timestamp('made_at')->nullable();  // time on the phone
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('phone_entries');
        Schema::dropIfExists('phones');
    }
};
