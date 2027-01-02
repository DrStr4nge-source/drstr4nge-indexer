<?php
namespace App\Http\Controllers;

use App\Models\UploaderApplication;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/** Seite "Uploader werden": bewerben und den Stand sehen. */
class UploaderApplicationController extends Controller
{
    public function show(Request $request)
    {
        $u = $request->user();
        if ($u->isUploader()) {
            return redirect()->route('uploads');
        }
        $last = UploaderApplication::where('user_id', $u->id)->latest('id')->first();
        abort_unless(UploaderApplication::enabled() || $last, 404);
        return view('uploader-apply', ['last' => $last, 'allowed' => UploaderApplication::allowed($u), 'months' => User::uploaderMonths()]);
    }

    public function store(Request $request)
    {
        $u = $request->user();
        $data = $request->validate(['text' => 'required|string|min:20|max:2000'], [
            'text.required' => 'Bitte schreib kurz etwas zu dir.',
            'text.min' => 'Bitte schreib etwas mehr (mindestens 20 Zeichen).',
            'text.max' => 'Höchstens 2.000 Zeichen.',
        ]);
        // Sperre gegen Doppelklick: sonst entstehen zwei Bewerbungen
        $ok = Cache::lock('bewerbung:' . $u->id, 10)->get(function () use ($u, $data) {
            return UploaderApplication::allowed($u) && UploaderApplication::create(['user_id' => $u->id, 'text' => $data['text']]);
        });
        if ($ok) {
            UploaderApplication::mail(User::where('is_admin', true)->pluck('email')->all(), 'Neue Uploader-Bewerbung',
                "{$u->name} möchte Uploader werden:\n\n{$data['text']}\n\nEntscheiden: " . \App\Support\SiteUrl::route('admin.applications'));
        }
        return redirect()->route('uploader.apply')->with('status', $ok ? 'Danke! Deine Bewerbung ist angekommen.' : 'Du kannst dich gerade nicht bewerben.');
    }
}
