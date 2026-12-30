<?php
namespace App\Http\Controllers\Admin;

use App\Console\Commands\ImportNzb;
use App\Http\Controllers\Controller;
use App\Services\NzbImport;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/** Admin > NZB-Import: fertige NZB-Dateien hochladen oder in den Import-Ordner legen. */
class NzbImportController extends Controller
{
    public function index()
    {
        $ordner = NzbImport::folder();
        return view('admin.nzb-import', [
            'ordner' => $ordner,
            'schreibbar' => is_writable($ordner),
            'wartend' => is_dir($ordner) ? count(ImportNzb::files($ordner)) + count(glob(NzbImport::queue() . '/*/*/*.*') ?: []) : 0,
            'fehler' => count(glob("$ordner/fehler/*") ?: []),
            'letzte' => (array) Cache::get('nzb-import.last', []),
            'max' => ini_get('upload_max_filesize'),
            'maxDateien' => (int) ini_get('max_file_uploads'),
        ]);
    }

    public function store(Request $request, NzbImport $import)
    {
        return redirect()->route('admin.nzb')->with('status', $import->uploaded($request));
    }
}
