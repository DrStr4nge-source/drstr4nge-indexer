<?php
namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\CustomCategories as CC;
use Illuminate\Http\Request;

/**
 * Admin > Kategorien: eigene Haupt- und Unterkategorien anlegen, umbenennen, Suchwörter festlegen, löschen.
 * Standard-Kategorien lassen sich umbenennen und um Suchwörter ergänzen ("Zurücksetzen" stellt sie wieder her).
 */
class CategoryController extends Controller
{
    public function index()
    {
        $builtin = CC::builtin();
        $custom = CC::all();
        $cats = (array) config('indexer.categories');
        $mains = [];
        foreach ($cats as $id => [$name, $parent]) {
            if ($parent === null) {
                $mains[$id] = ['name' => $name, 'subs' => []];
            }
        }
        foreach ($cats as $id => [$name, $parent]) {
            if ($parent !== null && isset($mains[$parent])) {
                $mains[$parent]['subs'][$id] = $name;
            }
        }
        $row = fn (int $id, string $name) => [
            'id' => $id, 'name' => $name, 'short' => str_contains($name, '/') ? substr(strrchr($name, '/'), 1) : $name,
            'builtin' => isset($builtin[$id]), 'changed' => isset($builtin[$id], $custom[$id]),
            'words' => implode(', ', $custom[$id]['words'] ?? []), 'not' => implode(', ', $custom[$id]['not'] ?? []),
            'only' => $custom[$id]['only'] ?? null,
            'count' => null,
        ];
        $tree = [];
        foreach ($mains as $id => $m) {
            $tree[] = ['main' => $row($id, $m['name']), 'subs' => array_map(fn ($sid) => $row($sid, $m['subs'][$sid]), array_keys($m['subs']))];
        }
        // "Nur aus": Standard-Kategorien (mit aktuellem Namen), denn nur die liefern die eingebauten Regeln
        $onlyOptions = [];
        foreach ($builtin as $bid => $_) {
            $onlyOptions[(int) $bid] = $cats[$bid][0] ?? $builtin[$bid][0];
        }
        return view('admin.categories', ['tree' => $tree, 'mainOptions' => array_map(fn ($m) => $m['name'], $mains), 'onlyOptions' => $onlyOptions]);
    }

    public function store(Request $request)
    {
        $data = $this->validated($request, true);
        $cats = (array) config('indexer.categories');
        $parent = $data['parent'] !== null ? (int) $data['parent'] : null;
        if ($parent !== null && (!isset($cats[$parent]) || $cats[$parent][1] !== null)) {
            return back()->withInput()->withErrors(['parent' => 'Diese Hauptkategorie gibt es nicht.']);
        }
        $id = $data['id'] !== null ? (int) $data['id'] : CC::nextId($parent);
        if ($id === null) {
            return back()->withInput()->withErrors(['id' => 'Keine freie Nummer mehr in diesem Bereich.']);
        }
        if (isset($cats[$id])) {
            return back()->withInput()->withErrors(['id' => "Die Nummer $id ist schon vergeben."]);
        }
        if ($parent === null && $id % 1000 !== 0) {
            return back()->withInput()->withErrors(['id' => 'Eine Hauptkategorie braucht eine volle Tausender-Nummer (z.B. 8000).']);
        }
        if ($parent !== null && ($id <= $parent || $id >= $parent + 1000)) {
            return back()->withInput()->withErrors(['id' => 'Die Nummer muss zwischen ' . ($parent + 1) . ' und ' . ($parent + 999) . ' liegen (Bereich der Hauptkategorie).']);
        }
        if (($err = $this->onlyError($data['only'], $parent)) !== null) {
            return back()->withInput()->withErrors(['only' => $err]);
        }
        $all = CC::all();
        $all[$id] = [
            'name' => $parent !== null ? $cats[$parent][0] . '/' . $data['name'] : $data['name'],
            'parent' => $parent, 'words' => $data['words'], 'not' => $data['not'], 'only' => $data['only'],
        ];
        CC::save($all);
        CC::apply();
        if ($data['words']) {
            $this->recheck($parent, $data['only'], $id);
        }
        return redirect()->route('admin.categories')->with('status', "Kategorie {$all[$id]['name']} ($id) angelegt."
            . ($data['words'] ? ' Passende Releases werden in den nächsten Minuten neu eingeordnet.' : ' Ohne Suchwörter kommt noch nichts hinein.'));
    }

    public function update(Request $request, int $id)
    {
        $cats = (array) config('indexer.categories');
        abort_unless(isset($cats[$id]), 404);
        $data = $this->validated($request, false);
        $builtin = CC::builtin();
        $parent = $cats[$id][1];
        if (($err = $this->onlyError($data['only'], $parent, $id)) !== null) {
            return back()->withErrors(['only' => "$id: $err"]);
        }
        $all = CC::all();
        $name = $parent !== null ? $cats[$parent][0] . '/' . $data['name'] : $data['name'];
        $before = $all[$id] ?? null;
        $all[$id] = ['name' => $name, 'parent' => $parent, 'words' => $data['words'], 'not' => $data['not'], 'only' => $data['only']];
        // Standard-Kategorie ohne Änderung: keinen Eintrag behalten
        if (isset($builtin[$id]) && $name === $builtin[$id][0] && !$data['words'] && !$data['not'] && $data['only'] === null) {
            unset($all[$id]);
        }
        // Unterkategorien einer umbenannten Hauptkategorie mitnehmen ("Spiele/Switch" -> "Games/Switch")
        if ($parent === null) {
            $all = $this->renameSubs($all, $id, $name, $cats, $builtin);
        }
        CC::save($all);
        CC::apply();
        if (($before['words'] ?? []) !== $data['words'] || ($before['not'] ?? []) !== $data['not'] || ($before['only'] ?? null) !== $data['only']) {
            $this->recheck($parent, $data['only'], $id, $before['only'] ?? null);
        }
        return redirect()->route('admin.categories')->with('status', "Kategorie $name gespeichert.");
    }

