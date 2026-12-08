<?php

namespace App\Services\Media;

use Cloudinary\Cloudinary;
use Illuminate\Http\UploadedFile;

class CloudinaryService
{
    private Cloudinary $cloudinary;

    public function __construct()
    {
        $this->cloudinary = new Cloudinary(
            config('cloudinary.url')
        );
    }

    /**
     * Upload image to Cloudinary.
     */
    public function uploadImage(
        UploadedFile $file,
        string $folder = 'storytoscene'
    ): array {
        $result = $this->cloudinary
            ->uploadApi()
            ->upload($file->getRealPath(), [
                'folder' => $folder,
                'resource_type' => 'image',
            ]);

        return [
            'url' => $result['secure_url'],
            'public_id' => $result['public_id'],
        ];
    }

    /**
     * Delete image from Cloudinary.
     */
    public function deleteImage(string $publicId): void
    {
        $this->cloudinary
            ->uploadApi()
            ->destroy($publicId, [
                'resource_type' => 'image',
            ]);
    }
}