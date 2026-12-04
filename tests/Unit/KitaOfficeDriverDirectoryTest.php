<?php

namespace Platform\Signage\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Platform\Signage\Support\KitaOffice\DriverDirectory;
use Platform\Signage\Support\KitaOffice\KitaOfficeConfig;

/**
 * Fahrer-Abgleich nach den Regeln aus Patricks Prototyp (kein Laravel nötig).
 */
class KitaOfficeDriverDirectoryTest extends TestCase
{
    private function directory(array $contacts): DriverDirectory
    {
        return DriverDirectory::fromConfig(KitaOfficeConfig::defaults(), $contacts);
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

        $this->assertSame('Hicham', $dir->displayName('mimi'));
        $this->assertSame('Sedat', $dir->displayName('Serdat'));
        $this->assertSame('Thomas Giesecke', $dir->displayName('T.Giesecke'));
        $this->assertSame('Thomas Giesecke', $dir->displayName('t. giesecke'));
        $this->assertSame('Thomas Giesecke', $dir->displayName('Thomas G.'));
    }

    public function test_matches_full_name_then_first_name(): void
    {
        $dir = $this->directory([
            ['name' => 'Yosko Petrov', 'phone' => '0171 111'],
            ['name' => 'Thomas Giesecke', 'phone' => '0171 222'],
        ]);

        $this->assertSame('0171 222', $dir->lookup('T. Giesecke')['phone']);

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

        $r = $dir->lookup('Mimi');
        $this->assertSame('Hicham', $r['driver']);
        $this->assertSame('missing', $r['status']);
        $this->assertTrue($r['whatsapp_only']);

        $this->assertFalse($dir->lookup('Yosko')['whatsapp_only']);
        $this->assertSame('', $dir->lookup('')['driver']);
    }

    public function test_standard_aliases_apply_also_to_saved_apps(): void
    {
        $contacts = [
            ['name' => 'Michael Dorffmann', 'phone' => '0170 1'],
            ['name' => 'Daniel Zavoianu', 'phone' => '0170 2'],
            ['name' => 'Daniel Schwarze', 'phone' => '0170 3'],
        ];
        // Gespeicherte App mit alter Alias-Liste ohne Micha/Daniel
        $saved = ['driver_aliases' => [['from' => 'Mimi', 'to' => 'Hicham']], 'strip_prefixes' => ['Onway']];

        $dir = \Platform\Signage\Support\KitaOffice\DriverDirectory::fromConfig($saved, $contacts);
        $this->assertSame('0170 1', $dir->lookup('Micha')['phone']);
        $this->assertSame('0170 1', $dir->lookup('Micha + Heino')['phone']);
        $this->assertSame('0170 2', $dir->lookup('Onway / Daniel')['phone']);
        $this->assertSame('0170 3', $dir->lookup('Daniel Schwarze')['phone'], 'voller Name bleibt eindeutig');

        // Eigener Eintrag mit gleichem "Von" hat Vorrang
        $own = \Platform\Signage\Support\KitaOffice\DriverDirectory::fromConfig(['driver_aliases' => [['from' => 'Daniel', 'to' => 'Daniel Schwarze']]], $contacts);
        $this->assertSame('0170 3', $own->lookup('Daniel')['phone']);
    }
}
