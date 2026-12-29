<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('telegram_chats', function (Blueprint $table) {
            $table->id();
            // Set for someone's own Telegram (Account → Notifications), empty for the panel's chats.
            $table->foreignId('user_id')->nullable()->unique()->constrained()->cascadeOnDelete();
            $table->string('name', 80);
            $table->string('chat_id', 64);
            $table->string('thread_id', 20)->nullable();
            $table->boolean('enabled')->default(true);
            $table->json('events');
            $table->boolean('all_websites')->default(false);
            $table->json('group_ids')->nullable();
            $table->json('website_ids')->nullable();
            $table->string('last_error')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('telegram_chats');
    }
};
