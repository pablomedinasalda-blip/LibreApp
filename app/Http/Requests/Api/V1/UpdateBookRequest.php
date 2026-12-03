<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateBookRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $book = $this->route('book');

        return [
            'category_id' => ['sometimes', 'required', 'integer', 'exists:categories,id'],
            'author_id' => ['sometimes', 'required', 'integer', 'exists:authors,id'],
            'title' => ['sometimes', 'required', 'string', 'max:191'],
            'isbn' => [
                'sometimes',
                'required',
                'string',
                'max:191',
                Rule::unique('books', 'isbn')->ignore($book?->id),
            ],
            'description' => ['sometimes', 'nullable', 'string'],
            'year' => ['sometimes', 'nullable', 'integer', 'min:1000', 'max:9999'],
            'copies_total' => ['sometimes', 'required', 'integer', 'min:1'],
            'copies_available' => ['sometimes', 'required', 'integer', 'min:0'],
            'cover_image' => ['sometimes', 'nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'active' => ['sometimes', 'boolean'],
        ];
    }
}