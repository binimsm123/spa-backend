<?php

namespace App\Http\Controllers\Api;

use App\Enums\BookingStatus;
use App\Http\Controllers\Controller;
use App\Http\Dto\Api\CatalogData;
use App\Http\Requests\Catalog\BusinessCatalogRequest;
use App\Http\Resources\BusinessCatalogResource;
use App\Http\Resources\BusinessResource;
use App\Http\Resources\HomeBannerResource;
use App\Models\Business;
use App\Models\HomeBanner;
use App\Models\Offer;
use App\Models\Service;
use App\Services\BusinessService;
use App\Services\NotificationService;
use App\Support\ApiException;
use App\Support\ApiResponse;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class HomeController extends Controller
{
    use ApiResponse;

    public function __construct(
        private readonly BusinessService $businesses,
        private readonly NotificationService $notifications,
    ) {}

    public function home(BusinessCatalogRequest $request): JsonResponse
    {
        $filters = $request->validated();
        $categories = $this->businesses->paginateCategories((int) ($filters['per_page'] ?? 20), $filters);

        return $this->catalogResponse($request, $categories);
    }

    public function newHome(BusinessCatalogRequest $request): JsonResponse
    {
        $loadServices = false;
        if ($request->has('services') && $request->services) {
            $loadServices = true;
        }
        $categories = $this->businesses->categoriesWithBusiness($request->validated(), loadServices: $loadServices);

        return $this->catalogResponse($request, $categories);
    }

    private function catalogResponse(BusinessCatalogRequest $request, LengthAwarePaginator|Collection $categories): JsonResponse
    {
        $banners = HomeBannerResource::collection(HomeBanner::query()->where('is_hidden', false)->latest('id')->get())->resolve($request);

        return $this->success((new CatalogData(
            $request->user(),
            $categories,
            $this->notifications->unreadCount($request->user()),
            $banners,
        ))->toArray(), 'Home catalog loaded.');
    }

    public function bannerDestination(HomeBanner $homeBanner): JsonResponse
    {
        $reference = trim((string) $homeBanner->destination_reference);
        if ($homeBanner->is_hidden || $reference === '') {
            throw ApiException::notFound('This banner destination is unavailable.');
        }

        $byId = Str::isUlid($reference);
        $destination = match ($homeBanner->destination_module) {
            'businesses' => $this->bannerBusiness($reference, $byId),
            'services' => $this->bannerService($reference, $byId),
            'offers' => $this->bannerOffer($reference, $byId),
            default => null,
        };

        if ($destination === null) {
            throw ApiException::notFound('This banner destination is unavailable.');
        }

        return $this->success(['destination_module' => $homeBanner->destination_module, ...$destination]);
    }

    private function bannerBusiness(string $reference, bool $byId): ?array
    {
        $id = Business::query()->where('status', 'active')->where('is_online', true)
            ->where($byId ? 'id' : 'slug', $reference)->value('id');

        return $id ? ['business_id' => $id] : null;
    }

    private function bannerService(string $reference, bool $byId): ?array
    {
        $services = Service::query()->where('status', 'active')->where('is_bookable', true)
            ->whereHas('business', fn (Builder $query) => $query->where('status', 'active')->where('is_online', true))
            ->where($byId ? 'id' : 'slug', $reference)->limit(2)->get(['id', 'business_id']);

        if ($services->count() !== 1) {
            return null;
        }

        $service = $services->first();

        return ['business_id' => $service->business_id, 'service_id' => $service->id];
    }

    private function bannerOffer(string $reference, bool $byId): ?array
    {
        $id = Offer::query()->where('status', '!=', 'paused')
            ->where(fn (Builder $query) => $query->whereNull('business_id')
                ->orWhereHas('business', fn (Builder $business) => $business->where('status', 'active')))
            ->where($byId ? 'id' : 'code', $byId ? $reference : strtoupper($reference))->value('id');

        return $id ? ['offer_id' => $id] : null;
    }

    public function businesses(BusinessCatalogRequest $request): JsonResponse
    {
        $filters = $request->validated();
        $businesses = $this->businesses->paginate((int) ($filters['per_page'] ?? 20), $filters, catalog: true);

        return $this->paginated(BusinessCatalogResource::collection($businesses), 'Catalog loaded.');
    }

    public function businessDetail(Request $request, Business $business): JsonResponse
    {
        $business->load(['locations', 'categories']);
        $business->loadCount('bookings');
        $business->loadSum(['bookings as guests_served' => fn ($query) => $query->where('status', BookingStatus::Completed)], 'people_count');

        if ($business->status !== 'active' || ! $business->is_online) {
            return $this->resource(new BusinessResource($business), 'This business is not currently bookable.');
        }

        $business->load([
            'hours',
            'closures',
            'services' => fn ($q) => $q->where('status', 'active')
                ->with(['category', 'currentPrices', 'photos'])
                ->withExists(['favouritedBy as is_favourite' => fn ($users) => $users->whereKey($request->user()->getKey())]),
            'offers' => fn ($q) => $q->withListingDetails()->where('status', 'active')->where('starts_at', '<=', now())->where('expires_at', '>=', now()),
            'reviews' => fn ($q) => $q->where('is_hidden', false)->with('user')->latest()->limit(10),
        ]);

        $business->services->each(function (Service $service): void {
            $price = $service->currentPrices->first();

            if ($price !== null) {
                $service->price = $price->price_minor;
                $service->currency = $price->currency;
            }
        });

        $overview = [
            'total_reviews' => (int) $business->rating_count,
            'rating_average' => (float) $business->rating_average,
            'services_count' => $business->services->count(),
            'active_offers' => $business->offers->count(),
        ];

        $payload = BusinessResource::make($business)->resolve();
        $payload['overview'] = $overview;

        return $this->success($payload);
    }
}
