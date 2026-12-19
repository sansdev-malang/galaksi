<?php

namespace App\Http\Controllers;

use App\Enums\FoodOrderStatus;
use App\Models\FoodOrder;
use App\Models\MenuItem;
use App\Models\Tenant;
use App\Services\Fnb\FoodOrderWorkflowService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class TenantPortalController extends Controller
{
    public function index(Request $request): Response
    {
        $tenant = $this->resolveTenant($request);

        $orders = FoodOrder::where('tenant_id', $tenant->id)
            ->where('status', '!=', FoodOrderStatus::PENDING_PAYMENT->value)
            ->with(['buyer:id,name,phone', 'hub:id,name', 'runner.user:id,name', 'items'])
            ->latest()
            ->limit(80)
            ->get()
            ->map(fn (FoodOrder $o) => [
                'id' => $o->id,
                'order_number' => $o->order_number,
                'pickup_pin' => $o->pickup_pin,
                'status' => $o->status->value,
                'status_label' => $o->status->label(),
                'subtotal_amount' => $o->subtotal_amount,
                'tenant_net_amount' => $o->tenant_net_amount,
                'buyer_name' => $o->buyer?->name,
                'buyer_phone' => $o->buyer?->phone,
                'buyer_note' => $o->buyer_note,
                'hub_name' => $o->hub?->name,
                'runner_name' => $o->runner?->user?->name,
                'paid_at' => $o->paid_at?->format('H:i'),
                'confirmed_at' => $o->confirmed_at?->format('H:i'),
                'ready_at' => $o->ready_at?->format('H:i'),
                'items' => $o->items->map(fn ($i) => [
                    'id' => $i->id,
                    'name' => $i->item_name_snapshot,
                    'qty' => $i->qty,
                    'notes' => $i->notes,
                ]),
            ]);

        $paidStatuses = [
            FoodOrderStatus::WAITING_TENANT->value,
            FoodOrderStatus::PREPARING->value,
            FoodOrderStatus::READY_FOR_PICKUP->value,
            FoodOrderStatus::CLAIMED_BY_RUNNER->value,
            FoodOrderStatus::ON_DELIVERY->value,
            FoodOrderStatus::ARRIVED_AT_HUB->value,
            FoodOrderStatus::COMPLETED->value,
        ];

        $stats = [
            'incoming_count' => $orders->where('status', FoodOrderStatus::WAITING_TENANT->value)->count(),
            'preparing_count' => $orders->where('status', FoodOrderStatus::PREPARING->value)->count(),
            'paid_orders_count' => FoodOrder::where('tenant_id', $tenant->id)->whereIn('status', $paidStatuses)->count(),
            'gross_revenue' => (int) FoodOrder::where('tenant_id', $tenant->id)->whereIn('status', $paidStatuses)->sum('subtotal_amount'),
            'commission_total' => (int) FoodOrder::where('tenant_id', $tenant->id)->whereIn('status', $paidStatuses)->sum('commission_amount'),
            'net_revenue' => (int) FoodOrder::where('tenant_id', $tenant->id)->whereIn('status', $paidStatuses)->sum('tenant_net_amount'),
        ];

        $menuItems = MenuItem::where('tenant_id', $tenant->id)
            ->orderBy('sort_order')
            ->get(['id', 'name', 'description', 'price', 'stock_qty', 'image_path', 'is_available']);

        $allTenants = $request->user()->isAdmin()
            ? Tenant::where('is_active', true)->orderBy('name')->get(['id', 'name', 'booth_number'])
            : collect();

        return Inertia::render('tenant/Index', [
            'tenant' => [
                'id' => $tenant->id,
                'event_id' => $tenant->event_id,
                'name' => $tenant->name,
                'booth_number' => $tenant->booth_number,
                'is_open' => $tenant->is_open,
                'is_active' => $tenant->is_active,
            ],
            'stats' => $stats,
            'orders' => $orders,
            'menuItems' => $menuItems,
            'allTenants' => $allTenants,
        ]);
    }

    public function confirm(Request $request, FoodOrder $foodOrder, FoodOrderWorkflowService $workflow): RedirectResponse
    {
        $tenant = $this->resolveTenant($request, $foodOrder->tenant_id, true);
        $workflow->tenantConfirm($foodOrder, $tenant);

        return back()->with('success', "Pesanan {$foodOrder->order_number} dikonfirmasi & mulai dibuat.");
    }

    public function reject(Request $request, FoodOrder $foodOrder, FoodOrderWorkflowService $workflow): RedirectResponse
    {
        $validated = $request->validate([
            'reason' => 'required|string|max:255',
        ]);

        $tenant = $this->resolveTenant($request, $foodOrder->tenant_id, true);
        $workflow->tenantReject($foodOrder, $tenant, $validated['reason']);

        return back()->with('success', "Pesanan {$foodOrder->order_number} ditolak.");
    }

    public function ready(Request $request, FoodOrder $foodOrder, FoodOrderWorkflowService $workflow): RedirectResponse
    {
        $tenant = $this->resolveTenant($request, $foodOrder->tenant_id, true);
        $workflow->tenantMarkReady($foodOrder, $tenant);

        return back()->with('success', "Pesanan {$foodOrder->order_number} siap dikirim! Notif terkirim ke Runner.");
    }

    public function toggleOpen(Request $request): RedirectResponse
    {
        $tenant = $this->resolveTenant($request, $request->integer('tenant_id') ?: null, true);
        $tenant->update(['is_open' => ! $tenant->is_open]);

        return back()->with('success', $tenant->is_open ? 'Booth sekarang BUKA.' : 'Booth ditutup sementara.');
    }

    public function toggleMenuAvailability(Request $request, MenuItem $menuItem): RedirectResponse
    {
        $tenant = $this->resolveTenant($request, $menuItem->tenant_id, true);
        abort_unless($menuItem->tenant_id === $tenant->id, 403);

        $menuItem->update(['is_available' => ! $menuItem->is_available]);

        return back()->with('success', "Status menu {$menuItem->name} diperbarui.");
    }

    public function storeMenuItem(Request $request): RedirectResponse
    {
        $tenant = $this->resolveTenant($request, $request->integer('tenant_id') ?: null, true);
        $validated = $request->validate([
            'name' => 'required|string|max:120',
            'description' => 'nullable|string|max:300',
            'price' => 'required|integer|min:1000|max:5000000',
            'stock_qty' => 'nullable|integer|min:0|max:9999',
            'image' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:4096',
            'image_path' => 'nullable|string|max:255',
        ]);

        $imagePath = $this->storeMenuImage($request)
            ?: (! empty($validated['image_path']) ? trim((string) $validated['image_path']) : null);

        MenuItem::create([
            'tenant_id' => $tenant->id,
            'name' => trim($validated['name']),
            'description' => isset($validated['description']) ? trim((string) $validated['description']) : null,
            'price' => (int) $validated['price'],
            'stock_qty' => $validated['stock_qty'] ?? null,
            'image_path' => $imagePath,
            'sort_order' => (int) MenuItem::where('tenant_id', $tenant->id)->max('sort_order') + 1,
            'is_available' => true,
        ]);

        return back()->with('success', "Menu \"{$validated['name']}\" berhasil ditambahkan.");
    }

    public function updateMenuItem(Request $request, MenuItem $menuItem): RedirectResponse
    {
        $tenant = $this->resolveTenant($request, $menuItem->tenant_id, true);
        abort_unless($menuItem->tenant_id === $tenant->id, 403);

        $validated = $request->validate([
            'name' => 'required|string|max:120',
            'description' => 'nullable|string|max:300',
            'price' => 'required|integer|min:1000|max:5000000',
            'stock_qty' => 'nullable|integer|min:0|max:9999',
            'is_available' => 'boolean',
            'image' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:4096',
            'remove_image' => 'nullable|boolean',
        ]);

        $imagePath = $menuItem->image_path;
        if ($uploaded = $this->storeMenuImage($request)) {
            $imagePath = $uploaded;
        } elseif (! empty($validated['remove_image'])) {
            $imagePath = null;
        }

        $menuItem->update([
            'name' => trim($validated['name']),
            'description' => isset($validated['description']) ? trim((string) $validated['description']) : null,
            'price' => (int) $validated['price'],
            'stock_qty' => $validated['stock_qty'] ?? null,
            'image_path' => $imagePath,
            'is_available' => (bool) ($validated['is_available'] ?? $menuItem->is_available),
        ]);

        return back()->with('success', "Menu \"{$menuItem->name}\" diperbarui.");
    }

    private function storeMenuImage(Request $request): ?string
    {
        if (! $request->hasFile('image')) {
            return null;
        }

        $targetDir = public_path('images/galaksi/uploads/menus');
        if (! is_dir($targetDir)) {
            mkdir($targetDir, 0755, true);
        }

        $file = $request->file('image');
        $ext = strtolower($file->getClientOriginalExtension() ?: 'jpg');
        $filename = 'menu-'.now()->format('YmdHis').'-'.Str::random(6).'.'.$ext;
        $file->move($targetDir, $filename);

        return "/images/galaksi/uploads/menus/{$filename}";
    }

    private function resolveTenant(Request $request, ?int $requestedTenantId = null, bool $requireActive = false): Tenant
    {
        $user = $request->user();
        $activeEventId = \App\Models\Event::where('is_active', true)->value('id');

        if ($user->isAdmin()) {
            $id = $requestedTenantId ?: $request->query('tenant_id');

            return $id
                ? Tenant::findOrFail($id)
                : Tenant::when($activeEventId, fn ($q) => $q->where('event_id', $activeEventId))
                    ->where('is_active', true)
                    ->orderBy('id')
                    ->firstOrFail();
        }

        $tenant = $user->activeTenant($activeEventId) ?? Tenant::where('user_id', $user->id)->firstOrFail();
        if ($requireActive && ! $tenant->is_active) {
            abort(403, 'Tenant Anda masih menunggu persetujuan panitia.');
        }

        return $tenant;
    }
}
