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
use App\Models\Service;
use App\Services\BusinessService;
use App\Services\NotificationService;
use App\Support\ApiResponse;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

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
