<x-app-layout>
    <x-slot name="title">Admin: Kategorien</x-slot>
    <x-slot name="header"><h1 class="tm-h1">Kategorien</h1></x-slot>
    <div>
        @include('admin._nav')
        <section class="tm-panel">
            <h2 class="tm-h2">Neue Kategorie</h2>
            <p class="tm-muted tm-small" style="margin:6px 0 12px">
                Ein Release kommt in die Kategorie, wenn eins der <b>Suchwörter</b> als ganzes Wort im Namen steht (Groß/klein egal, Leerzeichen passt auch auf . _ -)
                und keine der <b>Ausnahmen</b>. Eine Unterkategorie bekommt nur Releases, die ohnehin in ihre Hauptkategorie fallen
                (z.B. "3D" unter Movies nimmt nur Filme, keine Serien). Mit <b>Nur aus</b> wird es noch enger: z.B. "Anime German" unter TV,
                nur aus TV/Anime, Suchwörter "German, GerSub" nimmt nur Anime-Serien mit diesen Wörtern. Eigene Hauptkategorien werden vor allen anderen geprüft.
                Neue Kategorien erscheinen sofort in Suche, API (Sonarr/Radarr) und unter <a class="tm-link" href="{{ route('admin.minsize') }}">Mindestgrößen</a>.
            </p>
            <form method="POST" action="{{ route('admin.categories.store') }}" class="tm-stack">@csrf
                <div class="tm-form-row">
                    <label class="grow"><span class="tm-label">Name</span>
                        <input class="tm-input" name="name" maxlength="40" required value="{{ old('name') }}" placeholder="z.B. 3D"></label>
                    <label><span class="tm-label">Gehört zu</span>
                        <select class="tm-select" name="parent">
                            <option value="">neue Hauptkategorie</option>
                            @foreach ($mainOptions as $mid => $mname)
                                <option value="{{ $mid }}" @selected((string) old('parent') === (string) $mid)>{{ $mname }}</option>
                            @endforeach
                        </select></label>
                    <label><span class="tm-label">Nur aus (optional)</span>
                        <select class="tm-select" name="only">
                            <option value="">egal</option>
                            @foreach ($onlyOptions as $oid => $oname)
                                <option value="{{ $oid }}" @selected((string) old('only') === (string) $oid)>{{ $oname }}</option>
                            @endforeach
                        </select></label>
                    <label style="width:130px"><span class="tm-label">Nummer</span>
                        <input class="tm-input" name="id" type="number" min="1000" max="65000" value="{{ old('id') }}" placeholder="automatisch"></label>
                </div>
                <div class="tm-form-row">
                    <label class="grow"><span class="tm-label">Suchwörter (mit Komma trennen)</span>
                        <input class="tm-input" name="words" maxlength="1000" value="{{ old('words') }}" placeholder="z.B. 3D, SBS, Half-OU"></label>
                    <label class="grow"><span class="tm-label">Ausnahmen (optional)</span>
                        <input class="tm-input" name="not" maxlength="1000" value="{{ old('not') }}" placeholder="z.B. PS3"></label>
                </div>
                @if ($errors->any())<ul class="tm-error">@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>@endif
                <div><button class="tm-btn tm-btn-primary">Anlegen</button></div>
            </form>
        </section>

        @foreach ($tree as $t)
            <section class="tm-panel" style="margin-top:14px">
                @foreach (array_merge([$t['main']], $t['subs']) as $r)
                    @php $isMain = $loop->first; @endphp
                    <form method="POST" action="{{ route('admin.categories.update', $r['id']) }}" class="tm-form-row"
                          style="padding:8px 0;{{ $loop->first ? '' : 'border-top:1px solid var(--tm-line);' }}{{ $isMain ? '' : 'padding-left:18px;' }}">@csrf
                        <span class="tm-muted tm-small" style="width:48px">{{ $r['id'] }}</span>
                        <input class="tm-input" style="width:170px;{{ $isMain ? 'font-weight:600' : '' }}" name="name" maxlength="40" required value="{{ $r['short'] }}" aria-label="Name {{ $r['id'] }}">
                        <input class="tm-input grow" name="words" maxlength="1000" value="{{ $r['words'] }}" placeholder="{{ $r['builtin'] ? 'Standard-Regeln (eigene Suchwörter optional)' : 'Suchwörter' }}" aria-label="Suchwörter {{ $r['id'] }}">
                        <input class="tm-input" style="width:160px" name="not" maxlength="1000" value="{{ $r['not'] }}" placeholder="Ausnahmen" aria-label="Ausnahmen {{ $r['id'] }}">
                        <select class="tm-select" style="width:150px" name="only" aria-label="Nur aus {{ $r['id'] }}" title="Nur aus">
                            <option value="">Nur aus: egal</option>
                            @foreach ($onlyOptions as $oid => $oname)
                                @if ($oid !== $r['id'] && ($isMain && !$r['builtin'] || intdiv($oid, 1000) === intdiv($r['id'], 1000)))
                                    <option value="{{ $oid }}" @selected($r['only'] === $oid)>{{ $oname }}</option>
                                @endif
                            @endforeach
                        </select>
                        <span class="tm-chip {{ $r['builtin'] ? '' : 'accent' }}">{{ $r['builtin'] ? ($r['changed'] ? 'Standard, geändert' : 'Standard') : 'eigene' }}</span>
                        <button class="tm-btn tm-btn-sm">Speichern</button>
                        @if (!$r['builtin'] || $r['changed'])
                            <button class="tm-btn tm-btn-sm tm-btn-danger" formaction="{{ route('admin.categories.destroy', $r['id']) }}" name="_method" value="DELETE"
                                    onclick="return confirm('{{ $r['builtin'] ? 'Auf Standard zurücksetzen?' : ($isMain ? 'Kategorie und ihre Unterkategorien löschen?' : 'Kategorie löschen?') }}')">{{ $r['builtin'] ? 'Zurücksetzen' : 'Löschen' }}</button>
                        @endif
                    </form>
                @endforeach
            </section>
        @endforeach
    </div>
</x-app-layout>
