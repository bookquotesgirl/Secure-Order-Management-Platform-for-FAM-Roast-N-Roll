<?php

namespace Tests\Unit;

use App\Services\TotpService;
use PHPUnit\Framework\TestCase;

/** Official RFC 6238 Appendix B vectors (SHA-1, secret "12345678901234567890"). */
class TotpServiceTest extends TestCase
{
    public function test_matches_rfc_6238_test_vectors(): void
    {
        $totp = new TotpService();
        $secret = TotpService::base32Encode('12345678901234567890');

        $vectors = [
            59 => '94287082',
            1111111109 => '07081804',
            1111111111 => '14050471',
            1234567890 => '89005924',
            2000000000 => '69279037',
            20000000000 => '65353130',
        ];

        foreach ($vectors as $timestamp => $eightDigits) {
            $this->assertSame($eightDigits, $totp->code($secret, $timestamp, 8), "8-digit at {$timestamp}");
            $this->assertSame(substr($eightDigits, -6), $totp->code($secret, $timestamp, 6), "6-digit at {$timestamp}");
        }
    }

    public function test_base32_round_trip_and_known_vector(): void
    {
        $this->assertSame('MZXW6YTBOI', TotpService::base32Encode('foobar'));
        $this->assertSame('foobar', TotpService::base32Decode('MZXW6YTBOI'));

        $secret = (new TotpService())->generateSecret();
        $this->assertSame(32, strlen($secret));
        $this->assertSame($secret, TotpService::base32Encode(TotpService::base32Decode($secret)));
    }

    public function test_provisioning_uri_has_the_standard_shape(): void
    {
        $uri = (new TotpService())->otpauthUri('a@demo.test', 'JBSWY3DPEHPK3PXP', 'FAM Roast');

        $this->assertStringStartsWith('otpauth://totp/FAM%20Roast:a%40demo.test?', $uri);
        $this->assertStringContainsString('secret=JBSWY3DPEHPK3PXP', $uri);
    }
}
