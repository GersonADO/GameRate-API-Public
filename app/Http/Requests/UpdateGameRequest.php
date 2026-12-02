<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateGameRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'name' => [
                'sometimes',
                'required',
                'string',
                'max:255',
            ],
            'description' => [
                'sometimes',
                'nullable',
                'string',
                'max:65535',
            ],
            'release_date' => [
                'sometimes',
                'nullable',
                'date',
            ],
            'developer' => [
                'sometimes',
                'nullable',
                'string',
                'max:255',
            ],
            'publisher' => [
                'sometimes',
                'nullable',
                'string',
                'max:255',
            ],
            'cover_image' => [
                'sometimes',
                'nullable',
                'image',
                'mimes:jpg,jpeg,png,webp',
                'max:2048',
            ],
            'genres' => [
                'sometimes',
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
