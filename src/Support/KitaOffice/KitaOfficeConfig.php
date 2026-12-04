<?php

namespace Platform\Signage\Support\KitaOffice;

/**
 * Konfiguration der Kita-Office-App (app_type=kitaoffice): Standardwerte und
 * Bereinigung. Wird vom Editor beim Speichern und vom Vorschau-Endpoint genutzt,
 * damit beide dieselben Regeln anwenden. Reine Logik, ohne Laravel.
 *
 * Fachliche Regeln (Fahrer-Aliase, "nur WhatsApp", Einrichtungstelefone) stammen aus
 * Patricks Prototyp und sind hier bewusst KONFIGURATION statt Code: sie ändern sich
 * mit dem Personal.
 */
final class KitaOfficeConfig
{
    public const MAX_LIST = 100;
    public const THEMES = ['dark', 'light', 'auto'];
    public const TOUR_SOURCES = ['sharepoint', 'dedefleet'];

    /**
     * Schreibweisen im Tourenplan → Name in der Telefonliste/im CRM. Immer aktiv (auch in schon
     * gespeicherten Apps); Einträge im Editor mit gleichem "Von" haben Vorrang.
     */
    public const STANDARD_ALIASES = [
        ['from' => 'Mimi', 'to' => 'Hicham'],
        ['from' => 'Serdat', 'to' => 'Sedat'],
        ['from' => 'Thomas G', 'to' => 'Thomas Giesecke'],
        ['from' => 'T. Giesecke', 'to' => 'Thomas Giesecke'],
        ['from' => 'Micha', 'to' => 'Michael Dorffmann'],
        ['from' => 'Daniel', 'to' => 'Daniel Zavoianu'],
    ];
    public const DEFAULT_TOUR_PATTERN = 'Tourenplan_{MM}_{JJJJ}_Kita.xlsx';

    public static function defaults(): array
    {
        return [
            'title'                   => 'Kita Office Dashboard',
            'theme'                   => 'light',  // light | dark | auto (hell 7–19 Uhr)
            'logo_media_id'           => null,     // Bild aus der Medienbibliothek
            'box_strip_prefixes'      => ['DRK Kita', 'Familienzentrum'],
            'meinconnect_connection_id' => null,
            'dedefleet_connection_id' => null,
            'crm_contact_list_id'     => null, // CRM-Kontaktliste mit den Fahrern (Telefonnummern)
            'tour_source'             => 'sharepoint', // sharepoint (Excel-Tourenplan) | dedefleet
            'tour_folder_item'        => null, // Tourenplan: Excel-Datei oder Ordner mit Monatsdateien
            'tour_file_pattern'       => self::DEFAULT_TOUR_PATTERN,
            // Microsoft 365 (platform-user-connectors): Connection des speichernden Users
            'm365_connection_id'      => null,
            'calendar_group_id'       => '',   // M365-Gruppe (im Editor ausgewählt)
            'calendar_group_name'     => '',   // nur Anzeige im Editor
            'calendar_days'           => 7,
            'menu_folder_url'         => '',   // SharePoint-Link auf den Ordner "Speisepläne"
            'menu_folder_item'        => null, // im Editor ausgewählte Datei oder Ordner (hat Vorrang vor dem Link)
            'menu_file_pattern'       => OfficeFiles::DEFAULT_MENU_PATTERN,
            'city'                    => 'Düsseldorf',
            'latitude'                => 51.23,
            'longitude'               => 6.78,
            'boxes_per_page'          => 3,
            'box_page_seconds'        => 20,
            'offline_minutes'         => 5,
            'door_warning_minutes'    => 5,
            'door_warning_until'      => '11:00',
            'hide_pickups'            => true,
            'strip_prefixes'          => ['Onway'],
            'driver_aliases'          => [],   // zusätzlich zu STANDARD_ALIASES
            'whatsapp_only'           => ['Hicham', 'Salim'],
            'drivers'                 => [],   // [{name, phone}] – manuelle Ergänzung zur CRM-Fahrerliste
            'facility_phones'         => [
                ['match' => 'Lebensbaum', 'phone' => '02161 9023605'],
                ['match' => 'Herrenshoff', 'phone' => '02161 644105'],
            ],
        ];
    }

