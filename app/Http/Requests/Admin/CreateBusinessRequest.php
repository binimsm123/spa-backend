<?php

namespace App\Http\Requests\Admin;

use App\Http\Requests\Business\RegisterBusinessRequest;
use App\Models\User;
use App\Support\BusinessOwnerIdentity;
use Illuminate\Support\Arr;

class CreateBusinessRequest extends RegisterBusinessRequest
{
    public function rules(): array
    {
        $ownerProfileFields = ['full_name', 'dob', 'personal_kyc_document'];
        foreach (User::KYC_DOCUMENT_TYPES as $type) {
            $ownerProfileFields[] = 'personal_kyc_document.'.$type;
        }

        return [
            ...Arr::except(parent::rules(), $ownerProfileFields),
            ...BusinessOwnerIdentity::uploadRules(),
            'owner_mobile' => ['required', 'string', 'regex:/^\+[1-9]\d{6,14}$/'],
        ];
    }
}
