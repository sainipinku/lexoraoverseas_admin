<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Department;
use App\Models\House;
use App\Models\MixBatch;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class DepartmentLifecycleSoftDeleteTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(PermissionSeeder::class);
    }

    public function test_super_admin_cannot_deactivate_or_delete_department_with_assigned_team_leaders(): void
    {
        $superAdmin = User::factory()->superAdmin()->create();
        $dept = Department::factory()->create(['name' => 'Bottom Floor', 'code' => 'bottom_floor', 'is_active' => true]);
        User::factory()->bottomTl()->create(['department_id' => $dept->id]);

        $this->actingAs($superAdmin)
            ->patch("/people/departments/{$dept->id}/status", ['is_active' => false])
            ->assertSessionHasErrors('is_active')
            ->assertSessionMissing('error');

        $this->actingAs($superAdmin)
            ->put("/people/departments/{$dept->id}", [
                'name' => 'Bottom Floor',
                'code' => 'bottom_floor',
                'is_active' => false,
            ])
            ->assertSessionHasErrors('is_active')
            ->assertSessionMissing('error');

        $this->actingAs($superAdmin)
            ->delete("/people/departments/{$dept->id}")
            ->assertSessionHasErrors('department')
            ->assertSessionMissing('error');

        $fresh = $dept->fresh();
        $this->assertTrue($fresh->is_active);
        $this->assertNull($fresh->deleted_at);
    }

    public function test_super_admin_can_deactivate_activate_soft_delete_filter_and_restore_empty_department(): void
    {
        $superAdmin = User::factory()->superAdmin()->create();
        $bottomDept = Department::factory()->create(['name' => 'Bottom Floor', 'code' => 'bottom_floor']);
        $topDept = Department::factory()->create(['name' => 'Top Floor', 'code' => 'top_floor', 'is_active' => true]);
        $tl = User::factory()->bottomTl()->create(['department_id' => $bottomDept->id]);
        $house = House::factory()->create();

        $mixBatch = MixBatch::query()->create([
            'batch_number' => 'MB-1001',
            'house_id' => $house->id,
            'destination_type' => 'top_floor',
            'target_department_id' => $topDept->id,
            'total_used_weight' => 100.0,
            'output_weight' => 95.0,
            'wastage_weight' => 5.0,
            'wastage_percent' => 5.0,
            'qr_payload' => 'MB-1001',
            'created_by' => $superAdmin->id,
            'mixed_at' => now(),
        ]);

        // Deactivate empty Top Floor
        $this->actingAs($superAdmin)
            ->patch("/people/departments/{$topDept->id}/status", ['is_active' => false])
            ->assertRedirect();

        $this->assertFalse($topDept->fresh()->is_active);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'deactivated_department',
            'record_type' => 'department',
            'record_id' => $topDept->id,
        ]);

        // Cannot assign TL to inactive department
        $this->actingAs($superAdmin)
            ->put("/people/tl-links/{$tl->id}", [
                'department_id' => $topDept->id,
                'house_ids' => [$house->id],
            ])
            ->assertSessionHasErrors('department_id');

        // Reactivate Top Floor
        $this->actingAs($superAdmin)
            ->patch("/people/departments/{$topDept->id}/status", ['is_active' => true])
            ->assertRedirect();
        $this->assertTrue($topDept->fresh()->is_active);

        // Initially 0 soft-deleted departments -> deletedCount = 0
        $this->actingAs($superAdmin)
            ->get('/people/departments')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Departments')
                ->where('deletedCount', 0)
            );

        // Soft delete empty Top Floor
        $this->actingAs($superAdmin)
            ->delete("/people/departments/{$topDept->id}")
            ->assertRedirect();

        $this->assertSoftDeleted('departments', ['id' => $topDept->id]);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'deleted_department',
            'record_type' => 'department',
            'record_id' => $topDept->id,
        ]);

        // Historical MixBatch keeps resolved targetDepartment name via withTrashed()
        $this->assertSame('Top Floor', $mixBatch->fresh()->targetDepartment?->name);

        // Default list excludes deleted departments and reports deletedCount; status=deleted lists deleted department
        $this->actingAs($superAdmin)
            ->get('/people/departments')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Departments')
                ->where('deletedCount', 1)
                ->has('departments', 1)
                ->where('departments.0.id', $bottomDept->id)
            );

        $this->actingAs($superAdmin)
            ->get('/people/departments?status=deleted')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Departments')
                ->where('deletedCount', 1)
                ->has('departments', 1)
                ->where('departments.0.id', $topDept->id)
                ->where('departments.0.is_deleted', true)
            );

        // Soft-deleted department cannot be assigned to a new TL user
        $this->actingAs($superAdmin)
            ->post('/people/users', [
                'name' => 'Blocked TL',
                'login_id' => 'blocked.tl',
                'password' => 'secret123',
                'role' => UserRole::TopTl->value,
                'department_id' => $topDept->id,
            ])
            ->assertSessionHasErrors('department_id');

        // Restore soft-deleted Top Floor redirects straight to All Departments with success message
        $this->actingAs($superAdmin)
            ->from('/people/departments?status=deleted')
            ->post("/people/departments/{$topDept->id}/restore")
            ->assertRedirect(route('people.departments.index'))
            ->assertSessionHas('success', "Department {$topDept->name} restored.");

        $this->assertNotSoftDeleted('departments', ['id' => $topDept->id]);
        $this->actingAs($superAdmin)
            ->get('/people/departments')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Admin/Departments')
                ->where('deletedCount', 0)
            );
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'restored_department',
            'record_type' => 'department',
            'record_id' => $topDept->id,
        ]);
    }

    public function test_non_super_admin_cannot_toggle_delete_or_restore_departments(): void
    {
        $admin = User::factory()->admin()->create();
        $tl = User::factory()->bottomTl()->create();
        $dept = Department::factory()->create();

        $this->actingAs($admin)->patch("/people/departments/{$dept->id}/status", ['is_active' => false])->assertForbidden();
        $this->actingAs($admin)->delete("/people/departments/{$dept->id}")->assertForbidden();
        $this->actingAs($admin)->post("/people/departments/{$dept->id}/restore")->assertForbidden();

        $this->actingAs($tl)->patch("/people/departments/{$dept->id}/status", ['is_active' => false])->assertForbidden();
        $this->actingAs($tl)->delete("/people/departments/{$dept->id}")->assertForbidden();
    }
}
