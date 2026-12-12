<?php

namespace App\Services\Media;

use Cloudinary\Cloudinary;
use Illuminate\Http\UploadedFile;

class CloudinaryService
{
    private ?Cloudinary $cloudinary = null;

    public function __construct()
    {
        $url = config('cloudinary.url');
        if (is_string($url) && trim($url) !== '') {
            $this->cloudinary = new Cloudinary($url);
        }
    }

    public function isConfigured(): bool
    {
        return $this->cloudinary !== null;
    }

    /**
     * Upload image to Cloudinary.
     */
    public function uploadImage(
        UploadedFile $file,
        string $folder = 'storytoscene'
    ): array {
        if ($this->cloudinary === null) {
            throw new \RuntimeException('Cloudinary chưa được cấu hình.');
        }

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
     * Upload base64 image data to Cloudinary.
     */
    public function uploadBase64Image(
        string $base64Data,
        string $mimeType = 'image/png',
        string $folder = 'storytoscene/characters'
    ): array {
        if ($this->cloudinary === null) {
            throw new \RuntimeException('Cloudinary chưa được cấu hình.');
        }

        $dataUri = "data:{$mimeType};base64,{$base64Data}";
        $result = $this->cloudinary
            ->uploadApi()
            ->upload($dataUri, [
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
        if ($this->cloudinary === null) {
            return;
        }

        $this->cloudinary
            ->uploadApi()
            ->destroy($publicId, [
                'resource_type' => 'image',
            ]);
    }

    /**
     * Upload audio file (mp3/wav) to Cloudinary.
     * Cloudinary stores audio under resource_type = 'video'.
     */
    public function uploadAudio(
        string $filePath,
        string $folder = 'storytoscene/audios'
    ): array {
        if ($this->cloudinary === null) {
            throw new \RuntimeException('Cloudinary chưa được cấu hình.');
        }

        $result = $this->cloudinary
            ->uploadApi()
            ->upload($filePath, [
                'folder' => $folder,
                'resource_type' => 'video',
            ]);

        return [
            'url' => $result['secure_url'],
            'public_id' => $result['public_id'],
        ];
    }

    /**
     * Delete audio from Cloudinary.
     */
    public function deleteAudio(string $publicId): void
    {
        if ($this->cloudinary === null || trim($publicId) === '') {
            return;
        }

        $this->cloudinary
            ->uploadApi()
            ->destroy($publicId, [
                'resource_type' => 'video',
            ]);
    }

    /**
     * Upload generated MP4 video file to Cloudinary.
     */
    public function uploadVideo(
        string $filePath,
        string $folder = 'storytoscene/videos'
    ): array {
        if ($this->cloudinary === null) {
            throw new \RuntimeException('Cloudinary chưa được cấu hình.');
        }

        $result = $this->cloudinary
            ->uploadApi()
            ->upload($filePath, [
                'folder' => $folder,
                'resource_type' => 'video',
            ]);

        return [
            'url' => $result['secure_url'],
            'public_id' => $result['public_id'],
        ];
    }
}
