<x-ui-page>
    <x-slot name="navbar">
        <x-ui-page-navbar title="Kita-Office-App" />
    </x-slot>

    <x-slot name="actionbar">
        <x-ui-page-actionbar :breadcrumbs="[
            ['label' => 'Digital Signage', 'href' => route('signage.dashboard'), 'icon' => 'tv'],
            ['label' => 'Medien', 'href' => route('signage.media.index')],
            ['label' => $mediaId ? 'Kita Office bearbeiten' : 'Kita Office hinzufügen'],
        ]" />
    </x-slot>

    <x-ui-page-container>
        <div class="max-w-3xl mx-auto space-y-6 pt-4"
             x-data="{
                cfg: @entangle('config'),
                send() {
                    const f = $refs.frame;
                    if (!f || !f.contentWindow) return;
                    const config = JSON.parse(JSON.stringify(this.cfg));
                    config.endpoint = @js($dataEndpoint);
                    config.preview_config = true;
                    config.logo_url = (@js($logoUrls))[this.cfg.logo_media_id] || null;
                    f.contentWindow.postMessage({ __signagePreview: true, app_type: 'kitaoffice', config: config }, '*');
                },
                addRow(list, row) { this.cfg[list] = (this.cfg[list] || []).concat([row]); this.send(); },
                removeRow(list, i) { this.cfg[list].splice(i, 1); this.send(); },
                csv(list) { return (this.cfg[list] || []).join(', '); },
                setCsv(list, v) { this.cfg[list] = v.split(',').map(s => s.trim()).filter(Boolean); },
                init() {
                    window.addEventListener('message', (e) => { if (e.data && e.data.__signagePreviewReady) this.send(); });
                }
             }"
             x-on:input.debounce.400ms="send()"
             x-on:kitaoffice-config-updated.window="$nextTick(() => send())">

            <x-signage-panel icon="eye" title="Vorschau" subtitle="Live-Daten mit deinen Verbindungen">
                <div class="p-4">
                    <div class="relative w-full mx-auto aspect-video rounded-lg overflow-hidden border border-[var(--ui-border)]/40 bg-black">
                        <iframe x-ref="frame" src="{{ route('signage.apps.preview-live') }}" class="absolute inset-0 w-full h-full" x-on:load="send()"></iframe>
                    </div>
                </div>
            </x-signage-panel>

            <form wire:submit="save" class="space-y-6">
                <x-signage-panel icon="building-office" title="Allgemein" subtitle="Kopfzeile mit Datum, KW, Wetter und Uhr">
                    <div class="space-y-4 p-4">
                        <div>
                            <x-ui-input-text name="name" label="Name (intern)" wire:model="name" placeholder="z.B. Kita Office Büro" />
                            @error('name')<span class="text-xs text-red-600">{{ $message }}</span>@enderror
                        </div>
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                            <div>
                                <label class="block text-sm font-medium text-[var(--ui-secondary)] mb-1">Überschrift</label>
                                <input type="text" x-model="cfg.title" class="w-full px-3 py-2 rounded-lg border border-[var(--ui-border)] text-sm">
                            </div>
                            <div>
                                <label class="block text-sm font-medium text-[var(--ui-secondary)] mb-1">Darstellung</label>
                                <select x-model="cfg.theme" x-on:change="send()" class="w-full px-3 py-2 rounded-lg border border-[var(--ui-border)] bg-white text-sm">
                                    <option value="light">Hell</option>
                                    <option value="dark">Dunkel</option>
                                    <option value="auto">Automatisch (hell 7–19 Uhr)</option>
                                </select>
                            </div>
                            <div>
                                <label class="block text-sm font-medium text-[var(--ui-secondary)] mb-1">Logo</label>
                                <select x-model="cfg.logo_media_id" x-on:change="send()" class="w-full px-3 py-2 rounded-lg border border-[var(--ui-border)] bg-white text-sm">
                                    <option value="">– kein Logo –</option>
                                    @foreach($logoImages as $img)
                                        <option value="{{ $img['id'] }}">{{ $img['name'] }}</option>
                                    @endforeach
                                </select>
                                <span class="text-xs text-[var(--ui-muted)]">Bild aus der Medienbibliothek (z. B. BIOLOGISCH-Logo hochladen).</span>
                            </div>
                            <div>
                                <label class="block text-sm font-medium text-[var(--ui-secondary)] mb-1">Wetter-Ort</label>
                                <input type="text" x-model="cfg.city" class="w-full px-3 py-2 rounded-lg border border-[var(--ui-border)] text-sm">
                            </div>
                            <div>
                                <label class="block text-sm font-medium text-[var(--ui-secondary)] mb-1">Breitengrad</label>
                                <input type="number" step="0.01" x-model.number="cfg.latitude" class="w-full px-3 py-2 rounded-lg border border-[var(--ui-border)] text-sm">
                            </div>
                            <div>
                                <label class="block text-sm font-medium text-[var(--ui-secondary)] mb-1">Längengrad</label>
                                <input type="number" step="0.01" x-model.number="cfg.longitude" class="w-full px-3 py-2 rounded-lg border border-[var(--ui-border)] text-sm">
                            </div>
                        </div>
                    </div>
                </x-signage-panel>

                <x-signage-panel icon="fire" title="CoolCooking-Boxen" subtitle="Gerätestatus aus einer MeinConnect-Gastfreigabe">
                    <div class="space-y-4 p-4">
                        @unless($meinconnectPresent)
                            <div class="p-3 rounded bg-amber-50 border border-amber-200 text-amber-800 text-sm">
                                Die MeinConnect-Integration ist hier nicht aktiv – der Bereich bleibt leer.
                            </div>
                        @endunless
                        <div>
                            <label class="block text-sm font-medium text-[var(--ui-secondary)] mb-1">MeinConnect-Verbindung</label>
                            <select x-model="cfg.meinconnect_connection_id" x-on:change="send()"
                                    class="w-full px-3 py-2 rounded-lg border border-[var(--ui-border)] bg-white text-sm">
                                <option value="">– keine Boxen anzeigen –</option>
                                @foreach($meinconnectConnections as $c)
                                    <option value="{{ $c['id'] }}">{{ $c['label'] }}</option>
                                @endforeach
                            </select>
                            @if(empty($meinconnectConnections))
                                <span class="text-xs text-[var(--ui-muted)]">
                                    Noch keine Verbindung. Den Freigabelink im Integrationen-Bereich unter „MeinConnect“ hinterlegen.
                                </span>
                            @endif
                        </div>
                        <div class="grid grid-cols-2 sm:grid-cols-4 gap-4">
                            <div>
                                <label class="block text-xs font-medium text-[var(--ui-secondary)] mb-1">Boxen je Seite</label>
                                <input type="number" min="1" max="8" x-model.number="cfg.boxes_per_page" class="w-full px-3 py-2 rounded-lg border border-[var(--ui-border)] text-sm">
                            </div>
                            <div>
                                <label class="block text-xs font-medium text-[var(--ui-secondary)] mb-1">Seitenwechsel (Sek.)</label>
                                <input type="number" min="5" max="300" x-model.number="cfg.box_page_seconds" class="w-full px-3 py-2 rounded-lg border border-[var(--ui-border)] text-sm">
                            </div>
                            <div>
                                <label class="block text-xs font-medium text-[var(--ui-secondary)] mb-1">Offline nach (Min.)</label>
                                <input type="number" min="1" max="120" x-model.number="cfg.offline_minutes" class="w-full px-3 py-2 rounded-lg border border-[var(--ui-border)] text-sm">
                            </div>
                            <div>
                                <label class="block text-xs font-medium text-[var(--ui-secondary)] mb-1">Tür rot nach (Min.)</label>
                                <input type="number" min="1" max="120" x-model.number="cfg.door_warning_minutes" class="w-full px-3 py-2 rounded-lg border border-[var(--ui-border)] text-sm">
                            </div>
                        </div>
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                            <div>
                                <label class="block text-xs font-medium text-[var(--ui-secondary)] mb-1">Türwarnung nur bis</label>
                                <input type="time" x-model="cfg.door_warning_until" class="w-full px-3 py-2 rounded-lg border border-[var(--ui-border)] text-sm">
                            </div>
                            <div>
                                <label class="block text-xs font-medium text-[var(--ui-secondary)] mb-1">Namen kürzen um</label>
                                <input type="text" :value="csv('box_strip_prefixes')" x-on:change="setCsv('box_strip_prefixes', $event.target.value); send()"
                                       placeholder="DRK Kita, Familienzentrum" class="w-full px-3 py-2 rounded-lg border border-[var(--ui-border)] text-sm">
                            </div>
                        </div>

                        <div>
                            <div class="text-sm font-medium text-[var(--ui-secondary)] mb-1">Telefon der Einrichtungen</div>
                            <div class="text-xs text-[var(--ui-muted)] mb-2">Wird an jeder Box angezeigt, deren Name den Suchbegriff enthält.</div>
                            <template x-for="(row, i) in cfg.facility_phones" :key="'f'+i">
                                <div class="flex gap-2 mb-2">
                                    <input type="text" x-model="row.match" placeholder="Name enthält …" class="flex-1 px-3 py-1.5 rounded-lg border border-[var(--ui-border)] text-sm">
                                    <input type="text" x-model="row.phone" placeholder="Telefon" class="w-44 px-3 py-1.5 rounded-lg border border-[var(--ui-border)] text-sm">
                                    <button type="button" x-on:click="removeRow('facility_phones', i)" class="px-2 text-[var(--ui-muted)] hover:text-red-600">@svg('heroicon-o-trash', 'w-4 h-4')</button>
                                </div>
                            </template>
                            <x-ui-button type="button" variant="secondary" size="sm" x-on:click="addRow('facility_phones', {match: '', phone: ''})">Einrichtung hinzufügen</x-ui-button>
                        </div>
                    </div>
                </x-signage-panel>

                <x-signage-panel icon="calendar-days" title="Microsoft 365" subtitle="Menüs des Tages und Office-Kalender">
                    <div class="space-y-4 p-4">
                        @unless($m365Present)
                            <div class="p-3 rounded bg-amber-50 border border-amber-200 text-amber-800 text-sm">
                                Die Microsoft-365-Anbindung (User-Connectors) ist hier nicht installiert – Menüs und Kalender bleiben leer.
                            </div>
                        @endunless
                        <div>
                            <label class="block text-sm font-medium text-[var(--ui-secondary)] mb-1">Microsoft-365-Verbindung</label>
                            <select x-model="cfg.m365_connection_id" x-on:change="send(); $wire.loadGroups()"
                                    class="w-full px-3 py-2 rounded-lg border border-[var(--ui-border)] bg-white text-sm">
                                <option value="">– keine Verbindung ausgewählt –</option>
                                @foreach($m365Connections as $c)
                                    <option value="{{ $c['id'] }}">{{ $c['label'] }}</option>
                                @endforeach
                            </select>
                            @error('config.m365_connection_id')<span class="text-xs text-red-600">{{ $message }}</span>@enderror
                            <div class="text-xs text-[var(--ui-muted)] mt-1">
                                Auswählbar sind deine eigene und mit dir geteilte Verbindungen. Der Bildschirm zeigt nur, was das Konto der Verbindung in Microsoft 365 sehen darf.
                            </div>
                            @if($m365DataUser)
                                <div class="text-xs mt-1 text-[var(--ui-secondary)]">
                                    Der Bildschirm ruft derzeit ab als: <strong>{{ $m365DataUser }}</strong>.
                                    @if($m365DataUser !== $m365SelfName) Speicherst du mit deiner Verbindung, ruft er künftig als <strong>{{ $m365SelfName }}</strong> ab. @endif
                                </div>
                            @endif
                        </div>
                        <div class="grid grid-cols-1 sm:grid-cols-3 gap-4" wire:init="loadGroups">
                            <div class="sm:col-span-2">
                                <label class="block text-sm font-medium text-[var(--ui-secondary)] mb-1">Kalender der Gruppe</label>
                                @php($groupIds = array_column($m365Groups, 'id'))
                                <select x-model="cfg.calendar_group_id" wire:key="kita-groups-{{ md5(implode(',', $groupIds)) }}"
                                        x-on:change="cfg.calendar_group_name = $event.target.selectedOptions[0]?.dataset.name || ''; send()"
                                        :disabled="!cfg.m365_connection_id"
                                        class="w-full px-3 py-2 rounded-lg border border-[var(--ui-border)] bg-white text-sm disabled:opacity-60">
                                    <option value="" data-name="">– keine Gruppe ausgewählt –</option>
                                    @foreach($m365Groups as $g)
                                        <option value="{{ $g['id'] }}" data-name="{{ $g['name'] }}">{{ $g['name'] }}</option>
                                    @endforeach
                                    @php($savedGroup = $config['calendar_group_id'] ?? '')
                                    @if($savedGroup !== '' && !in_array(strtolower($savedGroup), array_map('strtolower', $groupIds), true))
                                        @php($savedName = ($config['calendar_group_name'] ?? '') ?: 'Gruppe ' . \Illuminate\Support\Str::limit($savedGroup, 8, '…'))
                                        <option value="{{ $savedGroup }}" data-name="{{ $config['calendar_group_name'] ?? '' }}">{{ $savedName }}{{ $m365Groups !== [] ? ' – für dieses Konto nicht sichtbar' : '' }}</option>
                                    @endif
                                </select>
                                <div wire:loading wire:target="loadGroups" class="text-xs text-[var(--ui-muted)] mt-1">Gruppen werden geladen …</div>
                                @if(!($config['m365_connection_id'] ?? null))
                                    <div class="text-xs text-[var(--ui-muted)] mt-1">Erst eine Microsoft-365-Verbindung auswählen – dann erscheinen hier die Gruppen.</div>
                                @elseif($m365GroupsError)
                                    <div class="text-xs text-red-600 mt-1">{{ $m365GroupsError }}</div>
                                @elseif(($config['m365_connection_id'] ?? null) && $m365Groups === [])
                                    <div wire:loading.remove wire:target="loadGroups" class="text-xs text-[var(--ui-muted)] mt-1">Keine Microsoft-365-Gruppen für dieses Konto gefunden.</div>
                                @else
                                    <div class="text-xs text-[var(--ui-muted)] mt-1">Zur Auswahl stehen die Gruppen, in denen das Konto der Verbindung Mitglied ist.</div>
                                @endif
                                <details class="mt-1">
                                    <summary class="text-xs text-[var(--ui-muted)] cursor-pointer">Gruppen-ID manuell eingeben</summary>
                                    <input type="text" x-model="cfg.calendar_group_id" x-on:input="cfg.calendar_group_name = ''" placeholder="DFF24F5A-…" class="mt-1 w-full px-3 py-1.5 rounded-lg border border-[var(--ui-border)] text-xs font-mono">
                                </details>
                            </div>
                            <div>
                                <label class="block text-sm font-medium text-[var(--ui-secondary)] mb-1">Tage im Voraus</label>
                                <input type="number" min="1" max="31" x-model.number="cfg.calendar_days" class="w-full px-3 py-2 rounded-lg border border-[var(--ui-border)] text-sm">
                            </div>
                        </div>

                        @foreach([
                            'menu'  => ['field' => 'menu_folder_item', 'url' => 'menu_folder_url', 'label' => 'Speiseplan: Word-/PDF-Datei oder Ordner „Speisepläne“', 'icon' => 'heroicon-o-document-text', 'button' => 'In SharePoint auswählen'],
                        ] as $target => $src)
                            <div>
                                <label class="block text-sm font-medium text-[var(--ui-secondary)] mb-1">{{ $src['label'] }}</label>
                                @if(!empty($config[$src['field']]))
                                    <div class="flex items-center gap-2 px-3 py-2 rounded-lg border border-[var(--ui-border)] bg-[var(--ui-muted-5)] text-sm">
                                        @svg(($config[$src['field']]['kind'] ?? 'file') === 'folder' ? 'heroicon-o-folder' : $src['icon'], 'w-4 h-4 shrink-0 text-[var(--ui-muted)]')
                                        <span class="flex-1 truncate" title="{{ $config[$src['field']]['label'] }}">{{ $config[$src['field']]['label'] ?: 'Ausgewählt' }}</span>
                                        <button type="button" wire:click="openPicker('{{ $target }}')" class="text-xs text-[var(--ui-primary)] hover:underline">Ändern</button>
                                        <button type="button" wire:click="probeSource('{{ $target }}')" class="text-xs text-[var(--ui-primary)] hover:underline">Prüfen</button>
                                        <button type="button" wire:click="clearSource('{{ $target }}')" class="text-[var(--ui-muted)] hover:text-red-600" title="Auswahl entfernen">@svg('heroicon-o-x-mark', 'w-4 h-4')</button>
                                    </div>
                                @else
                                    <x-ui-button type="button" variant="secondary" size="sm" wire:click="openPicker('{{ $target }}')">{{ $src['button'] }}</x-ui-button>
                                @endif
                                <div wire:loading wire:target="probeSource('{{ $target }}')" class="text-xs text-[var(--ui-muted)] mt-1">Wird geprüft …</div>
                                @if($probe[$target])
                                    <div wire:loading.remove wire:target="probeSource('{{ $target }}')" class="text-xs mt-1 {{ str_ends_with($probe[$target], '✓') ? 'text-green-700' : 'text-amber-700' }}">{{ $probe[$target] }}</div>
                                @endif

                                @if($picker['target'] === $target)
                                    <div class="mt-2 rounded-lg border border-[var(--ui-border)] bg-white">
                                        <div class="flex items-center gap-1 flex-wrap px-3 py-2 border-b border-[var(--ui-border)] text-xs">
                                            @foreach($picker['trail'] as $level => $crumb)
                                                @if($level > 0)
                                                    <span class="text-[var(--ui-muted)]">›</span>
                                                @endif
                                                @if($level < count($picker['trail']) - 1)
                                                    <button type="button" wire:click="pickerBack({{ $level }})" class="text-[var(--ui-primary)] hover:underline">{{ $crumb['label'] }}</button>
                                                @else
                                                    <span class="font-medium">{{ $crumb['label'] }}</span>
                                                @endif
                                            @endforeach
                                            <button type="button" wire:click="closePicker" class="ml-auto text-[var(--ui-muted)] hover:text-[var(--ui-secondary)]" title="Schließen">@svg('heroicon-o-x-mark', 'w-4 h-4')</button>
                                        </div>
                                        <div class="max-h-64 overflow-y-auto divide-y divide-[var(--ui-border)]/50">
                                            <div wire:loading.flex wire:target="openPicker, pickerOpen, pickerBack" class="px-3 py-2 text-sm text-[var(--ui-muted)]">Wird geladen …</div>
                                            <div wire:loading.remove wire:target="openPicker, pickerOpen, pickerBack">
                                                @if($picker['error'])
                                                    <div class="px-3 py-2 text-sm text-red-600">{{ $picker['error'] }}</div>
                                                @endif
                                                @forelse($picker['entries'] as $i => $entry)
                                                    <button type="button" wire:click="pickerOpen({{ $i }})"
                                                            class="w-full flex items-center gap-2 px-3 py-2 text-left text-sm hover:bg-[var(--ui-muted-5)]">
                                                        @svg(match($entry['type']) { 'group' => 'heroicon-o-user-group', 'site' => 'heroicon-o-globe-alt', 'drive' => 'heroicon-o-building-library', 'file' => 'heroicon-o-table-cells', default => 'heroicon-o-folder' }, 'w-4 h-4 shrink-0 text-[var(--ui-muted)]')
                                                        <span class="flex-1 truncate">{{ $entry['name'] }}</span>
                                                        @if($entry['type'] !== 'file')
                                                            @svg('heroicon-o-chevron-right', 'w-4 h-4 text-[var(--ui-muted)]')
                                                        @endif
                                                    </button>
                                                @empty
                                                    @unless($picker['error'])
                                                        <div class="px-3 py-2 text-sm text-[var(--ui-muted)]">Keine Unterordner, Word- oder PDF-Dateien.</div>
                                                    @endunless
                                                @endforelse
                                            </div>
                                        </div>
                                        @php($here = end($picker['trail'])['at'] ?? [])
                                        @if($target === 'menu' && ($here['type'] ?? '') === 'folder')
                                            <div class="px-3 py-2 border-t border-[var(--ui-border)] flex items-center gap-3">
                                                <span class="flex-1 text-xs text-[var(--ui-muted)]">Word- oder PDF-Datei anklicken – oder den Ordner wählen, wenn jeden Monat eine neue Datei hineinkommt.</span>
                                                <x-ui-button type="button" variant="secondary" size="sm" wire:click="pickerChooseFolder">Diesen Ordner wählen</x-ui-button>
                                            </div>
                                        @endif
                                    </div>
                                @endif

                                @php($menuItem = $config['menu_folder_item'] ?? null)
                                @if($target === 'menu' && (($menuItem['kind'] ?? null) === 'folder' || (!$menuItem && ($config['menu_folder_url'] ?? '') !== '')))
                                    <div class="text-xs text-[var(--ui-muted)] mt-2">Ordner gewählt – die Datei des Monats wird automatisch gefunden (Word/PDF mit Monatsname und Jahr im Namen, z. B. „Speiseplan November 2026.pdf“, auch in Jahr-/Monatsordnern). Optional zuerst nach diesem Muster:</div>
                                    <input type="text" x-model="cfg.menu_file_pattern" class="mt-1 w-full px-3 py-1.5 rounded-lg border border-[var(--ui-border)] text-xs font-mono">
                                    <div class="text-xs text-[var(--ui-muted)] mt-1">Platzhalter: {JJJJ} Jahr, {MM} Monat zweistellig, {Monat} Monatsname. Endung .docx oder .pdf, z. B. „Speiseplan {Monat} {JJJJ}.pdf“.</div>
                                @else
                                    <div class="text-xs text-[var(--ui-muted)] mt-2">Die Tagesmenüs werden aus der Word- oder PDF-Datei gelesen (Wochentabelle wie in der Vorlage). Kommt jeden Monat eine neue Datei, besser den Ordner wählen.</div>
                                @endif

                                @if(empty($config[$src['field']]))
                                    <details class="mt-1" @if(($config[$src['url']] ?? '') !== '') open @endif>
                                        <summary class="text-xs text-[var(--ui-muted)] cursor-pointer">Alternativ: SharePoint-Link einfügen</summary>
                                        <input type="url" x-model="cfg.{{ $src['url'] }}" placeholder="https://….sharepoint.com/…" class="mt-1 w-full px-3 py-1.5 rounded-lg border border-[var(--ui-border)] text-xs">
                                        <div class="text-xs text-[var(--ui-muted)] mt-1">In SharePoint „Teilen → Link kopieren“. Eine Auswahl oben hat Vorrang.</div>
                                    </details>
                                @endif
                            </div>
                        @endforeach
                    </div>
                </x-signage-panel>

                <x-signage-panel icon="truck" title="Touren" subtitle="Heutige Touren aus DedeFleet mit Fahrer-Telefon">
                    <div class="space-y-4 p-4">
                        @unless($dedefleetPresent)
                            <div class="p-3 rounded bg-amber-50 border border-amber-200 text-amber-800 text-sm">
                                Die DedeFleet-Integration ist hier nicht aktiv – der Bereich bleibt leer.
                            </div>
                        @endunless
                        <div>
                            <label class="block text-sm font-medium text-[var(--ui-secondary)] mb-1">DedeFleet-Verbindung</label>
                            <select x-model="cfg.dedefleet_connection_id" x-on:change="send()"
                                    class="w-full px-3 py-2 rounded-lg border border-[var(--ui-border)] bg-white text-sm">
                                <option value="">– keine Touren anzeigen –</option>
                                @foreach($dedefleetConnections as $c)
                                    <option value="{{ $c['id'] }}">{{ $c['label'] }}</option>
                                @endforeach
                            </select>
                        </div>
                        <label class="inline-flex items-center gap-2 text-sm cursor-pointer">
                            <input type="checkbox" x-model="cfg.hide_pickups" x-on:change="send()" class="rounded">
                            Abholungen ausblenden
                        </label>

                        <div>
                            <label class="block text-sm font-medium text-[var(--ui-secondary)] mb-1">Fahrer-Telefonnummern: CRM-Kontaktliste</label>
                            <select x-model="cfg.crm_contact_list_id" x-on:change="send()"
                                    class="w-full px-3 py-2 rounded-lg border border-[var(--ui-border)] bg-white text-sm">
                                <option value="">– keine CRM-Liste –</option>
                                @foreach($crmLists as $l)
                                    <option value="{{ $l['id'] }}">{{ $l['label'] }}</option>
                                @endforeach
                            </select>
                            <div class="text-xs text-[var(--ui-muted)] mt-1">
                                @if(!$crmPresent)
                                    Das CRM ist hier nicht installiert.
                                @else
                                    Name und Mobilnummer kommen aus den Kontakten der Liste (z. B. „Fahrer Kita Office“). Neue Fahrer im CRM in diese Liste aufnehmen.
                                @endif
                            </div>
                        </div>

                        <div>
                            <div class="text-sm font-medium text-[var(--ui-secondary)] mb-1">Weitere Fahrer (manuell)</div>
                            <div class="text-xs text-[var(--ui-muted)] mb-2">
                                Ergänzt die CRM-Liste, z. B. für Aushilfen ohne CRM-Kontakt.
                                Fehlende oder mehrdeutige Treffer werden auf dem Bildschirm markiert, nie geraten.
                            </div>
                            <template x-for="(row, i) in cfg.drivers" :key="'d'+i">
                                <div class="flex gap-2 mb-2">
                                    <input type="text" x-model="row.name" placeholder="Fahrer" class="flex-1 px-3 py-1.5 rounded-lg border border-[var(--ui-border)] text-sm">
                                    <input type="text" x-model="row.phone" placeholder="Telefon" class="w-44 px-3 py-1.5 rounded-lg border border-[var(--ui-border)] text-sm">
                                    <button type="button" x-on:click="removeRow('drivers', i)" class="px-2 text-[var(--ui-muted)] hover:text-red-600">@svg('heroicon-o-trash', 'w-4 h-4')</button>
                                </div>
                            </template>
                            <x-ui-button type="button" variant="secondary" size="sm" x-on:click="addRow('drivers', {name: '', phone: ''})">Fahrer hinzufügen</x-ui-button>
                        </div>

                        <div>
                            <div class="text-sm font-medium text-[var(--ui-secondary)] mb-1">Namens-Zuordnungen</div>
                            <div class="text-xs text-[var(--ui-muted)] mb-2">Abweichende Schreibweisen im Tourenplan auf einen Namen abbilden (Groß-/Kleinschreibung, Punkte und Leerzeichen egal).</div>
                            <template x-for="(row, i) in cfg.driver_aliases" :key="'a'+i">
                                <div class="flex gap-2 mb-2 items-center">
                                    <input type="text" x-model="row.from" placeholder="im Plan" class="flex-1 px-3 py-1.5 rounded-lg border border-[var(--ui-border)] text-sm">
                                    <span class="text-[var(--ui-muted)]">→</span>
                                    <input type="text" x-model="row.to" placeholder="anzeigen als" class="flex-1 px-3 py-1.5 rounded-lg border border-[var(--ui-border)] text-sm">
                                    <button type="button" x-on:click="removeRow('driver_aliases', i)" class="px-2 text-[var(--ui-muted)] hover:text-red-600">@svg('heroicon-o-trash', 'w-4 h-4')</button>
                                </div>
                            </template>
                            <x-ui-button type="button" variant="secondary" size="sm" x-on:click="addRow('driver_aliases', {from: '', to: ''})">Zuordnung hinzufügen</x-ui-button>
                        </div>

                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                            <div>
                                <label class="block text-sm font-medium text-[var(--ui-secondary)] mb-1">„Nur über WhatsApp“</label>
                                <input type="text" :value="csv('whatsapp_only')" x-on:change="setCsv('whatsapp_only', $event.target.value); send()"
                                       placeholder="Hicham, Salim" class="w-full px-3 py-2 rounded-lg border border-[var(--ui-border)] text-sm">
                            </div>
                            <div>
                                <label class="block text-sm font-medium text-[var(--ui-secondary)] mb-1">Dienstleister-Präfixe entfernen</label>
                                <input type="text" :value="csv('strip_prefixes')" x-on:change="setCsv('strip_prefixes', $event.target.value); send()"
                                       placeholder="Onway" class="w-full px-3 py-2 rounded-lg border border-[var(--ui-border)] text-sm">
                            </div>
                        </div>
                    </div>
                </x-signage-panel>

                <div class="flex items-center gap-2">
                    <x-ui-button type="submit" variant="primary">Speichern</x-ui-button>
                    <x-ui-button variant="secondary" :href="route('signage.media.index')">Abbrechen</x-ui-button>
                </div>
            </form>
        </div>
    </x-ui-page-container>
</x-ui-page>
