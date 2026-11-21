<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Defects recorded on site (mobile app) only carry the defect name, pin
     * and photos. Location, element (category), type and remarks are filled
     * in later by the office, so they must be nullable. The uuid is generated
     * on the phone so a retried upload never creates a duplicate.
     */
    public function up(): void
    {
        Schema::table('defects', function (Blueprint $table) {
            $table->uuid('uuid')->nullable()->unique()->after('id');
            $table->string('location')->nullable()->change();
            $table->string('category')->nullable()->change();
            $table->string('type')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('defects', function (Blueprint $table) {
            $table->dropUnique(['uuid']);
            $table->dropColumn('uuid');
            $table->string('location')->nullable(false)->default('')->change();
            $table->string('category')->nullable(false)->default('')->change();
            $table->string('type')->nullable(false)->default('')->change();
        });
    }
};
