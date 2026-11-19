<?php

namespace App\Models;

use App\Enums\RosterStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Roster extends Model
{
    protected $fillable = ['year', 'month', 'status', 'published_at', 'published_by'];

    protected function casts(): array
    {
        return [
            'status' => RosterStatus::class,
            'published_at' => 'datetime',
        ];
    }

    public function entries(): HasMany
    {
        return $this->hasMany(RosterEntry::class);
    }

    public function publisher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'published_by');
    }

    public function isPublished(): bool
    {
        return $this->status === RosterStatus::Published;
    }
}
