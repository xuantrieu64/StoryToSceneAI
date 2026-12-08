<?php

namespace App\Services;

use App\Models\VisualStyle;
use App\Services\Media\CloudinaryService;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Throwable;

class VisualStyleService
{
    public function __construct(private CloudinaryService $cloudinaryService)
    {
    }


    public function create(
        array $data,
        ?UploadedFile $image = null
    ): VisualStyle {
        $imageData = null;

        try {
            // Upload ảnh lên Cloudinary.
            if ($image) {
                $imageData = $this->cloudinaryService->uploadImage(
                    $image,
                    'storytoscene/visual-styles'
                );
            }

            // Lưu dữ liệu vào database.
            return DB::transaction(function () use ($data, $imageData) {
                return VisualStyle::create([
                    'name' => $data['name'],
                    'image_url' => $imageData['url'] ?? null,
                    'image_public_id' => $imageData['public_id'] ?? null,
                    'description' => $data['description'] ?? null,
                    'style_prompt' => $data['style_prompt'],
                    'sort_order' => $data['sort_order'] ?? 0,
                    'is_active' => $data['is_active'] ?? true,
                ]);
            });
        } catch (Throwable $e) {
            // Nếu database thất bại, xóa ảnh đã upload.
            if (!empty($imageData['public_id'])) {
                try {
                    $this->cloudinaryService->deleteImage(
                        $imageData['public_id']
                    );
                } catch (Throwable $deleteException) {
                    report($deleteException);
                }
            }

            throw $e;
        }
    }

    public function getAll()
    {
        return VisualStyle::query()
        ->where('is_active', true)
        ->orderBy('sort_order')
        ->orderBy('id')
        ->get();
    }

    // public function update(VisualStyle $visualStyle, array $data): VisualStyle {
    //     $visualStyle->update($data);
    //     return $visualStyle->fresh();
    // }

    public function update(VisualStyle $visualStyle, array $data): VisualStyle
    {
        $visualStyle->update($data);
        return $visualStyle->refresh();
    }

    // public function delete(VisualStyle $visualStyle): void {
    //     $visualStyle->delete();
    // }

    public function delete(VisualStyle $visualStyle): bool
    {
        return $visualStyle->delete();
    }
}