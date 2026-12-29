<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('telegram_chats', function (Blueprint $table): void {
            // A bot of its own (encrypted); empty for the panel's main bot.
            $table->text('bot_token')->nullable()->after('thread_id');
            $table->string('bot_name')->nullable()->after('bot_token');
        });
    }

    public function down(): void
    {
        Schema::table('telegram_chats', function (Blueprint $table): void {
            $table->dropColumn(['bot_token', 'bot_name']);
        });
    }
};
