<x-app-layout>
    <x-slot name="title">Hochladen</x-slot>
    <x-slot name="header"><h1 class="tm-h1">Hochladen</h1></x-slot>
    <section class="tm-panel">
        <p class="tm-muted tm-small" style="margin:0 0 12px">NZB-Dateien oder ein Archiv mit gesammelten NZBs auswählen und abschicken. Der Name der NZB-Datei wird zum Namen des Releases, das Release steht sofort ganz oben.
            Steht ein Passwort in der NZB, wird es beim Download mitgeliefert. Was auf der Blacklist steht, wird abgelehnt.</p>
        <form method="POST" action="{{ route('uploads.store') }}" enctype="multipart/form-data" class="tm-form-row">@csrf
            <input class="tm-input grow" type="file" name="nzb[]" accept=".nzb,.zip,.rar" multiple required aria-label="NZB-Dateien oder Archive">
            <button class="tm-btn tm-btn-primary">Hochladen</button>
        </form>
        @foreach ($errors->all() as $e)<ul class="tm-error"><li>{{ $e }}</li></ul>@endforeach
        <p class="tm-muted tm-small" style="margin:8px 0 0">NZB einzeln oder gesammelt als ZIP oder RAR (ohne Passwort, nicht geteilt). Höchstens {{ $maxDateien }} Dateien und zusammen {{ $max }}B auf einmal.</p>
        @if ($tmEnde = $user->uploaderDeadline())
            <p class="tm-small" style="margin:12px 0 0">Du bleibst Uploader bis mindestens {{ \App\Support\Format::dt($tmEnde, 'd.m.Y') }}. Jedes neue, vollständige Release verlängert das auf {{ \App\Models\User::uploaderMonths() }} Monate ab Upload.</p>
        @endif
    </section>
    <section class="tm-panel" style="margin-top:14px">
        <h2 class="tm-h2">Deine Uploads <span class="tm-muted tm-small">({{ number_format($gezaehlt, 0, ',', '.') }} Releases)</span></h2>
        <div class="tm-table-wrap" style="margin-top:14px">
            <table class="tm-table">
                <thead><tr><th>Datei</th><th>Ergebnis</th><th class="tm-hide-sm">Release</th></tr></thead>
                <tbody>
                @forelse ($uploads as $l)
                    <tr>
                        <td style="overflow-wrap:anywhere">{{ $l->file }}<div class="tm-muted tm-small">{{ \App\Support\Format::dt($l->created_at, 'd.m.Y H:i') }}</div></td>
                        <td><span @class(['tm-chip', 'accent' => $l->counts, 'bad' => $l->result === 'fehler'])>{{ $l->result }}</span></td>
                        <td class="tm-hide-sm" style="overflow-wrap:anywhere">{{ $l->text }}</td>
                    </tr>
                @empty
                    <tr><td colspan="3"><div class="tm-empty">Noch nichts hochgeladen.</div></td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        {{ $uploads->links() }}
    </section>
</x-app-layout>
