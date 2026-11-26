<?php

namespace Platform\Signage\Tests\Unit;

use DateTimeImmutable;
use DateTimeZone;
use PHPUnit\Framework\TestCase;
use Platform\Signage\Support\KitaOffice\KitaOfficeConfig;
use Platform\Signage\Support\KitaOffice\PdfMenus;

/**
 * Speiseplan-PDF: Zuordnung positionierter Textstücke zu Tag und Menü (ohne PDF-Bibliothek).
 * Koordinaten wie im echten Plan (A4 quer, PDF-Punkte, y wächst nach oben).
 */
class KitaOfficePdfMenusTest extends TestCase
{
    private function day(string $d): DateTimeImmutable
    {
        return new DateTimeImmutable($d, new DateTimeZone('Europe/Berlin'));
    }

    private function c(float $x, float $y, string $text): array
    {
        return ['x' => $x, 'y' => $y, 'text' => $text];
    }

    /** Eine Woche (02.–06.11.2026) mit eng stehenden Nachbarspalten und Umbrüchen. */
    private function page(): array
    {
        return [
            $this->c(303.3, 466.5, 'Speiseplan 02.11.2026 '), $this->c(471.3, 466.5, '-'), $this->c(476.6, 466.5, ' '), $this->c(481.1, 466.5, '06.11.2026'),
            $this->c(225.0, 435.0, 'Mo'), $this->c(350.6, 435.0, 'Di'), $this->c(473.0, 435.0, 'Mi'), $this->c(594.9, 435.0, 'Do'), $this->c(719.7, 435.0, 'Fr'),
            $this->c(93.7, 414.3, 'Rohkost'), $this->c(95.5, 392.8, 'Menü 1'), $this->c(95.5, 337.5, 'Menü 2'), $this->c(95.5, 289.0, 'Menü 3'), $this->c(93.0, 250.0, 'Dessert'),

            // Rohkost (darf nirgends auftauchen)
            $this->c(345.5, 409.9, 'Gurkensalat '), $this->c(400.0, 409.9, '3, l'),

            // Menü 1 – Di ragt über die Beschriftung, Mo ist Allergen-Zeile
            $this->c(312.1, 395.6, 'Hackbällchen Vegan f'), $this->c(399.6, 395.6, ' '),
            $this->c(194.2, 385.3, 'Eier'), $this->c(210.3, 385.3, '-'), $this->c(213.3, 385.3, 'Omelette '), $this->c(252.4, 385.3, '3, c, g'),
            $this->c(545.4, 384.1, 'Tortelloni Spinat und Ricotta '), $this->c(695.5, 384.1, 'Erbseneintopf'), $this->c(751.2, 384.1, ' '), $this->c(753.1, 384.1, 'i'),
            $this->c(590.2, 375.6, 'a, a1, g'),
            $this->c(443.0, 380.0, 'Spaghetti Bio '), $this->c(499.1, 380.0, 'a, a1'),

            // Menü 2 – Di: Klammer über drei Zeilen, direkt daneben Mi
            $this->c(308.2, 338.1, 'Cremige Gemüsesuppe '),
            $this->c(196.8, 327.8, 'Spaghetti Bio '), $this->c(253.0, 327.8, 'a, a1'), $this->c(268.5, 327.8, ' '),
            $this->c(300.1, 327.8, '(Kartoffel, Karotte, Zucchini, '), $this->c(425.6, 327.8, 'Käse'), $this->c(446.2, 327.8, '-'), $this->c(449.1, 327.8, 'Makkaroni Bio '), $this->c(508.8, 327.8, 'a, a1, g'),
            $this->c(324.5, 317.4, 'Lauch) Bio '), $this->c(370.1, 317.4, '3, g, i'),
            $this->c(559.4, 329.5, 'Brokkoli'), $this->c(595.0, 329.5, '-'), $this->c(598.0, 329.5, 'Blumenkohl'), $this->c(641.6, 329.5, '-'),
            $this->c(563.0, 319.1, 'Rahmgemüse Bio '), $this->c(626.0, 319.1, 'g'),
            $this->c(691.7, 322.6, 'Gnocchi Bio '), $this->c(742.8, 322.6, 'a, a1'),

            // Menü 3 – Do und Fr auf einer Grundlinie
            $this->c(299.0, 286.6, 'Kartoffel'), $this->c(332.6, 286.6, '-'), $this->c(335.6, 286.6, 'Hackfleisch'), $this->c(381.6, 286.6, '-'), $this->c(384.6, 286.6, 'Auflauf '),
            $this->c(550.5, 286.6, 'Geflügelfrikadelle '), $this->c(622.7, 286.6, '3, a, a1, c'), $this->c(653.4, 286.6, ' '), $this->c(669.5, 286.6, 'Gebratener Asia Reis mit Ei '),
            $this->c(340.4, 276.2, '(Rind) '), $this->c(367.5, 276.2, 'g'),
            $this->c(458.1, 276.2, 'Milchreis '), $this->c(495.7, 276.2, 'g'),
            $this->c(561.8, 276.2, 'Bratensauce '), $this->c(615.0, 276.2, 'a, a1, a3'),
            $this->c(668.1, 276.2, 'und Gemüse (Möhre, Erbse, '), $this->c(705.0, 266.0, 'Mais)'),

            // Dessert (darf nirgends auftauchen)
            $this->c(320.0, 250.0, 'Vanillejoghurt g'),
        ];
    }

