<?php

namespace App\Support;

/**
 * S8: ready answers to a review, in the language it was written in. Fixed
 * texts chosen by the stars and by what the customer mentions; the store
 * reads and changes them before anything is sent.
 */
class ReviewReplies
{
    private const TOPICS = [
        'late' => '/\blate\b|\bslow|\bdelay|took (too )?long|متأخر|متاخر|اتأخر|اتاخر|تأخير|تاخير|بطيء|بطئ/iu',
        'missing' => '/\bmissing\b|\bforgot|not in the (bag|order)|ناقص|ناقصة|نسيتو|نسيوا|مجاش|لم يصل/iu',
        'wrong' => '/\bwrong\b|\bincorrect\b|not what i ordered|غلط|خطأ|مش اللي طلبت|غير ما طلبت/iu',
        'cold' => '/\bcold\b|بارد|باردة|سقع|ساقع/iu',
        'bad' => '/\bexpired\b|\brotten\b|\bspoil|\bbroken\b|\bdamaged\b|\bstale\b|منتهي|بايظ|فاسد|مكسور|تالف|مش طازة|قديم/iu',
        'price' => '/\bexpensive\b|\bpric(e|ey)|\boverpriced\b|غالي|غالية|السعر|الأسعار/iu',
    ];

    /** @return list<string> up to three, the closest first */
    public static function for(int $stars, ?string $comment, ?string $locale = null): array
    {
        $comment = trim((string) $comment);
        $locale = match (true) {
            (bool) preg_match('/\p{Arabic}/u', $comment) => 'ar',
            (bool) preg_match('/[a-z]/i', $comment) => 'en',
            default => $locale ?? app()->getLocale(),
        };
        $keys = $stars >= 4 ? ($comment === '' ? ['thanks_short', 'thanks_back'] : ['thanks_words', 'thanks_short', 'thanks_back'])
            : ($stars === 3 ? ['middle', 'middle_ask'] : ['sorry', 'sorry_ask']);
        if ($stars <= 3) {
            $topics = array_keys(array_filter(self::TOPICS, fn ($words) => preg_match($words, $comment)));
            $keys = [...array_map(fn ($topic) => "about_$topic", array_slice($topics, 0, 2)), ...$keys];
        }

        return array_map(fn ($key) => __("panel.reply_$key", [], $locale), array_slice($keys, 0, 3));
    }
}
