<?php

namespace App\Http\Controllers\Api\Admin;

use App\Enums\BookingRequestStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\BusinessStateRequest;
use App\Http\Requests\Admin\CreateBusinessRequest;
use App\Http\Requests\Admin\UpdateBusinessRequest;
use App\Http\Resources\AdminBusinessListResource;
use App\Http\Resources\BusinessResource;
use App\Models\AuditLog;
use App\Models\Business;
use App\Models\BusinessClosure;
use App\Models\BusinessOnboarding;
use App\Models\User;
use App\Services\AuthService;
use App\Services\BusinessOnboardingService;
use App\Services\BusinessService;
use App\Support\ApiResponse;
use App\Support\AuditLogger;
use App\Support\BusinessOwnerIdentity;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AdminBusinessController extends Controller
{
    use ApiResponse;

    public function document(Business $business, string $document): StreamedResponse
    {
        $ownerKey = BusinessOwnerIdentity::DOCUMENT_TYPES[$document] ?? null;
        $path = $ownerKey === null
            ? (in_array($document, Business::KYC_DOCUMENT_TYPES, true) ? ($business->kyc_documents[$document] ?? null) : null)
            : (BusinessOwnerIdentity::owner($business)?->kyc_document[$ownerKey] ?? null);
        abort_unless($path && Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->response($path, $document.'.'.pathinfo($path, PATHINFO_EXTENSION), ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'q' => ['sometimes', 'string', 'max:120'],
            'status' => ['sometimes', 'string', 'in:pending,active,rejected,suspended'],
            'verification' => ['sometimes', 'string', 'in:verified,unverified'],
            'online' => ['sometimes', 'boolean'],
            'created_from' => ['sometimes', 'date_format:Y-m-d'],
            'created_to' => ['sometimes', 'date_format:Y-m-d'],
            'signup_from' => ['sometimes', 'string', 'in:web,android,ios'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'page' => ['sometimes', 'integer', 'min:1'],
        ]);
        $perPage = (int) ($filters['per_page'] ?? 20);

        $onboardingStatus = BusinessOnboarding::query()
            ->select('status')->whereColumn('business_id', 'businesses.id');
        $latestReview = AuditLog::query()->select('action')
            ->where('target_type', 'business')->whereColumn('target_id', 'businesses.id')
            ->whereIn('action', ['business.verify', 'business.reject'])
            ->latest('created_at')->orderByDesc('id')->limit(1);
        $rejected = "businesses.status = ? and coalesce(({$onboardingStatus->toSql()}) = ?, ({$latestReview->toSql()}) = ?, false)";
        $rejectionBindings = ['pending', ...$onboardingStatus->getBindings(), 'rejected', ...$latestReview->getBindings(), 'business.reject'];
        $status = $filters['status'] ?? null;
        $onboardingReason = (clone $onboardingStatus)->select('rejection_reason');
        $reviewReason = (clone $latestReview)->select('reason');
        $suspensionReason = AuditLog::query()
            ->selectRaw('case when action = ? then reason end', ['business.suspend'])
            ->where('target_type', 'business')->whereColumn('target_id', 'businesses.id')
            ->whereIn('action', ['business.suspend', 'business.reactivate', 'business.verify', 'business.reject'])
            ->latest('created_at')->orderByDesc('id')->limit(1);

        $query = Business::query()->select('businesses.*')->with(['locations', 'categories', 'activeOwners:users.id,users.kyc_document,users.email,users.mobile'])
            ->selectSub($suspensionReason, 'suspension_reason')
            ->selectRaw("case when {$rejected} then 1 else 0 end as is_rejected", $rejectionBindings)
            ->selectRaw("case when ({$onboardingStatus->toSql()}) is null then ({$reviewReason->toSql()}) else ({$onboardingReason->toSql()}) end as rejection_reason", [
                ...$onboardingStatus->getBindings(), ...$reviewReason->getBindings(), ...$onboardingReason->getBindings(),
            ])
            ->when($request->user()->can('admin.bookings.manage'), fn ($q) => $q->withCount([
                'bookingRequests as pending_booking_requests_count' => fn ($requests) => $requests->where('status', BookingRequestStatus::Pending->value)->scheduledAfterToday(),
            ]))
            ->when($filters['q'] ?? null, function ($q, $search): void {
                $like = '%'.strtolower($search).'%';
                $q->where(fn ($w) => $w
                    ->whereRaw('LOWER(name) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(slug) LIKE ?', [$like])
                    ->orWhereHas('locations', fn ($locations) => $locations->whereRaw('LOWER(address) LIKE ?', [$like])->orWhereRaw('LOWER(city) LIKE ?', [$like])));
            })
            ->when($status === 'rejected', fn ($q) => $q->whereRaw($rejected, $rejectionBindings))
            ->when($status !== null && $status !== 'rejected', fn ($q) => $q->where('status', $status))
            ->when($status === 'pending', fn ($q) => $q->whereRaw("not ({$rejected})", $rejectionBindings))
            ->when(($filters['verification'] ?? null) === 'verified', fn ($q) => $q->where('is_verified', true))
            ->when(($filters['verification'] ?? null) === 'unverified', fn ($q) => $q->where('is_verified', false))
            ->when(isset($filters['online']), fn ($q) => $q->where('is_online', $filters['online']))
            ->when(isset($filters['created_from']), fn ($q) => $q->whereDate('created_at', '>=', $filters['created_from']))
            ->when(isset($filters['created_to']), fn ($q) => $q->whereDate('created_at', '<=', $filters['created_to']))
            ->when(isset($filters['signup_from']), fn ($q) => $q->where('signup_from', $filters['signup_from']))
            ->orderByDesc('created_at');

        return $this->paginated(AdminBusinessListResource::collection($query->paginate($perPage)));
    }

    public function store(CreateBusinessRequest $request, BusinessService $businesses): JsonResponse
    {
        $data = $request->validated();
        $owner = User::query()->where('mobile', Arr::pull($data, 'owner_mobile'))
            ->where('is_active', true)->first();

        if (! $owner) {
            throw ValidationException::withMessages([
                'owner_mobile' => 'Enter the mobile number of an active user account.',
            ]);
        }

        $ownerDocuments = BusinessOwnerIdentity::pullUploads($data);
        if ($ownerDocuments !== []) {
            $data['personal_kyc_document'] = $ownerDocuments;
        }

        $business = $businesses->register($owner, $data);

        AuditLogger::record($request->user(), 'business.created', 'business', $business->getKey());

        return $this->created([
            ...BusinessResource::make($business)->resolve(),
            'kyc' => $this->kycSummary($business, $owner->refresh()),
        ], 'Business created.');
    }

    public function show(Request $request, Business $business): JsonResponse
    {
        $business->load([
            'locations', 'categories', 'hours', 'closures', 'services.category', 'services.currentPrices', 'services.photos', 'members',
            'services.staffMemberships' => fn ($memberships) => $memberships
                ->where('business_users.business_id', $business->getKey())
                ->where('business_users.is_active', true)
                ->withWhereHas('user', fn ($users) => $users->where('users.is_active', true)),
        ]);

        $data = BusinessResource::make($business)->resolve();
        $data['can_manage_services'] = $request->user()->can('admin.catalog.manage');
        $owner = BusinessOwnerIdentity::owner($business);
        $data['can_upload_owner_identity'] = $owner !== null;
        $data['password_reset_owner_id'] = $owner?->is_active
            && ! $owner->can('admin.dashboard.view')
            && $request->user()->can('admin.users.manage') ? $owner->id : null;
        $data['kyc'] = $this->kycSummary($business, $owner);
        $application = BusinessOnboarding::where('business_id', $business->id)->first();
        if ($application) {
            $data['onboarding'] = $application->summary();
            foreach ($data['onboarding']['documents'] as &$document) {
                $document['view_url'] = route('admin.businesses.onboarding.document', ['business' => $business->id, 'document' => $document['kind']]);
            }
            unset($document);
        }
        $data['members'] = $business->members->map(fn ($u) => [
            'id' => $u->id,
            'display_name' => $u->display_name,
            'mobile_number' => $u->mobile,
            'role' => $u->pivot->role ?? null,
            'is_active' => (bool) ($u->pivot->is_active ?? false),
        ]);

        return $this->success($data);
    }

    public function resetOwnerPassword(Request $request, Business $business, AuthService $auth): JsonResponse
    {
        $data = $request->validate([
            'owner_id' => ['required', 'ulid'],
            'password' => ['required', 'confirmed', 'string', 'min:8', 'regex:/^(?=.*[a-z])(?=.*[A-Z])(?=.*\d)(?=.*[^A-Za-z0-9]).{8,72}$/D'],
        ], ['password.regex' => 'Use up to 72 bytes with uppercase, lowercase, a number, and a symbol.']);

        DB::transaction(function () use ($request, $business, $auth, $data): void {
            $owner = BusinessOwnerIdentity::owner($business, lock: true);
            abort_unless($owner?->id === $data['owner_id'] && $owner->is_active && ! $owner->can('admin.dashboard.view'),
                409, 'The eligible business owner has changed. Reload the business details and try again.');

            $auth->resetPassword($owner, $data['password']);
            $auth->revokeAllSessions($owner);
            AuditLogger::record($request->user(), 'user.password_reset', 'user', $owner->id);
        }, 3);

        return $this->success(null, 'Owner password changed.');
    }

    public function update(UpdateBusinessRequest $request, Business $business, BusinessService $businesses): JsonResponse
    {
        $before = $business->only(['name', 'about', 'phone_number', 'status', 'is_verified', 'is_online']);
        $data = $request->validated();
        $ownerDocuments = BusinessOwnerIdentity::pullUploads($data);
        $updated = $businesses->update($business, $data, adminOverride: true, ownerDocuments: $ownerDocuments);
        AuditLogger::record(
            $request->user(),
            'business.updated',
            'business',
            $updated->getKey(),
            $before,
            $updated->only(['name', 'about', 'phone_number', 'status', 'is_verified', 'is_online']),
        );

        return $this->resource(BusinessResource::make($updated), 'Business updated.');
    }

    public function destroy(Request $request, Business $business, BusinessService $businesses): JsonResponse
    {
        DB::transaction(function () use ($request, $business, $businesses): void {
            $locked = Business::query()->lockForUpdate()->findOrFail($business->getKey());
            abort_unless($businesses->delete($locked), 500, 'Unable to delete business.');

            AuditLogger::record($request->user(), 'business.deleted', 'business', $locked->getKey());
        });

        return $this->success(null, 'Business deleted.');
    }

    public function updateHours(Request $request, Business $business, BusinessService $businesses): JsonResponse
    {
        $data = $request->validate([
            'hours' => ['required', 'array', 'size:7'],
            'hours.*.weekday' => ['required', 'integer', 'between:0,6', 'distinct'],
            'hours.*.is_closed' => ['required', 'boolean'],
            'hours.*.opens_at' => ['required_if:hours.*.is_closed,false,0', 'nullable', 'date_format:H:i'],
            'hours.*.closes_at' => ['required_if:hours.*.is_closed,false,0', 'nullable', 'date_format:H:i', 'after:hours.*.opens_at'],
        ]);

        $businesses->updateHours($business, $data['hours']);

        return $this->success(null, 'Opening hours updated.');
    }

    public function addClosure(Request $request, Business $business, BusinessService $businesses): JsonResponse
    {
        $businesses->addClosures($business, [$this->validateClosure($request)]);

        return $this->success(null, 'Closure added.');
    }

    public function updateClosure(Request $request, Business $business, BusinessClosure $closure): JsonResponse
    {
        $closure->update($this->validateClosure($request));

        return $this->success(null, 'Closure updated.');
    }

    public function removeClosure(Business $business, BusinessClosure $closure, BusinessService $businesses): JsonResponse
    {
        $businesses->deleteClosure($closure);

        return $this->success(null, 'Closure removed.');
    }

    private function validateClosure(Request $request): array
    {
        return $request->validate([
            'starts_on' => ['required', 'date_format:Y-m-d'],
            'ends_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:starts_on'],
            'reason' => ['nullable', 'string', 'max:255'],
        ]);
    }

    private function kycSummary(Business $business, ?User $owner): array
    {
        $summary = $business->kycSummary('admin.businesses.documents.show');
        foreach (BusinessOwnerIdentity::DOCUMENT_TYPES as $field => $key) {
            if (isset($owner?->kyc_document[$key])) {
                $summary['documents'][] = [
                    'type' => $field,
                    'view_url' => route('admin.businesses.documents.show', ['business' => $business->id, 'document' => $field]),
                ];
            }
        }

        return $summary;
    }

    public function changeState(BusinessStateRequest $request, Business $business): JsonResponse
    {
        $data = $request->validated();
        if (in_array($data['action'], ['verify', 'reject'], true)) {
            abort_unless($request->user()->can('admin.businesses.verify'), 403);
            if (BusinessOnboarding::where('business_id', $business->id)->exists()) {
                app(BusinessOnboardingService::class)->review($request->user(), $business, $data['action'], $data['reason'] ?? null);

                return $this->resource(BusinessResource::make($business->refresh()), 'Business updated.');
            }
        }
        $before = $business->only(['status', 'is_verified', 'is_online']);

        match ($data['action']) {
            'verify' => $business->forceFill(['is_verified' => true, 'status' => 'active'])->save(),
            'reject' => $business->forceFill(['is_verified' => false, 'status' => 'pending'])->save(),
            'suspend' => $business->forceFill(['status' => 'suspended', 'is_online' => false])->save(),
            'reactivate' => $business->forceFill(['status' => 'active'])->save(),
            'online' => $business->forceFill(['is_online' => true])->save(),
            'offline' => $business->forceFill(['is_online' => false])->save(),
        };

        AuditLogger::record(
            $request->user(),
            'business.'.$data['action'],
            'business',
            $business->getKey(),
            $before,
            $business->only(['status', 'is_verified', 'is_online']),
            $data['reason'] ?? null,
        );

        return $this->resource(BusinessResource::make($business->refresh()), 'Business updated.');
    }
}
