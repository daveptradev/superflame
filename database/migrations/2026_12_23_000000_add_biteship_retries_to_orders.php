<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->unsignedInteger('biteship_attempts')->default(0);
            $table->timestamp('biteship_retry_at')->nullable()->index();
            $table->string('biteship_error')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropIndex(['biteship_retry_at']);
            $table->dropColumn(['biteship_attempts', 'biteship_retry_at', 'biteship_error']);
        });
    }
};
