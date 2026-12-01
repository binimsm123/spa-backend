<?php

namespace App\Support;

use App\Models\Business;
use App\Models\User;

class BusinessOwnerIdentity
{
    public const DOCUMENT_TYPES = [
        'owner_identity_front' => 'citizenship_front',
        'owner_identity_back' => 'citizenship_back',
        'nid_front' => 'nid',
    ];

    public static function uploadRules(): array
    {
        return array_fill_keys(array_keys(self::DOCUMENT_TYPES), [
            'sometimes', 'required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120',
        ]);
    }

    public static function pullUploads(array &$data): array
    {
        $uploads = [];
        foreach (self::DOCUMENT_TYPES as $field => $key) {
            if (isset($data[$field])) {
                $uploads[$key] = $data[$field];
                unset($data[$field]);
            }
        }

        return $uploads;
    }

    public static function owner(Business $business, bool $lock = false): ?User
    {
        $query = $business->activeOwners()->orderBy('users.id')->limit(2);

        if ($lock) {
            $query->lockForUpdate();
        }

        $owners = $query->get();

        return $owners->count() === 1 ? $owners->first() : null;
    }
}
