<?php

namespace App\Http\Controllers;

use App\Models\Resume;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Fotografia din CV stă pe discul privat; aici o vede proprietarul (sau adminul).
 * Pagina publică o servește prin PublicResumeController::photo(), respectând setarea „show_photo”.
 */
class ResumePhotoController extends Controller
{
    public function __invoke(Resume $resume): StreamedResponse
    {
        Gate::authorize('view', $resume);

        abort_unless($resume->photo_path && Storage::disk('local')->exists($resume->photo_path), 404);

        return Storage::disk('local')->response($resume->photo_path, 'photo.jpg', [
            'Content-Type' => 'image/jpeg',
            'Cache-Control' => 'private, max-age=86400',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
