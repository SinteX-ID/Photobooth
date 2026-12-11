<?php

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Model;
use RuntimeException;

/**
 * Generates a unique, lowercase alphanumeric public code for a model.
 */
trait HasPublicCode
{
    protected static function bootHasPublicCode(): void
    {
        static::creating(function (Model $model): void {
            $column = $model->publicCodeColumn();

            if (! empty($model->{$column})) {
                return;
            }

            $model->{$column} = static::generateUniquePublicCode($column);
        });
    }

    public function publicCodeColumn(): string
    {
        return 'code';
    }

    public static function generateUniquePublicCode(string $column = 'code', int $length = 12): string
    {
        for ($attempt = 0; $attempt < 50; $attempt++) {
            $code = static::randomPublicCode($length);

            if (! static::query()->where($column, $code)->exists()) {
                return $code;
            }
        }

        throw new RuntimeException('Unable to generate a unique public code.');
    }

    protected static function randomPublicCode(int $length): string
    {
        $alphabet = 'abcdefghijklmnopqrstuvwxyz0123456789';
        $max = strlen($alphabet) - 1;
        $code = '';

        for ($i = 0; $i < $length; $i++) {
            $code .= $alphabet[random_int(0, $max)];
        }

        return $code;
    }
}
