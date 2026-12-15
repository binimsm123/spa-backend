<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\RoleAssignmentRequest;
use App\Http\Requests\Profile\UpdateProfileRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Services\AuthService;
use App\Support\ApiResponse;
use App\Support\AuditLogger;
use App\Support\NepaliMobile;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class AdminUserController extends Controller
{
    use ApiResponse;

    private const DELEGATABLE_PERMISSIONS = [
        'admin.users.manage' => 'Customers and user accounts',
        'admin.businesses.manage' => 'Businesses and staff',
        'admin.businesses.verify' => 'Verify or reject businesses',
        'admin.bookings.manage' => 'Bookings and booking calendar',
        'admin.catalog.manage' => 'Catalog and service editing',
        'admin.banners.manage' => 'Home banners',
        'admin.payments.manage' => 'Payments and refunds',
        'admin.reviews.moderate' => 'Review moderation',
        'admin.offers.manage' => 'Offers',
        'admin.rewards.manage' => 'Rewards',
        'admin.reports.view' => 'Reports',
        'admin.audit.view' => 'Audit log',
        'admin.notifications.manage' => 'Notifications',
        'admin.announcements.send' => 'Send announcements',
    ];

    public function roles(): JsonResponse
    {
        $roles = Role::query()->where('guard_name', User::PERMISSION_GUARD)
            ->where('name', 'like', RoleAssignmentRequest::PLATFORM_ROLE_PREFIX.'%')
            ->with('permissions')->orderBy('name')->get();

        return $this->success([
            'roles' => $roles->map(fn (Role $role): array => $this->roleData($role)),
            'permissions' => collect(self::DELEGATABLE_PERMISSIONS)
                ->map(fn (string $label, string $key): array => ['key' => $key, 'label' => $label])
                ->values(),
        ]);
    }

    public function saveRole(Request $request, ?Role $role = null): JsonResponse
    {
        $guard = User::PERMISSION_GUARD;
        if ($role?->exists) {
            abort_unless($role->guard_name === $guard && str_starts_with($role->name, RoleAssignmentRequest::PLATFORM_ROLE_PREFIX), 404);
        } else {
            $role = null;
        }

        $data = $request->validate([
            'name' => [$role ? 'prohibited' : 'required', 'string', 'max:60', 'regex:/\A[a-z0-9]+(?:-[a-z0-9]+)*\z/'],
            'permissions' => ['required', 'array', 'list', 'min:1'],
            'permissions.*' => ['required', 'string', 'distinct', Rule::in(array_keys(self::DELEGATABLE_PERMISSIONS))],
        ]);

        if (in_array('admin.businesses.verify', $data['permissions'], true)
            && ! in_array('admin.businesses.manage', $data['permissions'], true)) {
            throw ValidationException::withMessages(['permissions' => 'Business verification requires business management access.']);
        }

        $creating = $role === null;
        $saved = DB::transaction(function () use ($request, $data, $guard, $role): Role {
            if ($role) {
                $saved = Role::query()->lockForUpdate()->findOrFail($role->getKey());
            } else {
                $name = RoleAssignmentRequest::PLATFORM_ROLE_PREFIX.$data['name'];
                $saved = Role::query()->firstOrCreate(['name' => $name, 'guard_name' => $guard]);
                if (! $saved->wasRecentlyCreated) {
                    throw ValidationException::withMessages(['name' => 'A role with this name already exists.']);
                }
            }

            $before = $saved->permissions->pluck('name')->all();
            $saved->syncPermissions(['admin.dashboard.view', ...$data['permissions']]);
            AuditLogger::record(
                $request->user(), $role ? 'admin.role_updated' : 'admin.role_created', 'role', null,
                ['permissions' => $before], ['role_id' => $saved->getKey(), 'name' => $saved->name, 'permissions' => $data['permissions']],
            );

            return $saved->load('permissions');
        }, 3);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $this->success($this->roleData($saved), 'Role saved.', $creating ? 201 : 200);
    }

    private function roleData(Role $role): array
    {
        return [
            'id' => $role->getKey(),
            'name' => $role->name,
            'permissions' => $role->permissions->pluck('name')->intersect(array_keys(self::DELEGATABLE_PERMISSIONS))->values()->all(),
        ];
    }

    public function storeAdmin(Request $request): JsonResponse
    {
        $data = $request->validate([
            'display_name' => ['required', 'string', 'max:160'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users')],
            'mobile_number' => ['required', 'string', 'regex:'.NepaliMobile::PATTERN],
            'password' => ['required', 'string', 'max:72', Password::min(12)],
            'roles' => ['required', 'array', 'list', 'min:1', 'max:25'],
            'roles.*' => RoleAssignmentRequest::roleNameRules(),
        ]);

        if (User::withTrashed()->whereIn('mobile', NepaliMobile::storedForms($data['mobile_number']))->exists()) {
            throw ValidationException::withMessages(['mobile_number' => 'An account with this mobile number already exists.']);
        }

        $user = DB::transaction(function () use ($request, $data): User {
            $user = User::query()->create([
                'display_name' => $data['display_name'],
                'email' => $data['email'],
                'mobile' => NepaliMobile::canonical($data['mobile_number']),
                'password' => $data['password'],
                'is_active' => true,
                'mobile_verified_at' => now(),
            ]);
            $user->assignRole($data['roles']);
            AuditLogger::record($request->user(), 'admin.user_created', 'user', $user->getKey(), after: ['roles' => $data['roles']]);

            return $user;
        }, 3);

        return $this->resource(UserResource::make($user), 'Admin user created.', 201);
    }

    public function index(Request $request): JsonResponse
    {
        return $this->userList($request);
    }

    public function admins(Request $request): JsonResponse
    {
        $request->validate(['include_accounts' => ['sometimes', 'boolean']]);

        return $this->userList($request, $request->boolean('include_accounts') ? null : 'admins');
    }

    public function destroyAdmin(Request $request, User $user, AuthService $auth): JsonResponse
    {
        $actor = $request->user();
        abort_if($actor->is($user), 409, 'You cannot delete your own admin account.');

        DB::transaction(function () use ($actor, $user, $auth): void {
            $superadmins = User::role('superadmin')->orderBy('id')->lockForUpdate()->get();
            $target = $superadmins->find($user->getKey()) ?? User::query()->lockForUpdate()->findOrFail($user->getKey());
            abort_unless($target->can('admin.dashboard.view'), 404);
            abort_if($target->hasAnyRole(['customer', 'owner', 'manager', 'staff']) || $target->businessMemberships()->exists(), 409, 'Remove the platform roles to preserve this account.');
            if ($superadmins->contains($target)) {
                abort_unless($superadmins->contains(fn (User $admin) => ! $admin->is($target) && $admin->is_active), 409, 'At least one active superadmin must remain.');
            }

            $auth->revokeAllSessions($target);
            $target->delete();

            AuditLogger::record($actor, 'user.deleted', 'user', $target->getKey());
        }, 3);

        return $this->success(null, 'Admin user deleted.');
    }

    public function customers(Request $request): JsonResponse
    {
        return $this->userList($request, 'customer');
    }

    private function userList(Request $request, ?string $group = null): JsonResponse
    {
        $filters = $request->validate([
            'q' => ['sometimes', 'nullable', 'string', 'max:120'],
            'role' => ['sometimes', 'string', Rule::exists(config('permission.table_names.roles'), 'name')->where('guard_name', User::PERMISSION_GUARD)],
            'status' => ['sometimes', 'string', 'in:enabled,disabled'],
            'created_from' => ['sometimes', 'date_format:Y-m-d'],
            'created_to' => ['sometimes', 'date_format:Y-m-d'],
            'signup_from' => ['sometimes', 'string', 'in:web,android,ios'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'page' => ['sometimes', 'integer', 'min:1'],
        ]);
        $perPage = (int) ($filters['per_page'] ?? 20);

        $canManageAdmins = $this->canManageAdmins($request->user());
        $query = User::query()->with('roles')
            ->when(! $canManageAdmins, fn (Builder $query) => $query->withoutPermission('admin.dashboard.view'))
            ->when($group === 'customer', fn ($q) => $q->whereHas('roles', fn ($r) => $r->where('name', 'customer')))
            ->when($group === 'admins', fn (Builder $query) => $query->permission('admin.dashboard.view'))
            ->when(isset($filters['q']), fn (Builder $query) => $this->applyDirectorySearch($query, $filters['q']))
            ->when(isset($filters['role']), fn ($q) => $q->whereHas('roles', fn ($r) => $r->where('name', $filters['role'])))
            ->when(($filters['status'] ?? null) === 'disabled', fn ($q) => $q->where('is_active', false))
            ->when(($filters['status'] ?? null) === 'enabled', fn ($q) => $q->where('is_active', true))
            ->when(isset($filters['created_from']), fn ($q) => $q->whereDate('created_at', '>=', $filters['created_from']))
            ->when(isset($filters['created_to']), fn ($q) => $q->whereDate('created_at', '<=', $filters['created_to']))
            ->when(isset($filters['signup_from']), fn ($q) => $q->where('signup_from', $filters['signup_from']))
            ->orderByDesc('created_at')
            ->orderByDesc('id');

        return $this->paginated(UserResource::collection($query->paginate($perPage)));
    }

    private function applyDirectorySearch(Builder $query, string $term): void
    {
        $term = preg_replace('/\s+/u', ' ', trim($term)) ?? $term;
        if ($term === '') {
            return;
        }

        $like = '%'.strtr(mb_strtolower($term), ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
        $digits = preg_match('/^\+?[0-9 ().-]+$/', $term) ? preg_replace('/\D/', '', $term) : '';
        // Local customer accounts may store the Nepali mobile number without its country code.
        if (preg_match('/^(?:00)?977(9[0-9]{9})$/', $digits, $number)) {
            $digits = $number[1];
        }

        $query->where(function (Builder $matches) use ($like, $digits): void {
            $matches->whereRaw("LOWER(display_name) LIKE ? ESCAPE '!'", [$like])
                ->orWhereRaw("LOWER(mobile) LIKE ? ESCAPE '!'", [$like])
                ->orWhereRaw("LOWER(email) LIKE ? ESCAPE '!'", [$like])
                ->orWhereRaw("LOWER(id) LIKE ? ESCAPE '!'", [$like]);

            if ($digits !== '') {
                $matches->orWhereRaw(
                    "REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(mobile, ' ', ''), '-', ''), '(', ''), ')', ''), '.', ''), '+', '') LIKE ?",
                    ['%'.$digits.'%'],
                );
            }
        });
    }

    public function show(Request $request, User $user): JsonResponse
    {
        abort_if($user->can('admin.dashboard.view') && ! $this->canManageAdmins($request->user()), 404);
        $user->load(['roles', 'businessMemberships.business']);

        $data = UserResource::make($user)->resolve();
        $data['business_memberships'] = $user->businessMemberships->map(fn ($m) => [
            'business_id' => $m->business_id,
            'business_name' => $m->business?->name,
            'role' => $m->role,
            'is_active' => (bool) $m->is_active,
        ]);
        $data['bookings_count'] = $user->bookings()->count();
        $data['reviews_count'] = $user->reviews()->count();

        return $this->success($data);
    }

    public function updateCustomerAvatar(Request $request, User $user): JsonResponse
    {
        abort_unless($user->hasRole('customer'), 404);
        abort_if($user->can('admin.dashboard.view') && ! $this->canManageAdmins($request->user()), 404);

        $data = $request->validate(['avatar' => ['required', ...UpdateProfileRequest::AVATAR_RULES]]);
        $before = $user->only('image');
        $path = $data['avatar']->store('avatars', 'public');
        abort_if($path === false, 500, 'Could not store the customer photo.');

        $user->update(['image' => $path]);
        AuditLogger::record($request->user(), 'user.avatar_updated', 'user', $user->getKey(), $before, $user->only('image'));

        return $this->resource(UserResource::make($user), 'Customer photo updated.');
    }

    public function setEnabled(Request $request, User $user, AuthService $auth): JsonResponse
    {
        $data = $request->validate([
            'is_active' => ['required', 'boolean'],
            'reason' => ['required_if:is_active,false', 'nullable', 'string', 'max:500'],
        ]);

        $user = DB::transaction(function () use ($request, $user, $data, $auth): User {
            $lockedUser = User::query()->lockForUpdate()->findOrFail($user->getKey());
            $actor = $request->user();
            abort_if($actor->is($lockedUser) || $lockedUser->hasRole('superadmin'), 403, 'This account cannot be enabled or disabled here.');
            if ($lockedUser->can('admin.dashboard.view')) {
                abort_unless($this->canManageAdmins($actor), 403);
            }
            $before = $lockedUser->only('is_active');
            $lockedUser->forceFill(['is_active' => (bool) $data['is_active']])->save();

            if (! $lockedUser->is_active) {
                $auth->revokeAllSessions($lockedUser);
            }

            AuditLogger::record(
                $request->user(),
                'user.'.($lockedUser->is_active ? 'enabled' : 'disabled'),
                'user',
                $lockedUser->getKey(),
                $before,
                $lockedUser->only('is_active'),
                $data['reason'] ?? null,
            );

            return $lockedUser;
        }, 3);

        return $this->resource(UserResource::make($user), 'Account updated.');
    }

    private function canManageAdmins(User $user): bool
    {
        return $user->hasRole('superadmin') && $user->can('admin.roles.manage');
    }

    public function setRoles(RoleAssignmentRequest $request, User $user): JsonResponse
    {
        $user = DB::transaction(function () use ($request, $user): User {
            $target = User::query()->lockForUpdate()->findOrFail($user->getKey());
            abort_if($target->hasRole('superadmin') || $request->user()->is($target), 403, 'Superadmin role assignments are protected.');

            $before = $target->getRoleNames();
            $retained = $before->reject(fn (string $role): bool => str_starts_with($role, RoleAssignmentRequest::PLATFORM_ROLE_PREFIX));
            $target->syncRoles($retained->merge($request->validated('roles'))->values()->all());

            AuditLogger::record(
                $request->user(), 'user.roles_changed', 'user', $target->getKey(),
                ['roles' => $before->values()->all()], ['roles' => $target->getRoleNames()->values()->all()],
            );

            return $target;
        }, 3);

        return $this->resource(UserResource::make($user), 'Roles updated.');
    }
}
