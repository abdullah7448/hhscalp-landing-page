<?php

namespace Tests\Unit;

use App\Services\Meta\UserData;
use App\Support\Phone;
use PHPUnit\Framework\TestCase;

class UserDataTest extends TestCase
{
    public function test_phone_normalization(): void
    {
        $this->assertSame('01712345678', Phone::normalize('+880 1712-345678'));
        $this->assertSame('01712345678', Phone::normalize('০১৭১২৩৪৫৬৭৮'));
        $this->assertSame('01712345678', Phone::normalize('8801712345678'));
        $this->assertSame('01712345678', Phone::normalize('1712345678'));
        $this->assertNull(Phone::normalize('01212345678'));
        $this->assertNull(Phone::normalize('12345'));
        $this->assertSame('8801712345678', Phone::toMeta('01712345678'));
    }

    public function test_pii_is_normalized_and_hashed_once(): void
    {
        $u = UserData::build([
            'name' => '  Md. Rahim   UDDIN ',
            'phone' => '01712-345678',
            'country' => 'BD',
            'external_id' => 'ABC-123',
        ]);

        $this->assertSame([hash('sha256', '8801712345678')], $u['ph']);
        $this->assertSame([hash('sha256', 'rahim')], $u['fn']);   // "md" honorific dropped
        $this->assertSame([hash('sha256', 'uddin')], $u['ln']);
        $this->assertSame([hash('sha256', 'bd')], $u['country']);
        $this->assertSame([hash('sha256', 'abc-123')], $u['external_id']);
    }

    public function test_bengali_name_normalization(): void
    {
        [$fn, $ln] = UserData::splitName('মোঃ করিম হোসেন');
        $this->assertSame('করিম', $fn);
        $this->assertSame('হোসেন', $ln);
    }

    public function test_browser_identifiers_are_not_hashed_and_invalid_values_dropped(): void
    {
        $u = UserData::build([
            'fbp' => 'fb.1.1700000000000.1234567890',
            'fbc' => 'fb.1.1700000000000.IwAR0abcDEF_123',
            'ip' => '103.4.5.6',
            'user_agent' => 'Mozilla/5.0',
        ]);
        $this->assertSame('fb.1.1700000000000.1234567890', $u['fbp']);
        $this->assertSame('fb.1.1700000000000.IwAR0abcDEF_123', $u['fbc']);
        $this->assertSame('103.4.5.6', $u['client_ip_address']);
        $this->assertSame('Mozilla/5.0', $u['client_user_agent']);

        $bad = UserData::build(['fbp' => 'garbage', 'fbc' => '', 'ip' => 'not-an-ip', 'name' => '', 'phone' => '123', 'email' => 'nope']);
        $this->assertSame([], $bad, 'invalid or empty values must be omitted, never sent as empty strings');
    }
}
