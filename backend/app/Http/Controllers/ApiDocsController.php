<?php

namespace App\Http\Controllers;

use App\Support\ApiSpec;

/** Local-only API docs (routes registered by ApiDocsServiceProvider in the local env). */
class ApiDocsController extends Controller
{
    public function json()
    {
        abort_unless(app()->environment('local') && ApiSpec::available(), 404);

        return response()->json(ApiSpec::generate(), options: JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    public function ui()
    {
        abort_unless(app()->environment('local') && ApiSpec::available(), 404);

        return view('api-docs');
    }
}
