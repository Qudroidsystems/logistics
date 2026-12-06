<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/** Which language to speak to someone: the website, API messages and notifications. English and French so far. */
class Locale
{
    public const NAMES = ['en' => 'English', 'fr' => 'Français'];

    private static array $users = [];

    /** @return string[] languages this install offers, default first */
    public static function supported(): array
    {
        return (array) config('region.languages', ['en']) ?: ['en'];
    }

    public static function default(): string
    {
        return self::supported()[0];
    }

    public static function multi(): bool
    {
        return count(self::supported()) > 1;
    }

    /** A supported language from a code like "fr", "fr-CA" or "FR_ca"; null if not offered. */
    public static function normalise(?string $code): ?string
    {
        $c = strtolower(substr(str_replace('_', '-', trim((string) $code)), 0, 2));

        return in_array($c, self::supported(), true) ? $c : null;
    }

    /** Best match from an Accept-Language header, in the order of the client's preference (q values). */
    public static function fromHeader(?string $header): ?string
    {
        $tags = [];
        foreach (explode(',', (string) $header) as $i => $part) {
            [$tag, $q] = array_pad(explode(';q=', trim($part)), 2, '1');
            if ($tag !== '') {
                $tags[] = [$tag, (float) $q, $i];
            }
        }
        usort($tags, fn ($a, $b) => [$b[1], $a[2]] <=> [$a[1], $b[2]]);
        foreach ($tags as [$tag]) {
            if ($l = self::normalise($tag)) {
                return $l;
            }
        }

        return null;
    }

    /** The language saved on a user's account, or the install default. */
    public static function forUser(int $userId): string
    {
        if (! self::multi()) {
            return self::default();
        }
        if (! array_key_exists($userId, self::$users)) {
            try {
                self::$users[$userId] = self::normalise(DB::table('users')->where('id', $userId)->value('locale'));
            } catch (\Throwable) {
                self::$users[$userId] = null;
            }
        }

        return self::$users[$userId] ?? self::default();
    }

    public static function remember(int $userId, string $locale): void
    {
        self::$users[$userId] = self::normalise($locale);
        DB::table('users')->where('id', $userId)->update(['locale' => self::$users[$userId]]);
    }
}