    public function test_tuesday_cells_with_wraps_and_neighbours(): void
    {
        $this->assertSame([
            ['number' => 1, 'text' => 'Hackbällchen Vegan f'],
            ['number' => 2, 'text' => 'Cremige Gemüsesuppe (Kartoffel, Karotte, Zucchini, Lauch) Bio 3, g, i'],
            ['number' => 3, 'text' => 'Kartoffel-Hackfleisch-Auflauf (Rind) g'],
        ], PdfMenus::fromChunks($this->page(), $this->day('2026-11-03')));
    }

    public function test_adjacent_columns_stay_apart(): void
    {
        $wed = PdfMenus::fromChunks($this->page(), $this->day('2026-11-04'));
        $this->assertSame('Käse-Makkaroni Bio a, a1, g', $wed[1]['text']);

        $thu = PdfMenus::fromChunks($this->page(), $this->day('2026-11-05'));
        $this->assertSame('Tortelloni Spinat und Ricotta a, a1, g', $thu[0]['text']);
        $this->assertSame('Brokkoli-Blumenkohl-Rahmgemüse Bio g', $thu[1]['text']);
        $this->assertSame('Geflügelfrikadelle 3, a, a1, c · Bratensauce a, a1, a3', $thu[2]['text']);

        $fri = PdfMenus::fromChunks($this->page(), $this->day('2026-11-06'));
        $this->assertSame('Erbseneintopf i', $fri[0]['text']);
        $this->assertSame('Gebratener Asia Reis mit Ei und Gemüse (Möhre, Erbse, Mais)', $fri[2]['text']);
    }

    public function test_other_week_weekend_and_missing_day(): void
    {
        $this->assertFalse(PdfMenus::fromChunks($this->page(), $this->day('2026-11-10')));
        $this->assertNull(PdfMenus::fromChunks($this->page(), $this->day('2026-11-02')), 'Montag ohne Menü 3 ist unvollständig');
        $this->assertSame([], PdfMenus::fromBytes('%PDF-1.7', $this->day('2026-11-07')));
    }

    public function test_pdf_pattern_is_allowed(): void
    {
        $this->assertSame('Speiseplan {Monat} {JJJJ}.pdf', KitaOfficeConfig::sanitize(['menu_file_pattern' => 'Speiseplan {Monat} {JJJJ}.pdf'])['menu_file_pattern']);
    }
}
