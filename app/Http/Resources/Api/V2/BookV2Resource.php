<?php

namespace App\Http\Resources\Api\V2;

use App\Models\Book;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * @mixin Book
 */
class BookV2Resource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'type' => 'book',

            'attributes' => [
                'title' => $this->title,
                'isbn' => $this->isbn,
                'publication_year' => $this->year,
                'description' => $this->description,
                'is_active' => $this->active,
            ],

            'relationships' => [
                'author' => [
                    'id' => $this->author->id,
                    'name' => $this->author->name,
                ],
                'category' => [
                    'id' => $this->category->id,
                    'name' => $this->category->name,
                    'slug' => $this->category->slug,
                ],
            ],

            'availability' => [
                'total_copies' => $this->copies_total,
                'available_copies' => $this->copies_available,
                'is_available' => $this->copies_available > 0,
            ],

            'cover' => [
                'path' => $this->cover_image,
                'url' => $this->coverUrl(),
            ],
        ];
    }

    private function coverUrl(): ?string
    {
        $path = $this->cover_image;

        if (!$path) {
            return null;
        }

        if (
            str_starts_with($path, 'http://') ||
            str_starts_with($path, 'https://')
        ) {
            return $path;
        }

        if (!str_starts_with($path, 'portadas/')) {
            return null;
        }

        try {
            return Storage::disk('s3')->temporaryUrl(
                $path,
                now()->addMinutes(60)
            );
        } catch (Throwable $exception) {
            report($exception);

            return null;
        }
    }
}