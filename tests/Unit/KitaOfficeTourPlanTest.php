<?php

namespace Platform\Signage\Tests\Unit;

use DateTimeImmutable;
use PHPUnit\Framework\TestCase;
use Platform\Signage\Support\KitaOffice\KitaOfficeConfig;
use Platform\Signage\Support\KitaOffice\TourPlanXlsx;
use ZipArchive;

/**
 * Excel-Tourenplan (Tagesblatt) nach der Vorlage der Logistik – mit erfundenen Namen.
 */
class KitaOfficeTourPlanTest extends TestCase
{
    /** Zeilen eines Tagesblatts wie in der Vorlage (Spalten A–K). */
    private function rows(): array
    {
        return [
            1  => ['A' => '04.', 'E' => 'Dezember'],
            3  => ['A' => 'Abfahrt', 'B' => 'Ankunft', 'C' => '#VA', 'D' => 'Kunde', 'E' => 'Lieferadresse', 'F' => 'Fahrer', 'G' => 'KFZ', 'H' => 'ANL', 'I' => 'ABH', 'J' => 'Bemerkungen '],
            // Frühtour: Uhrzeit als Excel-Bruch (07:15)
            6  => ['A' => '0.30208333333333331', 'D' => 'Kita Sonnenschein', 'F' => 'Onway / Anna', 'G' => 'X', 'H' => 'Anl'],
            7  => ['D' => 'Schule am Park', 'H' => 'Anl'],
            // Tour 1, eine Abholung dazwischen
            9  => ['A' => "09:30\nTour 1", 'D' => 'Kita Regenbogen', 'F' => 'Onway / Bert', 'G' => 'x', 'H' => 'Anl'],
            10 => ['D' => 'Grundschule Nord', 'I' => 'Abh'],
            // Tour 2: Fahrer steht eine Zeile ÜBER "Tour 2", Notiz statt Fahrer in einer Stoppzeile
            12 => ['D' => 'Kita Wiese', 'F' => 'Carla', 'H' => 'Anl'],
            13 => ['A' => "09:45\nTour 2", 'D' => 'Kita Wald', 'G' => '2226', 'H' => 'Anl'],
            14 => ['D' => 'DRK Kindergarten', 'F' => "keine Anl  Speisen\nam 04.12.26"],
            15 => ['D' => 'OGS Mitte', 'H' => 'Anl'],
            // Tour 3: Fahrer erst in Zeile 2, erste Zeile mit Notiz
            17 => ['D' => 'Kita Bach', 'F' => 'Keine Speisen am 04.12.2026'],
            18 => ['A' => '09:40 Tour 3', 'D' => 'Kinderhaus Ost', 'F' => 'Dora + Emil', 'G' => 'x'],
            // Nachmittag: nur Abholungen
            20 => ['A' => '0.54861111111111116', 'D' => 'Kita Sonnenschein', 'F' => 'Onway / Anna', 'I' => 'Abh'],
        ];
    }

    public function test_blocks_become_tours(): void
    {
        $tours = TourPlanXlsx::toursFromRows($this->rows());

        $this->assertSame(['Frühtour', 'Tour 1', 'Tour 2', 'Tour 3', 'Nachmittag'], array_column($tours, 'name'));
        $this->assertSame(['07:15', '09:30', '09:45', '09:40', '13:10'], array_column($tours, 'departure'));
        $this->assertSame(['Onway / Anna', 'Onway / Bert', 'Carla', 'Dora + Emil', 'Onway / Anna'], array_column($tours, 'driver'));
        $this->assertSame(['', '', '2226', '', ''], array_column($tours, 'vehicle'));

        $this->assertSame([['customer' => 'Kita Regenbogen', 'abh' => false], ['customer' => 'Grundschule Nord', 'abh' => true]], $tours[1]['stops']);
        // "keine … Speisen" → Stopp entfällt
        $this->assertSame(['Kita Wiese', 'Kita Wald', 'OGS Mitte'], array_column($tours[2]['stops'], 'customer'));
        $this->assertSame(['Kinderhaus Ost'], array_column($tours[3]['stops'], 'customer'));
        $this->assertTrue($tours[4]['stops'][0]['abh']);
    }

