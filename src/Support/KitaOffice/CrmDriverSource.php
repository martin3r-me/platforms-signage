<?php

namespace Platform\Signage\Support\KitaOffice;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Telefonnummern der Fahrer aus einer CRM-Kontaktliste (platform-crm), z. B. "Fahrer Kita Office".
 *
 * Die Liste wird im Editor gewählt; am Bildschirm wird sie serverseitig über das Team der App
 * aufgelöst (eigenes Team oder dessen Root-Team) – das Gerät bekommt nie Kontaktdaten außer
 * Name + Nummer der Fahrer seiner Touren. Ohne installiertes CRM bleibt die Quelle leer.
 */
final class CrmDriverSource
{
    private const LIST_MODEL = \Platform\Crm\Models\CrmContactList::class;
    private const CACHE_SECONDS = 60;

    public static function available(): bool
    {
        return class_exists(self::LIST_MODEL);
    }

    /** @return list<array{id:int, label:string}> Kontaktlisten des Teams (inkl. Root-Team) für den Editor. */
    public static function listsForTeam(?int $teamId): array
    {
        if (!self::available() || !$teamId) {
            return [];
        }

        try {
            $model = self::LIST_MODEL;

            return $model::query()
                ->whereIn('team_id', self::teamIds($teamId))
                ->where('is_active', true)
                ->withCount('contacts')
                ->orderBy('name')
                ->get()
                ->map(fn ($l) => ['id' => (int) $l->id, 'label' => $l->name . ' (' . (int) $l->contacts_count . ')'])
                ->all();
        } catch (\Throwable $e) {
            return [];
        }
    }

    /**
     * Fahrer + Nummer aus der Liste. Ergebnis: ok, contacts (name/phone), list (Name), error.
     *
     * @return array{ok:bool, contacts:list<array{name:string, phone:string}>, list:?string, error:?string}
     */
    public static function contacts(int $teamId, int $listId): array
    {
        if (!self::available()) {
            return ['ok' => false, 'contacts' => [], 'list' => null, 'error' => 'CRM ist hier nicht installiert.'];
        }

        return Cache::remember('signage.kitaoffice.crm.' . $teamId . '.' . $listId, self::CACHE_SECONDS, function () use ($teamId, $listId) {
            try {
                $model = self::LIST_MODEL;
                $list = $model::query()->whereIn('team_id', self::teamIds($teamId))->find($listId);
                if (!$list) {
                    return ['ok' => false, 'contacts' => [], 'list' => null, 'error' => 'CRM-Kontaktliste nicht gefunden.'];
                }

                $contacts = [];
                $members = $list->contacts()
                    ->wherePivot('status', '!=', 'unsubscribed')
                    ->where('crm_contacts.is_active', true)
                    ->with(['phoneNumbers' => fn ($q) => $q->where('is_active', true)->with('phoneType')])
                    ->get();

                foreach ($members as $contact) {
                    $name = trim((string) $contact->full_name);
                    $phones = $contact->phoneNumbers->map(fn ($p) => [
                        'type'          => (string) ($p->phoneType?->code ?? ''),
                        'is_primary'    => (bool) $p->is_primary,
                        'national'      => (string) ($p->national ?? ''),
                        'international' => (string) ($p->international ?? ''),
                        'country_code'  => (string) ($p->country_code ?? ''),
                        'raw'           => (string) ($p->raw_input ?? ''),
                        'notes'         => (string) ($p->notes ?? ''),
                    ])->all();
                    $phone = self::pickPhone($phones);
                    if ($name !== '' && $phone !== null) {
                        $contacts[] = [
                            'name'          => mb_substr($name, 0, 80),
                            'phone'         => $phone,
                            'aliases'       => self::nicknames((string) ($contact->nickname ?? '')),
                            'whatsapp_only' => self::whatsappOnly($phones),
                        ];
                    }
                }

                return ['ok' => true, 'contacts' => $contacts, 'list' => (string) $list->name, 'error' => null];
            } catch (\Throwable $e) {
                Log::warning('Signage KitaOffice: CRM-Fahrerliste fehlgeschlagen', ['list_id' => $listId, 'message' => $e->getMessage()]);

                return ['ok' => false, 'contacts' => [], 'list' => null, 'error' => 'CRM-Kontaktliste nicht lesbar.'];
            }
        });
    }

    /**
     * Beste Nummer eines Kontakts: Mobil vor anderen, primär vor nicht-primär. Deutsche Nummern
     * national ("0170 0000001"), ausländische international ("+34600000001").
     *
     * @param list<array{type:string, is_primary:bool, national:string, international:string, country_code:string, raw:string}> $phones
     */
    public static function pickPhone(array $phones): ?string
    {
        if ($phones === []) {
            return null;
        }

        usort($phones, fn ($a, $b) => [strtoupper($b['type']) === 'MOBILE', $b['is_primary']] <=> [strtoupper($a['type']) === 'MOBILE', $a['is_primary']]);
        $p = $phones[0];

        $number = strtoupper($p['country_code']) === 'DE' && $p['national'] !== ''
            ? $p['national']
            : ($p['international'] !== '' ? $p['international'] : $p['raw']);
        $number = trim($number);

        return $number !== '' ? mb_substr($number, 0, 40) : null;
    }

    /** Spitzname(n) aus dem CRM, mehrere durch Komma/Semikolon/Schrägstrich getrennt ("Micha, Michi"). */
    public static function nicknames(string $nickname): array
    {
        $parts = preg_split('~\s*[,;/]\s*~u', trim($nickname)) ?: [];

        return array_values(array_filter(array_map(fn ($p) => mb_substr(trim($p), 0, 80), $parts), fn ($p) => $p !== ''));
    }

    /** "Nur über WhatsApp" steht als Vermerk an der Nummer (Notiz enthält "nur" und "WhatsApp"). */
    public static function whatsappOnly(array $phones): bool
    {
        foreach ($phones as $p) {
            $n = mb_strtolower((string) ($p['notes'] ?? ''));
            if (str_contains($n, 'whatsapp') && str_contains($n, 'nur')) {
                return true;
            }
        }

        return false;
    }

    /** @return list<int> Team der App und dessen Root-Team (CRM-Listen liegen meist im Root). */
    private static function teamIds(int $teamId): array
    {
        $ids = [$teamId];
        try {
            $root = \Platform\Core\Models\Team::find($teamId)?->getRootTeam();
            if ($root) {
                $ids[] = (int) $root->id;
            }
        } catch (\Throwable $e) {
            // Ohne Team-Hierarchie nur das eigene Team.
        }

        return array_values(array_unique($ids));
    }
}
