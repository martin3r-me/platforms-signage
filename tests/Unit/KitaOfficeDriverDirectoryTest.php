<?php

namespace Platform\Signage\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Platform\Signage\Support\KitaOffice\CrmDriverSource;
use Platform\Signage\Support\KitaOffice\DriverDirectory;
use Platform\Signage\Support\KitaOffice\KitaOfficeConfig;

/**
 * Fahrer-Abgleich (kein Laravel nötig) – mit erfundenen Namen und einer Test-Konfiguration.
 */
class KitaOfficeDriverDirectoryTest extends TestCase
{
    /** App-Konfiguration wie im Editor gepflegt. */
    private function config(): array
    {
        return [
            'strip_prefixes' => ['Onway'],
            'driver_aliases' => [
                ['from' => 'Bibi', 'to' => 'Karim'],
                ['from' => 'Serdar', 'to' => 'Sedar'],
                ['from' => 'Thomas M', 'to' => 'Thomas Muster'],
                ['from' => 'T. Muster', 'to' => 'Thomas Muster'],
            ],
            'whatsapp_only' => ['Karim'],
        ];
    }

    private function directory(array $contacts, ?array $config = null): DriverDirectory
    {
        return DriverDirectory::fromConfig($config ?? $this->config(), $contacts);
    }

    public function test_defaults_contain_no_personal_data(): void
    {
        $d = KitaOfficeConfig::defaults();
        $this->assertSame([], $d['driver_aliases']);
        $this->assertSame([], $d['whatsapp_only']);
        $this->assertSame([], $d['facility_phones']);
        $this->assertSame([], $d['drivers']);
    }

    public function test_first_of_multiple_drivers_and_provider_prefix(): void
    {
        $dir = $this->directory([]);

        $this->assertSame('Yosko', $dir->displayName('Onway / Yosko + Ali'));
        $this->assertSame('Yosko', $dir->displayName('Yosko und Ali'));
        $this->assertSame('Yosko', $dir->displayName('Yosko & Ali'));
    }

    public function test_aliases_ignore_case_dots_and_spaces(): void
    {
        $dir = $this->directory([]);

        $this->assertSame('Karim', $dir->displayName('bibi'));
        $this->assertSame('Sedar', $dir->displayName('Serdar'));
        $this->assertSame('Thomas Muster', $dir->displayName('T.Muster'));
        $this->assertSame('Thomas Muster', $dir->displayName('t. muster'));
        $this->assertSame('Thomas Muster', $dir->displayName('Thomas M.'));
    }

    public function test_matches_full_name_then_first_name(): void
    {
        $dir = $this->directory([
            ['name' => 'Yosko Petrov', 'phone' => '0171 111'],
            ['name' => 'Thomas Muster', 'phone' => '0171 222'],
        ]);

        $this->assertSame('0171 222', $dir->lookup('T. Muster')['phone']);

        $byFirst = $dir->lookup('Yosko');
        $this->assertSame('matched', $byFirst['status']);
        $this->assertSame('0171 111', $byFirst['phone']);
    }

    public function test_ambiguous_numbers_are_reported_not_guessed(): void
    {
        $dir = $this->directory([
            ['name' => 'Ali Demir', 'phone' => '0171 1'],
            ['name' => 'Ali Kaya', 'phone' => '0171 2'],
        ]);

        $r = $dir->lookup('Ali');
        $this->assertSame('ambiguous', $r['status']);
        $this->assertNull($r['phone']);
        $this->assertSame('Mehrere Telefonnummern – prüfen', $r['note']);
    }

    public function test_missing_and_whatsapp_only(): void
    {
        $dir = $this->directory([]);

        $r = $dir->lookup('Bibi');
        $this->assertSame('Karim', $r['driver']);
        $this->assertSame('missing', $r['status']);
        $this->assertTrue($r['whatsapp_only']);

        $this->assertFalse($dir->lookup('Yosko')['whatsapp_only']);
        $this->assertSame('', $dir->lookup('')['driver']);
    }

    public function test_crm_nicknames_and_whatsapp_note(): void
    {
        $contacts = [
            ['name' => 'Michael Beispiel', 'phone' => '0170 1', 'aliases' => CrmDriverSource::nicknames('Michi, Mike')],
            ['name' => 'Ali Demir', 'phone' => '0170 2', 'aliases' => ['Ali']],
            ['name' => 'Ali Kaya', 'phone' => '0170 3'],
            ['name' => 'Rafa', 'phone' => '+34 600', 'whatsapp_only' => true],
        ];
        $dir = $this->directory($contacts, ['strip_prefixes' => ['Onway']]);

        $this->assertSame('0170 1', $dir->lookup('Michi')['phone']);
        $this->assertSame('0170 1', $dir->lookup('Mike + Rafa')['phone']);
        // Spitzname macht den mehrdeutigen Vornamen eindeutig, voller Name bleibt eindeutig
        $this->assertSame('0170 2', $dir->lookup('Onway / Ali')['phone']);
        $this->assertSame('0170 3', $dir->lookup('Ali Kaya')['phone']);
        $this->assertTrue($dir->lookup('Rafa')['whatsapp_only']);

        // Alias in der App hat Vorrang vor dem CRM-Spitznamen
        $own = $this->directory($contacts, ['driver_aliases' => [['from' => 'Ali', 'to' => 'Ali Kaya']]]);
        $this->assertSame('0170 3', $own->lookup('Ali')['phone']);
    }

    public function test_crm_helpers(): void
    {
        $this->assertSame(['Michi', 'Mike'], CrmDriverSource::nicknames(' Michi ; Mike/ '));
        $this->assertSame([], CrmDriverSource::nicknames(''));
        $this->assertTrue(CrmDriverSource::whatsappOnly([['notes' => 'Nur über WhatsApp erreichbar']]));
        $this->assertFalse(CrmDriverSource::whatsappOnly([['notes' => 'WhatsApp vorhanden']]));
    }

    public function test_app_alias_and_crm_nickname_in_opposite_directions(): void
    {
        // App: "Serdar → Sedar" (alt), CRM-Kontakt "Serdar" mit Spitzname "Sedar" – darf sich nicht aufheben.
        $dir = $this->directory([['name' => 'Serdar', 'phone' => '0170 9', 'aliases' => ['Sedar']]]);

        $this->assertSame('0170 9', $dir->lookup('Onway / Sedar')['phone']);
        $this->assertSame('0170 9', $dir->lookup('Serdar')['phone']);
    }
}
