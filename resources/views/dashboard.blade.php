<x-app-layout>
    <section class="tm-hero">
        <h1 class="tm-h1" style="margin-bottom:4px">{{ \App\Support\Brand::name() }}</h1>
        <p class="tm-muted" style="margin-bottom:16px">Durchsuche {{ number_format($zahlen['gesamt'], 0, ',', '.') }} Releases aus {{ $zahlen['gruppen'] }} Gruppen.</p>
        <form method="GET" action="{{ route('browse') }}" class="tm-form-row" style="margin-bottom:16px">
            <input class="tm-input tm-input-lg" type="search" name="q" placeholder="Film, Serie, Gruppe oder Release-Name" aria-label="Suche">
            <select class="tm-select" name="cat" aria-label="Kategorie" style="max-width:220px">
                <option value="">Alle Kategorien</option>
                @foreach (\App\Services\CategoryMenu::tree() as $tmId => $tmNode)
                    <option value="{{ $tmId }}">{{ $tmNode['name'] }}</option>
                @endforeach
            </select>
            <button class="tm-btn tm-btn-primary tm-btn-lg">Suchen</button>
        </form>
        <div class="tm-stats">
            <div class="tm-stat"><span>Releases</span><b>{{ number_format($zahlen['gesamt'], 0, ',', '.') }}</b></div>
            <div class="tm-stat ice"><span>Heute neu</span><b>{{ number_format($zahlen['heute'], 0, ',', '.') }}</b></div>
            <div class="tm-stat gold"><span>Gruppen</span><b>{{ number_format($zahlen['gruppen'], 0, ',', '.') }}</b></div>
            <div class="tm-stat"><span>Zuletzt gefunden</span><b style="font-size:17px">{{ $zahlen['letzte'] ? \App\Support\Format::ago(\Illuminate\Support\Carbon::parse($zahlen['letzte'])) : '—' }}</b></div>
        </div>
    </section>

    @if ($user->isUploader() && $user->uploader_warned_at)
        <div class="tm-alert warn">
            <span>Du hast länger nichts hochgeladen. Ohne neues Release wirst du bald wieder normales Mitglied.</span>
            <a href="{{ route('uploads') }}" class="tm-btn tm-btn-sm">Hochladen</a>
        </div>
    @endif

    @unless ($user->isVip())
        <div class="tm-alert info">
            <span>Heute {{ $user->grabsToday() }} von {{ config('indexer.free_grabs_per_day') }} kostenlosen Downloads genutzt. Mit VIP gibt es kein Limit.</span>
            <a href="{{ route('vip') }}" class="tm-btn tm-btn-sm">VIP ansehen</a>
        </div>
    @endunless

    @if ($hasMedia)
        <x-poster-row eyebrow="Neu eingetroffen" title="Die neuesten Filme im Index." :link="route('movies')" link-label="Alle Filme" :items="$movies" />
        <x-poster-row eyebrow="Neu eingetroffen" title="Frische Folgen und Staffeln." :link="route('shows')" link-label="Alle Serien" :items="$shows" />
    @elseif ($user->is_admin)
        <div class="tm-alert warn">
            <span>Noch keine Cover und Filmdaten. Trage <code>TMDB_API_KEY</code> in die <code>.env</code> ein, dann holt der Cronjob sie automatisch (oder von Hand: <code>php artisan indexer:metadata</code>).</span>
        </div>
    @endif

    <section class="tm-panel">
        <div class="tm-panel-head">
            <div>
                <div class="tm-eyebrow">
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg>
                    Gerade reingekommen
                </div>
                <h2 class="tm-h2">Neueste Releases.</h2>
            </div>
            <a href="{{ route('browse') }}" class="tm-btn">Alle Releases</a>
        </div>
        <x-release-table :releases="$releases" />
    </section>
</x-app-layout>
