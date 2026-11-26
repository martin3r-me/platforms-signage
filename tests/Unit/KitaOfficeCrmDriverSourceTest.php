<?php

namespace Platform\Signage\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Platform\Signage\Support\KitaOffice\CrmDriverSource;

/**
 * Welche Nummer eines CRM-Kontakts aufs Board kommt (reine Logik, ohne Laravel).
 */
class KitaOfficeCrmDriverSourceTest extends TestCase
{
    private function phone(string $type, bool $primary, string $national, string $international, string $country = 'DE'): array
    {
        return ['type' => $type, 'is_primary' => $primary, 'national' => $national, 'international' => $international, 'country_code' => $country, 'raw' => $international];
    }

    public function test_mobile_beats_primary_landline(): void
    {
        $this->assertSame('0170 0000001', CrmDriverSource::pickPhone([
            $this->phone('BUSINESS', true, '0211 123', '+49211123'),
            $this->phone('MOBILE', false, '0170 0000001', '+491700000001'),
        ]));
    }

    public function test_primary_mobile_wins_among_mobiles(): void
    {
        $this->assertSame('0160 2', CrmDriverSource::pickPhone([
            $this->phone('MOBILE', false, '0160 1', '+491601'),
            $this->phone('MOBILE', true, '0160 2', '+491602'),
        ]));
    }

    public function test_foreign_numbers_stay_international(): void
    {
        $this->assertSame('+34600000001', CrmDriverSource::pickPhone([
            $this->phone('MOBILE', true, '600 00 00 01', '+34600000001', 'ES'),
        ]));
    }

    public function test_no_phone_is_null(): void
    {
        $this->assertNull(CrmDriverSource::pickPhone([]));
        $this->assertNull(CrmDriverSource::pickPhone([$this->phone('MOBILE', true, '', '', 'DE')]));
    }
}