    /** Bereinigt eine (ggf. vom Client stammende) Konfiguration. */
    public static function sanitize(array $cfg): array
    {
        $d = self::defaults();

        $id = static fn ($v) => is_numeric($v) && (int) $v > 0 ? (int) $v : null;
        $str = static fn ($v, int $max) => mb_substr(trim((string) $v), 0, $max);
        $int = static fn ($v, int $min, int $max, int $def) => is_numeric($v) ? max($min, min($max, (int) $v)) : $def;
        $float = static fn ($v, float $min, float $max, float $def) => is_numeric($v) ? max($min, min($max, (float) $v)) : $def;

        $until = (string) ($cfg['door_warning_until'] ?? $d['door_warning_until']);
        if (!preg_match('~^([01]\d|2[0-3]):[0-5]\d$~', $until)) {
            $until = $d['door_warning_until'];
        }

        return [
            'title'                     => $str($cfg['title'] ?? $d['title'], 120),
            'theme'                     => in_array($cfg['theme'] ?? null, self::THEMES, true) ? $cfg['theme'] : $d['theme'],
            'logo_media_id'             => $id($cfg['logo_media_id'] ?? null),
            'box_strip_prefixes'        => self::strings($cfg['box_strip_prefixes'] ?? $d['box_strip_prefixes'], 60),
            'meinconnect_connection_id' => $id($cfg['meinconnect_connection_id'] ?? null),
            'dedefleet_connection_id'   => $id($cfg['dedefleet_connection_id'] ?? null),
            'crm_contact_list_id'       => $id($cfg['crm_contact_list_id'] ?? null),
            // Ohne Angabe: bestehende Apps mit DedeFleet-Verbindung bleiben bei DedeFleet.
            'tour_source'               => in_array($cfg['tour_source'] ?? null, self::TOUR_SOURCES, true)
                ? $cfg['tour_source']
                : (!empty($cfg['dedefleet_connection_id']) ? 'dedefleet' : 'sharepoint'),
            'tour_folder_item'          => self::driveItem($cfg['tour_folder_item'] ?? null),
            'tour_file_pattern'         => self::filePattern($cfg['tour_file_pattern'] ?? '', ['xlsx'], self::DEFAULT_TOUR_PATTERN),
            'm365_connection_id'        => $id($cfg['m365_connection_id'] ?? null),
            'calendar_group_id'         => self::guid($cfg['calendar_group_id'] ?? $d['calendar_group_id']),
            'calendar_group_name'       => $str($cfg['calendar_group_name'] ?? '', 200),
            'calendar_days'             => $int($cfg['calendar_days'] ?? null, 1, 31, $d['calendar_days']),
            'menu_folder_url'           => self::sharePointUrl($cfg['menu_folder_url'] ?? ''),
            'menu_folder_item'          => self::driveItem($cfg['menu_folder_item'] ?? null),
            'menu_file_pattern'         => self::pattern($cfg['menu_file_pattern'] ?? $d['menu_file_pattern']),
            'city'                      => $str($cfg['city'] ?? $d['city'], 80),
            'latitude'                  => $float($cfg['latitude'] ?? null, -90, 90, $d['latitude']),
            'longitude'                 => $float($cfg['longitude'] ?? null, -180, 180, $d['longitude']),
            'boxes_per_page'            => $int($cfg['boxes_per_page'] ?? null, 1, 8, $d['boxes_per_page']),
            'box_page_seconds'          => $int($cfg['box_page_seconds'] ?? null, 5, 300, $d['box_page_seconds']),
            'offline_minutes'           => $int($cfg['offline_minutes'] ?? null, 1, 120, $d['offline_minutes']),
            'door_warning_minutes'      => $int($cfg['door_warning_minutes'] ?? null, 1, 120, $d['door_warning_minutes']),
            'door_warning_until'        => $until,
            'hide_pickups'              => (bool) ($cfg['hide_pickups'] ?? $d['hide_pickups']),
            'strip_prefixes'            => self::strings($cfg['strip_prefixes'] ?? $d['strip_prefixes'], 60),
            'driver_aliases'            => self::rows($cfg['driver_aliases'] ?? $d['driver_aliases'], ['from' => 80, 'to' => 80], ['from', 'to']),
            'whatsapp_only'             => self::strings($cfg['whatsapp_only'] ?? $d['whatsapp_only'], 80),
            'drivers'                   => self::rows($cfg['drivers'] ?? [], ['name' => 80, 'phone' => 40], ['name', 'phone']),
            'facility_phones'           => self::rows($cfg['facility_phones'] ?? $d['facility_phones'], ['match' => 80, 'phone' => 40], ['match', 'phone']),
        ];
    }

