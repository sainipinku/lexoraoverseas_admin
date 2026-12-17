<?php

namespace Tests\Feature;

use App\Enums\PermissionKey;
use App\Enums\SlipStatus;
use App\Enums\UserRole;
use App\Models\Department;
use App\Models\House;
use App\Models\HousePermissionOverride;
use App\Models\Permission;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\ProductVariantColour;
use App\Models\Receipt;
use App\Models\RolePermission;
use App\Models\Slip;
use App\Models\User;
use App\Services\Auth\PermissionService;
use Database\Seeders\PermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class GranularPermissionsAndNavbarFlowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(PermissionSeeder::class);
    }

    private function setRolePermission(UserRole $role, PermissionKey $key, bool $allowed): void
    {
        $perm = Permission::query()->where('key', $key->value)->firstOrFail();
        RolePermission::query()->updateOrCreate(
            ['role' => $role->value, 'permission_id' => $perm->id],
            ['allowed' => $allowed]
        );
        app(PermissionService::class)->invalidateRbacCache();
    }

    public function test_permission_seeder_populates_every_panel_and_action_permission(): void
    {
        foreach (PermissionKey::cases() as $key) {
            $this->assertDatabaseHas('permissions', [
                'key' => $key->value,
                'label' => $key->label(),
            ]);
        }

        $this->assertDatabaseMissing('permissions', ['key' => 'manage_masters']);
    }

    public function test_revoking_all_approval_permissions_blocks_approvals_routes_and_redirects_admin_safely_on_login(): void
    {
        $admin = User::factory()->admin()->create([
            'login_id' => 'anil.rao',
            'password' => Hash::make('secret123'),
        ]);
        $tl = User::factory()->bottomTl()->create();
        $house = House::factory()->create(['is_active' => true]);
        $product = Product::factory()->create();
        $variant = ProductVariant::factory()->create(['product_id' => $product->id]);
        $colour = ProductVariantColour::factory()->create(['product_variant_id' => $variant->id]);
        $receipt = Receipt::factory()->create(['house_id' => $house->id, 'created_by' => $tl->id]);
        $slip = Slip::factory()->create([
            'receipt_id' => $receipt->id,
            'house_id' => $house->id,
            'product_id' => $product->id,
            'product_variant_id' => $variant->id,
            'colour_id' => $colour->id,
            'created_by' => $tl->id,
            'status' => SlipStatus::Pending,
        ]);

        // Revoke both approve_slips and approve_part for Admin (exact scenario from screenshots)
        $this->setRolePermission(UserRole::Admin, PermissionKey::ApproveSlips, false);
        $this->setRolePermission(UserRole::Admin, PermissionKey::ApprovePart, false);

        // Login redirects to Home (first permitted route) instead of 403 on /approvals
        $this->post('/login', [
            'login_id' => 'anil.rao',
            'password' => 'secret123',
        ])->assertRedirect(route('home'));

        $this->actingAs($admin)
            ->get('/approvals')
            ->assertRedirect(route('home'))
            ->assertSessionHas('error');

        $this->actingAs($admin)
            ->followingRedirects()
            ->get('/approvals')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Dashboard/Home')
                ->has('notifications', 1)
                ->where('notifications.0.type', 'error')
                ->where('notifications.0.message', 'You do not have permission to access that page.')
            );

        $this->actingAs($admin)
            ->get("/approvals/slips/{$slip->id}")
            ->assertRedirect(route('home'))
            ->assertSessionHas('error');

        $this->actingAs($admin)->post("/approvals/slips/{$slip->id}/decide", ['action' => 'approve'])->assertForbidden();

        // Shared Inertia auth.user.permissions reflects revoked approval permissions
        $this->actingAs($admin)
            ->get('/')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('auth.user.permissions.approve_slips', false)
                ->where('auth.user.permissions.approve_part', false)
                ->where('auth.user.permissions.see_home', true)
            );
    }

    public function test_partial_approval_permission_controls_review_slip_flags_and_decisions(): void
    {
        $admin = User::factory()->admin()->create();
        $tl = User::factory()->bottomTl()->create();
        $house = House::factory()->create(['is_active' => true]);
        $product = Product::factory()->create();
        $variant = ProductVariant::factory()->create(['product_id' => $product->id]);
        $colour = ProductVariantColour::factory()->create(['product_variant_id' => $variant->id]);
        $receipt = Receipt::factory()->create(['house_id' => $house->id, 'created_by' => $tl->id]);
        $slip = Slip::factory()->create([
            'receipt_id' => $receipt->id,
            'house_id' => $house->id,
            'product_id' => $product->id,
            'product_variant_id' => $variant->id,
            'colour_id' => $colour->id,
            'net_weight' => 100.0,
            'created_by' => $tl->id,
            'status' => SlipStatus::Pending,
        ]);

        // Allow only approve_part
        $this->setRolePermission(UserRole::Admin, PermissionKey::ApproveSlips, false);
        $this->setRolePermission(UserRole::Admin, PermissionKey::ApprovePart, true);

        $this->actingAs($admin)
            ->get("/approvals/slips/{$slip->id}")
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('slip.can_approve_full', false)
                ->where('slip.can_reject', false)
                ->where('slip.can_approve_part', true)
            );

        // Full approve and reject forbidden; semi-approve & resolve_held allowed
        $this->actingAs($admin)->post("/approvals/slips/{$slip->id}/decide", ['action' => 'approve'])->assertForbidden();
        $this->actingAs($admin)->post("/approvals/slips/{$slip->id}/decide", ['action' => 'reject', 'reason' => 'Bad'])->assertForbidden();
        $this->actingAs($admin)->post("/approvals/slips/{$slip->id}/decide", [
            'action' => 'semi_approve',
            'mode' => 'half',
        ])->assertRedirect();
        $this->actingAs($admin)->post("/approvals/slips/{$slip->id}/decide", [
            'action' => 'resolve_held',
            'approve_weight' => 50,
            'reject_weight' => 0,
        ])->assertRedirect();
    }

    public function test_every_section_route_enforces_its_panel_and_action_permissions(): void
    {
        $admin = User::factory()->admin()->create([
            'login_id' => 'scoped.admin',
            'password' => Hash::make('secret123'),
        ]);
        House::factory()->create(['is_active' => true]);

        // Turn off ALL permissions for Admin
        foreach (PermissionKey::cases() as $key) {
            $this->setRolePermission(UserRole::Admin, $key, false);
        }

        // Login falls back cleanly to /no-access
        $this->post('/login', [
            'login_id' => 'scoped.admin',
            'password' => 'secret123',
        ])->assertRedirect(route('no-access'));

        $this->actingAs($admin)->get('/no-access')->assertOk();

        // Every unpermitted web GET route redirects cleanly to dashboard (/no-access) with an error message
        foreach ([
            '/',
            '/approvals',
            '/stock/receipts',
            '/stock/raw',
            '/stock/history',
            '/stock/mix-batches',
            '/stock/transfers',
            '/masters/products',
            '/masters/products/create',
            '/masters/products/import',
            '/masters/parties',
            '/masters/delivery-persons',
            '/people/users',
            '/people/permissions',
            '/people/houses',
            '/people/departments',
            '/history',
        ] as $uri) {
            $this->actingAs($admin)
                ->get($uri)
                ->assertRedirect(route('no-access'))
                ->assertSessionHas('error');
        }

        // Granting individual view permissions unlocks only those specific panels
        $this->setRolePermission(UserRole::Admin, PermissionKey::SeeReceipts, true);
        $this->actingAs($admin)->get('/stock/receipts')->assertOk();
        $this->actingAs($admin)->get('/stock/mix-batches')->assertRedirect(route('stock.receipts'))->assertSessionHas('error');

        $this->setRolePermission(UserRole::Admin, PermissionKey::SeeProducts, true);
        $this->actingAs($admin)
            ->get('/masters/products')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('canManage', false)
                ->where('canImport', false)
            );
        $this->actingAs($admin)->get('/masters/products/create')->assertRedirect(route('stock.receipts'))->assertSessionHas('error');
        $this->actingAs($admin)->post('/masters/products', [])->assertForbidden();

        $this->setRolePermission(UserRole::Admin, PermissionKey::SeeAuditLogs, true);
        $this->actingAs($admin)->get('/history')->assertOk();
    }

    public function test_admin_granted_manage_users_can_manage_non_super_admins_but_cannot_touch_super_admin(): void
    {
        $superAdmin = User::factory()->superAdmin()->create();
        $admin = User::factory()->admin()->create();
        $tl = User::factory()->bottomTl()->create();

        $this->setRolePermission(UserRole::Admin, PermissionKey::ManageUsers, true);

        $this->actingAs($admin)
            ->get('/people/users')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('canManage', true));

        // Can reset TL password & deactivate TL
        $this->actingAs($admin)
            ->post("/people/users/{$tl->id}/reset-password", ['password' => 'NewPass123'])
            ->assertRedirect();
        $this->actingAs($admin)
            ->patch("/people/users/{$tl->id}/status", ['is_active' => false])
            ->assertRedirect();

        // Cannot mutate or reset SuperAdmin, and cannot promote TL to SuperAdmin
        $this->actingAs($admin)->get("/people/users/{$superAdmin->id}/edit")->assertForbidden();
        $this->actingAs($admin)->post("/people/users/{$superAdmin->id}/reset-password", ['password' => 'Hacked123'])->assertForbidden();
        $this->actingAs($admin)->patch("/people/users/{$superAdmin->id}/status", ['is_active' => false])->assertForbidden();
        $this->actingAs($admin)->delete("/people/users/{$superAdmin->id}")->assertForbidden();
        $this->actingAs($admin)->put("/people/users/{$tl->id}", [
            'name' => $tl->name,
            'login_id' => $tl->login_id,
            'role' => UserRole::SuperAdmin->value,
            'is_active' => true,
        ])->assertForbidden();
    }

    public function test_house_override_hides_approvals_when_restricted_house_is_selected(): void
    {
        $admin = User::factory()->admin()->create();
        $house1 = House::factory()->create(['is_active' => true]);
        $house2 = House::factory()->create(['is_active' => true]);

        $approveSlips = Permission::query()->where('key', PermissionKey::ApproveSlips->value)->firstOrFail();
        $approvePart = Permission::query()->where('key', PermissionKey::ApprovePart->value)->firstOrFail();

        HousePermissionOverride::query()->create([
            'house_id' => $house2->id,
            'role' => UserRole::Admin->value,
            'permission_id' => $approveSlips->id,
            'allowed' => false,
        ]);
        HousePermissionOverride::query()->create([
            'house_id' => $house2->id,
            'role' => UserRole::Admin->value,
            'permission_id' => $approvePart->id,
            'allowed' => false,
        ]);
        app(PermissionService::class)->invalidateRbacCache();

        // With All houses -> still allowed via House 1
        $this->actingAs($admin)->get('/approvals')->assertOk();

        // Switch house filter to House 2 -> approvals redirects back to dashboard with message & permission map false
        $this->actingAs($admin)
            ->withSession(['selected_house_id' => $house2->id])
            ->get('/approvals')
            ->assertRedirect(route('home'))
            ->assertSessionHas('error');

        // Changing house filter while on /approvals flows cleanly back to Home with error toast
        $this->actingAs($admin)
            ->from('/approvals')
            ->followingRedirects()
            ->post('/house-filter', ['house_id' => $house2->id])
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Dashboard/Home')
                ->has('notifications', 1)
                ->where('notifications.0.type', 'error')
                ->where('notifications.0.message', 'You do not have permission to access that page.')
            );

        $this->actingAs($admin)
            ->withSession(['selected_house_id' => $house2->id])
            ->get('/')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('auth.user.permissions.approve_slips', false)
                ->where('auth.user.permissions.approve_part', false)
            );

        // Inertia XHR GET request to denied URL also redirects cleanly to Home JSON (never raw 403 modal)
        $inertiaVersion = app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request()) ?? '';
        $this->actingAs($admin)
            ->withSession(['selected_house_id' => $house2->id])
            ->withHeaders(['X-Inertia' => 'true', 'X-Inertia-Version' => $inertiaVersion])
            ->followingRedirects()
            ->get('/approvals')
            ->assertOk()
            ->assertJsonPath('component', 'Dashboard/Home')
            ->assertJsonPath('props.notifications.0.type', 'error')
            ->assertJsonPath('props.notifications.0.message', 'You do not have permission to access that page.');
    }

    public function test_mobile_tl_api_enforces_tl_action_permissions(): void
    {
        $house = House::factory()->create(['is_active' => true]);
        $dept = Department::factory()->create(['code' => 'bottom_floor']);
        $tl = User::factory()->bottomTl()->create(['department_id' => $dept->id]);
        $tl->houses()->attach($house);
        $product = Product::factory()->create(['is_active' => true]);
        $variant = ProductVariant::factory()->create(['product_id' => $product->id, 'is_active' => true]);
        $colour = ProductVariantColour::factory()->create(['product_variant_id' => $variant->id, 'is_active' => true]);

        $this->setRolePermission(UserRole::BottomTl, PermissionKey::WeighReceipts, false);

        $this->actingAs($tl, 'sanctum')
            ->postJson('/api/v1/tl/receipts', [
                'house_id' => $house->id,
                'slips' => [[
                    'product_id' => $product->id,
                    'product_variant_id' => $variant->id,
                    'colour_id' => $colour->id,
                    'gross_weight' => 50,
                    'tare_weight' => 2,
                ]],
            ])
            ->assertForbidden();
    }
}
