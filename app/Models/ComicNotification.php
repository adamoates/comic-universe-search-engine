<?php

namespace App\Models;

use Database\Factories\ComicNotificationFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ComicNotification extends Model
{
    /** @use HasFactory<ComicNotificationFactory> */
    use HasFactory;

    protected $table = 'comic_notifications';

    protected $fillable = [
        'user_id',
        'type',
        'title',
        'message',
        'resource_type',
        'comic_vine_id',
        'release_date',
        'image',
        'read',
    ];

    protected function casts(): array
    {
        return [
            'release_date' => 'date',
            'image' => 'array',
            'read' => 'boolean',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Only the notifications that have not been read yet.
     */
    public function scopeUnread(Builder $query): Builder
    {
        return $query->where('read', false);
    }
}
