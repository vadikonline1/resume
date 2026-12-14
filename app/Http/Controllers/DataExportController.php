<?php

namespace App\Http\Controllers;

use App\Gdpr\PersonalDataArchive;
use App\Models\User;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Descărcarea datelor personale (docs/PLAN.md §12). Ruta cere confirmarea parolei (middleware password.confirm).
 */
class DataExportController extends Controller
{
    public function __invoke(Request $request, PersonalDataArchive $archive): BinaryFileResponse
    {
        /** @var User $user */
        $user = $request->user();

        $path = $archive->build($user);

        return response()->download($path, 'resume-data-'.now()->format('Ymd-His').'.zip', [
            'Cache-Control' => 'private, no-store',
        ])->deleteFileAfterSend(true);
    }
}
