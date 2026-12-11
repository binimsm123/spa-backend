<?php

namespace App\Support;

final class NepaliMobile
{
    public const PATTERN = '/\A(?:\+977)?(9[0-9]{9})\z/';

    public const MESSAGE = 'Enter a 10-digit Nepali mobile number starting with 9, optionally prefixed with +977.';

    public static function local(string $mobile): ?string
    {
        return preg_match(self::PATTERN, $mobile, $matches) === 1 ? $matches[1] : null;
    }

    public static function canonical(string $mobile): string
    {
        $local = self::local($mobile);

        return $local === null ? $mobile : '+977'.$local;
    }

    /** @return list<string> */
    public static function storedForms(string $mobile): array
    {
        $local = self::local($mobile);

        return $local === null ? [$mobile] : [$local, '+977'.$local];
    }
}
