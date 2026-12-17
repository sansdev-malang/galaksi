<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureVisitorAuthenticated
{
    public function handle(Request $request, Closure $next): Response
    {
        if (
            $request->user() !== null
            || $request->session()->has('parent_family_id')
            || $request->session()->has('buyer_portal_id')
        ) {
            return $next($request);
        }

        if ($request->expectsJson() && ! $request->header('X-Inertia')) {
            return response()->json([
                'message' => 'Silakan login terlebih dahulu sebelum melakukan transaksi atau pembayaran.',
            ], 401);
        }

        $referer = $request->headers->get('referer');
        if ($request->isMethod('GET')) {
            $request->session()->put('url.intended', $request->fullUrl());
        } elseif ($referer) {
            $request->session()->put('url.intended', $referer);
        }

        return redirect()
            ->route('login.roles')
            ->with('error', 'Silakan login terlebih dahulu sebelum melakukan transaksi atau pembayaran agar tercatat di akun Anda.');
    }
}
