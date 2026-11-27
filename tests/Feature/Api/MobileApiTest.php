<?php

namespace Tests\Feature\Api;

use App\Models\Defect;
use App\Models\Inspection;
use App\Models\MasterOption;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class MobileApiTest extends TestCase
{
    use RefreshDatabase;

    private function makeUser(string $role = 'staff', string $password = 'secret-pass'): User
    {
        $n = Str::random(6);

        return User::create([
            'name' => "User {$n}",
            'email' => "user{$n}@example.test",
            'username' => "user{$n}",
            'password' => $password,
            'role' => $role,
        ]);
    }

    private function makeInspection(?User $assignee = null): Inspection
    {
        $owner = $this->makeUser('owner');
        $inspection = Inspection::create([
            'user_id' => $owner->id,
            'title' => 'House '.Str::random(4),
            'clientname' => 'Client',
            'address' => 'No 1, Jalan Test',
            'state' => 'Selangor',
            'type' => 'Residential',
            'layout_img' => 'layouts/plan.jpg',
        ]);
        if ($assignee) {
            $inspection->staffs()->attach($assignee->id);
        }

        return $inspection;
    }

    // ---------------------------------------------------------------- auth

    public function test_login_with_email_or_username_returns_token(): void
    {
        $user = $this->makeUser('staff', 'correct-horse');

        $this->postJson('/api/v1/auth/login', [
            'login' => $user->email, 'password' => 'correct-horse', 'device_name' => 'Pixel 7',
        ])->assertOk()->assertJsonStructure(['token', 'user' => ['id', 'name', 'email', 'role']]);

        $this->postJson('/api/v1/auth/login', [
            'login' => $user->username, 'password' => 'correct-horse', 'device_name' => 'Pixel 7',
        ])->assertOk()->assertJsonPath('user.id', $user->id);
    }

    public function test_login_rejects_wrong_password(): void
    {
        $user = $this->makeUser();

        $this->postJson('/api/v1/auth/login', [
            'login' => $user->email, 'password' => 'wrong', 'device_name' => 'Pixel 7',
        ])->assertStatus(422)->assertJsonValidationErrors('login');
    }

    public function test_login_is_rate_limited(): void
    {
        $user = $this->makeUser();
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/v1/auth/login', ['login' => $user->email, 'password' => 'x', 'device_name' => 'p']);
        }

        $this->postJson('/api/v1/auth/login', ['login' => $user->email, 'password' => 'x', 'device_name' => 'p'])
            ->assertStatus(429);
    }

    public function test_protected_routes_need_a_token(): void
    {
        $this->getJson('/api/v1/download')->assertUnauthorized();
        $this->getJson('/api/v1/auth/me')->assertUnauthorized();
    }

    public function test_logout_revokes_only_the_current_token(): void
    {
        $user = $this->makeUser();
        $tokenA = $user->createToken('phone-a')->plainTextToken;
        $user->createToken('phone-b');

        $this->withToken($tokenA)->postJson('/api/v1/auth/logout')->assertOk();

        $this->assertSame(1, $user->tokens()->count());
    }

    // ------------------------------------------------------------ download

    public function test_download_returns_only_assigned_inspections_with_defects_and_lists(): void
    {
        $user = $this->makeUser();
        $mine = $this->makeInspection($user);
        $this->makeInspection($this->makeUser());   // someone else's

        Defect::create([
            'inspection_id' => $mine->id, 'user_id' => $user->id, 'location' => 'Kitchen',
            'category' => 'Wall', 'defect' => 'Crack/Chipped', 'desc' => 'Near window',
            'mark_x' => 10, 'mark_y' => 20, 'img' => [],
        ]);

        Sanctum::actingAs($user);
        $res = $this->getJson('/api/v1/download')->assertOk();

        $res->assertJsonCount(1, 'inspections')
            ->assertJsonPath('inspections.0.id', $mine->id)
            ->assertJsonPath('inspections.0.defects.0.element', 'Wall')
            ->assertJsonPath('inspections.0.defects.0.needs_completion', false)
            ->assertJsonPath('lists.defects', MasterOption::namesFor('defect'));

        $this->assertNotNull($res->json('inspections.0.layout_image_url'));
        $this->assertCount(10, $res->json('lists.defects'));
    }

    public function test_download_prefers_the_hd_layout_when_it_exists(): void
    {
        Storage::fake('public');
        $user = $this->makeUser();
        $this->makeInspection($user);   // layout_img = layouts/plan.jpg
        Sanctum::actingAs($user);

        $this->assertStringEndsWith('layouts/plan.jpg', $this->getJson('/api/v1/download')->json('inspections.0.layout_image_url'));

        Storage::disk('public')->put('layouts/plan_hd.jpg', 'hd');
        $this->assertStringEndsWith('layouts/plan_hd.jpg', $this->getJson('/api/v1/download')->json('inspections.0.layout_image_url'));
    }

    public function test_download_includes_the_layout_focus_box(): void
    {
        $user = $this->makeUser();
        $inspection = $this->makeInspection($user);
        $inspection->update(['layout_focus' => ['x' => 30.5, 'y' => 1, 'w' => 38, 'h' => 98]]);
        Sanctum::actingAs($user);

        $this->getJson('/api/v1/download')
            ->assertJsonPath('inspections.0.layout_focus.x', 30.5)
            ->assertJsonPath('inspections.0.layout_focus.w', 38);
    }

    // ------------------------------------------------------------- defects

    public function test_upload_defect_creates_incomplete_defect(): void
    {
        $user = $this->makeUser();
        $inspection = $this->makeInspection($user);
        $uuid = (string) Str::uuid();

        Sanctum::actingAs($user);
        $this->postJson("/api/v1/inspections/{$inspection->id}/defects", [
            'uuid' => $uuid, 'defect' => 'Hollow', 'mark_x' => 45.5, 'mark_y' => 60,
            'recorded_at' => now()->subHours(3)->toIso8601String(),
        ])->assertCreated()
            ->assertJsonPath('data.uuid', $uuid)
            ->assertJsonPath('data.location', null)
            ->assertJsonPath('data.needs_completion', true);

        $defect = Defect::where('uuid', $uuid)->firstOrFail();
        $this->assertSame($user->id, (int) $defect->user_id);
        $this->assertTrue($defect->created_at->lt(now()->subHours(2)));
    }

    public function test_upload_defect_is_idempotent_and_keeps_office_edits(): void
    {
        $user = $this->makeUser();
        $inspection = $this->makeInspection($user);
        $payload = ['uuid' => (string) Str::uuid(), 'defect' => 'Hollow', 'mark_x' => 1, 'mark_y' => 2];

        Sanctum::actingAs($user);
        $this->postJson("/api/v1/inspections/{$inspection->id}/defects", $payload)->assertCreated();

        Defect::where('uuid', $payload['uuid'])->update(['location' => 'Kitchen']);   // office fills it in

        $this->postJson("/api/v1/inspections/{$inspection->id}/defects", $payload + ['defect' => 'Changed'])
            ->assertOk()
            ->assertJsonPath('data.location', 'Kitchen')
            ->assertJsonPath('data.defect', 'Hollow');

        $this->assertSame(1, Defect::where('uuid', $payload['uuid'])->count());
    }

    public function test_upload_defect_rejects_unassigned_inspection(): void
    {
        $user = $this->makeUser();
        $other = $this->makeInspection($this->makeUser());

        Sanctum::actingAs($user);
        $this->postJson("/api/v1/inspections/{$other->id}/defects", [
            'uuid' => (string) Str::uuid(), 'defect' => 'Hollow', 'mark_x' => 1, 'mark_y' => 2,
        ])->assertForbidden();
    }

    public function test_upload_defect_validates_input(): void
    {
        $user = $this->makeUser();
        $inspection = $this->makeInspection($user);

        Sanctum::actingAs($user);
        $this->postJson("/api/v1/inspections/{$inspection->id}/defects", [
            'uuid' => 'not-a-uuid', 'defect' => '', 'mark_x' => 150,
        ])->assertStatus(422)->assertJsonValidationErrors(['uuid', 'defect', 'mark_x', 'mark_y']);
    }

    public function test_same_uuid_on_another_inspection_conflicts(): void
    {
        $user = $this->makeUser();
        $a = $this->makeInspection($user);
        $b = $this->makeInspection($user);
        $payload = ['uuid' => (string) Str::uuid(), 'defect' => 'Hollow', 'mark_x' => 1, 'mark_y' => 2];

        Sanctum::actingAs($user);
        $this->postJson("/api/v1/inspections/{$a->id}/defects", $payload)->assertCreated();
        $this->postJson("/api/v1/inspections/{$b->id}/defects", $payload)->assertStatus(409);
    }

    // -------------------------------------------------------------- photos

    public function test_photo_upload_is_idempotent_and_limited_to_four(): void
    {
        Storage::fake('public');
        $user = $this->makeUser();
        $inspection = $this->makeInspection($user);
        $uuid = (string) Str::uuid();

        Sanctum::actingAs($user);
        $this->postJson("/api/v1/inspections/{$inspection->id}/defects", [
            'uuid' => $uuid, 'defect' => 'Rust', 'mark_x' => 5, 'mark_y' => 5,
        ])->assertCreated();

        $firstKey = (string) Str::uuid();
        $this->post("/api/v1/defects/{$uuid}/photos", [
            'photo' => UploadedFile::fake()->image('a.jpg', 800, 800), 'photo_key' => $firstKey,
        ], ['Accept' => 'application/json'])->assertCreated()->assertJsonPath('data.photo_count', 1);

        // Retry of the same photo: no duplicate
        $this->post("/api/v1/defects/{$uuid}/photos", [
            'photo' => UploadedFile::fake()->image('a.jpg', 800, 800), 'photo_key' => $firstKey,
        ], ['Accept' => 'application/json'])->assertOk()->assertJsonPath('data.photo_count', 1);

        for ($i = 0; $i < 3; $i++) {
            $this->post("/api/v1/defects/{$uuid}/photos", [
                'photo' => UploadedFile::fake()->image("p{$i}.jpg"), 'photo_key' => (string) Str::uuid(),
            ], ['Accept' => 'application/json'])->assertCreated();
        }

        $this->post("/api/v1/defects/{$uuid}/photos", [
            'photo' => UploadedFile::fake()->image('extra.jpg'), 'photo_key' => (string) Str::uuid(),
        ], ['Accept' => 'application/json'])->assertStatus(422);

        $defect = Defect::where('uuid', $uuid)->first();
        $this->assertCount(4, $defect->img);
        foreach ($defect->img as $path) {
            Storage::disk('public')->assertExists($path);
        }
    }

    public function test_photo_upload_rejects_non_images_and_other_users(): void
    {
        Storage::fake('public');
        $owner = $this->makeUser();
        $inspection = $this->makeInspection($owner);
        $uuid = (string) Str::uuid();

        Sanctum::actingAs($owner);
        $this->postJson("/api/v1/inspections/{$inspection->id}/defects", [
            'uuid' => $uuid, 'defect' => 'Rust', 'mark_x' => 5, 'mark_y' => 5,
        ])->assertCreated();

        $this->post("/api/v1/defects/{$uuid}/photos", [
            'photo' => UploadedFile::fake()->create('notes.pdf', 10, 'application/pdf'), 'photo_key' => (string) Str::uuid(),
        ], ['Accept' => 'application/json'])->assertStatus(422);

        Sanctum::actingAs($this->makeUser());
        $this->post("/api/v1/defects/{$uuid}/photos", [
            'photo' => UploadedFile::fake()->image('a.jpg'), 'photo_key' => (string) Str::uuid(),
        ], ['Accept' => 'application/json'])->assertForbidden();
    }
}
