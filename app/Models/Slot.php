<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Slot extends Model
{
    use HasFactory;
    
    protected $fillable = [
        'name',
        'capacity',
        'remaining_capacity',
        'start_time',
        'end_time',
    ];

    protected $casts = [
        'start_time' => 'datetime',
        'end_time' => 'datetime',
    ];

    public function holds(): HasMany
    {
        return $this->hasMany(Hold::class);
    }

    public function isAvailable(): bool
    {
        return $this->remaining_capacity > 0;
    }
}
