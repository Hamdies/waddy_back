<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One thing in the community: an announcement, an event or a poll. The rules are in App\Services\Community. */
class CommunityPost extends Model
{
    public const KINDS = ['announcement', 'event', 'poll'];
    public const ASKS = ['none', 'choice', 'rating', 'ideas'];
    public const OUTCOMES = ['none', 'planned', 'done', 'not_now'];
    public const BUTTONS = ['none', 'store', 'link'];

    /** When customers see the result of a choice. only_us: never, it is for the admin. */
    public const RESULTS = ['after_close', 'after_vote', 'only_us'];

    protected $guarded = ['id'];

    protected $attributes = ['is_on' => true, 'pinned' => false, 'ask' => 'none', 'results' => 'after_close', 'outcome' => 'none', 'button' => 'none', 'notify' => true];

    protected $casts = [
        'is_on' => 'boolean', 'pinned' => 'boolean', 'zone_id' => 'integer', 'latitude' => 'float', 'longitude' => 'float',
        'show_from' => 'datetime', 'show_until' => 'datetime', 'starts_at' => 'datetime', 'ends_at' => 'datetime', 'closes_at' => 'datetime', 'outcome_at' => 'datetime',
        'notify' => 'boolean', 'told_new_at' => 'datetime', 'told_result_at' => 'datetime', 'told_start_at' => 'datetime',
    ];

    public function options(): HasMany
    {
        return $this->hasMany(CommunityOption::class)->orderBy('position')->orderBy('id');
    }

    public function votes(): HasMany
    {
        return $this->hasMany(CommunityVote::class);
    }

    public function ideas(): HasMany
    {
        return $this->hasMany(CommunityIdea::class);
    }

    public function interests(): HasMany
    {
        return $this->hasMany(CommunityInterest::class);
    }

    public function zone(): BelongsTo
    {
        return $this->belongsTo(Zone::class);
    }

    /** Switched on and begun: what a customer may open. */
    public function scopeOut(Builder $query): Builder
    {
        return $query->where('is_on', true)->where('show_from', '<=', now());
    }

    /** A text in the language of this request, or in the other one. */
    public function say(string $field): ?string
    {
        [$first, $second] = app()->getLocale() === 'ar' ? ['ar', 'en'] : ['en', 'ar'];

        return $this->{"{$field}_$first"} ?: ($this->{"{$field}_$second"} ?: null);
    }

    public function isOver(): bool
    {
        return $this->show_until->isPast();
    }

    /** Can people still answer? */
    public function isOpen(): bool
    {
        return $this->ask !== 'none' && $this->is_on && !$this->show_from->isFuture() && !$this->isOver() && !$this->closes_at?->isPast();
    }

    /** Do customers ever see numbers? Ratings, ideas and a private choice are for Waddy only. */
    public function hasPublicResult(): bool
    {
        return $this->ask === 'choice' && $this->results !== 'only_us';
    }

    /** running, planned, over or off, for the admin */
    public function state(): string
    {
        return match (true) {
            !$this->is_on => 'off', $this->isOver() => 'over', $this->show_from->isFuture() => 'planned', default => 'running',
        };
    }
}
