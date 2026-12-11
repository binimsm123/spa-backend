<?php

namespace App\Http\Requests\Auth;

use App\Support\NepaliMobile;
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
            'mobile_number' => ['required', 'string', 'regex:'.NepaliMobile::PATTERN],
            'delivery_method' => ['sometimes', 'in:sms'],
        ];
    }

    public function messages(): array
    {
        return [
            'mobile_number.regex' => NepaliMobile::MESSAGE,
        ];
    }
}
