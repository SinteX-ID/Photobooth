<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Voucher extends Model
{
    use HasFactory;

    /** @var list<string> */
    protected $fillable = [
        'code',
        'used_at',
        'session_id',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'used_at' => 'datetime',
            'session_id' => 'integer',
        ];
    }

    public function session(): BelongsTo
    {
        return $this->belongsTo(BoothSession::class, 'session_id');
    }
}
