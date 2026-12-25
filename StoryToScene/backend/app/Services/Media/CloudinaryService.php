<?php

namespace App\Services\Media;

use Cloudinary\Cloudinary;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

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
     * Trả về disk `public` với kiểu `FilesystemAdapter` tường minh cho IDE & PHPStan.
     */
    public function publicDisk(): FilesystemAdapter
    {
        /** @var FilesystemAdapter $disk */
        $disk = Storage::disk('public');

        return $disk;
    }

    /**
     * Tạo URL công khai từ đường dẫn tương đối trên disk `public`.
     */
    public function publicUrl(string $relativePath): string
    {
        return $this->publicDisk()->url($relativePath);
    }

    public static function imageExtensionFromMime(string $mimeType): string
    {
        return match ($mimeType) {
            'image/jpeg', 'image/jpg' => 'jpg',
            'image/webp' => 'webp',
            default => 'png',
        };
    }

    /**
     * Lưu ảnh base64 xuống disk `public` khi chưa cấu hình Cloudinary.
     *
     * @return array{url: string, public_id: string}
     */
    public function storePublicBase64Image(
        string $relativePathWithoutExt,
        string $base64,
        string $mimeType,
        string $publicIdPrefix = 'local/'
    ): array {
        $ext = self::imageExtensionFromMime($mimeType);
        $relativePath = "{$relativePathWithoutExt}.{$ext}";
        $binary = base64_decode($base64, true);

        return $this->storePublicBytes(
            $relativePath,
            $binary !== false ? $binary : $base64,
            $publicIdPrefix
        );
    }

    /**
     * Lưu dữ liệu nhị phân (ảnh / audio / video / phụ đề) xuống disk `public` và trả URL chuẩn.
     *
     * @return array{url: string, public_id: string}
     */
    public function storePublicBytes(
        string $relativePath,
        string $bytes,
        string $publicIdPrefix = 'local:'
    ): array {
        $this->publicDisk()->put($relativePath, $bytes);

        return [
            'url' => $this->publicUrl($relativePath),
            'public_id' => $publicIdPrefix.$relativePath,
        ];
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
