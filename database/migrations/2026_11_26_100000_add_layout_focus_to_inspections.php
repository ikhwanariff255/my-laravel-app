<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Where the drawing sits inside the layout picture ({x, y, w, h} in
     * percent), so the inspector app can open the plan zoomed to it.
     */
    public function up(): void
    {
        Schema::table('inspections', function (Blueprint $table) {
            $table->json('layout_focus')->nullable()->after('layout_img');
        });
    }

    public function down(): void
    {
        Schema::table('inspections', function (Blueprint $table) {
            $table->dropColumn('layout_focus');
        });
    }
};
