<?php

namespace App\Http\Middleware;

use App\Http\Controllers\StoreController;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

/** Setiap perubahan dari admin langsung membuang cache menu pelanggan. */
class FlushStoreCache
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        if (! $request->isMethodSafe() && $response->isSuccessful()) {
            Cache::forget(StoreController::CACHE_KEY);
        }

        return $response;
    }
}
