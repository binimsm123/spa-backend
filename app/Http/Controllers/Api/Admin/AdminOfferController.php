<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UpsertAdminOfferRequest;
use App\Http\Resources\AdminOfferResource;
use App\Models\Business;
use App\Models\Offer;
use App\Models\Service;
use App\Support\ApiException;
use App\Support\ApiResponse;
use App\Support\AuditLogger;
use App\Support\ErrorCode;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\DB;

class AdminOfferController extends Controller
{
    use ApiResponse;

    public function index(Request $request): JsonResponse
    {
        $perPage = min(100, max(1, (int) $request->query('per_page', 20)));

        $query = Offer::query()
            ->withListingDetails()
            ->when($request->query('status'), fn ($q, $s) => $q->where('status', $s))
            ->when($request->query('business_id'), fn ($q, $id) => $q->where('business_id', $id))
            ->orderByDesc('created_at');

        $offers = $query->paginate($perPage);

        return $this->paginated(AdminOfferResource::collection($offers));
    }

    public function services(Business $business): JsonResponse
    {
        return $this->paginated(JsonResource::collection(
            Service::query()->whereBelongsTo($business)->select(['id', 'name'])->orderBy('name')->orderBy('id')->paginate(100),
        ));
    }

    public function store(UpsertAdminOfferRequest $request): JsonResponse
    {
        $data = $request->validated();
        $data['is_platform_sponsored'] = true;
        $data['created_by_user_id'] = $request->user()->getKey();

        $offer = Offer::query()->create($data);

        AuditLogger::record($request->user(), 'offer.created', 'offer', $offer->getKey(), null, $offer->only(['code', 'title', 'discount_type', 'discount_value', 'business_id', 'service_id']));

        return $this->resource(AdminOfferResource::make($offer->refresh()->load(Offer::SUMMARY_RELATIONS)), 'Offer created.', 201);
    }

    public function update(UpsertAdminOfferRequest $request, Offer $offer): JsonResponse
    {
        $auditedFields = ['code', 'title', 'status', 'discount_type', 'discount_value', 'starts_at', 'expires_at', 'service_id'];
        $before = $offer->only($auditedFields);
        $offer->fill($request->validated())->save();

        AuditLogger::record($request->user(), 'offer.updated', 'offer', $offer->getKey(), $before, $offer->only($auditedFields));

        return $this->resource(AdminOfferResource::make($offer->refresh()->load(Offer::SUMMARY_RELATIONS)), 'Offer updated.');
    }

    public function destroy(Request $request, Offer $offer): JsonResponse
    {
        DB::transaction(function () use ($request, $offer): void {
            $record = Offer::query()->whereKey($offer->getKey())->lockForUpdate()->firstOrFail();

            if (! $record->is_platform_sponsored) {
                throw ApiException::conflict(ErrorCode::Conflict, 'Only admin-created offers can be deleted through this endpoint.');
            }

            if (! $record->starts_at->isFuture()) {
                throw ApiException::conflict(ErrorCode::Conflict, 'Only offers with a future start date can be deleted.');
            }

            if ($record->usage_count !== 0 || $record->redemptions()->exists()) {
                throw ApiException::conflict(ErrorCode::Conflict, 'Offers with usage or redemption history cannot be deleted.');
            }

            $before = $record->only(['code', 'title', 'status', 'starts_at', 'expires_at', 'usage_count']);
            $record->delete();

            AuditLogger::record($request->user(), 'offer.deleted', 'offer', $record->getKey(), $before, [
                'deleted_at' => $record->deleted_at->toIso8601String(),
            ]);
        });

        return $this->success(message: 'Offer deleted.');
    }

    public function expire(Request $request, Offer $offer): JsonResponse
    {
        $before = $offer->status?->value;
        $offer->forceFill(['status' => 'expired'])->save();

        AuditLogger::record($request->user(), 'offer.expired', 'offer', $offer->getKey(), ['status' => $before], ['status' => 'expired']);

        return $this->resource(AdminOfferResource::make($offer->refresh()), 'Offer expired.');
    }
}
