<?php
namespace App\Http\Controllers;

use App\Support\Brand;
use Illuminate\Http\Request;

/** Jeder Nutzer wählt sein Design selbst; leer heißt "wie vom Admin vorgegeben". */
class ThemeController extends Controller
{
    public function update(Request $request)
    {
        $data = $request->validate([
            'theme' => 'nullable|in:' . implode(',', Brand::THEMES),
            'layout_width' => 'nullable|in:' . implode(',', Brand::WIDTHS),
        ]);
        $user = $request->user();
        $user->forceFill([
            'theme' => ($data['theme'] ?? '') ?: null,
            'layout_width' => ($data['layout_width'] ?? '') ?: null,
        ])->save();

        return back()->with('status', 'design-updated');
    }
}
