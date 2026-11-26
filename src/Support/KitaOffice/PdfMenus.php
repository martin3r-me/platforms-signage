<?php

namespace Platform\Signage\Support\KitaOffice;

use DateTimeImmutable;
use RuntimeException;

/**
 * Speiseplan als PDF (gleiche Tabelle wie die Word-Vorlage: je Seite eine Woche
 * "Speiseplan TT.MM.JJJJ - TT.MM.JJJJ", Spalten Mo–Fr, Zeilen Rohkost/Menü 1–3/Dessert).
 *
 * PDF-Text kennt keine Tabellenzellen – die Textstücke werden über ihre Position zugeordnet:
 *  - Spalte: nächstgelegene Tagesüberschrift (Mitte der Textzeile vs. Mitte von "Mo" … "Fr"),
 *  - Zeile: Band zwischen den Zeilenbeschriftungen. Inhalte stehen vertikal zentriert und
 *    ragen über die Beschriftung hinaus – die Grenze liegt daher etwas oberhalb der nächsten.
 * Umbrüche innerhalb eines Gerichts werden zusammengeführt, Allergen-Kürzel bleiben wie im
 * Word-Plan am Gericht. Die reine Zuordnung (fromChunks) ist ohne PDF-Bibliothek testbar.
 */
final class PdfMenus
{
    private const DAYS = ['Mo', 'Di', 'Mi', 'Do', 'Fr'];
    private const ROWS = ['Rohkost', 'Menü 1', 'Menü 2', 'Menü 3', 'Dessert'];
    /** Inhalt darf so weit (pt) über der Beschriftung seiner Zeile beginnen. */
    private const ROW_OVERHANG = 13.0;
    private const LINE_TOLERANCE = 1.5;
    private const CONNECTORS = ['mit', 'und', 'in', 'an', 'auf', 'aus', 'von', 'zu', 'ohne', 'nach', 'vom', 'im'];

    /** @return list<array{number:int, text:string}>|null  [] am Wochenende, null wenn der Tag fehlt */
    public static function fromBytes(string $bytes, DateTimeImmutable $day): ?array
    {
        if (!str_starts_with($bytes, '%PDF')) {
            throw new RuntimeException('Speiseplan ist kein PDF.');
        }
        if ((int) $day->format('N') >= 6) {
            return [];
        }
        if (!class_exists(\Smalot\PdfParser\Parser::class)) {
            throw new RuntimeException('PDF-Unterstützung fehlt auf dem Server.');
        }

        try {
            $pdf = (new \Smalot\PdfParser\Parser())->parseContent($bytes);
        } catch (\Throwable $e) {
            throw new RuntimeException('Speiseplan-PDF ist beschädigt.');
        }

        foreach ($pdf->getPages() as $page) {
            $chunks = [];
            foreach ($page->getDataTm() as $row) {
                $chunks[] = ['x' => (float) $row[0][4], 'y' => (float) $row[0][5], 'text' => (string) $row[1]];
            }
            $menus = self::fromChunks($chunks, $day);
            if ($menus !== false) {
                return $menus;
            }
        }

        return null;
    }

