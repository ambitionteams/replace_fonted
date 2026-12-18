<?php

namespace App\Http\Controllers;

use Illuminate\View\View;

/** Public help docs for clients (owner 2026-12-18): /docs and /docs/{slug}, copy in config/docs.php. */
class DocsController extends Controller
{
    public function index(): View
    {
        return view('docs.index');
    }

    public function show(string $slug): View
    {
        $article = config('docs.articles.'.$slug);
        abort_unless(is_array($article), 404);

        return view('docs.show', ['slug' => $slug, 'article' => $article]);
    }
}
