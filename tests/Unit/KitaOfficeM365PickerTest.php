<?php

namespace Platform\Signage\Tests\Unit;

use Illuminate\Container\Container;
use PHPUnit\Framework\TestCase;
use Platform\Core\Models\User;
use Platform\Signage\Support\KitaOffice\KitaOfficeConfig;
use Platform\Signage\Support\KitaOffice\M365Source;

/**
 * Auswahl von Kalender-Gruppe und Speiseplan (Datei oder Ordner) im Editor:
 * Bereinigung der gespeicherten Kennungen und die Graph-Abfragen des Browsers
 * (gegen eine nachgebaute Graph-API, ohne Netz).
 */
class KitaOfficeM365PickerTest extends TestCase
{
    private const API = 'Platform\\UserConnectors\\Services\\Microsoft365\\Microsoft365ApiService';

    private FakeGraph $graph;

    protected function setUp(): void
    {
        $this->graph = new FakeGraph();
        $container = new Container();
        $container->instance(self::API, $this->graph);
        Container::setInstance($container);
    }

    protected function tearDown(): void
    {
        Container::setInstance(null);
    }

    private function user(): User
    {
        return (new \ReflectionClass(User::class))->newInstanceWithoutConstructor();
    }

    public function test_drive_item_is_sanitized(): void
    {
        $this->assertSame(
            ['drive_id' => 'b!AbC_-1', 'item_id' => '01XYZ', 'label' => 'AG - KITA OFFICE › Dokumente', 'kind' => 'folder'],
            KitaOfficeConfig::driveItem(['drive_id' => ' b!AbC_-1 ', 'item_id' => '01XYZ', 'label' => 'AG - KITA OFFICE › Dokumente', 'evil' => 1])
        );
        $this->assertSame('file', KitaOfficeConfig::driveItem(['drive_id' => 'b!x', 'item_id' => '1', 'kind' => 'file'])['kind']);
        $this->assertSame('folder', KitaOfficeConfig::driveItem(['drive_id' => 'b!x', 'item_id' => '1', 'kind' => 'evil'])['kind']);
        $this->assertNull(KitaOfficeConfig::driveItem(['drive_id' => 'b!x', 'item_id' => '../../me']));
        $this->assertNull(KitaOfficeConfig::driveItem(['drive_id' => 'a/b', 'item_id' => '1']));
        $this->assertNull(KitaOfficeConfig::driveItem('b!x'));
        $this->assertNull(KitaOfficeConfig::sanitize([])['menu_folder_item']);
        $this->assertSame('root', KitaOfficeConfig::sanitize(['menu_folder_item' => ['drive_id' => 'b!x', 'item_id' => 'root']])['menu_folder_item']['item_id']);
    }

    public function test_selected_item_wins_over_link(): void
    {
        $item = ['drive_id' => 'b!x', 'item_id' => '1', 'label' => '', 'kind' => 'folder'];
        $url = 'https://broichcatering.sharepoint.com/:f:/s/kita/abc';

        $this->assertSame($item, KitaOfficeConfig::source(['menu_folder_item' => $item, 'menu_folder_url' => $url], 'menu_folder_item', 'menu_folder_url'));
        $this->assertSame($url, KitaOfficeConfig::source(['menu_folder_item' => null, 'menu_folder_url' => $url], 'menu_folder_item', 'menu_folder_url'));
        $this->assertNull(KitaOfficeConfig::source(['menu_folder_item' => null, 'menu_folder_url' => ''], 'menu_folder_item', 'menu_folder_url'));
    }

