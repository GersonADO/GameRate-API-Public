<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreReviewRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'score' => [
                'required',
                'integer',
                'between:1,10',
            ],
            'comment' => [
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
}
