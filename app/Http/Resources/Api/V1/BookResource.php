<?php

namespace App\Http\Resources\Api\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;
use Throwable;

class BookResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'category_id' => $this->category_id,
            'author_id' => $this->author_id,
            'title' => $this->title,
            'isbn' => $this->isbn,
            'description' => $this->description,
            'year' => $this->year,
            'copies_total' => $this->copies_total,
            'copies_available' => $this->copies_available,
            'cover_image' => $this->cover_image,
            'cover_url' => $this->coverUrl(),
            'active' => $this->active,

            'author' => $this->whenLoaded('author', function () {
                return [
                    'id' => $this->author->id,
                    'name' => $this->author->name,
                ];
            }),

            'category' => $this->whenLoaded('category', function () {
                return [
                    'id' => $this->category->id,
                    'name' => $this->category->name,
                    'slug' => $this->category->slug,
                ];
            }),

            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }

    /**
     * URL utilizable de la portada, igual que en el catalogo web:
     * las portadas del bucket privado (portadas/...) se entregan como URL
     * firmada temporal; las URL externas se devuelven tal cual.
     */
    private function coverUrl(): ?string
    {
        $path = $this->cover_image;

        if (!$path) {
            return null;
        }

        if (str_starts_with($path, 'http://') || str_starts_with($path, 'https://')) {
            return $path;
        }

        if (!str_starts_with($path, 'portadas/')) {
            return null;
        }

        try {
            return Storage::disk('s3')->temporaryUrl($path, now()->addMinutes(60));
        } catch (Throwable $exception) {
            report($exception);

            return null;
        }
    }
}
