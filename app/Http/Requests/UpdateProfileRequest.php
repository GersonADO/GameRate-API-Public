<?php

namespace App\Http\Requests;

use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class UpdateProfileRequest extends FormRequest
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
        return [
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'bio' => ['sometimes', 'nullable', 'string', 'max:250'],
            'user_id' => ['missing'],
            'id' => ['missing'],
            'role' => ['missing'],
            'email' => ['missing'],
            'password' => ['missing'],
            'avatar' => ['missing'],
            'avatar_url' => ['missing'],
        ];
    }

    /**
     * @return array<int, Closure(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if (! $this->hasAny(['name', 'bio'])) {
                    $validator->errors()->add('name', 'At least one of name or bio must be provided.');
                }
            },
        ];
    }
}
