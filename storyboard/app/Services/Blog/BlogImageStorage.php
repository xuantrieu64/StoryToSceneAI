<?php

namespace App\Services\Blog;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Lưu ảnh blog vào disk "public": thu nhỏ về tối đa N px chiều rộng và mã hóa lại sang WebP.
 * Mã hóa lại bằng GD cũng loại bỏ metadata/EXIF và mọi dữ liệu lạ chèn trong file ảnh.
 */
class BlogImageStorage
{
    /**
     * @return array{url: string, width: int, height: int, size: int}
     */
    public function store(UploadedFile $file): array
    {
        return $this->storeFromPath($file->getRealPath(), 'blog/'.now()->format('Y/m'));
    }

    /**
     * @return array{url: string, width: int, height: int, size: int}
     */
    public function storeFromPath(string $path, string $directory, ?string $name = null): array
    {
        $info = @getimagesize($path);
        if (! $info) {
            throw new RuntimeException('Tệp không phải ảnh hợp lệ.');
        }

        $source = match ($info[2]) {
            IMAGETYPE_JPEG => @imagecreatefromjpeg($path),
            IMAGETYPE_PNG => @imagecreatefrompng($path),
            IMAGETYPE_WEBP => @imagecreatefromwebp($path),
            IMAGETYPE_GIF => @imagecreatefromgif($path),
            default => false,
        };
        if (! $source) {
            throw new RuntimeException('Không đọc được ảnh.');
        }

        [$width, $height] = [imagesx($source), imagesy($source)];
        $maxWidth = (int) config('blog.upload_max_width', 1920);

        if ($width > $maxWidth) {
            $newHeight = (int) round($height * $maxWidth / $width);
            $resized = imagecreatetruecolor($maxWidth, $newHeight);
            imagealphablending($resized, false);
            imagesavealpha($resized, true);
            imagecopyresampled($resized, $source, 0, 0, 0, 0, $maxWidth, $newHeight, $width, $height);
            imagedestroy($source);
            $source = $resized;
            [$width, $height] = [$maxWidth, $newHeight];
        } else {
            imagepalettetotruecolor($source);
            imagesavealpha($source, true);
        }

        ob_start();
        imagewebp($source, null, 82);
        $binary = (string) ob_get_clean();
        imagedestroy($source);

        $relative = trim($directory, '/').'/'.($name ?? Str::lower((string) Str::ulid())).'.webp';
        Storage::disk('public')->put($relative, $binary);

        return [
            'url' => '/storage/'.$relative,
            'width' => $width,
            'height' => $height,
            'size' => strlen($binary),
        ];
    }
}
