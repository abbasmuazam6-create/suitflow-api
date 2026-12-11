<?php

namespace App\Services;

use App\Models\Business;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/**
 * The signed-in business's own details and logo. The logo is kept on the
 * private disk and served through the API, so only people of that business can
 * fetch it.
 */
class BusinessProfileService
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Business $business, array $data): Business
    {
        $business->fill($data)->save();

        return $business;
    }

    public function storeLogo(Business $business, UploadedFile $file): Business
    {
        $this->removeFile($business);

        $path = $file->storeAs('logos', $business->getKey().'-'.bin2hex(random_bytes(4)).'.'.$file->extension(), 'local');

        $business->forceFill(['logo_path' => $path, 'logo_updated_at' => now()])->save();

        return $business;
    }

    public function removeLogo(Business $business): Business
    {
        $this->removeFile($business);
        $business->forceFill(['logo_path' => null, 'logo_updated_at' => now()])->save();

        return $business;
    }

    private function removeFile(Business $business): void
    {
        if ($business->logo_path !== null) {
            Storage::disk('local')->delete($business->logo_path);
        }
    }
}
