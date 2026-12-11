<?php

namespace App\Models;

use App\Models\Concerns\HasPublicCode;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BoothSession extends Model
{
    use HasFactory;
    use HasPublicCode;

    /** @var list<string> */
    protected $fillable = [
        'code',
        'photo_path',
        'video_path',
        'video_status',
        'photo_mode',
        'frame_id',
        'device_id',
        'expires_at',
        'photo_downloads',
        'video_downloads',
        'print_count',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'photo_mode' => 'integer',
            'expires_at' => 'datetime',
            'photo_downloads' => 'integer',
            'video_downloads' => 'integer',
            'print_count' => 'integer',
        ];
    }

    public function frame(): BelongsTo
    {
        return $this->belongsTo(Frame::class);
    }

    /** @param Builder<self> $query */
    public function scopeExpired(Builder $query): Builder
    {
        return $query->where('expires_at', '<=', now());
    }
}
