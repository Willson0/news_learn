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
        Schema::table('panel_admins', function (Blueprint $table) {
            $table->boolean('is_owner')->default(false);
            $table->boolean('enabled')->default(true);
            $table->unsignedInteger('access_version')->default(0);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('panel_admins', function (Blueprint $table) {
            $table->dropColumn(['is_owner', 'enabled', 'access_version']);
        });
    }
};
