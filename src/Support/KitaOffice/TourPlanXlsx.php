<?php

namespace Platform\Signage\Support\KitaOffice;

use DateTimeImmutable;
use DOMDocument;
use DOMXPath;
use RuntimeException;
use ZipArchive;

/**
 * Kita-Tourenplan als Excel (Monatsdatei, je Tag ein Blatt "01" … "31"), reine Logik ohne Laravel.
 *
 * Aufbau eines Tagesblatts (Vorlage der Logistik):
 *   Kopfzeile: Abfahrt | Ankunft | #VA | Kunde | Lieferadresse | Fahrer | KFZ | ANL | ABH | Bemerkungen …
 *   Touren:    Blöcke zusammenhängender Zeilen, durch Leerzeilen getrennt. Abfahrt/Tour-Nr.
 *              ("09:30⏎Tour 1" oder Uhrzeit als Excel-Bruch) steht irgendwo in Spalte A des Blocks,
 *              der Fahrer in Spalte F (erste Angabe, die wie ein Name aussieht – Notizen wie
 *              "Keine Speisen am 04.12.2026" nicht).
 *   Stopps:    jede Zeile mit Kunde; "Abh" in ABH = Abholung. Stopps mit "keine … Speisen" in der
 *              Fahrer-Spalte entfallen an diesem Tag.
 *
 * Ergebnis hat dieselbe Form wie FleetBoardService::board()['tours'], damit das Board beide
 * Quellen gleich behandelt.
 */
final class TourPlanXlsx
{
    private const MAIN = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
    private const REL = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';

    /** Kopfspalten (kleingeschrieben, ohne Leerraum am Rand) → Feld */
    private const HEADERS = [
        'abfahrt' => 'departure', 'kunde' => 'customer', 'fahrer' => 'driver',
        'kfz' => 'vehicle', 'anl' => 'anl', 'abh' => 'abh',
    ];

    /** Passt ein Dateiname zum Monat? z. B. "Tourenplan_12_2026_Kita.xlsx" oder "Tourenplan Dezember 2026.xlsx". */
    public static function isMonthFile(string $name, DateTimeImmutable $day): bool
    {
        $n = mb_strtolower($name);
        if (!str_ends_with($n, '.xlsx')) {
            return false;
        }
        $y = $day->format('Y');
        $m = $day->format('m');

        return preg_match('~(^|\D)' . $m . '[\s_.\-]+' . $y . '(\D|$)~u', $n) === 1
            || (str_contains($n, $y) && str_contains($n, mb_strtolower(OfficeFiles::monthName($day))));
    }

    /**
     * Touren des Tages aus der Excel-Datei.
     *
     * @return array{date:string, tours:list<array>}|null  null = kein Blatt für diesen Tag
     */
    public static function fromXlsx(string $bytes, DateTimeImmutable $day): ?array
    {
        $rows = self::sheetRows($bytes, $day->format('d'));
        if ($rows === null) {
            $rows = self::sheetRows($bytes, (string) (int) $day->format('j'));
        }
        if ($rows === null) {
            return null;
        }

        return ['date' => $day->format('Y-m-d'), 'tours' => self::toursFromRows($rows)];
    }

