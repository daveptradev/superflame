<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Existing installations may already store headliners.
        if (! Schema::hasColumn('events', 'headliner')) {
            Schema::table('events', function (Blueprint $table) {
                $table->string('headliner')->nullable();
            });
        }
    }

    public function down(): void
    {
        // The column can predate this migration. Retain its contents on rollback.
    }
};
