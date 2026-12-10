<?php

namespace App\Http\Requests\Auth;

use Illuminate\Foundation\Http\FormRequest;

class RegisterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'mobile_number' => ['required', 'string', 'regex:/^\+9779[0-9]{9}$/D'],
            'delivery_method' => ['sometimes', 'in:sms'],
        ];
    }

    public function messages(): array
    {
        return [
            'mobile_number.regex' => 'A valid Nepali mobile number in E.164 format is required.',
        ];
    }
}
