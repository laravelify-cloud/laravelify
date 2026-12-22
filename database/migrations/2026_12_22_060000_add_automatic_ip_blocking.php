<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('websites', function (Blueprint $table) {
            // Suspicious requests from one IP before it is blocked by itself; null is off.
            $table->unsignedSmallInteger('auto_block_after')->nullable()->after('blocked_ips');
        });

        Schema::create('ip_blocks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('website_id')->constrained()->cascadeOnDelete();
            $table->string('ip', 45);
            $table->string('country', 8)->nullable();
            $table->unsignedInteger('requests')->default(0);
            $table->string('threats')->nullable();
            $table->timestamp('blocked_at')->nullable();
            // Unblocked by a person: never blocked by itself again.
            $table->timestamp('released_at')->nullable();
            $table->unique(['website_id', 'ip']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('ip_blocks');

        Schema::table('websites', function (Blueprint $table) {
            $table->dropColumn('auto_block_after');
        });
    }
};
