<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ApiToken;
use App\Models\Company;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\Request;

abstract class ApiController extends Controller
{
    use AuthorizesRequests;

    /**
     * Compania tokenului (middleware-ul api.company garantează că există și că utilizatorul e membru).
     */
    protected function company(Request $request): Company
    {
        $token = $request->user()->currentAccessToken();

        abort_unless($token instanceof ApiToken && $token->company !== null, 403);

        return $token->company;
    }
}
