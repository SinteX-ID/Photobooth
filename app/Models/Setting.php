<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

class Setting extends Model
{
    protected $table = 'settings';

    protected $primaryKey = 'key';

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    /** @var list<string> */
    protected $fillable = [
        'key',
        'value',
    ];

    public static function cacheKey(string $key): string
    {
        return 'settings.'.$key;
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        $cacheKey = static::cacheKey($key);

        if (Cache::has($cacheKey)) {
            return Cache::get($cacheKey);
        }

        $setting = static::query()->find($key);

        if ($setting === null) {
            return $default;
        }

        Cache::forever($cacheKey, $setting->value);

        return $setting->value;
    }

    public static function put(string $key, mixed $value): void
    {
        $stored = is_bool($value) ? ($value ? '1' : '0') : (is_scalar($value) || $value === null ? $value : json_encode($value));

        static::query()->updateOrCreate(
            ['key' => $key],
            ['value' => $stored === null ? null : (string) $stored],
        );

        Cache::forever(static::cacheKey($key), $stored === null ? null : (string) $stored);
    }

    /**
     * Drop the cached copies of the given keys so the next read comes from the
     * database. Called after the admin settings form saves.
     *
     * @param  list<string>  $keys
     */
    public static function forgetMany(array $keys): void
    {
        foreach ($keys as $key) {
            Cache::forget(static::cacheKey($key));
        }
    }
}
