<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Department;
use App\Models\House;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Cache\StockDeskCacheService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class DepartmentController extends Controller
{
    public function index(): Response
    {
        $departments = Department::query()
            ->withCount('users as tls_count')
            ->orderBy('id')
            ->get();

        $teamLeaders = User::query()
            ->whereIn('role', ['bottom_tl', 'top_tl', 'mid_tl'])
            ->with(['department:id,name', 'houses:id,name'])
            ->orderBy('name')
            ->get()
            ->map(fn (User $tl) => [
                'id' => $tl->id,
                'name' => $tl->name,
                'login_id' => $tl->login_id,
                'department_id' => $tl->department_id,
                'department_name' => $tl->department?->name ?? 'Unassigned',
                'house_ids' => $tl->houses->pluck('id')->values()->all(),
                'houses_label' => $tl->houses->pluck('name')->join(', ') ?: 'None',
            ]);

        return Inertia::render('Admin/Departments', [
            'departments' => $departments,
            'teamLeaders' => $teamLeaders,
            'houses' => House::query()->where('is_active', true)->orderBy('id')->get(['id', 'name']),
        ]);
    }

    public function store(Request $request, AuditLogger $audit, StockDeskCacheService $cache): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'code' => ['required', 'string', 'max:32', 'unique:departments,code'],
            'description' => ['nullable', 'string', 'max:255'],
        ]);

        $dept = Department::query()->create($validated);
        $cache->invalidate('rbac');
        $audit->log($request->user(), 'created_department', 'department', $dept->id, $dept->name, "{$request->user()->name} created department {$dept->name}");

        return back()->with('success', "Department {$dept->name} created.");
    }

    public function update(Request $request, Department $department, AuditLogger $audit, StockDeskCacheService $cache): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'code' => ['required', 'string', 'max:32', Rule::unique('departments', 'code')->ignore($department->id)],
            'description' => ['nullable', 'string', 'max:255'],
        ]);

        $department->update($validated);
        $cache->invalidate('rbac');
        $audit->log($request->user(), 'updated_department', 'department', $department->id, $department->name, "{$request->user()->name} updated department {$department->name}");

        return back()->with('success', "Department {$department->name} updated.");
    }

    public function updateTlLinks(Request $request, User $user, AuditLogger $audit, StockDeskCacheService $cache): RedirectResponse
    {
        if (! $user->role->isTeamLeader()) {
            return back()->withErrors([
                'user' => 'Department and house links can only be assigned to Team Leaders.',
            ]);
        }

        $validated = $request->validate([
            'department_id' => ['required', 'integer', 'exists:departments,id'],
            'house_ids' => ['array'],
            'house_ids.*' => ['integer', 'exists:houses,id'],
        ]);

        $user->update(['department_id' => $validated['department_id']]);
        $user->houses()->sync($validated['house_ids'] ?? []);
        $cache->invalidate('rbac');

        $audit->log(
            actor: $request->user(),
            action: 'updated_tl_links',
            recordType: 'user',
            recordId: $user->id,
            recordLabel: $user->login_id,
            summary: sprintf('%s updated department & house links for %s', $request->user()->name, $user->name),
        );

        return back()->with('success', "Links updated for {$user->name}.");
    }
}