    /**
     * @param array<int, array<string,string>> $rows Zeilennummer => [Spaltenbuchstabe => Text]
     * @return list<array{id:string, name:string, departure:string, vehicle:string, driver:string, stops:list<array{customer:string, abh:bool}>}>
     */
    public static function toursFromRows(array $rows): array
    {
        ksort($rows);

        // Kopfzeile → Spalten
        $cols = [];
        $headerRow = null;
        foreach ($rows as $r => $cells) {
            $found = [];
            foreach ($cells as $col => $text) {
                $key = mb_strtolower(trim($text));
                if (isset(self::HEADERS[$key])) {
                    $found[self::HEADERS[$key]] = $col;
                }
            }
            if (isset($found['customer'], $found['driver'])) {
                $cols = $found;
                $headerRow = $r;
                break;
            }
        }
        if ($headerRow === null) {
            return [];
        }

        // Blöcke: zusammenhängende Zeilen mit Inhalt (lückenlose Zeilennummern)
        $blocks = [];
        $current = [];
        $prev = null;
        foreach ($rows as $r => $cells) {
            if ($r <= $headerRow) {
                continue;
            }
            $hasContent = array_filter($cells, fn ($t) => trim($t) !== '') !== [];
            if (!$hasContent || ($prev !== null && $r !== $prev + 1)) {
                if ($current) {
                    $blocks[] = $current;
                }
                $current = [];
            }
            if ($hasContent) {
                $current[$r] = $cells;
                $prev = $r;
            } else {
                $prev = null;
            }
        }
        if ($current) {
            $blocks[] = $current;
        }

        $get = fn (array $cells, string $field) => isset($cols[$field]) ? trim((string) ($cells[$cols[$field]] ?? '')) : '';

        $tours = [];
        foreach ($blocks as $block) {
            $departure = '';
            $number = null;
            $driver = '';
            $vehicle = '';
            $stops = [];

            foreach ($block as $cells) {
                $a = $get($cells, 'departure');
                if ($a !== '' && $departure === '') {
                    [$departure, $number] = self::departure($a);
                }
                $f = $get($cells, 'driver');
                $skipStop = $f !== '' && preg_match('~\bkein(e)?\b.*\bspeisen\b|\bspeisen\b.*\bkein~iu', $f) === 1;
                if ($driver === '' && $f !== '' && self::looksLikeName($f)) {
                    $driver = self::clean($f);
                }
                $g = $get($cells, 'vehicle');
                if ($vehicle === '' && $g !== '' && mb_strtolower($g) !== 'x') {
                    $vehicle = self::clean($g);
                }
                $customer = self::clean($get($cells, 'customer'));
                if ($customer !== '' && !$skipStop) {
                    $stops[] = ['customer' => $customer, 'abh' => mb_strtolower($get($cells, 'abh')) === 'abh'];
                }
            }

            if ($stops === []) {
                continue;
            }
            $tours[] = [
                'id'        => 'xlsx-' . array_key_first($block),
                'name'      => $number !== null ? 'Tour ' . $number : self::unnamed($departure),
                'departure' => $departure,
                'vehicle'   => $vehicle,
                'driver'    => $driver,
                'stops'     => $stops,
            ];
        }

        return $tours;
    }

    /** "09:30⏎Tour 1" | "09:50 Tour 8" | Excel-Bruch "0.302083" → ["09:30", 1] */
    private static function departure(string $a): array
    {
        $number = preg_match('~Tour\s*(\d+)~iu', $a, $m) ? (int) $m[1] : null;

        // Excel-Uhrzeit als Tagesbruch (0.302083… = 07:15) – vor dem Textmuster prüfen.
        if (is_numeric($a) && (float) $a > 0 && (float) $a < 1) {
            $minutes = (int) round((float) $a * 1440);

            return [sprintf('%02d:%02d', intdiv($minutes, 60), $minutes % 60), $number];
        }
        if (preg_match('~(\d{1,2})[:.](\d{2})~u', $a, $t)) {
            return [sprintf('%02d:%02d', (int) $t[1], (int) $t[2]), $number];
        }

        return ['', $number];
    }

    private static function unnamed(string $departure): string
    {
        if ($departure === '') {
            return 'Fahrt';
        }

        return $departure < '09:00' ? 'Frühtour' : ($departure >= '12:00' ? 'Nachmittag' : 'Fahrt');
    }

    /** Fahrerangabe statt Notiz: keine Ziffern, kein "keine/Speisen", kurz. */
    private static function looksLikeName(string $s): bool
    {
        $s = self::clean($s);

        return $s !== '' && mb_strlen($s) <= 60 && !preg_match('~\d~u', $s)
            && !preg_match('~\b(keine?|speisen|anl|abh)\b~iu', $s);
    }

    private static function clean(string $s): string
    {
        return trim((string) preg_replace('~\s+~u', ' ', str_replace("\u{00A0}", ' ', $s)));
    }

