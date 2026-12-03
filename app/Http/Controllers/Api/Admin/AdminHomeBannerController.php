<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\HomeBannerResource;
use App\Models\HomeBanner;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

class AdminHomeBannerController extends Controller
{
    use ApiResponse;

    public function index(): JsonResponse
    {
        $banners = HomeBanner::query()->latest('id')->get();

        return $this->success(HomeBannerResource::collection($banners));
    }

    public function show(HomeBanner $homeBanner): JsonResponse
    {
        return $this->resource(new HomeBannerResource($homeBanner));
    }

    public function store(Request $request): JsonResponse
    {
        $banner = $this->save($request);

        return $this->resource(new HomeBannerResource($banner), 'Home banner created.', 201);
    }

    public function update(Request $request, HomeBanner $homeBanner): JsonResponse
    {
        $banner = $this->save($request, $homeBanner);

        return $this->resource(new HomeBannerResource($banner), 'Home banner updated.');
    }

    public function visibility(Request $request, HomeBanner $homeBanner): JsonResponse
    {
        $data = $request->validate(['is_hidden' => ['required', 'boolean']]);
        $banner = DB::transaction(function () use ($homeBanner, $data): HomeBanner {
            $banner = HomeBanner::query()->lockForUpdate()->findOrFail($homeBanner->getKey());
            $banner->is_hidden = $data['is_hidden'];
            $banner->save();

            return $banner;
        });

        return $this->resource(new HomeBannerResource($banner), 'Home banner visibility updated.');
    }

    public function destroy(HomeBanner $homeBanner): JsonResponse
    {
        $path = DB::transaction(function () use ($homeBanner): string {
            $banner = HomeBanner::query()->lockForUpdate()->findOrFail($homeBanner->getKey());
            $banner->delete();

            return $banner->image_path;
        });
        Storage::disk('public')->delete($path);

        return $this->success(null, 'Home banner deleted.');
    }

    private function save(Request $request, ?HomeBanner $existingBanner = null): HomeBanner
    {
        $request->mergeIfMissing(['destination_module' => 'external']);

        $data = $request->validate([
            'image' => [$existingBanner ? 'sometimes' : 'required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'destination_module' => ['required', 'in:external,services,businesses,offers'],
            'destination_reference' => ['required_unless:destination_module,external', 'prohibited_if:destination_module,external', 'nullable', 'string', 'max:255'],
            'redirect_url' => ['required_if:destination_module,external', 'prohibited_unless:destination_module,external', 'nullable', 'url:http,https', 'max:2048'],
        ]);

        $path = isset($data['image']) ? $data['image']->store('home-banners', 'public') : null;
        abort_if($path === false, 500, 'The banner image could not be stored.');

        try {
            [$banner, $previousPath] = DB::transaction(function () use ($existingBanner, $data, $path): array {
                $banner = $existingBanner
                    ? HomeBanner::query()->lockForUpdate()->findOrFail($existingBanner->getKey())
                    : new HomeBanner;
                $previousPath = $banner->image_path;

                $banner->fill([
                    'image_path' => $path ?? $previousPath,
                    'redirect_url' => $data['redirect_url'] ?? null,
                    'destination_module' => $data['destination_module'],
                    'destination_reference' => $data['destination_reference'] ?? null,
                ])->save();

                return [$banner, $previousPath];
            });
        } catch (Throwable $exception) {
            if ($path !== null) {
                Storage::disk('public')->delete($path);
            }

            throw $exception;
        }

        if ($path !== null && $previousPath !== null) {
            Storage::disk('public')->delete($previousPath);
        }

        return $banner;
    }
}
