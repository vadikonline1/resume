<?php

namespace App\Http\Controllers;

use App\Models\JobPost;
use Illuminate\Contracts\View\View;

class HomeController extends Controller
{
    /**
     * Pagina Home, cu ultimele anunțuri publicate (docs/PLAN.md Faza 9).
     */
    public function __invoke(): View
    {
        return view('home', [
            'latestJobs' => JobPost::query()->listed()->with('company')->latest('published_at')->limit(6)->get(),
        ]);
    }
}
