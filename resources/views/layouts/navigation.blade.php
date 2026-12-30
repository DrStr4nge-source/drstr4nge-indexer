@php
    $tmUser = auth()->guard('web')->user();
    $tmCats = collect(config('indexer.categories'))->filter(fn ($c) => $c[1] === null)->map(fn ($c) => $c[0]);
    $tmTree = \App\Services\CategoryMenu::tree();
    $tmCat = (int) request('cat');
    $tmMain = \App\Services\CategoryMenu::mainOf($tmCat ?: null);

    // Menü: Eintrag = [Name, Adresse, aktiv, Unterpunkte]
    $tmLinks = [
        ['Start', route('dashboard'), request()->routeIs('dashboard'), []],
        ['Releases', route('browse'), request()->routeIs('browse') && !$tmCat, []],
    ];
    // Filme und Serien mit ihren Unterkategorien, alles Weitere unter "Mehr"
    $tmSubsOf = function (int $id, array $node) use ($tmCat) {
        $out = [['Alle ' . $node['name'], route('browse', ['cat' => $id]), $tmCat === $id, false]];
        foreach ($node['subs'] as $sid => $sname) {
            $out[] = [$sname, route('browse', ['cat' => $sid]), $tmCat === $sid, false];
        }
        return $out;
    };
    $tmMore = [];
    foreach ($tmTree as $tmId => $tmNode) {
        $tmIsMovies = $tmNode['raw'] === 'Movies';
        $tmIsTv = $tmNode['raw'] === 'TV';
        if (!$tmIsMovies && !$tmIsTv) {
            $tmMore[] = [$tmNode['name'], route('browse', ['cat' => $tmId]), $tmMain === $tmId, true];
            foreach ($tmNode['subs'] as $tmSid => $tmSname) {
                $tmMore[] = [$tmSname, route('browse', ['cat' => $tmSid]), $tmCat === $tmSid, false];
            }
            continue;
        }
        $tmSubs = $tmSubsOf($tmId, $tmNode);
        array_unshift($tmSubs, [$tmIsMovies ? 'Filmübersicht' : 'Serienübersicht',
            $tmIsMovies ? route('movies') : route('shows'),
            $tmIsMovies ? request()->routeIs('movies') : request()->routeIs('shows'), false]);
        $tmActive = $tmMain === $tmId || ($tmIsMovies && request()->routeIs('movies')) || ($tmIsTv && request()->routeIs('shows'));
        $tmLinks[] = [$tmNode['name'], route('browse', ['cat' => $tmId]), $tmActive, $tmSubs];
    }
    if ($tmMore) {
        $tmLinks[] = ['Mehr', route('browse'), collect($tmMore)->contains(fn ($m) => $m[2]), $tmMore];
    }
    $tmLinks[] = ['Merkliste', route('watchlist'), request()->routeIs('watchlist'), []];
    $tmLinks[] = ['VIP', route('vip'), request()->routeIs('vip'), []];
    if ($tmUser?->isUploader()) {
        $tmLinks[] = ['Hochladen', route('uploads'), request()->routeIs('uploads'), []];
    }
    if ($tmUser?->is_admin) {
        $tmLinks[] = ['Admin', route('admin.index'), request()->routeIs('admin.*'), []];
    }
@endphp
<nav class="tm-nav">
    <div class="tm-container">
        <div class="tm-nav-row">
            <details class="tm-menu tm-burger">
                <summary aria-label="Menü">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M4 6h16M4 12h16M4 18h16"/></svg>
                </summary>
                <div class="tm-dropdown">
                    @foreach ($tmLinks as [$label, $url, $active, $subs])
                        <a href="{{ $url }}">{{ $label }}</a>
                        @foreach ($subs as [$sLabel, $sUrl, $sActive, $sHead])
                            <a href="{{ $sUrl }}" @class(['tm-sub' => !$sHead])>{{ $sLabel }}</a>
                        @endforeach
                    @endforeach
                </div>
            </details>

            @include('layouts.logo')

            <div class="tm-navlinks">
                @foreach ($tmLinks as [$label, $url, $active, $subs])
                    @if ($subs)
                        <details class="tm-menu tm-navmenu">
                            <summary @class(['is-active' => $active])>{{ $label }}
                                <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round"><path d="M6 9l6 6 6-6"/></svg>
                            </summary>
                            <div class="tm-dropdown">
                                @foreach ($subs as [$sLabel, $sUrl, $sActive, $sHead])
                                    <a href="{{ $sUrl }}" @class(['is-active' => $sActive, 'tm-dd-main' => $sHead])>{{ $sLabel }}</a>
                                @endforeach
                            </div>
                        </details>
                    @else
                        <a href="{{ $url }}" @class(['is-active' => $active])>{{ $label }}</a>
                    @endif
                @endforeach
            </div>

            @include('layouts.search', ['cats' => $tmCats])

            <div class="tm-nav-right">
                @if ($tmUser)
                    @if ($tmUser->isVip())
                        <a href="{{ route('vip') }}" class="tm-pill is-vip tm-hide-sm" title="{{ $tmUser->vipLabel() }}">VIP</a>
                    @else
                        <a href="{{ route('vip') }}" class="tm-pill tm-hide-sm">VIP holen</a>
                    @endif
                    <details class="tm-menu">
                        <summary><span class="tm-avatar">{{ mb_substr($tmUser->name, 0, 2) }}</span></summary>
                        <div class="tm-dropdown">
                            <div class="tm-dd-head">
                                <div style="font-weight:600">{{ $tmUser->name }}</div>
                                <div class="tm-muted tm-small">{{ $tmUser->email }}</div>
                            </div>
                            <a href="{{ route('account') }}">Mein Konto &amp; API-Key</a>
                            <a href="{{ route('profile.edit') }}">Profil &amp; Passwort</a>
                            <a href="{{ route('vip') }}">VIP</a>
                            @if (!$tmUser->isUploader() && \App\Models\UploaderApplication::enabled())
                                <a href="{{ route('uploader.apply') }}">Uploader werden</a>
                            @endif
                            @if ($tmUser->is_admin)
                                <a href="{{ route('admin.settings') }}">Einstellungen</a>
                            @endif
                            <form method="POST" action="{{ route('logout') }}">@csrf
                                <button type="submit">Abmelden</button>
                            </form>
                        </div>
                    </details>
                @endif
            </div>
        </div>
        <div class="tm-search-mobile">@include('layouts.search', ['cats' => $tmCats])</div>
    </div>
</nav>
