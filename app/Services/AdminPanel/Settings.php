<?php

namespace App\Services\AdminPanel;

use App\Models\BusinessSetting;
use Illuminate\Support\Facades\Cache;

/** The rules of the Waddy Spots race, kept as config overrides (PlacesToVisitServiceProvider::applyRaceOverrides). Every other setting: SettingsBook. */
class Settings
{
    public const RACE_KEY = 'spots_race_settings';

    /** Race setting => config path under placestovisit. */
    public const RACE = [
        'open' => 'open',
        'prizeEnabled' => 'prize.enabled',
        'winnersPerWeek' => 'prize.winners_per_week',
        'validityDays' => 'prize.validity_days',
        'valueCap' => 'prize.value_cap',
        'cooldownDays' => 'prize.winner_cooldown_days',
        'maxEntrants' => 'draw.max_entrants',
        'minVotes' => 'min_votes_for_leaderboard',
        'leaderboardLimit' => 'leaderboard_limit',
        'finalHoursGap' => 'race.final_hours_gap',
        'leadPushCooldown' => 'race.lead_push_cooldown_minutes',
        'reportThreshold' => 'report_auto_flag_threshold',
        'maxPendingSubs' => 'submissions.max_pending_per_user',
        'xpVote' => 'xp.vote',
        'xpReview' => 'xp.review',
        'xpPhoto' => 'xp.photo_review',
        'xpSubmission' => 'xp.submission_approved',
    ];

    public static function raceValues(): array
    {
        $values = [];
        foreach (self::RACE as $key => $path) {
            $value = config('placestovisit.' . $path);
            $values[$key] = in_array($key, ['open', 'prizeEnabled'], true) ? (bool) $value : $value;
        }
        return $values;
    }

    /** Stored race overrides as config paths, cached for the provider's boot. */
    public static function raceOverrides(): array
    {
        $stored = Cache::remember(self::RACE_KEY, 3600, fn () => json_decode((string) BusinessSetting::where('key', self::RACE_KEY)->value('value'), true) ?: []);
        $out = [];
        foreach ($stored as $key => $value) {
            if (isset(self::RACE[$key])) {
                $out['placestovisit.' . self::RACE[$key]] = $value;
            }
        }
        return $out;
    }
}
