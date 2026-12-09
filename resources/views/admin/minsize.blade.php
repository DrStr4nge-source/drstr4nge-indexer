<x-app-layout>
    <x-slot name="title">Admin: Mindestgrößen</x-slot>
    <x-slot name="header"><h1 class="tm-h1">Mindestgrößen</h1></x-slot>
    <div>
        @include('admin._nav')
        <section class="tm-panel">
            <p class="tm-muted tm-small" style="margin-bottom:12px">
                Releases, die kleiner sind als hier eingetragen, gelten als Spam: Sie werden nicht angezeigt und beim Aufräumen (04:00) gelöscht,
                wenn der Upload mehr als {{ $hours }} Stunden her ist. Von Hand freigegebene Releases bleiben.
                Angaben in MB. <b>Leer</b> = Unterkategorie wie die Hauptkategorie, Hauptkategorie wie der Standard. <b>0</b> = keine eigene Grenze.
                Für alle gilt mindestens {{ rtrim(rtrim(number_format($globalMb, 2, ',', ''), '0'), ',') }} MB.
            </p>
            <form method="POST" action="{{ route('admin.minsize.update') }}">@csrf
                <div class="tm-table-wrap">
                    <table class="tm-table">
                        <thead><tr><th>Kategorie</th><th style="width:170px">Mindestgröße (MB)</th><th style="width:110px">gilt jetzt</th></tr></thead>
                        <tbody>
                        @foreach ($rows as $r)
                            <tr>
                                <td>@if ($r['main'])<b>{{ $r['name'] }}</b>@else<span style="padding-left:18px">{{ $r['name'] }}</span>@endif
                                    <span class="tm-muted tm-small">{{ $r['id'] }}</span></td>
                                <td><input class="tm-input" type="number" min="0" max="1000000" step="1" inputmode="numeric" name="mb[{{ $r['id'] }}]"
                                           value="{{ old('mb.' . $r['id'], $r['value']) }}" placeholder="{{ $r['main'] ? 'Standard: ' . $r['inherit'] : 'wie oben: ' . $r['inherit'] }}"
                                           aria-label="Mindestgröße {{ $r['name'] }} in MB">
                                    @error('mb.' . $r['id'])<ul class="tm-error"><li>{{ $message }}</li></ul>@enderror</td>
                                <td class="tm-muted">{{ $r['effective'] }} MB</td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
                <div style="margin-top:14px"><button class="tm-btn tm-btn-primary">Speichern</button></div>
            </form>
        </section>
    </div>
</x-app-layout>
