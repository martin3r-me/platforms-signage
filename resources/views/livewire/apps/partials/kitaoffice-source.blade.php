{{--
    SharePoint-Quelle (Datei oder Ordner mit Monatsdatei) der Kita-Office-App – Speiseplan und Tourenplan.
    Erwartet: $target (menu|tours), $src = [field, url?, pattern, label, icon, button,
    empty, choose_hint, folder_hint, file_hint, pattern_hint]; nutzt $config, $picker, $probe.
--}}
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
                            <div class="px-3 py-2 text-sm text-[var(--ui-muted)]">{{ $src['empty'] }}</div>
                        @endunless
                    @endforelse
                </div>
            </div>
            @php($here = end($picker['trail'])['at'] ?? [])
            @if(($here['type'] ?? '') === 'folder')
                <div class="px-3 py-2 border-t border-[var(--ui-border)] flex items-center gap-3">
                    <span class="flex-1 text-xs text-[var(--ui-muted)]">{{ $src['choose_hint'] }}</span>
                    <x-ui-button type="button" variant="secondary" size="sm" wire:click="pickerChooseFolder">Diesen Ordner wählen</x-ui-button>
                </div>
            @endif
        </div>
    @endif

    @php($chosen = $config[$src['field']] ?? null)
    @php($hasUrl = !empty($src['url']) && ($config[$src['url']] ?? '') !== '')
    @if(($chosen['kind'] ?? null) === 'folder' || (!$chosen && $hasUrl))
        <div class="text-xs text-[var(--ui-muted)] mt-2">{{ $src['folder_hint'] }}</div>
        <input type="text" x-model="cfg.{{ $src['pattern'] }}" class="mt-1 w-full px-3 py-1.5 rounded-lg border border-[var(--ui-border)] text-xs font-mono">
        <div class="text-xs text-[var(--ui-muted)] mt-1">Platzhalter: {JJJJ} Jahr, {MM} Monat zweistellig, {Monat} Monatsname. {{ $src['pattern_hint'] }}</div>
    @else
        <div class="text-xs text-[var(--ui-muted)] mt-2">{{ $src['file_hint'] }}</div>
    @endif

    @if(empty($config[$src['field']]) && !empty($src['url']))
        <details class="mt-1" @if(($config[$src['url']] ?? '') !== '') open @endif>
            <summary class="text-xs text-[var(--ui-muted)] cursor-pointer">Alternativ: SharePoint-Link einfügen</summary>
            <input type="url" x-model="cfg.{{ $src['url'] }}" placeholder="https://….sharepoint.com/…" class="mt-1 w-full px-3 py-1.5 rounded-lg border border-[var(--ui-border)] text-xs">
            <div class="text-xs text-[var(--ui-muted)] mt-1">In SharePoint „Teilen → Link kopieren“. Eine Auswahl oben hat Vorrang.</div>
        </details>
    @endif
</div>
