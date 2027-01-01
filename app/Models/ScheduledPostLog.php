<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ScheduledPostLog extends Model
{
    public $timestamps = false;

    public const ACTION_DRAFT_CREATED = 'draft_created';
    public const ACTION_SUBMITTED = 'submitted_for_approval';
    public const ACTION_EDITED = 'edited';
    public const ACTION_APPROVED = 'approved';
    public const ACTION_CHANGES_REQUESTED = 'changes_requested';
    public const ACTION_PUBLISHED = 'published';
    public const ACTION_FAILED = 'failed';
    public const ACTION_CANCELLED = 'cancelled';

    protected $fillable = [
        'organization_id',
        'scheduled_post_id',
        'actor_id',
        'action',
        'note',
        'meta',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'meta' => 'array',
            'created_at' => 'datetime',
        ];
    }

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function scheduledPost(): BelongsTo
    {
        return $this->belongsTo(ScheduledPost::class);
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }

    public function getActionLabelAttribute(): string
    {
        return match ($this->action) {
            self::ACTION_DRAFT_CREATED => 'Draft Created',
            self::ACTION_SUBMITTED => 'Submitted for Approval',
            self::ACTION_EDITED => 'Edited',
            self::ACTION_APPROVED => 'Approved',
            self::ACTION_CHANGES_REQUESTED => 'Changes Requested',
            self::ACTION_PUBLISHED => 'Published',
            self::ACTION_FAILED => 'Publish Failed',
            self::ACTION_CANCELLED => 'Cancelled',
            default => ucfirst(str_replace('_', ' ', $this->action)),
        };
    }

    public function getActionColorAttribute(): string
    {
        return match ($this->action) {
            self::ACTION_APPROVED, self::ACTION_PUBLISHED => 'success',
            self::ACTION_SUBMITTED => 'warning',
            self::ACTION_CHANGES_REQUESTED, self::ACTION_FAILED => 'danger',
            self::ACTION_EDITED => 'azure',
            default => 'secondary',
        };
    }
}
