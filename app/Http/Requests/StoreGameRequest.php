<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreGameRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => [
                'required',
                'string',
                'max:255',
            ],
            'description' => [
                'nullable',
                'string',
                'max:65535',
            ],
            'release_date' => [
                'nullable',
                'date',
            ],
            'developer' => [
                'nullable',
                'string',
                'max:255',
            ],
            'publisher' => [
                'nullable',
                'string',
                'max:255',
            ],
            'cover_image' => [
                'nullable',
                'image',
                'mimes:jpg,jpeg,png,webp',
                'max:2048',
            ],
            'genres' => [
                'nullable',
                'array',
            ],
            'genres.*' => [
                'integer',
                'exists:genres,id',
            ],
        ];
    }
}