    private static function guid($v): string
    {
        $v = trim((string) (is_scalar($v) ? $v : ''));

        return preg_match('~^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$~i', $v) ? $v : '';
    }

    /** Nur https-Links auf SharePoint/OneDrive for Business – andere Ziele nie an Graph geben. */
    private static function sharePointUrl($v): string
    {
        $v = trim((string) (is_scalar($v) ? $v : ''));
        $host = (string) parse_url($v, PHP_URL_HOST);

        return strlen($v) <= 2000 && str_starts_with($v, 'https://') && preg_match('~(^|\.)sharepoint\.com$~i', $host) ? $v : '';
    }

    /**
     * Im Editor ausgewählte SharePoint-Datei bzw. -Ordner: feste Graph-Kennung (Laufwerk + Element)
     * statt Freigabelink – übersteht Umbenennen/Verschieben, läuft nicht ab. `label` ist nur Anzeige.
     *
     * `kind` = file (Datei direkt) | folder (Monatsdatei per Muster darin).
     *
     * @return array{drive_id:string, item_id:string, label:string, kind:string}|null
     */
    public static function driveItem($v): ?array
    {
        if (!is_array($v)) {
            return null;
        }
        $drive = trim((string) (is_scalar($v['drive_id'] ?? null) ? $v['drive_id'] : ''));
        $item = trim((string) (is_scalar($v['item_id'] ?? null) ? $v['item_id'] : ''));
        $ok = static fn (string $s) => preg_match('~^[A-Za-z0-9!_\-]{1,200}$~', $s) === 1;
        if (!$ok($drive) || !$ok($item)) {
            return null;
        }
        $label = is_scalar($v['label'] ?? null) ? mb_substr(trim((string) $v['label']), 0, 300) : '';

        $kind = ($v['kind'] ?? null) === 'file' ? 'file' : 'folder';

        return ['drive_id' => $drive, 'item_id' => $item, 'label' => $label, 'kind' => $kind];
    }

    /** Quelle für Graph: ausgewählte Datei/Ordner, sonst der Link, sonst null. */
    public static function source(array $config, string $item, string $url): array|string|null
    {
        if (!empty($config[$item])) {
            return $config[$item];
        }

        return ($config[$url] ?? '') !== '' ? $config[$url] : null;
    }

    /** Dateimuster relativ zum Ordner: keine "..", Endung aus $ext, sonst Standard. */
    private static function filePattern($v, array $ext, string $default): string
    {
        $v = trim((string) (is_scalar($v) ? $v : ''));

        return $v !== '' && mb_strlen($v) <= 200 && !str_contains($v, '..') && preg_match('~\.(' . implode('|', $ext) . ')$~i', $v)
            ? ltrim($v, '/')
            : $default;
    }

    private static function pattern($v): string
    {
        $v = trim((string) (is_scalar($v) ? $v : ''));

        return $v !== '' && mb_strlen($v) <= 200 && !str_contains($v, '..') && preg_match('~\.(docx|pdf)$~i', $v)
            ? ltrim($v, '/')
            : OfficeFiles::DEFAULT_MENU_PATTERN;
    }

    /** Liste von Strings; akzeptiert auch kommagetrennten Text aus einem Eingabefeld. */
    private static function strings($value, int $max): array
    {
        if (is_string($value)) {
            $value = preg_split('~[,;\n]~', $value) ?: [];
        }
        if (!is_array($value)) {
            return [];
        }

        $out = [];
        foreach ($value as $v) {
            $v = mb_substr(trim((string) (is_scalar($v) ? $v : '')), 0, $max);
            if ($v !== '') {
                $out[] = $v;
            }
        }

        return array_slice(array_values(array_unique($out)), 0, self::MAX_LIST);
    }

    /**
     * @param array<string,int> $fields  Feld => Maximallänge
     * @param list<string>      $required Zeilen ohne diese Felder werden verworfen
     */
    private static function rows($value, array $fields, array $required): array
    {
        if (!is_array($value)) {
            return [];
        }

        $out = [];
        foreach ($value as $row) {
            if (!is_array($row)) {
                continue;
            }
            $clean = [];
            foreach ($fields as $f => $max) {
                $clean[$f] = mb_substr(trim((string) (is_scalar($row[$f] ?? null) ? $row[$f] : '')), 0, $max);
            }
            foreach ($required as $f) {
                if ($clean[$f] === '') {
                    continue 2;
                }
            }
            $out[] = $clean;
        }

        return array_slice($out, 0, self::MAX_LIST);
    }
}
