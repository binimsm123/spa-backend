<?php

namespace App\Http\Controllers\Api\Business;

use App\Enums\NotificationType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Business\InviteStaffRequest;
use App\Http\Requests\Business\UpdateStaffRequest;
use App\Models\Business;
use App\Models\BusinessUser;
use App\Models\User;
use App\Services\NotificationService;
use App\Support\ApiResponse;
use App\Support\StaffAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class BusinessStaffController extends Controller
{
    use ApiResponse;

    public function index(Request $request, Business $business): JsonResponse
    {
        StaffAccess::authorize($request, $business);

        $data = $request->validate([
            'status' => ['sometimes', 'required', 'in:active,inactive'],
            'role' => ['sometimes', 'required', 'in:owner,manager,staff'],
        ]);

        $query = $business->members();

        if (isset($data['status'])) {
            $query->wherePivot('is_active', $data['status'] === 'active');
        }

        if (isset($data['role'])) {
            $query->wherePivot('role', $data['role']);
        }

        $members = $query
            ->withPivot('role', 'is_active')
            ->get()
            ->map(fn (User $user) => $this->staffData($user, $user->pivot->role, (bool) $user->pivot->is_active));

        return $this->success(['items' => $members]);
    }

    public function invite(InviteStaffRequest $request, Business $business): JsonResponse
    {
        StaffAccess::authorize($request, $business, write: true);

        $data = $request->validated();

        $imagePath = null;

        try {
            $staff = DB::transaction(function () use ($data, $business, &$imagePath): User {
                $user = User::query()->where('mobile', $data['mobile_number'])->first();

                if ($user === null) {
                    if (isset($data['image'])) {
                        $imagePath = $data['image']->store('avatars', 'public');

                        if ($imagePath === false) {
                            throw new RuntimeException('Unable to store the uploaded image. Please retry.');
                        }
                    }

                    $user = User::query()->create([
                        'mobile' => $data['mobile_number'],
                        'display_name' => $data['name'] ?? 'Staff member',
                        'job_title' => $data['job_title'] ?? null,
                        'image' => $imagePath,
                        'password' => Hash::make($data['password'] ?? Str::random(24)),
                    ]);
                    $user->assignRole('staff');
                }

                BusinessUser::query()->updateOrCreate(
                    ['business_id' => $business->getKey(), 'user_id' => $user->getKey()],
                    ['role' => $data['role'], 'is_active' => true],
                );

                return $user;
            });
        } catch (Throwable $exception) {
            if (is_string($imagePath)) {
                Storage::disk('public')->delete($imagePath);
            }

            throw $exception;
        }

        app(NotificationService::class)->notify(
            $staff,
            NotificationType::StaffInvite,
            'You have been added to '.$business->name,
            'You were invited as '.$data['role'].'.',
            ['business_id' => $business->getKey()],
        );

        return $this->success($this->staffData($staff, $data['role'], true), 'Staff member added.', 201);
    }

    public function update(UpdateStaffRequest $request, Business $business, User $user): JsonResponse
    {
        StaffAccess::authorize($request, $business, write: true);

        $data = $request->validated();
        $imagePath = null;

        try {
            [$staff, $membership, $oldImage] = DB::transaction(function () use ($data, $business, $user, &$imagePath): array {
                $staff = User::query()->whereKey($user->getKey())->lockForUpdate()->firstOrFail();
                $membership = BusinessUser::query()
                    ->where('business_id', $business->getKey())
                    ->where('user_id', $staff->getKey())
                    ->lockForUpdate()
                    ->firstOrFail();
                $oldImage = $staff->image;

                if (isset($data['name'])) {
                    $staff->display_name = $data['name'];
                }

                if (array_key_exists('job_title', $data)) {
                    $staff->job_title = $data['job_title'];
                }

                if (array_key_exists('image', $data)) {
                    if ($data['image'] !== null) {
                        $imagePath = $data['image']->store('avatars', 'public');

                        if ($imagePath === false) {
                            throw new RuntimeException('Unable to store the uploaded image. Please retry.');
                        }
                    }

                    $staff->image = $imagePath;
                }

                $staff->save();

                if (isset($data['role'])) {
                    $membership->role = $data['role'];
                    $membership->save();
                }

                return [$staff, $membership, $oldImage];
            });
        } catch (Throwable $exception) {
            if (is_string($imagePath)) {
                Storage::disk('public')->delete($imagePath);
            }

            throw $exception;
        }

        if ($oldImage && $oldImage !== $staff->image) {
            Storage::disk('public')->delete($oldImage);
        }

        return $this->success(
            $this->staffData($staff, $membership->role, (bool) $membership->is_active),
            'Staff member updated.',
        );
    }

    public function deactivate(Request $request, Business $business, User $user): JsonResponse
    {
        StaffAccess::authorize($request, $business, write: true);

        BusinessUser::query()
            ->where('business_id', $business->getKey())
            ->where('user_id', $user->getKey())
            ->update(['is_active' => false]);

        return $this->success(null, 'Staff member deactivated.');
    }
    private function staffData(User $user, string $role, bool $active): array
    {
        $avatarUrl = $user->image ? url('storage/'.$user->image) : null;

        return [
            'id' => $user->getKey(),
            'display_name' => $user->display_name,
            'job_title' => $user->job_title,
            'image' => $avatarUrl,
            'avatar_url' => $avatarUrl,
            'mobile_number' => $user->mobile,
            'role' => $role,
            'is_active' => $active,
        ];
    }
}
