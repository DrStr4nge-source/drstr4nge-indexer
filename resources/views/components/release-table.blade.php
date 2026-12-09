@props(['releases', 'showCover' => true, 'showTitle' => true])
{{-- Releases als Karten: Cover, Name mit Schildern, Größe und Datum, rechts NZB --}}
<div class="tm-rel-list">
    @forelse ($releases as $r)
        @php($tmTags = \App\Support\ReleaseTags::of($r->name))
        @php($tmEp = \App\Support\ReleaseTags::episode($r->name))
        <article class="tm-rel">
            @if ($showCover)
                <div class="tm-rel-cover">
                    @if ($r->media?->coverUrl())
                        <a href="{{ route('title', $r->media) }}"><img src="{{ $r->media->coverUrl() }}" alt="{{ $r->media->title }}" loading="lazy"></a>
                    @else
                        <div class="tm-rel-nocover" aria-hidden="true">{{ \Illuminate\Support\Str::limit(\App\Services\CategoryMenu::short(\App\Services\Categories::name($r->category_id)), 8, '') }}</div>
                    @endif
                </div>
            @endif

            <div class="tm-rel-main">
                <div class="tm-relname">{{ $r->name }}</div>

                @if ($tmTags || $tmEp)
                    <div class="tm-tags">
                        @if ($tmEp)<span class="tm-tag ep">{{ $tmEp }}</span>@endif
                        @foreach ($tmTags as $tmTag)<span class="tm-tag {{ $tmTag['kind'] }}">{{ $tmTag['text'] }}</span>@endforeach
                    </div>
                @endif

                <div class="tm-meta">
                    @if ($showTitle && $r->media)
                        <a class="tm-link" href="{{ route('title', $r->media) }}">{{ $r->media->title }}</a>
                        @if ($r->media->year)<span class="tm-chip">{{ $r->media->year }}</span>@endif
                        @if ($r->media->rating)<span class="tm-chip">&#9733; {{ $r->media->rating }}</span>@endif
                    @endif
                    @if ($r->pre)
                        <span class="tm-chip" title="Pre: {{ \App\Support\Format::dt($r->pre->predate, 'd.m.Y H:i') }}{{ $r->pre->source ? ' · ' . $r->pre->source : '' }}">Pre {{ \App\Support\Format::ago($r->pre->predate) }}</span>
                        @if ($r->pre->isNuked())<span class="tm-chip bad" title="{{ $r->pre->nuke_reason }}">{{ $r->pre->nukeLabel() }}{{ $r->pre->nuke_reason ? ': ' . \Illuminate\Support\Str::limit($r->pre->nuke_reason, 40) : '' }}</span>@endif
                    @endif
                </div>
            </div>

            <div class="tm-rel-facts">
                <span class="tm-chip">{{ \App\Services\Categories::name($r->category_id) }}</span>
                <b>{{ \App\Support\Format::bytes($r->size) }}</b>
                <span class="tm-muted tm-small">{{ \App\Support\Format::dt($r->posted_at, 'd.m.Y H:i') }}</span>
            </div>

            <div class="tm-rel-actions">
                <a class="tm-btn tm-btn-primary tm-btn-sm" href="{{ route('download', $r->guid) }}">NZB</a>
                <details class="tm-report">
                    <summary class="tm-btn tm-btn-sm" title="Release melden" aria-label="Release melden">!</summary>
                    <form method="POST" action="{{ route('report', $r->guid) }}" class="tm-report-box">@csrf
                        <div class="tm-small" style="font-weight:600;margin-bottom:8px">Release melden</div>
                        <select class="tm-select" name="reason" required style="height:34px">
                            @foreach (\App\Models\ReleaseReport::REASONS as $k => $label)<option value="{{ $k }}">{{ $label }}</option>@endforeach
                        </select>
                        <input class="tm-input" name="note" maxlength="500" placeholder="Hinweis (optional)" style="height:34px;margin-top:6px">
                        <button class="tm-btn tm-btn-primary tm-btn-sm" style="margin-top:8px;width:100%">Melden</button>
                    </form>
                </details>
            </div>
        </article>
    @empty
        <div class="tm-empty" style="margin:8px 0">Nichts gefunden.</div>
    @endforelse
</div>
