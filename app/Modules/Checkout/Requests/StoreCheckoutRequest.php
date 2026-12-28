<?php

namespace App\Modules\Checkout\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreCheckoutRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $user = $this->user('sanctum');

        if ($user) {
            return [
                'address_uuid' => [
                    'required',
                    'string',
                    'uuid',
                ],
                'notes' => [
                    'nullable',
                    'string',
                    'max:2000',
                ],
            ];
        }

        return [
            'name' => ['required', 'string', 'max:191'],
            'email' => ['required', 'email', 'max:191'],
            'phone' => ['required', 'string', 'max:30'],

            'province_id' => ['required', 'integer', 'exists:provinces,id'],
            'province' => ['required', 'string', 'max:100'],

            'district_id' => ['required', 'integer', 'exists:districts,id'],
            'district' => ['required', 'string', 'max:100'],

            'city' => ['required', 'string', 'max:150'],
            'address' => ['required', 'string', 'max:2000'],

            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }

    public function validatedData(): array
    {
        return $this->validated();
    }
}