    public function test_groups_lists_only_unified_groups_sorted_across_pages(): void
    {
        $this->graph->responses['/me/memberOf'] = ['value' => [
            ['@odata.type' => '#microsoft.graph.group', 'id' => 'g2', 'displayName' => 'Zentrale', 'groupTypes' => ['Unified']],
            ['@odata.type' => '#microsoft.graph.group', 'id' => 'sec', 'displayName' => 'Sicherheitsgruppe', 'groupTypes' => []],
            ['@odata.type' => '#microsoft.graph.directoryRole', 'id' => 'role', 'displayName' => 'Admin'],
        ], '@odata.nextLink' => 'https://graph/next'];
        $this->graph->responses['https://graph/next'] = ['value' => [
            ['@odata.type' => '#microsoft.graph.group', 'id' => 'g1', 'displayName' => 'AG - KITA OFFICE', 'groupTypes' => ['Unified']],
        ]];

        $this->assertSame(
            [['id' => 'g1', 'name' => 'AG - KITA OFFICE'], ['id' => 'g2', 'name' => 'Zentrale']],
            M365Source::groups($this->user(), 5)
        );
        $this->assertSame(5, $this->graph->connectionId);
    }

    public function test_browse_walks_groups_libraries_and_folders(): void
    {
        $this->graph->responses['/me/memberOf'] = ['value' => [
            ['@odata.type' => '#microsoft.graph.group', 'id' => 'g1', 'displayName' => 'AG - KITA OFFICE', 'groupTypes' => ['Unified']],
        ]];
        $this->graph->responses['/me/followedSites'] = ['value' => [['id' => 'site,1,2', 'displayName' => 'Logistik']]];
        $this->assertSame(
            [['type' => 'group', 'id' => 'g1', 'name' => 'AG - KITA OFFICE'], ['type' => 'site', 'id' => 'site,1,2', 'name' => 'Logistik']],
            M365Source::browse($this->user(), 5, [])
        );

        $this->graph->responses['/groups/g1/drives'] = ['value' => [['id' => 'b!d1', 'name' => 'Dokumente']]];
        $this->assertSame(
            [['type' => 'drive', 'drive_id' => 'b!d1', 'item_id' => 'root', 'name' => 'Dokumente']],
            M365Source::browse($this->user(), 5, ['type' => 'group', 'id' => 'g1'])
        );

        $this->graph->responses['/drives/b!d1/root/children'] = ['value' => [
            ['id' => 'f2', 'name' => 'Speisepläne', 'folder' => ['childCount' => 3]],
            ['id' => 'x1', 'name' => 'Telefonliste Logistik.xlsx', 'file' => []],
            ['id' => 'w1', 'name' => 'Notiz.docx', 'file' => []],
            ['id' => 'f1', 'name' => 'Archiv', 'folder' => []],
        ]];
        $this->assertSame(['Archiv', 'Speisepläne'], array_column(M365Source::browse($this->user(), 5, ['type' => 'folder', 'drive_id' => 'b!d1', 'item_id' => 'root']), 'name'));
        $this->assertSame(
            ['folder', 'folder', 'file'],
            array_column(M365Source::browse($this->user(), 5, ['type' => 'folder', 'drive_id' => 'b!d1', 'item_id' => 'root'], '.xlsx'), 'type')
        );

        $this->graph->responses['/drives/b!d1/items/f2/children'] = ['value' => []];
        $this->assertSame([], M365Source::browse($this->user(), 5, ['type' => 'folder', 'drive_id' => 'b!d1', 'item_id' => 'f2']));
    }

    public function test_probe_menu_looks_for_month_file_in_selected_folder(): void
    {
        $this->graph->responses['/drives/b!d1/items/f2'] = ['id' => 'f2', 'folder' => []];
        $this->graph->fallback = function (string $path) {
            if (str_starts_with($path, '/drives/b!d1/items/f2:/' . date('Y') . '/Speiseplan ')) {
                // Monatsdatei gefunden, aber Download-URL zeigt nicht auf SharePoint → wird nicht geladen.
                return ['id' => 'm', 'name' => 'Speiseplan.docx', 'file' => [], '@microsoft.graph.downloadUrl' => 'https://evil.example.com/x'];
            }

            return null;
        };

        $result = M365Source::probeMenu($this->user(), 5, ['drive_id' => 'b!d1', 'item_id' => 'f2', 'label' => '', 'kind' => 'folder'], '{JJJJ}/Speiseplan {Monat}.docx');

        $this->assertSame('Datei ist nicht herunterladbar.', $result);
    }

