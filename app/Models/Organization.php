<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Organization extends Model
{
    use HasFactory, SoftDeletes;

    public const STATUS_SUSPENDED = 0;
    public const STATUS_ACTIVE = 1;

    protected $fillable = [
        'owner_id',
        'name',
        'client_type',
        'require_post_approval',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'owner_id' => 'integer',
            'require_post_approval' => 'boolean',
            'status' => 'integer',
        ];
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function members(): HasMany
    {
        return $this->hasMany(User::class, 'organization_id');
    }

    public function accounts(): HasMany
    {
        return $this->hasMany(Account::class, 'organization_id');
    }

    public function scheduledPosts(): HasMany
    {
        return $this->hasMany(ScheduledPost::class, 'organization_id');
    }
}