    /**
     * Eine Seite auswerten.
     *
     * @param list<array{x:float, y:float, text:string}> $chunks PDF-Koordinaten (y wächst nach oben)
     * @return list<array{number:int, text:string}>|null|false  false = Seite gehört zu einer anderen Woche
     */
    public static function fromChunks(array $chunks, DateTimeImmutable $day): array|null|false
    {
        $charWidth = self::charWidth($chunks);

        // Spalten: Mitte der Tagesüberschriften "Mo" … "Fr"
        $dayX = [];
        foreach ($chunks as $c) {
            $t = trim($c['text']);
            if (in_array($t, self::DAYS, true) && !isset($dayX[$t])) {
                $dayX[$t] = $c['x'] + mb_strlen($t) * $charWidth * 1.1 / 2;
            }
        }
        $centers = array_values($dayX);
        sort($centers);
        $boundaries = [];
        for ($i = 1, $n = count($centers); $i < $n; $i++) {
            $boundaries[] = ($centers[$i - 1] + $centers[$i]) / 2;
        }

        $lines = self::lines($chunks, $charWidth, $boundaries);

        // Woche der Seite
        $week = null;
        foreach ($lines as $l) {
            if (preg_match('~Speiseplan\s+(\d{2})\.(\d{2})\.(\d{4})\s*-\s*\d{2}\.\d{2}\.\d{4}~u', $l['row'], $m)) {
                $week = (new DateTimeImmutable("{$m[3]}-{$m[2]}-{$m[1]}", $day->getTimezone()))->setTime(0, 0);
                break;
            }
        }
        if ($week === null) {
            return false;
        }
        $offset = (int) round(($day->setTime(0, 0)->getTimestamp() - $week->getTimestamp()) / 86400);
        if ($offset < 0 || $offset > 4) {
            return false;
        }

        // Zeilen: y der Beschriftungen
        $rowY = [];
        foreach ($lines as $l) {
            if (in_array($l['text'], self::ROWS, true) && !isset($rowY[$l['text']])) {
                $rowY[$l['text']] = $l['y'];
            }
        }
        if (count($dayX) !== 5 || !isset($rowY['Menü 1'], $rowY['Menü 2'], $rowY['Menü 3'])) {
            return null;
        }

        // Zeilenbänder [unten, oben) für Menü 1–3
        $labels = array_values(array_filter(self::ROWS, fn ($r) => isset($rowY[$r])));
        $bands = [];
        foreach ($labels as $i => $label) {
            $top = $i === 0 ? INF : self::boundary($rowY[$labels[$i - 1]], $rowY[$label]);
            $bottom = isset($labels[$i + 1]) ? self::boundary($rowY[$label], $rowY[$labels[$i + 1]]) : -INF;
            $bands[$label] = [$bottom, $top];
        }

        $targetX = $dayX[self::DAYS[$offset]];
        $menus = [];
        foreach ([1, 2, 3] as $n) {
            [$bottom, $top] = $bands['Menü ' . $n];
            $cell = [];
            foreach ($lines as $l) {
                if ($l['y'] >= $top || $l['y'] < $bottom || in_array($l['text'], self::ROWS, true)) {
                    continue;
                }
                $center = ($l['x_min'] + $l['x_max'] + mb_strlen($l['last']) * $charWidth) / 2;
                $nearest = null;
                foreach ($dayX as $d => $x) {
                    if ($nearest === null || abs($center - $x) < abs($center - $dayX[$nearest])) {
                        $nearest = $d;
                    }
                }
                if ($nearest === self::DAYS[$offset] && abs($center - $targetX) < 120) {
                    $cell[] = $l['text'];
                }
            }
            $menus[] = ['number' => $n, 'text' => implode(' · ', self::dishes($cell))];
        }

        $complete = !array_filter($menus, fn ($m) => $m['text'] === '');

        return $complete ? $menus : null;
    }

    /** Grenze zwischen zwei Zeilenbeschriftungen (y oben > y unten). */
    private static function boundary(float $upperLabelY, float $lowerLabelY): float
    {
        return min(($upperLabelY + $lowerLabelY) / 2, $lowerLabelY + self::ROW_OVERHANG);
    }

    /**
     * Textstücke zu Zeilen: erst nach Grundlinie gruppieren, dann innerhalb der Grundlinie an
     * großen Lücken trennen (andere Spalte). Leerzeichen stehen im PDF bereits in den Stücken –
     * deshalb direkt aneinanderhängen. `row` ist der Text der ganzen Grundlinie (für die Überschrift).
     *
     * @return list<array{y:float, x_min:float, x_max:float, last:string, text:string, row:string}>
     */
    private static function lines(array $chunks, float $charWidth, array $boundaries = []): array
    {
        usort($chunks, fn ($a, $b) => [$b['y'], $a['x']] <=> [$a['y'], $b['x']]);

        $rows = [];
        foreach ($chunks as $c) {
            $last = count($rows) - 1;
            if ($last >= 0 && abs($rows[$last]['y'] - $c['y']) <= self::LINE_TOLERANCE) {
                $rows[$last]['parts'][] = $c;
            } else {
                $rows[] = ['y' => $c['y'], 'parts' => [$c]];
            }
        }

        $out = [];
        foreach ($rows as $row) {
            usort($row['parts'], fn ($a, $b) => $a['x'] <=> $b['x']);
            $rowText = self::clean(implode(' ', array_column($row['parts'], 'text')));

            $segments = [];
            foreach ($row['parts'] as $c) {
                $end = $c['x'] + mb_strlen($c['text']) * $charWidth * 1.05;
                $i = count($segments) - 1;
                $gap = $i >= 0 ? $c['x'] - $segments[$i]['end'] : INF;
                // Eng stehende Nachbarspalten: an einer Spaltengrenze trennt schon eine kleine Lücke.
                $crosses = $i >= 0 && trim($c['text']) !== '' && array_filter(
                    $boundaries,
                    fn ($b) => $segments[$i]['start'] < $b && $c['x'] >= $b
                ) !== [];
                // Breitenschätzung ist bei Satzzeichen ungenau – an der Grenze reicht auch ein Wortende.
                $prev = $i >= 0 ? end($segments[$i]['parts'])['text'] : '';
                $splitHere = $crosses && ($gap > $charWidth || preg_match('~[\s,]$~u', $prev) === 1);
                if ($i >= 0 && $gap <= 4 * $charWidth && !$splitHere) {
                    $segments[$i]['parts'][] = $c;
                    $segments[$i]['end'] = max($segments[$i]['end'], $end);
                } else {
                    $segments[] = ['start' => $c['x'], 'end' => $end, 'parts' => [$c]];
                }
            }

            foreach ($segments as $seg) {
                $text = self::clean(implode('', array_column($seg['parts'], 'text')));
                $visible = array_values(array_filter($seg['parts'], fn ($p) => trim($p['text']) !== ''));
                if ($text === '' || !$visible) {
                    continue;
                }
                $out[] = [
                    'y'     => $row['y'],
                    'x_min' => $visible[0]['x'],
                    'x_max' => end($visible)['x'],
                    'last'  => trim(end($visible)['text']),
                    'text'  => $text,
                    'row'   => $rowText,
                ];
            }
        }

        return $out;
    }