    public function test_menu_file_selected_directly_ignores_month_pattern(): void
    {
        $this->graph->responses['/drives/b!d1/items/w1'] = ['id' => 'w1', 'name' => 'Speiseplan.docx', 'file' => [], '@microsoft.graph.downloadUrl' => 'https://evil.example.com/x'];

        // Kein Aufruf mit Monatspfad – sonst würfe FakeGraph "Unerwarteter Graph-Aufruf".
        $result = M365Source::probeMenu($this->user(), 5, ['drive_id' => 'b!d1', 'item_id' => 'w1', 'label' => '', 'kind' => 'file'], '{JJJJ}/x.docx');

        $this->assertSame('Datei ist nicht herunterladbar.', $result);
    }

    public function test_month_file_names(): void
    {
        $nov = new \DateTimeImmutable('2026-11-26');
        $this->assertTrue(\Platform\Signage\Support\KitaOffice\OfficeFiles::isMonthFile('Speiseplan November 2026.pdf', $nov));
        $this->assertTrue(\Platform\Signage\Support\KitaOffice\OfficeFiles::isMonthFile('11_november_2026_Kita.DOCX', $nov));
        $this->assertFalse(\Platform\Signage\Support\KitaOffice\OfficeFiles::isMonthFile('Speiseplan November 2025.pdf', $nov));
        $this->assertFalse(\Platform\Signage\Support\KitaOffice\OfficeFiles::isMonthFile('Speiseplan Dezember 2026.pdf', $nov));
        $this->assertFalse(\Platform\Signage\Support\KitaOffice\OfficeFiles::isMonthFile('Speiseplan November 2026.xlsx', $nov));
        $this->assertTrue(\Platform\Signage\Support\KitaOffice\OfficeFiles::isMonthFile('Speiseplan Maerz 2027.pdf', new \DateTimeImmutable('2027-03-01')));
    }

    public function test_month_file_is_found_when_pattern_misses(): void
    {
        $month = \Platform\Signage\Support\KitaOffice\OfficeFiles::monthName(new \DateTimeImmutable('now', new \DateTimeZone('Europe/Berlin')));
        $year = date('Y');
        $this->graph->responses['/drives/b!d1/items/f2'] = ['id' => 'f2', 'folder' => []];
        $this->graph->responses['/drives/b!d1/items/f2/children'] = ['value' => [
            ['id' => 'old', 'name' => "Speiseplan $month " . ($year - 1) . '.pdf', 'file' => []],
            ['id' => 'y', 'name' => $year, 'folder' => []],
            ['id' => 'misc', 'name' => 'Archiv', 'folder' => []],
        ]];
        $this->graph->responses["/drives/b!d1/items/y/children"] = ['value' => [
            ['id' => 'v1', 'name' => "Speiseplan $month $year.docx", 'file' => [], 'lastModifiedDateTime' => '2026-01-01T00:00:00Z'],
            ['id' => 'v2', 'name' => "Speiseplan $month $year (neu).pdf", 'file' => [], 'lastModifiedDateTime' => '2026-02-01T00:00:00Z'],
        ]];
        $this->graph->responses['/drives/b!d1/items/v2'] = ['id' => 'v2', 'name' => 'x.pdf', 'file' => [], '@microsoft.graph.downloadUrl' => 'https://evil.example.com/x'];
        $this->graph->fallback = fn (string $path) => str_contains($path, ':/') ? throw new NotFound() : null;

        $result = M365Source::probeMenu($this->user(), 5, ['drive_id' => 'b!d1', 'item_id' => 'f2', 'label' => '', 'kind' => 'folder'], '{JJJJ}/{MM}/Plan.docx');

        // Gefunden wurde die neueste passende Datei im Jahresordner; Archiv wurde nicht durchsucht.
        $this->assertSame('Datei ist nicht herunterladbar.', $result);
        $this->assertContains('/drives/b!d1/items/v2', $this->graph->calls);
        $this->assertNotContains('/drives/b!d1/items/misc/children', $this->graph->calls);
    }

