<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * defects.img holds a JSON array of up to 4 photo paths. VARCHAR(255) only
     * fits about two app-uploaded paths (and is close to the limit for four
     * web paths), so widen it to TEXT.
     */
    public function up(): void
    {
        Schema::table('defects', function (Blueprint $table) {
            $table->text('img')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('defects', function (Blueprint $table) {
            $table->string('img')->nullable()->change();
        });
    }
};
