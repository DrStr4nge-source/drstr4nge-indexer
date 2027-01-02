<?php
namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Password;

/** Passwort vergessen. Ersetzt die Breeze-Route: Die Antwort verrät nicht, ob es ein Konto mit dieser Adresse gibt. */
class ForgotPasswordController extends Controller
{
    public function store(Request $request)
    {
        $data = $request->validate(['email' => ['required', 'string', 'email', 'max:255']]);
        // Erst nach der Antwort verschicken: sonst verrät die Wartezeit, ob eine Mail rausgeht
        app()->terminating(function () use ($data) {
            try {
                Password::sendResetLink(['email' => $data['email']]);
            } catch (\Throwable $e) {
                Log::error('Mail "Passwort vergessen" nicht verschickt: ' . $e->getMessage());
            }
        });
        return back()->with('status', 'sent');
    }
}