    public function test_tour_plan_month_file_is_found_in_folder(): void
    {
        $now = new \DateTimeImmutable('now', new \DateTimeZone('Europe/Berlin'));
        $this->graph->responses['/drives/b!d1/items/t1'] = ['id' => 't1', 'folder' => []];
        $this->graph->responses['/drives/b!d1/items/t1/children'] = ['value' => [
            ['id' => 'prev', 'name' => 'Tourenplan_' . $now->modify('first day of last month')->format('m_Y') . '_Kita.xlsx', 'file' => []],
            ['id' => 'cur', 'name' => 'Tourenplan_' . $now->format('m_Y') . '_Kita.xlsx', 'file' => []],
            ['id' => 'menu', 'name' => 'Speiseplan ' . \Platform\Signage\Support\KitaOffice\OfficeFiles::monthName($now) . ' ' . $now->format('Y') . '.pdf', 'file' => []],
        ]];
        $this->graph->responses['/drives/b!d1/items/cur'] = ['id' => 'cur', 'name' => 'x.xlsx', 'file' => [], '@microsoft.graph.downloadUrl' => 'https://evil.example.com/x'];
        $this->graph->fallback = fn (string $path) => str_contains($path, ':/') ? throw new NotFound() : null;

        $result = M365Source::probeTours($this->user(), 5, ['drive_id' => 'b!d1', 'item_id' => 't1', 'label' => '', 'kind' => 'folder'], 'Plan.xlsx');

        $this->assertSame('Datei ist nicht herunterladbar.', $result);
        $this->assertContains('/drives/b!d1/items/cur', $this->graph->calls);
        $this->assertNotContains('/drives/b!d1/items/menu', $this->graph->calls);
    }

    public function test_probe_reports_missing_month_file_only_for_folders(): void
    {
        $this->graph->responses['/drives/b!d1/items/f2'] = ['id' => 'f2', 'folder' => []];
        $this->graph->fallback = fn (string $path) => throw new NotFound();

        $result = M365Source::probeMenu($this->user(), 5, ['drive_id' => 'b!d1', 'item_id' => 'f2', 'label' => '', 'kind' => 'folder'], '{JJJJ}/x.docx');
        $this->assertStringStartsWith('Für diesen Monat keine Datei gefunden (weder „' . date('Y') . '/x.docx“', $result);
    }
}

/** 404 aus user-connectors (Namensraum zählt für die Fehlerzuordnung). */
class NotFound extends \RuntimeException
{
    public function __construct()
    {
        parent::__construct('itemNotFound', 404);
    }
}

/** Nachbau der Graph-API aus user-connectors (get/getNextPage/forConnection/segment). */
class FakeGraph
{
    public array $responses = [];
    public ?\Closure $fallback = null;
    public ?int $connectionId = null;
    /** @var list<string> */
    public array $calls = [];

    public function forConnection(?int $connectionId): static
    {
        $this->connectionId = $connectionId;

        return $this;
    }

    public static function segment(string $value): string
    {
        return rawurlencode($value);
    }

    public function get($user, string $path, array $query = [], array $headers = []): array
    {
        $path = rawurldecode($path);
        $this->calls[] = $path;
        if (array_key_exists($path, $this->responses)) {
            return $this->responses[$path];
        }
        if ($this->fallback && ($hit = ($this->fallback)($path)) !== null) {
            return $hit;
        }

        throw new \RuntimeException('Unerwarteter Graph-Aufruf: ' . $path);
    }

    public function getNextPage($user, string $nextLink, array $headers = []): array
    {
        return $this->get($user, $nextLink);
    }
}
