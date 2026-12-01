<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Crypt;

class PushDevice extends Model
{
    protected $hidden = ['token', 'token_hash'];

    protected function casts(): array
    {
        return ['token' => 'encrypted'];
    }

    public static function register(string $userId, string $token): void
    {
        static::query()->upsert([
            'user_id' => $userId,
            'token_hash' => hash('sha256', $token),
            'token' => Crypt::encryptString($token),
        ], ['token_hash'], ['user_id', 'token']);
    }

    public static function unregister(string $userId, string $token): void
    {
        static::query()->where('user_id', $userId)
            ->where('token_hash', hash('sha256', $token))
            ->delete();
    }
}
