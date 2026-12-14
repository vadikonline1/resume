<?php

namespace App\Http\Middleware;

use App\Models\ApiToken;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * După autentificarea Sanctum: tokenul trebuie să fie legat de o companie, iar utilizatorul
 * trebuie să fie încă membru al ei și să nu fie suspendat. Scoaterea din companie oprește accesul imediat.
 */
class EnsureApiTokenIsActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $token = $user?->currentAccessToken();

        if (! $token instanceof ApiToken || $token->company_id === null) {
            return $this->forbidden('Tokenul nu este legat de o companie.');
        }

        if ($user->isSuspended()) {
            return $this->forbidden('Contul este suspendat.');
        }

        if (! $user->companies()->whereKey($token->company_id)->exists()) {
            return $this->forbidden('Nu mai ești membru al companiei acestui token.');
        }

        return $next($request);
    }

    private function forbidden(string $message): Response
    {
        return response()->json(['message' => $message], 403);
    }
}
