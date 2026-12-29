<?php

namespace App\Http\Middleware;

use App\Services\Presence\OnlinePresenceService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class TrackOnlinePresence
{
    public function __construct(
        private readonly OnlinePresenceService $presenceService,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        try {
            $this->presenceService->trackRequest($request);
        } catch (\Throwable) {
            // Presence tracking must never interrupt user requests.
        }

        return $next($request);
    }
}
