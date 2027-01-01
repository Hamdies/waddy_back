<?php

namespace Modules\PlacesToVisit\Entities;

use App\Models\User;
use Modules\PlacesToVisit\Entities\PlaceZone;
use Modules\PlacesToVisit\Entities\Scopes\SurfaceScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Place extends Model
{
    protected $table = 'places';
    
    protected $guarded = ['id'];

    /** The venue's only credential for its voucher page: never in an API answer. */
    protected $hidden = ['redeem_token'];

    protected $casts = [
        'latitude' => 'decimal:8',
        'longitude' => 'decimal:8',
        'is_active' => 'boolean',
        'is_featured' => 'boolean',
        'opening_hours' => 'array',
    ];

    protected $appends = ['title', 'description'];

    /** Clinics and any other non-Spots place stay out of Spots (PET-05). */
    protected static function booted(): void
    {
        static::addGlobalScope(new SurfaceScope());
    }

    // ==================== Image Accessors ====================

    /**
     * Get full image URL (logo/thumbnail - overrides the raw 'image' column)
     */
    public function getImageAttribute($value): ?string
    {
        if (!$value) {
            return null;
        }
        return asset('storage/places/' . $value);
    }

    /**
     * Get raw image filename (for admin/uploads)
     */
    public function getRawImageAttribute(): ?string
    {
        return $this->attributes['image'] ?? null;
    }

    /**
     * Get full cover image URL
     */
    public function getCoverImageAttribute($value): ?string
    {
        if (!$value) {
            return null;
        }
        return asset('storage/places/' . $value);
    }

    /**
     * Get raw cover image filename (for admin/uploads)
     */
    public function getRawCoverImageAttribute(): ?string
    {
        return $this->attributes['cover_image'] ?? null;
    }

    // ==================== Relationships ====================

    public function category(): BelongsTo
    {
        return $this->belongsTo(PlaceCategory::class, 'category_id');
    }

    public function zone(): BelongsTo
    {
        return $this->belongsTo(PlaceZone::class);
    }

    public function translations(): HasMany
    {
        return $this->hasMany(PlaceTranslation::class);
    }

    public function votes(): HasMany
    {
        return $this->hasMany(PlaceVote::class);
    }

    /**
     * Permanent reviews — no period. See PlaceReview.
     */
    public function reviews(): HasMany
    {
        return $this->hasMany(PlaceReview::class);
    }

    public function offers(): HasMany
    {
        return $this->hasMany(PlaceOffer::class);
    }

    public function images(): HasMany
    {
        return $this->hasMany(PlaceImage::class)->orderBy('sort_order');
    }

    public function favorites(): HasMany
    {
        return $this->hasMany(PlaceFavorite::class);
    }

    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(PlaceTag::class, 'place_tag_pivot', 'place_id', 'tag_id');
    }

    public function prizes(): HasMany
    {
        return $this->hasMany(PlacePrize::class);
    }

    // ==================== Prize Redemption ====================

    /**
     * The venue's bookmarkable redemption page. The token in the path is the
     * only credential the cashier needs — a code entered here can only redeem
     * if it was won at this venue.
     */
    public function getRedeemUrlAttribute(): ?string
    {
        $token = $this->attributes['redeem_token'] ?? null;
        return $token ? url("spots/redeem/{$token}") : null;
    }

    /** Value ceiling for a free item here, falling back to the global default */
    public function getEffectivePrizeValueCapAttribute(): ?float
    {
        $cap = $this->attributes['prize_value_cap'] ?? null;
        return $cap !== null
            ? (float) $cap
            : (float) config('placestovisit.prize.value_cap', 60);
    }

    // ==================== Localization ====================

    public function translation(?string $locale = null): ?PlaceTranslation
    {
        $locale = $locale ?? app()->getLocale();
        return $this->translations->firstWhere('locale', $locale) 
            ?? $this->translations->firstWhere('locale', 'en');
    }

    public function getTitleAttribute(): ?string
    {
        return $this->translation()?->title;
    }

    public function getDescriptionAttribute(): ?string
    {
        return $this->translation()?->description;
    }

    // ==================== Opening Hours ====================

    /**
     * Check if place is currently open based on opening_hours JSON
     */
    public function isOpenNow(): ?bool
    {
        if (!$this->opening_hours) {
            return null; // Unknown
        }

        $dayOfWeek = strtolower(now()->format('l')); // monday, tuesday, etc.
        $currentTime = now()->format('H:i');

        // Yesterday's overnight range (e.g. 20:00–02:00) can spill into today
        $yesterday = strtolower(now()->subDay()->format('l'));
        $yesterdayHours = $this->opening_hours[$yesterday] ?? null;
        if ($yesterdayHours && !($yesterdayHours['closed'] ?? false)) {
            $yOpen = $yesterdayHours['open'] ?? null;
            $yClose = $yesterdayHours['close'] ?? null;
            if ($yOpen && $yClose && $yClose < $yOpen && $currentTime <= $yClose) {
                return true;
            }
        }

        $todayHours = $this->opening_hours[$dayOfWeek] ?? null;

        if (!$todayHours || ($todayHours['closed'] ?? false)) {
            return false;
        }

        $open = $todayHours['open'] ?? null;
        $close = $todayHours['close'] ?? null;

        if (!$open || !$close) {
            return null;
        }

        // Overnight range: open if we're past opening (closing happens tomorrow)
        if ($close < $open) {
            return $currentTime >= $open;
        }

        return $currentTime >= $open && $currentTime <= $close;
    }

    // ==================== Voting Stats ====================

    public function getVotesCountForPeriod(?string $period = null): int
    {
        $period = $period ?? \Modules\PlacesToVisit\Services\RaceClock::period();
        return $this->votes()->where('period', $period)->count();
    }

    /**
     * Lifetime average rating.
     *
     * Deliberately NOT period-scoped. Votes are a weekly race and reset with
     * the round, but a rating is a standing judgement about the place itself:
     * scoping it to the current period wiped every star each Monday and left
     * a long-established spot showing "no rating" for the first days of every
     * week. The $period argument is retained for callers that genuinely want
     * a single round's average.
     */
    public function getAverageRatingForPeriod(?string $period = null): ?float
    {
        return $this->reviews()
            ->notFlagged()
            ->whereNotNull('rating')
            ->avg('rating');
    }

    public function hasUserVoted(int $userId, ?string $period = null): bool
    {
        $period = $period ?? \Modules\PlacesToVisit\Services\RaceClock::period();
        return $this->votes()
            ->where('user_id', $userId)
            ->where('period', $period)
            ->exists();
    }

    public function isUserFavorite(int $userId): bool
    {
        return $this->favorites()->where('user_id', $userId)->exists();
    }

    // ==================== Scopes ====================

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function scopeFeatured($query)
    {
        return $query->where('is_featured', true);
    }

    public function scopeInCategory($query, int $categoryId)
    {
        return $query->where('category_id', $categoryId);
    }

    public function scopeWithCurrentPeriodStats($query, ?string $period = null)
    {
        $period = $period ?? \Modules\PlacesToVisit\Services\RaceClock::period();
        
        // Vote COUNT is the weekly race and stays scoped to the period.
        //
        // Average RATING now comes from the permanent `place_reviews` table,
        // but is still exposed as `votes_avg_rating`: a dozen call sites
        // (leaderboard ordering, trending, winners, favourites, the admin
        // list) read that name, and the alias keeps the rating source a
        // single-file change instead of a rename spread across all of them.
        return $query
            ->withCount(['votes' => fn($q) => $q->where('period', $period)->notFlagged()])
            ->withAvg(
                ['reviews as votes_avg_rating' => fn($q) => $q->where('is_flagged', false)->whereNotNull('rating')],
                'rating'
            );
    }

    /**
     * The race as it counts everywhere: the board, the pushes and the weekly winner.
     * Most votes first, without those the team took out; then the better rating; then the older place.
     */
    public function scopeRaced($query, string $period, int $least = 1)
    {
        return $query->withCurrentPeriodStats($period)
            ->whereHas('votes', fn($q) => $q->where('period', $period)->notFlagged(), '>=', max(1, $least))
            ->orderByDesc('votes_count')
            ->orderByDesc('votes_avg_rating')
            ->orderBy('places.id');
    }

    public function scopeNearby($query, float $lat, float $lng, float $radiusKm = 10)
    {
        // Haversine formula for distance calculation
        $haversine = "(6371 * acos(cos(radians(?)) * cos(radians(places.latitude)) * cos(radians(places.longitude) - radians(?)) + sin(radians(?)) * sin(radians(places.latitude))))";
        
        return $query
            // `places.*`, not `*`: a bare star is only valid first in the
            // select list, and withCount()/withAvg() called before this put
            // their subqueries ahead of it (the pets clinics endpoint 500'd).
            ->selectRaw("places.*, {$haversine} AS distance", [$lat, $lng, $lat])
            ->having('distance', '<', $radiusKm)
            ->orderBy('distance');
    }

    public function scopeWithTags($query, array $tagIds)
    {
        return $query->whereHas('tags', fn($q) => $q->whereIn('place_tags.id', $tagIds));
    }

    public function scopeInZone($query, int $zoneId)
    {
        return $query->where('zone_id', $zoneId);
    }
}
