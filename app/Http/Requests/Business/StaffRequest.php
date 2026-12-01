<?php

namespace App\Http\Requests\Business;

use App\Models\BusinessUser;
use App\Support\ApiException;
use App\Support\StaffAccess;
use Illuminate\Foundation\Http\FormRequest;

class StaffRequest extends FormRequest
{
    public function authorize(): bool
    {
        StaffAccess::authorize($this, $this->route('business'), write: ! $this->isMethodSafe());
        $this->staffMembership();

        return true;
    }

    public function staffMembership(bool $lock = false): BusinessUser
    {
        $query = $this->route('user')->businessMemberships()->where('business_id', $this->route('business')->getKey());

        if ($lock) {
            $query->lockForUpdate();
        }

        return $query->first() ?? throw ApiException::notFound('Staff user not found in this business.');
    }
}