    /** Mittlere Zeichenbreite aus Abständen benachbarter Stücke derselben Zeile. */
    private static function charWidth(array $chunks): float
    {
        usort($chunks, fn ($a, $b) => [$b['y'], $a['x']] <=> [$a['y'], $b['x']]);
        $samples = [];
        for ($i = 1, $n = count($chunks); $i < $n; $i++) {
            $prev = $chunks[$i - 1];
            $len = mb_strlen($prev['text']);
            $dx = $chunks[$i]['x'] - $prev['x'];
            if ($len >= 6 && abs($chunks[$i]['y'] - $prev['y']) <= self::LINE_TOLERANCE && $dx > 0 && $dx < $len * 8) {
                $samples[] = $dx / $len;
            }
        }
        if (!$samples) {
            return 4.7;
        }
        sort($samples);

        // Oberes Quartil: Leerzeichen sind schmaler und drücken den Median – lieber etwas breiter schätzen.
        return $samples[intdiv(count($samples) * 3, 4)];
    }

    /**
     * Zeilen einer Zelle zu Gerichten: Umbrüche und reine Allergen-Zeilen an das vorige Gericht.
     *
     * @param list<string> $lines
     * @return list<string>
     */
    private static function dishes(array $lines): array
    {
        $out = [];
        foreach ($lines as $line) {
            $i = count($out) - 1;
            if ($i >= 0 && self::continues($out[$i], $line)) {
                // "Brokkoli-Blumenkohl-" + "Rahmgemüse" ohne Leerzeichen, "Tomaten -" + "Sahnesauce" mit
                $out[$i] .= (preg_match('~\p{L}-$~u', $out[$i]) ? '' : ' ') . $line;
            } else {
                $out[] = $line;
            }
        }

        return $out;
    }

    private static function continues(string $prev, string $next): bool
    {
        if (self::isAllergenList($next)) {
            return true;
        }
        if (substr_count($prev, '(') > substr_count($prev, ')')) {
            return true;
        }
        if (preg_match('~[,(\-]$~u', $prev)) {
            return true;
        }
        $lastWord = mb_strtolower((string) preg_replace('~^.*\s~u', '', $prev));
        if (in_array($lastWord, self::CONNECTORS, true)) {
            return true;
        }
        // Folgezeile beginnt klein oder mit Klammer ("und Dill", "(Rind) g")
        if (preg_match('~^[\p{Ll}(]~u', $next)) {
            return true;
        }

        // Alleinstehendes Adjektiv ("Vegetarischer" / "Maultaschenauflauf")
        return !str_contains($prev, ' ') && preg_match('~\p{Ll}(er|es)$~u', $prev) === 1;
    }

    private static function isAllergenList(string $s): bool
    {
        return preg_match('~^(?:(?:\d{1,2}|[a-n]\d?)(?:,\s*|$))+$~u', $s) === 1;
    }

    private static function clean(string $s): string
    {
        return trim((string) preg_replace('~\s+~u', ' ', str_replace("\u{00A0}", ' ', $s)));
    }
}
