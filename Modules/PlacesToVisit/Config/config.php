<?php

return [
    'name' => 'PlacesToVisit',

    // Is Waddy Spots open to customers? Closed until its launch: the app gets
    // no Spots module, nobody can vote, no week is closed and nothing is drawn
    // or pushed. Vouchers won before stay valid. Switched in the admin
    // (Waddy Spots, Rules), which wins over this line.
    'open' => false,

    // The weekly race flips on neighborhood time, independent of app.timezone
    'timezone' => 'Africa/Cairo',

    // ==================== Leaderboard ====================
    
    // Minimum votes required to appear on leaderboard
    // 1 = podium ranks from the very first vote (fresh-app friendly);
    // raise once traffic grows to keep "Best of the Month" meaningful
    'min_votes_for_leaderboard' => 1,
    
    // Number of top places to show
    'leaderboard_limit' => 10,
    
    // Cache duration in minutes
    'leaderboard_cache_minutes' => 60,

    // ==================== Trending ====================

    'trending' => [
        'limit' => 10,
        'cache_minutes' => 30,
        'window_days' => 7, // Days to look back for "recent" votes
    ],

    // ==================== Banners ====================

    'banners' => [
        'max_featured_banners' => 5,
        'default_image_size' => '1920x600',
        'allowed_types' => ['default', 'category', 'place', 'external'],
    ],

    // ==================== XP Rewards ====================

    'xp' => [
        'vote' => 5,              // XP for the weekly vote (1 felt insignificant; deduped weekly so it can't be farmed)
        'review' => 10,           // Additional XP for writing a text review
        'photo_review' => 15,     // Additional XP for adding a photo to review
        'submission_approved' => 25, // XP for an approved place submission
    ],

    // ==================== Voter Prize ====================
    //
    // Random draw from the voters of the week's *overall* winning venue.
    // Voting frequency has zero effect on selection — every voter in the pool
    // has the same chance, which is the line the UI copy must never blur.

    'prize' => [
        'enabled' => true,

        // How many voters win each week (fewer is fine when the pool is small)
        'winners_per_week' => 5,

        // Days the voucher stays alive before it auto-expires. No reissue,
        // no rollover — expiry is what keeps the offer finite for the venue.
        'validity_days' => 7,

        // Default ceiling on the free item ("any drink up to X"). A venue can
        // override this with places.prize_value_cap.
        'value_cap' => 60,
        'currency' => 'EGP',

        // Cooldown before a past winner is eligible again, so prizes spread
        // across the user base instead of pooling on the same regulars.
        'winner_cooldown_days' => 30,
    ],

    // ==================== The draw replay (claw machine) ====================

    'draw' => [
        // How many entrants are stored per draw for the replay screen.
        // Winners are always kept; this caps the *sample of losers* stored
        // alongside them, because a popular venue can draw from thousands of
        // voters and the payload must stay small. The true pool size is
        // recorded separately as `total_entrants`, so the "+N more in the
        // machine" copy still states the real number.
        //
        // The cabinet only ever renders 12 balls, so anything past ~60 buys
        // nothing but bytes.
        'max_entrants' => 60,
    ],

    // ==================== Race pushes ====================

    'race' => [
        // Thursday-evening push goes out where #1 leads #2 by this many votes or fewer
        'final_hours_gap' => 3,
        // Minimum minutes between two lead-change pushes for the same scope
        'lead_push_cooldown_minutes' => 30,
    ],

    // ==================== Moderation ====================

    'report_auto_flag_threshold' => 3, // Number of reports before auto-flagging a review

    // ==================== Submissions ====================

    'submissions' => [
        'max_pending_per_user' => 5, // Max number of pending submissions per user
        'image_max_size' => 2048,    // Max image size in KB
    ],
];
