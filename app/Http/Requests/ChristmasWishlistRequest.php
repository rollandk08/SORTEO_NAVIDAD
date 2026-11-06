<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;

class ChristmasWishlistRequest extends FormRequest
{
    public function authorize(): bool
    {
        $participant = Auth::guard('participant')->user();

        return Gate::forUser($participant)->allows('update', $participant->giftList);
    }

    protected function prepareForValidation(): void
    {
        $wishes = $this->input('wishes');
        if (is_array($wishes)) {
            $this->merge(['wishes' => array_map(
                static fn (mixed $value): mixed => is_string($value)
                    ? trim(preg_replace('/[\p{Cc}\p{Cf}]/u', ' ', $value) ?? $value)
                    : $value,
                $wishes,
            )]);
        }
    }

    public function rules(): array
    {
        return [
            'wishes' => ['required', 'array', 'list', 'size:5'],
            'wishes.*' => ['nullable', 'string', 'max:150'],
        ];
    }
}