    public function test_sheet_of_the_day_is_read_from_xlsx(): void
    {
        $bytes = $this->xlsx(['03' => [3 => ['D' => 'Kunde', 'F' => 'Fahrer'], 4 => ['A' => '09:30 Tour 1', 'D' => 'Kita A', 'F' => 'Anna']], '04' => $this->rows()]);

        $plan = TourPlanXlsx::fromXlsx($bytes, new DateTimeImmutable('2026-12-04'));
        $this->assertSame('2026-12-04', $plan['date']);
        $this->assertCount(5, $plan['tours']);
        $this->assertSame('Anna', TourPlanXlsx::fromXlsx($bytes, new DateTimeImmutable('2026-12-03'))['tours'][0]['driver']);
        $this->assertNull(TourPlanXlsx::fromXlsx($bytes, new DateTimeImmutable('2026-12-05')));
    }

    public function test_month_file_names(): void
    {
        $dec = new DateTimeImmutable('2026-12-04');
        $this->assertTrue(TourPlanXlsx::isMonthFile('Tourenplan_12_2026_Kita.xlsx', $dec));
        $this->assertTrue(TourPlanXlsx::isMonthFile('Tourenplan Dezember 2026.xlsx', $dec));
        $this->assertTrue(TourPlanXlsx::isMonthFile('tourenplan-12-2026.XLSX', $dec));
        $this->assertFalse(TourPlanXlsx::isMonthFile('Tourenplan_11_2026_Kita.xlsx', $dec));
        $this->assertFalse(TourPlanXlsx::isMonthFile('Tourenplan_12_2025_Kita.xlsx', $dec));
        $this->assertFalse(TourPlanXlsx::isMonthFile('Tourenplan_112_2026.xlsx', $dec));
        $this->assertFalse(TourPlanXlsx::isMonthFile('Tourenplan_12_2026_Kita.pdf', $dec));
    }

    public function test_tour_source_config(): void
    {
        $this->assertSame('sharepoint', KitaOfficeConfig::sanitize([])['tour_source']);
        $this->assertSame('dedefleet', KitaOfficeConfig::sanitize(['dedefleet_connection_id' => 4])['tour_source'], 'bestehende DedeFleet-Apps bleiben');
        $this->assertSame('sharepoint', KitaOfficeConfig::sanitize(['dedefleet_connection_id' => 4, 'tour_source' => 'sharepoint'])['tour_source']);
        $this->assertSame('Tourenplan_{MM}_{JJJJ}_Kita.xlsx', KitaOfficeConfig::sanitize(['tour_file_pattern' => '../x.xlsx'])['tour_file_pattern']);
        $this->assertSame('Plan {Monat}.xlsx', KitaOfficeConfig::sanitize(['tour_file_pattern' => 'Plan {Monat}.xlsx'])['tour_file_pattern']);
    }

    /** Minimales XLSX mit benannten Blättern (inline-Strings). */
    private function xlsx(array $sheets): string
    {
        $tmp = tempnam(sys_get_temp_dir(), 'xl');
        $zip = new ZipArchive();
        $zip->open($tmp, ZipArchive::OVERWRITE);
        $wb = '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets>';
        $rels = '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">';
        $i = 0;
        foreach ($sheets as $name => $rows) {
            $i++;
            $wb .= '<sheet name="' . $name . '" sheetId="' . $i . '" r:id="rId' . $i . '"/>';
            $rels .= '<Relationship Id="rId' . $i . '" Target="worksheets/sheet' . $i . '.xml"/>';
            $xml = '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>';
            foreach ($rows as $r => $cells) {
                $xml .= '<row r="' . $r . '">';
                foreach ($cells as $col => $text) {
                    $xml .= is_numeric($text)
                        ? '<c r="' . $col . $r . '"><v>' . $text . '</v></c>'
                        : '<c r="' . $col . $r . '" t="inlineStr"><is><t>' . htmlspecialchars($text) . '</t></is></c>';
                }
                $xml .= '</row>';
            }
            $zip->addFromString('xl/worksheets/sheet' . $i . '.xml', $xml . '</sheetData></worksheet>');
        }
        $zip->addFromString('xl/workbook.xml', $wb . '</sheets></workbook>');
        $zip->addFromString('xl/_rels/workbook.xml.rels', $rels . '</Relationships>');
        $zip->close();
        $bytes = file_get_contents($tmp);
        unlink($tmp);

        return $bytes;
    }
}
