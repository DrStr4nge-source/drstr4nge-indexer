<x-app-layout>
    <x-slot name="title">Uploader werden</x-slot>
    <x-slot name="header"><h1 class="tm-h1">Uploader werden</h1></x-slot>
    <section class="tm-panel" style="max-width:720px">
        <p style="margin:0 0 10px">Als Uploader lädst du NZB-Dateien deiner eigenen Uploads hoch und hast dafür VIP: unbegrenzte Downloads und ein höheres API-Limit.</p>
        @if ($months)
            <p class="tm-muted tm-small" style="margin:0 0 16px">Wer {{ $months }} {{ $months === 1 ? 'Monat' : 'Monate' }} lang nichts Neues hochlädt, wird wieder normales Mitglied. Vorher kommt ein Hinweis.</p>
        @endif
        @if ($last?->status === 'open')
            <div class="tm-alert info">Deine Bewerbung vom {{ \App\Support\Format::dt($last->created_at, 'd.m.Y') }} wird geprüft.</div>
        @elseif ($last?->status === 'rejected')
            <div class="tm-alert warn"><span>Deine letzte Bewerbung wurde nicht angenommen.@if ($last->answer)<br>Nachricht dazu: {{ $last->answer }}@endif
                @unless ($allowed)<br>Neu bewerben kannst du dich ab {{ \App\Support\Format::dt($last->mayRetryAt(), 'd.m.Y') }}.@endunless</span></div>
        @endif
        @if ($allowed)
            <form method="POST" action="{{ route('uploader.apply.store') }}" class="tm-stack">@csrf
                <div>
                    <label class="tm-label" for="text">Deine Bewerbung</label>
                    <textarea class="tm-input" id="text" name="text" rows="6" minlength="20" maxlength="2000" required style="height:auto;padding:10px 12px;line-height:1.5"
                              placeholder="Was lädst du hoch, wie oft, und in welche Newsgroups?">{{ old('text') }}</textarea>
                    @error('text')<ul class="tm-error"><li>{{ $message }}</li></ul>@enderror
                </div>
                <div><button class="tm-btn tm-btn-primary">Bewerben</button></div>
            </form>
        @endif
    </section>
</x-app-layout>
