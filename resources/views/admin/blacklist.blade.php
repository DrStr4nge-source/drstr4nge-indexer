<x-app-layout>
    <x-slot name="title">Admin: Blacklist</x-slot>
    <x-slot name="header"><h1 class="tm-h1">Blacklist</h1></x-slot>
    <div>
        @include('admin._nav')
        <section class="tm-panel">
            <p class="tm-muted tm-small" style="margin-bottom:12px">Treffer werden beim Crawlen als Spam markiert. Poster: Platzhalter * erlaubt (z.B. <code>spammer*@*</code>). Name: regulärer Ausdruck.</p>
            <form method="POST" action="{{ route('admin.blacklist.store') }}" class="tm-form-row">@csrf
                <select name="type" class="tm-select" style="width:auto">
                    <option value="poster">Poster</option>
                    <option value="name_regex">Name (Regex)</option>
                </select>
                <input class="tm-input grow" name="pattern" required>
                <button class="tm-btn tm-btn-primary">Hinzufügen</button>
            </form>
            @error('pattern')<ul class="tm-error"><li>{{ $message }}</li></ul>@enderror
            <div class="tm-list" style="margin-top:14px">
                @forelse ($rules as $r)
                    <div>
                        <span><span class="tm-chip">{{ $r->type === 'poster' ? 'Poster' : 'Regex' }}</span> <code>{{ $r->pattern }}</code></span>
                        <form method="POST" action="{{ route('admin.blacklist.destroy', $r) }}">@csrf @method('DELETE')<button class="tm-btn tm-btn-sm tm-btn-danger">Löschen</button></form>
                    </div>
                @empty
                    <div class="tm-muted">Keine Regeln.</div>
                @endforelse
            </div>

            <div style="margin-top:18px;border-top:1px solid var(--tm-line);padding-top:14px">
                <div class="tm-small" style="font-weight:600;margin-bottom:6px">Auf vorhandene Releases anwenden</div>
                <p class="tm-muted tm-small" style="margin-bottom:10px">
                    Die Regeln oben gelten beim Crawlen. Hier werden sie auf das angewendet, was schon im Index liegt.
                    Je Klick höchstens 5000 Releases; kommt der Hinweis "noch weitere da", einfach noch einmal klicken.
                    Von Hand freigegebene oder markierte Releases bleiben unberührt.
                </p>
                <form method="POST" action="{{ route('admin.blacklist.apply') }}" class="tm-form-row">@csrf
                    <button class="tm-btn" name="action" value="spam" onclick="return confirm('Treffer als Spam markieren?')">Als Spam markieren</button>
                    <button class="tm-btn tm-btn-danger" name="action" value="delete" onclick="return confirm('Treffer endgültig löschen? Das lässt sich nicht rückgängig machen.')">Löschen</button>
                </form>
            </div>
        </section>
    </div>
</x-app-layout>
