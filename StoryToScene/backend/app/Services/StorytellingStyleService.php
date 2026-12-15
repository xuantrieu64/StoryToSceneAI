<?php

namespace App\Services;

use App\Models\StorytellingStyle;
use App\Services\Media\CloudinaryService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Throwable;

class StorytellingStyleService
{
    public function __construct(private readonly CloudinaryService $cloudinaryService) {}

    public function create(array $data, ?UploadedFile $image = null): StorytellingStyle
    {
        $imageData = null;

        try {
            if ($image) {
                $imageData = $this->cloudinaryService->uploadImage(
                    $image,
                    'storytoscene/storytelling-styles'
                );
            }

            return DB::transaction(fn () => StorytellingStyle::create([
                'name' => $data['name'],
                'image_url' => $imageData['url'] ?? null,
                'image_public_id' => $imageData['public_id'] ?? null,
                'description' => $data['description'] ?? null,
                'narration_prompt' => $data['narration_prompt'],
                'sort_order' => $data['sort_order'] ?? 0,
                'is_active' => $data['is_active'] ?? true,
            ]));
        } catch (Throwable $exception) {
            try {
                $this->cleanupImage($imageData['public_id'] ?? null);
            } catch (Throwable $cleanupException) {
                report($cleanupException);
            }

            throw $exception;
        }
    }

    public function getAll()
    {
        return StorytellingStyle::query()
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();
    }

    public function update(
        StorytellingStyle $storytellingStyle,
        array $data,
        ?UploadedFile $image = null
    ): StorytellingStyle {
        $newImageData = null;
        $oldPublicId = $storytellingStyle->image_public_id;

        try {
            if ($image) {
                $newImageData = $this->cloudinaryService->uploadImage(
                    $image,
                    'storytoscene/storytelling-styles'
                );
            }

            $updatedStyle = DB::transaction(function () use ($storytellingStyle, $data, $newImageData) {
                $fields = array_intersect_key($data, array_flip([
                    'name',
                    'description',
                    'narration_prompt',
                    'sort_order',
                    'is_active',
                ]));

                if ($newImageData !== null) {
                    $fields['image_url'] = $newImageData['url'];
                    $fields['image_public_id'] = $newImageData['public_id'];
                } elseif (! empty($data['remove_image'])) {
                    $fields['image_url'] = null;
                    $fields['image_public_id'] = null;
                }

                $storytellingStyle->update($fields);

                return $storytellingStyle->refresh();
            });
        } catch (Throwable $exception) {
            try {
                $this->cleanupImage($newImageData['public_id'] ?? null);
            } catch (Throwable $cleanupException) {
                report($cleanupException);
            }

            throw $exception;
        }

        if ($newImageData !== null || ! empty($data['remove_image'])) {
            $this->cleanupImage($oldPublicId);
        }

        return $updatedStyle;
    }

    public function delete(StorytellingStyle $storytellingStyle): bool
    {
        $publicId = $storytellingStyle->image_public_id;
        $deleted = DB::transaction(fn () => (bool) $storytellingStyle->delete());

        if ($deleted) {
            $this->cleanupImage($publicId);
        }

        return $deleted;
    }

    private function cleanupImage(?string $publicId): void
    {
        if (! $publicId) {
            return;
        }

        $this->cloudinaryService->deleteImage($publicId);
    }
}
