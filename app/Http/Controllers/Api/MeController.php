<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Dto\Api\ProfileData;
use App\Http\Requests\Profile\UpdateLocationRequest;
use App\Http\Requests\Profile\UpdateProfileRequest;
use App\Http\Resources\UserResource;
use App\Models\BusinessLocation;
use App\Models\User;
use App\Services\AuthService;
use App\Services\NotificationService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class MeController extends Controller
{
    use ApiResponse;

    public function __construct(
        private readonly NotificationService $notifications,
    ) {}

    public function me(Request $request): JsonResponse
    {
        $user = $request->user();
        $permissions = $user->getAllPermissions()->pluck('name')
            ->filter(fn (string $name): bool => str_starts_with($name, 'admin.'))
            ->reject(fn (string $name): bool => $name === 'admin.roles.manage' && ! $user->hasRole('superadmin'))
            ->sort()->values()->all();

        return $this->success([
            ...(new ProfileData($user))->toArray(),
            'roles' => $user->getRoleNames()->values()->all(),
            'admin_permissions' => $permissions,
        ], 'Profile loaded.')->header('Cache-Control', 'private, no-store');
    }

    public function destroyMe(Request $request, AuthService $auth): JsonResponse
    {
        DB::transaction(function () use ($request, $auth): void {
            $user = User::query()->lockForUpdate()->findOrFail($request->user()->getKey());
            abort_unless($user->hasExactRoles('customer'), 403, 'Only customer accounts can be deleted here.');

            $auth->revokeAllSessions($user);
            $user->delete();
        }, 3);

        return $this->success(null, 'Profile deleted.');
    }

    public function personalDocument(Request $request, string $document): StreamedResponse
    {
        abort_unless(in_array($document, User::KYC_DOCUMENT_TYPES, true), 404);
        $path = $request->user()->kyc_document[$document] ?? null;
        abort_unless($path && Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->response($path, $document.'.'.pathinfo($path, PATHINFO_EXTENSION), [
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function locations(): JsonResponse
    {
        $cities = BusinessLocation::query()
            ->whereHas('business')
            ->whereNotNull('city')
            ->where('city', '!=', '')
            ->distinct()
            ->orderBy('city')
            ->pluck('city');

        return $this->success($cities, 'Cities loaded.');
    }

    public function updateLocation(UpdateLocationRequest $request): JsonResponse
    {
        $user = $request->user();
        $user->fill($request->validated())->save();

        return $this->success((new ProfileData($user->refresh()))->toArray(), 'Address updated.');
    }

    public function updateMe(UpdateProfileRequest $request): JsonResponse
    {
        $user = $request->user();
        $data = $request->validated();

        if ($request->hasFile('avatar')) {
            $path = $request->file('avatar')->store('avatars', 'public');
            abort_if($path === false, 500, 'Could not save the profile photo.');
            $data['image'] = $path;
        }

        if ($data === [] && ! $request->hasFile('avatar')) {
            return $this->resource(UserResource::make($user), 'Nothing to update.');
        }

        // Changing the mobile number starts a new verification flow.
        if (isset($data['mobile']) && $data['mobile'] !== $user->mobile) {
            $user->forceFill(['mobile_verified_at' => null])->save();
        }

        unset($data['mobile'], $data['avatar']);

        $user->fill($data);
        if ($user->isDirty('email')) {
            $user->email_verified_at = null;
        }
        $user->save();

        return $this->success((new ProfileData($user->refresh()))->toArray(), 'Profile updated.');
    }
}
