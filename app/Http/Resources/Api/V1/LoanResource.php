<?php

namespace App\Http\Resources\Api\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class LoanResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'book_id' => $this->book_id,
            'user_id' => $this->user_id,
            'status' => $this->status,
            'loan_date' => $this->loan_date,
            'due_date' => $this->due_date,
            'return_date' => $this->return_date,
            'notes' => $this->notes,

            'book' => $this->whenLoaded('book', function () {
                return [
                    'id' => $this->book->id,
                    'title' => $this->book->title,
                    'isbn' => $this->book->isbn,
                    'category' => $this->book->relationLoaded('category') && $this->book->category ? [
                        'id' => $this->book->category->id,
                        'name' => $this->book->category->name,
                    ] : null,
                    'author' => $this->book->relationLoaded('author') && $this->book->author ? [
                        'id' => $this->book->author->id,
                        'name' => $this->book->author->name,
                    ] : null,
                ];
            }),

            'user' => $this->whenLoaded('user', function () {
                return [
                    'id' => $this->user->id,
                    'name' => $this->user->name,
                    'role' => $this->user->role,
                ];
            }),

            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}