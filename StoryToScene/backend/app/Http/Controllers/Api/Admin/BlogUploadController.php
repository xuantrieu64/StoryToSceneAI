<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Services\Blog\BlogImageStorage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Upload ảnh cho bài viết (thumbnail, ảnh nội dung, ảnh OG). */
class BlogUploadController extends Controller
{
    public function store(Request $request, BlogImageStorage $images): JsonResponse
    {
        $request->validate([
            'image' => [
                'required', 'file', 'image', 'mimes:jpg,jpeg,png,webp,gif',
                'max:'.(int) config('blog.upload_max_kb'),
                'dimensions:min_width=200,min_height=120,max_width=8000,max_height=8000',
            ],
        ], [
            'image.dimensions' => __('Ảnh cần tối thiểu 200×120px và tối đa 8000×8000px.'),
        ], ['image' => __('ảnh')]);

        $stored = $images->store($request->file('image'));

        return response()->json(['data' => $stored], 201);
    }
}
