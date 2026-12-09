<?php

namespace Tests\Unit;

use App\Support\Phone;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class PhoneTest extends TestCase
{
    public static function valid(): array
    {
        return [
            ['01712345678'], ['০১৭১২৩৪৫৬৭৮'], ['০১৭১২-৩৪৫ ৬৭৮'], ['01712-345678'], ['017 1234 5678'],
            ['+8801712345678'], ['+880 1712-345678'], ['+৮৮০ ১৭১২ ৩৪৫৬৭৮'], ['8801712345678'], ['008801712345678'],
            ['+880 01712345678'], ['1712345678'], [' 01712345678 '],
        ];
    }

    #[DataProvider('valid')]
    public function test_bangla_english_spaces_dashes_and_country_code_are_accepted(string $raw): void
    {
        $this->assertSame('01712345678', Phone::normalize($raw));
    }

    public function test_invalid_numbers_are_rejected(): void
    {
        foreach (['0171234567', '017123456789', '01212345678', '12345', 'abc', ''] as $raw) {
            $this->assertNull(Phone::normalize($raw), $raw);
        }
    }
}
