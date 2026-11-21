<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Admin-managed pick lists for defects.
 *
 * The "element" type is stored in defects.category; the UI and reports
 * call it "Element".
 */
class MasterOption extends Model
{
    public const TYPES = [
        'location' => 'Location',
        'element' => 'Element',
        'defect' => 'Defect',
    ];

    protected $fillable = ['type', 'name', 'sort_order', 'is_active'];

    protected $casts = [
        'is_active' => 'boolean',
        'sort_order' => 'integer',
    ];

    public function scopeOfType(Builder $query, string $type): Builder
    {
        return $query->where('type', $type)->orderBy('sort_order')->orderBy('id');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /**
     * Active option names for one list, in admin-defined order.
     */
    public static function namesFor(string $type): array
    {
        return static::ofType($type)->active()->pluck('name')->all();
    }
}
