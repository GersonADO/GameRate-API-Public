<?php

namespace App\Http\Requests;

use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class ProfileAvatarRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return $this->isMethod('POST') ? [
            'avatar' => [
                'bail',
                'required',
                'image',
                'mimes:jpg,jpeg,png,webp',
                'max:2048',
                'dimensions:min_width=1,min_height=1',
            ],
        ] : [];
    }

    /**
     * @return array<int, Closure(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $allowedFields = $this->isMethod('POST') ? ['avatar'] : [];

                foreach (array_diff(array_keys($this->all()), $allowedFields) as $field) {
                    $validator->errors()->add($field, 'The '.$field.' field must be missing.');
                }

                if (! $this->isMethod('POST') || $validator->errors()->isNotEmpty()) {
                    return;
                }

                $contents = $this->file('avatar')->get();

                if ($contents === false || @imagecreatefromstring($contents) === false) {
                    $validator->errors()->add('avatar', 'The avatar must be a valid, decodable image.');
                }
            },
        ];
    }
}
