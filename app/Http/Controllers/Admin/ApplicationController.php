<?php
namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\UploaderApplication;
use Illuminate\Http\Request;

/** Admin > Bewerbungen: Mitglieder, die Uploader werden wollen. */
class ApplicationController extends Controller
{
    public function index()
    {
        return view('admin.applications', [
            'open' => UploaderApplication::with('user')->where('status', 'open')->orderBy('id')->get(),
            'done' => UploaderApplication::with('user')->where('status', '!=', 'open')->orderByDesc('decided_at')->limit(50)->get(),
            'enabled' => UploaderApplication::enabled(),
        ]);
    }

    public function decide(Request $request, UploaderApplication $application)
    {
        $data = $request->validate(['action' => 'required|in:accept,reject', 'answer' => 'nullable|string|max:500']);
        $accept = $data['action'] === 'accept';
        $name = $application->user->name;
        $ok = $application->decide($accept, $data['answer'] ?? null);
        return back()->with('status', !$ok ? 'Diese Bewerbung ist schon entschieden.' : ($accept ? "$name ist jetzt Uploader." : "Bewerbung von $name abgelehnt."));
    }
}
