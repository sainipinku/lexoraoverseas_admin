<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Auth\PermissionService;
use App\Support\AppMessage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class AuthController extends Controller
{
    public function __construct(
        private readonly PermissionService $permissions,
    ) {}

    public function showLogin(Request $request): Response|RedirectResponse
    {
        if ($request->user()) {
            return $this->redirectAfterLogin($request, $request->user());
        }

        return Inertia::render('Auth/Login');
    }

    public function login(Request $request, AuditLogger $audit): RedirectResponse
    {
        $credentials = $request->validate([
            'login_id' => ['required', 'string', 'max:64'],
            'password' => ['required', 'string'],
        ]);

        /** @var User|null $user */
        $user = User::query()->where('login_id', trim($credentials['login_id']))->first();

        if (! $user || ! Hash::check($credentials['password'], $user->password)) {
            throw ValidationException::withMessages([
                'login_id' => AppMessage::get('auth.invalid_credentials'),
            ]);
        }

        if (! $user->is_active) {
            throw ValidationException::withMessages([
                'login_id' => AppMessage::get('auth.inactive_account'),
            ]);
        }

        if (! $user->isWebUser()) {
            throw ValidationException::withMessages([
                'login_id' => AppMessage::get('auth.tl_mobile_only'),
            ]);
        }

        Auth::login($user);
        $request->session()->regenerate();

        $audit->log(
            actor: $user,
            action: 'web_login',
            recordType: 'user',
            recordId: $user->id,
            recordLabel: $user->login_id,
            summary: sprintf('%s signed in to Lexora Overseas', $user->name),
        );

        return $this->redirectAfterLogin($request, $user);
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }

    public function selectHouse(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'house_id' => ['nullable', 'integer', Rule::exists('houses', 'id')->whereNull('deleted_at')->where('is_active', true)],
        ]);

        if (empty($validated['house_id'])) {
            $request->session()->forget('selected_house_id');
        } else {
            $request->session()->put('selected_house_id', (int) $validated['house_id']);
        }

        return back();
    }

    private function redirectAfterLogin(Request $request, User $user): RedirectResponse
    {
        $selectedHouseId = $request->session()->get('selected_house_id');
        $routeName = $this->permissions->firstAccessibleWebRoute($user, $selectedHouseId ? (int) $selectedHouseId : null);

        return redirect()->route($routeName);
    }
}
