<?php

namespace App\Support;

/**
 * Egyptian mobile numbers, one canonical form everywhere: the local 11-digit
 * "01XXXXXXXXX" that users.phone_number stores.
 *
 * Accepts every way people type the same number:
 *   +201026880750, +20 102 688 0750, 00201026880750, 201026880750,
 *   +2001026880750, 01026880750, 1026880750, ٠١٠٢٦٨٨٠٧٥٠, 010-2688-0750
 */
class Phone
{
    /** Canonical Egyptian mobile: 010 / 011 / 012 / 015 + 8 digits. */
    public const PATTERN = '/^01[0125]\d{8}$/';

    /**
     * Normalize to "01XXXXXXXXX". Input that is not an Egyptian mobile comes
     * back as its bare digits so validation can still reject it.
     */
    public static function normalize(?string $phone): string
    {
        $digits = preg_replace('/\D/', '', self::westernDigits((string) $phone));

        // International prefix: 00 20 … / 20 …
        if (str_starts_with($digits, '0020')) {
            $digits = substr($digits, 4);
        } elseif (str_starts_with($digits, '20') && strlen($digits) >= 12) {
            $digits = substr($digits, 2);
        }

        // Country code followed by the trunk zero (+20 010…) or missing it (10…)
        if (strlen($digits) === 10 && preg_match('/^1[0125]/', $digits)) {
            $digits = '0'.$digits;
        }

        return $digits;
    }

    public static function isValid(?string $phone): bool
    {
        return (bool) preg_match(self::PATTERN, self::normalize($phone));
    }

    /**
     * Normalize when it is an Egyptian mobile, otherwise return the value
     * untouched (placeholders like "admin-…" / "deleted-…", foreign numbers).
     */
    public static function normalizeOrKeep(?string $phone): ?string
    {
        if ($phone === null || $phone === '') {
            return $phone;
        }

        return self::isValid($phone) ? self::normalize($phone) : $phone;
    }

    /** International form without "+", as WhatsApp expects: "201026880750". */
    public static function toInternational(?string $phone): string
    {
        $local = self::normalize($phone);

        return preg_match(self::PATTERN, $local) ? '2'.$local : $local;
    }

    /** Arabic-Indic (٠-٩) and Persian (۰-۹) digits to 0-9. */
    private static function westernDigits(string $value): string
    {
        return strtr($value, [
            '٠' => '0', '١' => '1', '٢' => '2', '٣' => '3', '٤' => '4',
            '٥' => '5', '٦' => '6', '٧' => '7', '٨' => '8', '٩' => '9',
            '۰' => '0', '۱' => '1', '۲' => '2', '۳' => '3', '۴' => '4',
            '۵' => '5', '۶' => '6', '۷' => '7', '۸' => '8', '۹' => '9',
        ]);
    }
}