    // ------------------------------------------------------------------
    // XLSX lesen (nur das benötigte Blatt)
    // ------------------------------------------------------------------

    /** @return array<int, array<string,string>>|null */
    private static function sheetRows(string $bytes, string $sheetName): ?array
    {
        $entries = self::zip($bytes, fn ($n) => in_array($n, ['xl/workbook.xml', 'xl/_rels/workbook.xml.rels', 'xl/sharedStrings.xml'], true));
        if (!isset($entries['xl/workbook.xml'], $entries['xl/_rels/workbook.xml.rels'])) {
            throw new RuntimeException('Tourenplan ist keine Excel-Datei.');
        }

        $wb = self::xpath($entries['xl/workbook.xml']);
        $relId = null;
        foreach ($wb->query('//m:sheets/m:sheet') as $s) {
            if (trim($s->getAttribute('name')) === $sheetName) {
                $relId = $s->getAttributeNS(self::REL, 'id');
                break;
            }
        }
        if ($relId === null) {
            return null;
        }

        $target = null;
        foreach (self::xpath($entries['xl/_rels/workbook.xml.rels'], false)->query('//*[local-name()="Relationship"]') as $r) {
            if ($r->getAttribute('Id') === $relId) {
                $target = $r->getAttribute('Target');
            }
        }
        if (!$target) {
            return null;
        }
        $path = str_starts_with($target, '/') ? ltrim($target, '/') : 'xl/' . $target;

        $shared = [];
        if (isset($entries['xl/sharedStrings.xml'])) {
            $sx = self::xpath($entries['xl/sharedStrings.xml']);
            foreach ($sx->query('//m:si') as $si) {
                $t = '';
                foreach ($sx->query('.//m:t', $si) as $node) {
                    $t .= $node->textContent;
                }
                $shared[] = $t;
            }
        }

        $sheet = self::zip($bytes, fn ($n) => $n === $path)[$path] ?? null;
        if ($sheet === null) {
            return null;
        }
        $x = self::xpath($sheet);

        $rows = [];
        foreach ($x->query('//m:sheetData/m:row') as $row) {
            $r = (int) $row->getAttribute('r');
            foreach ($x->query('./m:c', $row) as $c) {
                $ref = $c->getAttribute('r');
                $col = preg_replace('~\d+~', '', $ref);
                $type = $c->getAttribute('t');
                $v = $x->query('./m:v', $c)->item(0)?->textContent ?? '';
                $text = match ($type) {
                    's'         => $shared[(int) $v] ?? '',
                    'inlineStr' => $x->query('./m:is', $c)->item(0)?->textContent ?? '',
                    default     => $v,
                };
                if (trim($text) !== '') {
                    $rows[$r][$col] = $text;
                }
            }
        }

        return $rows;
    }

    /** @return array<string,string> */
    private static function zip(string $bytes, callable $want): array
    {
        if (!class_exists(ZipArchive::class)) {
            throw new RuntimeException('PHP-Erweiterung zip fehlt.');
        }
        $tmp = tempnam(sys_get_temp_dir(), 'tour');
        file_put_contents($tmp, $bytes);
        $zip = new ZipArchive();
        try {
            if ($zip->open($tmp) !== true) {
                throw new RuntimeException('Tourenplan ist keine gültige Excel-Datei.');
            }
            $out = [];
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $name = (string) $zip->getNameIndex($i);
                if ($want($name)) {
                    $out[$name] = (string) $zip->getFromIndex($i);
                }
            }
            $zip->close();

            return $out;
        } finally {
            @unlink($tmp);
        }
    }

    private static function xpath(string $xml, bool $ns = true): DOMXPath
    {
        $doc = new DOMDocument();
        if (!@$doc->loadXML($xml, LIBXML_NONET | LIBXML_COMPACT)) {
            throw new RuntimeException('Tourenplan ist beschädigt.');
        }
        $x = new DOMXPath($doc);
        if ($ns) {
            $x->registerNamespace('m', self::MAIN);
        }

        return $x;
    }
}
