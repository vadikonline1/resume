<?php

namespace App\Http\Controllers;

use App\Http\Requests\RecruiterMessageRequest;
use App\Models\RecruiterMessage;
use App\Models\RecruiterProfile;
use App\Notifications\RecruiterMessageReceived;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\App;

/**
 * Pagina publică a recrutorului: /{locale}/recruiters/{slug} și formularul de mesaj direct.
 * Pagina apare doar pentru recrutorii activi (is_active) cu rolul recrutor încă atribuit.
 */
class RecruiterPageController extends Controller
{
    public function show(string $slug): Response
    {
        $profile = $this->find($slug);

        return response()->view('recruiters.public', [
            'profile' => $profile,
            'recruiter' => $profile->user,
            'links' => $profile->contactLinks(),
        ]);
    }

    public function message(RecruiterMessageRequest $request, string $slug): RedirectResponse
    {
        $profile = $this->find($slug);

        // Câmpul capcană completat = robot: răspundem la fel, fără să salvăm nimic.
        if (! $request->filled('website')) {
            $message = RecruiterMessage::create([
                'recruiter_id' => $profile->user_id,
                'sender_name' => (string) $request->validated('name'),
                'sender_email' => (string) $request->validated('email'),
                'body' => (string) $request->validated('body'),
            ]);

            $profile->user->notify((new RecruiterMessageReceived($message))
                ->locale($profile->user->locale ?: config('app.default_locale')));
        }

        return redirect()->to(
            route('recruiters.public', ['locale' => App::getLocale(), 'slug' => $profile->slug]).'#message'
        )->with('recruiter-message-sent', true);
    }

    private function find(string $slug): RecruiterProfile
    {
        $profile = RecruiterProfile::query()->where('slug', $slug)->with('user')->first();

        abort_unless($profile !== null && $profile->is_active && $profile->user?->isRecruiter(), 404);

        return $profile;
    }
}
