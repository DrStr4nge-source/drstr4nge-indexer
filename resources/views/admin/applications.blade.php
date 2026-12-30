<x-app-layout>
    <x-slot name="title">Admin: Bewerbungen</x-slot>
    <x-slot name="header"><h1 class="tm-h1">Uploader-Bewerbungen</h1></x-slot>
    <div>
        @include('admin._nav')
        @unless ($enabled)
            <div class="tm-alert info">Neue Bewerbungen sind abgeschaltet (<a class="tm-link" href="{{ route('admin.settings') }}">Einstellungen</a>).</div>
        @endunless
        @forelse ($open as $a)
            <section class="tm-panel" style="margin-bottom:14px">
                <h2 class="tm-h2">{{ $a->user->name }}</h2>
                <p class="tm-muted tm-small" style="margin:4px 0 12px">{{ $a->user->email }} · Mitglied seit {{ \App\Support\Format::dt($a->user->created_at, 'd.m.Y') }} · beworben am {{ \App\Support\Format::dt($a->created_at, 'd.m.Y H:i') }}</p>
                <p style="margin:0 0 14px;white-space:pre-line;overflow-wrap:anywhere">{{ $a->text }}</p>
                <form method="POST" action="{{ route('admin.applications.decide', $a) }}" class="tm-form-row">@csrf
                    <input class="tm-input grow" name="answer" maxlength="500" placeholder="Nachricht an das Mitglied (freiwillig)" aria-label="Nachricht">
                    <button class="tm-btn tm-btn-primary" name="action" value="accept">Annehmen</button>
                    <button class="tm-btn tm-btn-danger" name="action" value="reject">Ablehnen</button>
                </form>
            </section>
        @empty
            <section class="tm-panel"><div class="tm-empty">Keine offenen Bewerbungen.</div></section>
        @endforelse
        @if ($done->isNotEmpty())
        <section class="tm-panel" style="margin-top:14px">
            <h2 class="tm-h2">Entschieden</h2>
            <div class="tm-table-wrap" style="margin-top:14px">
                <table class="tm-table">
                    <thead><tr><th>Mitglied</th><th>Ergebnis</th><th>Datum</th><th class="tm-hide-sm">Nachricht</th></tr></thead>
                    <tbody>
                    @foreach ($done as $a)
                        <tr>
                            <td>{{ $a->user->name }}<div class="tm-muted tm-small">{{ $a->user->email }}</div></td>
                            <td><span @class(['tm-chip', 'accent' => $a->status === 'accepted'])>{{ $a->status === 'accepted' ? 'angenommen' : 'abgelehnt' }}</span></td>
                            <td class="nowrap">{{ \App\Support\Format::dt($a->decided_at, 'd.m.Y') }}</td>
                            <td class="tm-hide-sm" style="overflow-wrap:anywhere">{{ $a->answer ?: '–' }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        </section>
        @endif
    </div>
</x-app-layout>
