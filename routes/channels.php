<?php

use App\Enums\UserRole;
use App\Models\Tenant;
use Illuminate\Support\Facades\Broadcast;

Broadcast::channel('App.Models.User.{id}', function ($user, $id) {
    return (string) $user->id === (string) $id;
});

Broadcast::channel('tenant.{tenantId}', function ($user, $tenantId) {
    if ($user->isAdmin()) {
        return true;
    }

    return $user->hasRole(UserRole::TENANT)
        && Tenant::whereKey((int) $tenantId)->where('user_id', $user->id)->exists();
});

Broadcast::channel('runners.event.{eventId}', function ($user, $eventId) {
    return $user->hasRole(
        UserRole::RUNNER,
        UserRole::HUB_OFFICER,
        UserRole::GATE_OFFICER,
        UserRole::ADMIN,
        UserRole::SUPER_ADMIN
    );
});

Broadcast::channel('admin.event.{eventId}', function ($user, $eventId) {
    return $user->isAdmin();
});

Broadcast::channel('gate.event.{eventId}', function ($user, $eventId) {
    return $user->hasRole(
        UserRole::GATE_OFFICER,
        UserRole::HUB_OFFICER,
        UserRole::ADMIN,
        UserRole::SUPER_ADMIN
    );
});