    public function destroy(int $id)
    {
        $builtin = CC::builtin();
        $all = CC::all();
        $cats = (array) config('indexer.categories');
        abort_unless(isset($all[$id]), 404);
        $parent = $cats[$id][1] ?? null;
        $main = $parent ?? $id;
        unset($all[$id]);
        if (isset($builtin[$id]) && $parent === null) {
            $all = $this->renameSubs($all, $id, $builtin[$id][0], $cats, $builtin);   // Unterkategorien wieder mit Standardnamen
        }
        if (!isset($builtin[$id]) && $parent === null) {
            foreach ($all as $sid => $c) {   // eigene Hauptkategorie: ihre Unterkategorien gehen mit
                if ($c['parent'] === $id) {
                    unset($all[$sid]);
                }
            }
        }
        CC::save($all);
        CC::apply();
        CC::queueRecheck($main);
        return redirect()->route('admin.categories')->with('status', isset($builtin[$id])
            ? "Kategorie $id auf Standard zurückgesetzt."
            : "Kategorie $id gelöscht. Ihre Releases werden in den nächsten Minuten neu eingeordnet.");
    }

    /** "Nur aus" prüfen: Standard-Kategorie, bei Unterkategorien aus derselben Hauptkategorie, nicht sie selbst. */
    private function onlyError(?int $only, ?int $parent, ?int $self = null): ?string
    {
        if ($only === null) {
            return null;
        }
        if (!isset(CC::builtin()[$only]) || $only === $self) {
            return 'Bei "Nur aus" bitte eine Standard-Kategorie wählen.';
        }
        if ($parent !== null && intdiv($only, 1000) * 1000 !== $parent) {
            return '"Nur aus" muss zur selben Hauptkategorie gehören (' . config("indexer.categories.$parent.0") . ').';
        }
        return null;
    }

    /** Neu einordnen: Unterkategorie = Bereich der Hauptkategorie; Hauptkategorie mit "Nur aus" = dessen Bereich und der eigene; sonst alle */
    private function recheck(?int $parent, ?int $only, int $id, ?int $oldOnly = null): void
    {
        if ($parent !== null) {
            CC::queueRecheck($parent);
            return;
        }
        if ($only !== null) {
            CC::queueRecheck(intdiv($only, 1000) * 1000);
            CC::queueRecheck($id);
            if ($oldOnly !== null) {
                CC::queueRecheck(intdiv($oldOnly, 1000) * 1000);
            }
            return;
        }
        CC::queueRecheck(null);
    }

    /** Namen der Unterkategorien an die Hauptkategorie anpassen. Standard-Unterkategorien ohne eigene Änderung fallen weg. */
    private function renameSubs(array $all, int $mainId, string $mainName, array $cats, array $builtin): array
    {
        foreach ($cats as $sid => [$sname, $sp]) {
            if ($sp !== $mainId) {
                continue;
            }
            $new = $mainName . '/' . (str_contains($sname, '/') ? substr(strrchr($sname, '/'), 1) : $sname);
            if (isset($builtin[$sid]) && $new === $builtin[$sid][0] && empty($all[$sid]['words']) && empty($all[$sid]['not']) && empty($all[$sid]['only'])) {
                unset($all[$sid]);
            } elseif ($new !== $sname || isset($all[$sid])) {
                $all[$sid] = ['name' => $new, 'parent' => $mainId, 'words' => $all[$sid]['words'] ?? [], 'not' => $all[$sid]['not'] ?? [], 'only' => $all[$sid]['only'] ?? null];
            }
        }
        return $all;
    }

    /** @return array{name:string, parent:?int, id:?int, words:array, not:array} */
    private function validated(Request $request, bool $create): array
    {
        $rules = [
            'name' => ['required', 'string', 'max:40', 'regex:/^[^\/<>"]+$/u'],
            'words' => 'nullable|string|max:1000',
            'not' => 'nullable|string|max:1000',
            'only' => 'nullable|integer',
        ];
        if ($create) {
            $rules['parent'] = 'nullable|integer';
            $rules['id'] = 'nullable|integer|min:' . CC::MIN_ID . '|max:' . CC::MAX_ID;
        }
        $request->validate($rules, [
            'name.regex' => 'Der Name darf kein / und keine < > " enthalten.',
            'id.min' => 'Nummer ab ' . CC::MIN_ID . '.', 'id.max' => 'Nummer bis ' . CC::MAX_ID . '.',
        ]);
        $list = function (?string $s): array {
            $out = [];
            foreach (preg_split('/\s*,\s*/', trim((string) $s), -1, PREG_SPLIT_NO_EMPTY) as $w) {
                $w = mb_substr(trim($w), 0, 40);
                if (mb_strlen($w) >= 2 && !in_array(mb_strtolower($w), array_map('mb_strtolower', $out), true)) {
                    $out[] = $w;
                }
            }
            return array_slice($out, 0, CC::MAX_WORDS);
        };
        return [
            'name' => trim((string) $request->input('name')),
            'parent' => $create && $request->filled('parent') ? (int) $request->input('parent') : null,
            'id' => $create && $request->filled('id') ? (int) $request->input('id') : null,
            'words' => $list($request->input('words')),
            'not' => $list($request->input('not')),
            'only' => $request->filled('only') ? (int) $request->input('only') : null,
        ];
    }
}
