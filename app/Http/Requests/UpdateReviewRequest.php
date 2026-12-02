<?php

namespace App\Http\Requests;

use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class UpdateReviewRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('update', $this->route('review')) ?? false;
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'score' => [
                'sometimes',
                'required',
                'integer',
                'between:1,10',
            ],
            'comment' => [
                'sometimes',
                'nullable',
                'string',
                'max:5000',
            ],
            'user_id' => [
                'missing',
            ],
            'game_id' => [
                'missing',
            ],
        ];
    }

    /**
     * @return array<int, Closure(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if (! $this->hasAny(['score', 'comment'])) {
                    $validator->errors()->add('score', 'At least one of score or comment must be provided.');
                }
            },
        ];
    }
}
