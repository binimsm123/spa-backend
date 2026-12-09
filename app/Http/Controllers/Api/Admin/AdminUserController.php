<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\RoleAssignmentRequest;
use App\Http\Requests\Profile\UpdateProfileRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Services\AuthService;
use App\Support\AuditLogger;
use App\Support\ApiResponse;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AdminUserController extends Controller
{
    use ApiResponse;

    public function index(Request $request): JsonResponse
    {
        return $this->userList($request);
    }

    public function admins(Request $request): JsonResponse
    {
        return $this->userList($request, 'admins');
    }

    public function destroyAdmin(Request $request, User $user, AuthService $auth): JsonResponse
    {
        $actor = $request->user();
        abort_if($actor->is($user), 409, 'You cannot delete your own admin account.');

        DB::transaction(function () use ($actor, $user, $auth): void {
            $admins = User::role('superadmin')->orderBy('id')->lockForUpdate()->get();
            $target = $admins->find($user->getKey());
            abort_unless($target, 404);
            abort_unless($admins->contains(fn (User $admin) => ! $admin->is($target) && $admin->is_active), 409, 'At least one active platform admin must remain.');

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
            'role' => ['sometimes', 'string', 'in:superadmin,owner,manager,staff,customer'],
            'status' => ['sometimes', 'string', 'in:enabled,disabled'],
            'created_from' => ['sometimes', 'date_format:Y-m-d'],
            'created_to' => ['sometimes', 'date_format:Y-m-d'],
            'signup_from' => ['sometimes', 'string', 'in:web,android,ios'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'page' => ['sometimes', 'integer', 'min:1'],
        ]);
        $perPage = (int) ($filters['per_page'] ?? 20);

        $query = User::query()->with('roles')
            ->when($group === 'customer', fn ($q) => $q->whereHas('roles', fn ($r) => $r->where('name', 'customer')))
            ->when($group === 'admins', fn ($q) => $q->whereHas('roles', fn ($r) => $r->where('name', 'superadmin')))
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

    public function setRoles(RoleAssignmentRequest $request, User $user): JsonResponse
    {
        $before = $user->getRoleNames()->toArray();

        $user->syncRoles($request->validated('roles'));

        AuditLogger::record(
            $request->user(),
            'user.roles_changed',
            'user',
            $user->getKey(),
            ['roles' => $before],
            ['roles' => $user->getRoleNames()->toArray()],
        );

        return $this->resource(UserResource::make($user->refresh()), 'Roles updated.');
    }
}
