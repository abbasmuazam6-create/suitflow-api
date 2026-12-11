<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Concerns\ChecksPermissions;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\UpdateBusinessProfileRequest;
use App\Http\Requests\Api\V1\UploadBusinessLogoRequest;
use App\Models\Business;
use App\Services\BusinessProfileService;
use App\Support\Access\Permissions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class BusinessProfileController extends Controller
{
    use ChecksPermissions;

    public function __construct(private readonly BusinessProfileService $service) {}

    public function show(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->business($request)->profile()]);
    }

    public function update(UpdateBusinessProfileRequest $request): JsonResponse
    {
        $business = $this->service->update($this->business($request), $request->validated());

        return response()->json(['data' => $business->profile()]);
    }

    public function logo(Request $request): StreamedResponse
    {
        $business = $this->business($request);
        abort_unless($business->hasLogo() && Storage::disk('local')->exists($business->logo_path), 404);

        return Storage::disk('local')->response($business->logo_path, null, [
            'Cache-Control' => 'private, max-age=86400',
        ]);
    }

    public function storeLogo(UploadBusinessLogoRequest $request): JsonResponse
    {
        $business = $this->service->storeLogo($this->business($request), $request->file('logo'));

        return response()->json(['data' => $business->profile()]);
    }

    public function destroyLogo(Request $request): JsonResponse
    {
        $this->allow($request, Permissions::SETTINGS_MANAGE);

        return response()->json(['data' => $this->service->removeLogo($this->business($request))->profile()]);
    }

    private function business(Request $request): Business
    {
        return Business::query()->findOrFail($request->user()->business_id);
    }
}
