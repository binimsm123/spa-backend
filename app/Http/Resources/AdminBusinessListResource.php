<?php

namespace App\Http\Resources;

use App\Models\Business;
use App\Support\BusinessOwnerIdentity;
use Illuminate\Http\Request;

class AdminBusinessListResource extends BusinessResource
{
    public function toArray(Request $request): array
    {
        $owner = $this->activeOwners->count() === 1 ? $this->activeOwners->first() : null;
        $businessDocuments = $this->kyc_documents ?? [];
        $ownerDocuments = $owner?->kyc_document ?? [];

        $documentsMissing = blank($this->hero_image_path)
            || collect(Business::KYC_DOCUMENT_TYPES)->contains(fn ($type) => blank($businessDocuments[$type] ?? null))
            || collect(BusinessOwnerIdentity::DOCUMENT_TYPES)->contains(fn ($type) => blank($ownerDocuments[$type] ?? null));

        return [
            ...parent::toArray($request),
            'documents_missing' => $documentsMissing,
            'rejection_reason' => $this->is_rejected ? $this->rejection_reason : null,
            'suspension_reason' => $this->status === 'suspended' ? $this->suspension_reason : null,
            'contact_email' => $owner?->email,
            'contact_number' => filled($this->phone_number) ? $this->phone_number : $owner?->mobile,
        ];
    }
}
