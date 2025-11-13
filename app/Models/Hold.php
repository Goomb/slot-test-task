<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Hold extends Model
{
    use HasFactory;
    
    protected $fillable = [
        'slot_id',
        'idempotency_key',
        'status',
        'user_email',
        'expires_at'
    ];

    protected $casts = [
        'expires_at' => 'datetime'
    ];

    public function slot(): BelongsTo
    {
        return $this->belongsTo(Slot::class);
    }

    public function isExpired(): bool
    {
        return $this->expires_at->isPast();
    }

    public function canBeConfirmed(): bool
    {
        return $this->status === 'held' && !$this->isExpired();
    }

    public function canBeCancelled(): bool
    {
        return in_array($this->status, ['held', 'confirmed']);
    }
}
