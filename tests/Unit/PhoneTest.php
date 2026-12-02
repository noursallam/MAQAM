<?php

namespace Tests\Unit;

use App\Support\Phone;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class PhoneTest extends TestCase
{
    public static function egyptianVariants(): array
    {
        return [
            'local' => ['01026880750'],
            'plus country code' => ['+201026880750'],
            'plus with spaces' => ['+20 102 688 0750'],
            'double zero' => ['00201026880750'],
            'double zero spaced' => ['0020 10 2688 0750'],
            'country code no plus' => ['201026880750'],
            'country code + trunk zero' => ['+2001026880750'],
            'missing leading zero' => ['1026880750'],
            'dashes' => ['010-2688-0750'],
            'brackets' => ['(+20) 1026880750'],
            'arabic digits' => ['٠١٠٢٦٨٨٠٧٥٠'],
            'arabic digits intl' => ['+٢٠١٠٢٦٨٨٠٧٥٠'],
            'persian digits' => ['۰۱۰۲۶۸۸۰۷۵۰'],
            'surrounding whitespace' => ['  01026880750 '],
        ];
    }

    #[DataProvider('egyptianVariants')]
    public function test_every_variant_normalizes_to_local_form(string $input): void
    {
        $this->assertSame('01026880750', Phone::normalize($input));
        $this->assertTrue(Phone::isValid($input));
        $this->assertSame('201026880750', Phone::toInternational($input));
    }

    public function test_all_operators(): void
    {
        foreach (['010', '011', '012', '015'] as $prefix) {
            $this->assertSame($prefix.'12345678', Phone::normalize('+2'.$prefix.'12345678'));
        }
    }

    public function test_invalid_numbers_are_rejected(): void
    {
        foreach (['12345', '01312345678', '0102688075', '010268807501', '', '+966501234567'] as $bad) {
            $this->assertFalse(Phone::isValid($bad), $bad);
        }
    }

    public function test_normalize_or_keep_leaves_non_mobiles_alone(): void
    {
        $this->assertSame('admin-abc123', Phone::normalizeOrKeep('admin-abc123'));
        $this->assertSame('deleted-5-xyz', Phone::normalizeOrKeep('deleted-5-xyz'));
        $this->assertNull(Phone::normalizeOrKeep(null));
        $this->assertSame('01026880750', Phone::normalizeOrKeep('+201026880750'));
    }
}
