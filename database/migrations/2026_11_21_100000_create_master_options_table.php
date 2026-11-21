<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Default lists supplied by the client. Inserted here (not in a seeder)
     * so the server receives them with the normal `migrate --force` deploy.
     */
    private array $defaults = [
        'location' => [
            'Car Porch', 'Living', 'Dining', 'Kitchen', 'Master Bedroom',
            'Bedroom 2', 'Bedroom 3', 'Bedroom 4', 'Master Bath', 'Bath 2',
            'Bath 3', 'Bath 4', 'Yard', 'Balcony', 'Staircase',
            'Family Area', 'Rooftop', 'Water Tank Area',
        ],
        'element' => [
            'Wall', 'Floor', 'Window', 'Door', 'Ceiling',
            'Electrical', 'Plumbing', 'Roof', 'External Work', 'Skirting',
        ],
        'defect' => [
            'Patchy/Rough', 'Crack/Chipped', 'Hollow', 'Paint/Stain', 'Loose',
            'Rust', 'Gap/Grouting', 'Uneven/Wavy', 'Leaking', 'Blockage/Clogged',
        ],
    ];

    public function up(): void
    {
        Schema::create('master_options', function (Blueprint $table) {
            $table->id();
            $table->string('type', 20);          // location | element | defect
            $table->string('name');
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['type', 'is_active', 'sort_order']);
            $table->unique(['type', 'name']);
        });

        $now = now();
        $rows = [];
        foreach ($this->defaults as $type => $names) {
            foreach ($names as $i => $name) {
                $rows[] = [
                    'type' => $type,
                    'name' => $name,
                    'sort_order' => $i + 1,
                    'is_active' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
        }
        DB::table('master_options')->insert($rows);
    }

    public function down(): void
    {
        Schema::dropIfExists('master_options');
    }
};
