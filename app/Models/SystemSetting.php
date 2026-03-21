<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Crypt;

class SystemSetting extends Model
{
    protected $fillable = ['key', 'value'];

    /**
     * Keys whose values must be encrypted at rest.
     */
    protected static array $sensitiveKeys = [
        'duo_secret_key',
        'duo_integration_key',
    ];

    public static function isSensitive(string $key): bool
    {
        return in_array($key, static::$sensitiveKeys, true);
    }

    public static function get(string $key, $default = null): ?string
    {
        $value = static::where('key', $key)->value('value') ?? $default;

        if ($value !== null && static::isSensitive($key)) {
            try {
                $value = Crypt::decryptString($value);
            } catch (\Illuminate\Contracts\Encryption\DecryptException) {
                // Value is not yet encrypted (legacy data), return as-is
            }
        }

        return $value;
    }

    public static function set(string $key, ?string $value): void
    {
        if ($value !== null && static::isSensitive($key)) {
            $value = Crypt::encryptString($value);
        }

        static::updateOrCreate(['key' => $key], ['value' => $value]);
    }

    public static function getBool(string $key, bool $default = false): bool
    {
        $val = static::get($key);
        if ($val === null) {
            return $default;
        }
        return filter_var($val, FILTER_VALIDATE_BOOLEAN);
    }
}
