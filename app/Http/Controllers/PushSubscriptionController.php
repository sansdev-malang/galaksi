<?php

namespace App\Http\Controllers;

use App\Models\Buyer;
use App\Models\PushSubscription;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PushSubscriptionController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'endpoint' => 'required|string|max:500',
            'public_key' => 'nullable|string|max:255',
            'auth_token' => 'nullable|string|max:255',
            'content_encoding' => 'nullable|string|max:40',
            'portal_token' => 'nullable|string|max:80',
        ]);

        $subscribable = $request->user();
        if (! $subscribable && ! empty($validated['portal_token'])) {
            $subscribable = Buyer::where('portal_token', $validated['portal_token'])->first();
        }

        abort_unless($subscribable !== null, 401);

        PushSubscription::updateOrCreate(
            ['endpoint' => $validated['endpoint']],
            [
                'subscribable_type' => get_class($subscribable),
                'subscribable_id' => $subscribable->id,
                'public_key' => $validated['public_key'] ?? null,
                'auth_token' => $validated['auth_token'] ?? null,
                'content_encoding' => $validated['content_encoding'] ?? 'aes128gcm',
            ]
        );

        return response()->json(['ok' => true]);
    }
}
