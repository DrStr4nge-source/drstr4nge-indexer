<?php
namespace App\Http\Controllers;

use App\Models\Upload;
use App\Services\NzbImport;
use Illuminate\Http\Request;

/** Seite "Hochladen" für Uploader: NZB-Dateien einreichen, eigene Uploads ansehen. */
class UploadController extends Controller
{
    public function index(Request $request)
    {
        $u = $request->user();
        if (!$u->isUploader()) {
            abort_unless($u->is_admin, 403, 'Nur für Uploader.');
            return redirect()->route('admin.nzb');
        }
        return view('uploads', [
            'user' => $u,
            'uploads' => Upload::where('user_id', $u->id)->orderByDesc('id')->paginate(50),
            'gezaehlt' => Upload::where('user_id', $u->id)->where('counts', true)->count(),
            'max' => ini_get('upload_max_filesize'),
            'maxDateien' => (int) ini_get('max_file_uploads'),
        ]);
    }

    public function store(Request $request, NzbImport $import)
    {
        abort_unless($request->user()->isUploader(), 403, 'Nur für Uploader.');
        return redirect()->route('uploads')->with('status', $import->uploaded($request, $request->user()));
    }
}
