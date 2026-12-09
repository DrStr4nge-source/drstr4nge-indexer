<?php
namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Services\Classifier;
use Illuminate\Http\Request;

/**
 * Admin > Mindestgrößen: kleinste erlaubte Größe je Kategorie (MB). Kleinere Releases gelten als Spam,
 * werden nicht angezeigt und beim Aufräumen gelöscht. Leer bei Unterkategorien = wie die Hauptkategorie.
 */
class MinSizeController extends Controller
{
    public const MAX_MB = 1_000_000;

    public function edit()
    {
        $cats = (array) config('indexer.categories');
        $overrides = Classifier::overrides();
        $defaults = (array) config('indexer.min_size_mb');
        $global = (int) config('indexer.min_size');
        $rows = [];
        foreach ($cats as $id => [$name, $parent]) {
            $id = (int) $id;
            // Was gilt, wenn das Feld leer bleibt (Hauptkategorie: Standard aus der .env, Unterkategorie: Wert der Hauptkategorie)
            $inherit = $parent === null
                ? (int) ($defaults[$id] ?? 0)
                : (int) ($overrides[(int) $parent] ?? $defaults[(int) $parent] ?? 0);
            $rows[] = [
                'id' => $id, 'name' => $name, 'main' => $parent === null,
                'value' => $overrides[$id] ?? null, 'inherit' => $inherit,
                'effective' => (int) round(Classifier::minSize($id) / 1048576, 0),
            ];
        }
        return view('admin.minsize', ['rows' => $rows, 'globalMb' => round($global / 1048576, 2), 'hours' => (int) config('indexer.delete_small_hours')]);
    }

    public function update(Request $request)
    {
        $cats = array_map('intval', array_keys((array) config('indexer.categories')));
        $request->validate(['mb' => 'array', 'mb.*' => 'nullable|integer|min:0|max:' . self::MAX_MB], [
            'mb.*.integer' => 'Bitte nur ganze Zahlen (MB) eingeben.',
            'mb.*.min' => 'Bitte keine negativen Zahlen.',
            'mb.*.max' => 'Höchstens ' . number_format(self::MAX_MB, 0, ',', '.') . ' MB.',
        ]);
        $out = [];
        foreach ((array) $request->input('mb', []) as $cat => $mb) {
            if (in_array((int) $cat, $cats, true) && $mb !== null && $mb !== '') {
                $out[(int) $cat] = (int) $mb;
            }
        }
        ksort($out);
        Setting::put('min_size_mb', $out ? json_encode($out) : null);
        return redirect()->route('admin.minsize')->with('status', 'Mindestgrößen gespeichert. Gilt sofort für neue Releases, vorhandene zu kleine löscht das nächste Aufräumen (04:00).');
    }
}
