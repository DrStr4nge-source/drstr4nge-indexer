<x-app-layout>
    <x-slot name="title">Admin: NZB-Import</x-slot>
    <x-slot name="header"><h1 class="tm-h1">NZB-Import</h1></x-slot>
    <div>
        @include('admin._nav')
        <section class="tm-panel">
            <p class="tm-muted tm-small" style="margin:0 0 12px">Macht aus fertigen NZB-Dateien Releases. Nötig bei Posts, deren Artikel in der Gruppe nur Zufallstext zeigen.
                Der Name der Datei wird zum Namen des Releases. Steht ein Passwort in der NZB, bleibt es erhalten und wird beim Download mitgeliefert.</p>
            <form method="POST" action="{{ route('admin.nzb.store') }}" enctype="multipart/form-data" class="tm-form-row">@csrf
                <input class="tm-input grow" type="file" name="nzb[]" accept=".nzb,.zip,.rar" multiple required aria-label="NZB-Dateien oder Archive">
                <button class="tm-btn tm-btn-primary">Einlesen</button>
            </form>
            @foreach ($errors->all() as $e)<ul class="tm-error"><li>{{ $e }}</li></ul>@endforeach
            <p class="tm-muted tm-small" style="margin:8px 0 0">NZB einzeln oder gesammelt als ZIP oder RAR (ohne Passwort, nicht geteilt). Höchstens {{ $maxDateien }} Dateien und zusammen {{ $max }}B auf einmal.</p>
        </section>
        <section class="tm-panel" style="margin-top:14px">
            <h2 class="tm-h2">Viele auf einmal: Import-Ordner</h2>
            <p class="tm-small" style="margin:8px 0 0"><code>{{ $ordner }}</code></p>
            <p class="tm-muted tm-small" style="margin:8px 0 0">Wird alle 5 Minuten eingelesen, auch Unterordner und Archive (ZIP, RAR). Eingelesene Dateien werden dort gelöscht, fehlerhafte und von der Blacklist gesperrte landen im Unterordner "fehler".
                Wartend: {{ $wartend }}, fehlerhaft: {{ $fehler }}.</p>
            @unless ($schreibbar)<ul class="tm-error"><li>Der Ordner ist für den Webserver nicht beschreibbar.</li></ul>@endunless
        </section>
        @if ($letzte)
        <section class="tm-panel" style="margin-top:14px">
            <h2 class="tm-h2">Zuletzt eingelesen</h2>
            <div class="tm-table-wrap" style="margin-top:14px">
                <table class="tm-table">
                    <thead><tr><th>Datei</th><th>Ergebnis</th><th class="tm-hide-sm">Release</th></tr></thead>
                    <tbody>
                    @foreach ($letzte as $l)
                        <tr>
                            <td style="overflow-wrap:anywhere">{{ $l['datei'] }}<div class="tm-muted tm-small">{{ \Illuminate\Support\Carbon::createFromTimestamp($l['zeit'])->diffForHumans() }}{{ !empty($l['von']) ? ', von ' . $l['von'] : '' }}</div></td>
                            <td><span @class(['tm-chip', 'accent' => $l['ergebnis'] === 'neu', 'bad' => $l['ergebnis'] === 'fehler'])>{{ $l['ergebnis'] }}</span></td>
                            <td class="tm-hide-sm" style="overflow-wrap:anywhere">{{ $l['text'] }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        </section>
        @endif
    </div>
</x-app-layout>
