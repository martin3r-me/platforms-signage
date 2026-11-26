<?php

namespace Platform\Signage\Support\KitaOffice;

use DateTimeImmutable;
use DOMDocument;
use DOMElement;
use DOMXPath;
use RuntimeException;
use ZipArchive;

/**
 * Liest den Speiseplan des Kita-Office-Boards (reine Logik, ohne Laravel):
 * drei Tagesmenüs aus der datierten Wochentabelle (DOCX; PDF siehe PdfMenus).
 * Regeln 1:1 aus Patricks read-menus.ps1.
 */
final class OfficeFiles
{
    private const W = 'http://schemas.openxmlformats.org/wordprocessingml/2006/main';
    private const MONTHS = ['Januar', 'Februar', 'März', 'April', 'Mai', 'Juni', 'Juli', 'August', 'September', 'Oktober', 'November', 'Dezember'];

    public const DEFAULT_MENU_PATTERN = '{JJJJ}/{MM} - {Monat}/Speiseplan {Monat} {JJJJ}.docx';

    /** Relativer Dateipfad des Monatsplans, z. B. "2026/11 - November/Speiseplan November 2026.docx". */
    public static function menuPath(string $pattern, DateTimeImmutable $day): string
    {
        $month = self::monthName($day);

        return strtr($pattern ?: self::DEFAULT_MENU_PATTERN, [
            '{JJJJ}'  => $day->format('Y'),
            '{MM}'    => $day->format('m'),
            '{Monat}' => $month,
        ]);
    }

    public static function monthName(DateTimeImmutable $day): string
    {
        return self::MONTHS[(int) $day->format('n') - 1];
    }

    /**
     * Passt ein Dateiname zum Monat? Word/PDF mit Monatsname (auch "Maerz") und Jahr im Namen,
     * z. B. "Speiseplan November 2026.pdf" oder "11_November_2026_Speiseplan.docx".
     */
    public static function isMonthFile(string $name, DateTimeImmutable $day): bool
    {
        $n = mb_strtolower($name);
        $month = mb_strtolower(self::monthName($day));
        $months = $month === 'märz' ? ['märz', 'maerz', 'marz'] : [$month];

        return preg_match('~\.(docx|pdf)$~u', $n) === 1
            && str_contains($n, $day->format('Y'))
            && array_filter($months, fn ($m) => str_contains($n, $m)) !== [];
    }

    /**
     * Speiseplan als Word- oder PDF-Datei (am Inhalt erkannt).
     *
     * @return list<array{number:int, text:string}>|null  [] am Wochenende, null wenn der Tag im Plan fehlt
     */
    public static function menusFromFile(string $bytes, DateTimeImmutable $day): ?array
    {
        return str_starts_with($bytes, '%PDF') ? PdfMenus::fromBytes($bytes, $day) : self::menusFromDocx($bytes, $day);
    }

    /**
     * @return list<array{number:int, text:string}>|null  [] am Wochenende, null wenn der Tag im Plan fehlt
     */
    public static function menusFromDocx(string $bytes, DateTimeImmutable $day): ?array
    {
        $xml = self::zipEntries($bytes, ['word/document.xml'])['word/document.xml'] ?? null;
        if ($xml === null) {
            throw new RuntimeException('Speiseplan ist kein Word-Dokument.');
        }

        return self::menusFromDocumentXml($xml, $day);
    }

    /** @return list<array{number:int, text:string}>|null */
    public static function menusFromDocumentXml(string $xml, DateTimeImmutable $day): ?array
    {
        if ((int) $day->format('N') >= 6) {
            return [];
        }

        $doc = self::dom($xml);
        $xp = new DOMXPath($doc);
        $xp->registerNamespace('w', self::W);
        $body = $xp->query('//w:body')->item(0);
        if (!$body) {
            return null;
        }

        $date = $day->setTime(0, 0);
        $week = null;
        $menus = [];

        foreach ($body->childNodes as $node) {
            if (!$node instanceof DOMElement) {
                continue;
            }
            if ($node->localName === 'p'
                && preg_match('~Speiseplan\s+(\d{2})\.(\d{2})\.(\d{4})\s*-\s*\d{2}\.\d{2}\.\d{4}~u', self::text($xp, $node), $m)) {
                $week = (new DateTimeImmutable("{$m[3]}-{$m[2]}-{$m[1]}", $date->getTimezone()))->setTime(0, 0);
            }
            if ($node->localName !== 'tbl' || $week === null) {
                continue;
            }

            $offset = (int) round(($date->getTimestamp() - $week->getTimestamp()) / 86400);
            if ($offset < 0 || $offset > 4) {
                continue;
            }

            foreach ($xp->query('./w:tr', $node) as $row) {
                $cells = $xp->query('./w:tc', $row);
                if ($cells->length < 6 || !preg_match('~^Menü\s*([123])$~u', self::text($xp, $cells->item(0)), $mm)) {
                    continue;
                }
                $parts = [];
                foreach ($xp->query('./w:p', $cells->item($offset + 1)) as $p) {
                    $t = self::text($xp, $p);
                    if ($t !== '') {
                        $parts[] = $t;
                    }
                }
                $menus[] = ['number' => (int) $mm[1], 'text' => implode(' · ', $parts)];
            }
            break;
        }

        $complete = count($menus) === 3 && !array_filter($menus, fn ($m) => $m['text'] === '');

        return $complete ? $menus : null;
    }

    // ------------------------------------------------------------------

    /**
     * @param list<string>|null $names null = alle XML-Einträge
     * @return array<string,string>
     */
    private static function zipEntries(string $bytes, ?array $names): array
    {
        if (!class_exists(ZipArchive::class)) {
            throw new RuntimeException('PHP-Erweiterung zip fehlt.');
        }

        $tmp = tempnam(sys_get_temp_dir(), 'kitaoffice');
        file_put_contents($tmp, $bytes);
        $zip = new ZipArchive();

        try {
            if ($zip->open($tmp) !== true) {
                throw new RuntimeException('Datei ist kein gültiges Office-Dokument.');
            }
            $out = [];
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $name = (string) $zip->getNameIndex($i);
                $wanted = $names === null ? (str_ends_with($name, '.xml') || str_ends_with($name, '.rels')) : in_array($name, $names, true);
                // Größenbremse gegen Zip-Bomben (Office-Teile sind wenige MB).
                if ($wanted && ($zip->statIndex($i)['size'] ?? 0) <= 20 * 1024 * 1024) {
                    $out[$name] = (string) $zip->getFromIndex($i);
                }
            }

            return $out;
        } finally {
            $zip->close();
            @unlink($tmp);
        }
    }

    private static function dom(string $xml): DOMDocument
    {
        $doc = new DOMDocument();
        if (!@$doc->loadXML($xml, LIBXML_NONET | LIBXML_COMPACT)) {
            throw new RuntimeException('Office-Dokument ist beschädigt.');
        }

        return $doc;
    }

    private static function text(DOMXPath $xp, $node): string
    {
        $s = '';
        foreach ($xp->query('.//w:t', $node) as $t) {
            $s .= $t->textContent;
        }

        return self::clean($s);
    }


    private static function clean(string $s): string
    {
        return trim(preg_replace('~\s+~u', ' ', $s) ?? $s);
    }
}
