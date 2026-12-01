<?php

namespace App\Http\Requests\Admin;

use App\Http\Requests\Business\UpsertBusinessRequest;
use App\Support\BusinessOwnerIdentity;

class UpdateBusinessRequest extends UpsertBusinessRequest
{
    public function rules(): array
    {
        return [...parent::rules(), ...BusinessOwnerIdentity::uploadRules()];
    }
}
