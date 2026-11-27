<?php

namespace Tests\Feature;

use App\Models\Inspection;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class StaffPickerTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $name, string $role = 'staff'): User
    {
        $n = Str::random(6);

        return User::create([
            'name' => $name, 'email' => "u{$n}@example.test", 'username' => "u{$n}",
            'password' => 'secret-pass', 'role' => $role,
        ]);
    }

    public function test_create_form_lists_staff_by_name_with_a_search_box(): void
    {
        $owner = $this->user('Zara Owner', 'owner');
        $this->user('Ali Staff');
        $this->user('Mei Staff');

        $this->actingAs($owner)->get(route('inspection.create'))
            ->assertOk()
            ->assertSee('Search staff by name...')
            ->assertSeeInOrder(['Ali Staff', 'Mei Staff', 'Zara Owner']);
    }

    public function test_edit_form_ticks_only_the_assigned_staff(): void
    {
        $owner = $this->user('Owner', 'owner');
        $ali = $this->user('Ali Staff');
        $mei = $this->user('Mei Staff');
        $inspection = Inspection::create([
            'user_id' => $owner->id, 'title' => 'House', 'clientname' => 'C', 'address' => 'A',
            'state' => 'Selangor', 'type' => 'Residential',
        ]);
        $inspection->staffs()->attach($ali->id);

        $html = $this->actingAs($owner)->get(route('inspection.edit', $inspection))->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/value="'.$ali->id.'" data-label="Ali Staff"\s+checked/', $html);
        $this->assertDoesNotMatchRegularExpression('/value="'.$mei->id.'" data-label="Mei Staff"\s+checked/', $html);
    }
}
