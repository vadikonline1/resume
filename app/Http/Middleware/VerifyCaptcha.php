<?php

namespace App\Http\Middleware;

use App\Support\Captcha;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Cere verificarea anti-robot pentru formularele din config/captcha.php ('routes'), când protecția e activă.
 * Celelalte cereri trec neschimbate.
 */
class VerifyCaptcha
{
    public function handle(Request $request, Closure $next): Response
    {
        $routes = (array) config('captcha.routes', []);
        $name = $request->route()?->getName();

        if (
            $request->isMethod('POST')
            && $name !== null
            && array_key_exists($name, $routes)
            && Captcha::enabled()
            && ! Captcha::verify($request)
        ) {
            $validator = Validator::make([], []);
            $validator->errors()->add('captcha', __('The anti-bot check failed. Please try again.'));

            throw new ValidationException($validator, null, (string) $routes[$name]);
        }

        return $next($request);
    }
}
