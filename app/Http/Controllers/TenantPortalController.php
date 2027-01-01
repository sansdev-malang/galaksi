<?php

namespace App\Http\Controllers;

use App\Enums\FoodOrderStatus;
use App\Models\Event;
use App\Models\FoodOrder;
use App\Models\FoodOrderItem;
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

        $allOrders = FoodOrder::where('tenant_id', $tenant->id)
            ->where('status', '!=', FoodOrderStatus::PENDING_PAYMENT->value)
            ->with(['buyer:id,name,phone', 'hub:id,name', 'runner.user:id,name', 'items'])
            ->latest()
            ->limit(150)
            ->get();

        $orders = $allOrders->take(80)->map(fn (FoodOrder $o) => [
            'id' => $o->id,
            'order_number' => $o->order_number,
            'pickup_pin' => $o->pickup_pin,
            'status' => $o->status->value,
            'status_label' => $o->status->label(),
            'subtotal_amount' => $o->subtotal_amount,
            'commission_amount' => $o->commission_amount,
            'tenant_net_amount' => $o->tenant_net_amount,
            'buyer_name' => $o->buyer?->name,
            'buyer_phone' => $o->buyer?->phone,
            'buyer_note' => $o->buyer_note,
            'hub_name' => $o->hub?->name,
            'runner_name' => $o->runner?->user?->name,
            'rejection_reason' => $o->rejection_reason,
            'paid_at' => $o->paid_at?->timezone('Asia/Jakarta')->format('H:i'),
            'confirmed_at' => $o->confirmed_at?->timezone('Asia/Jakarta')->format('H:i'),
            'ready_at' => $o->ready_at?->timezone('Asia/Jakarta')->format('H:i'),
            'completed_at' => $o->completed_at?->timezone('Asia/Jakarta')->format('H:i'),
            'items' => $o->items->map(fn ($i) => [
                'id' => $i->id,
                'name' => $i->item_name_snapshot,
                'qty' => $i->qty,
                'unit_price' => $i->unit_price,
                'line_total' => $i->line_total,
                'notes' => $i->notes,
            ]),
        ])->values();

        $salesHistory = $allOrders->map(fn (FoodOrder $o) => [
            'id' => $o->id,
            'order_number' => $o->order_number,
            'pickup_pin' => $o->pickup_pin,
            'status' => $o->status->value,
            'status_label' => $o->status->label(),
            'subtotal_amount' => $o->subtotal_amount,
            'commission_amount' => $o->commission_amount,
            'tenant_net_amount' => $o->tenant_net_amount,
            'buyer_name' => $o->buyer?->name,
            'hub_name' => $o->hub?->name,
            'runner_name' => $o->runner?->user?->name,
            'rejection_reason' => $o->rejection_reason,
            'paid_at' => $o->paid_at?->timezone('Asia/Jakarta')->format('d M · H:i') ?? $o->created_at?->timezone('Asia/Jakarta')->format('d M · H:i'),
            'completed_at' => $o->completed_at?->timezone('Asia/Jakarta')->format('H:i'),
            'items' => $o->items->map(fn ($i) => [
                'id' => $i->id,
                'name' => $i->item_name_snapshot,
                'qty' => $i->qty,
                'unit_price' => $i->unit_price,
                'line_total' => $i->line_total,
            ]),
        ])->values();

        $paidStatuses = [
            FoodOrderStatus::WAITING_TENANT->value,
            FoodOrderStatus::PREPARING->value,
            FoodOrderStatus::READY_FOR_PICKUP->value,
            FoodOrderStatus::CLAIMED_BY_RUNNER->value,
            FoodOrderStatus::ON_DELIVERY->value,
            FoodOrderStatus::ARRIVED_AT_HUB->value,
            FoodOrderStatus::COMPLETED->value,
        ];

        $menuSales = FoodOrderItem::query()
            ->join('food_orders', 'food_order_items.food_order_id', '=', 'food_orders.id')
            ->where('food_orders.tenant_id', $tenant->id)
            ->whereIn('food_orders.status', $paidStatuses)
            ->groupBy('food_order_items.item_name_snapshot')
            ->selectRaw('food_order_items.item_name_snapshot as menu_name, SUM(food_order_items.qty) as qty_sold, SUM(food_order_items.line_total) as gross_sales')
            ->orderByDesc('qty_sold')
            ->get()
            ->map(fn ($row) => [
                'menu_name' => (string) $row->menu_name,
                'qty_sold' => (int) $row->qty_sold,
                'gross_sales' => (int) $row->gross_sales,
            ])
            ->values();

        $stats = [
            'incoming_count' => $orders->where('status', FoodOrderStatus::WAITING_TENANT->value)->count(),
            'preparing_count' => $orders->where('status', FoodOrderStatus::PREPARING->value)->count(),
            'completed_count' => FoodOrder::where('tenant_id', $tenant->id)->where('status', FoodOrderStatus::COMPLETED->value)->count(),
            'paid_orders_count' => FoodOrder::where('tenant_id', $tenant->id)->whereIn('status', $paidStatuses)->count(),
            'gross_revenue' => (int) FoodOrder::where('tenant_id', $tenant->id)->whereIn('status', $paidStatuses)->sum('subtotal_amount'),
            'commission_total' => (int) FoodOrder::where('tenant_id', $tenant->id)->whereIn('status', $paidStatuses)->sum('commission_amount'),
            'net_revenue' => (int) FoodOrder::where('tenant_id', $tenant->id)->whereIn('status', $paidStatuses)->sum('tenant_net_amount'),
        ];

        $menuItems = MenuItem::where('tenant_id', $tenant->id)
            ->orderBy('sort_order')
            ->get(['id', 'name', 'description', 'price', 'stock_qty', 'reserved_qty', 'image_path', 'is_available'])
            ->map(fn (MenuItem $m) => [
                'id' => $m->id,
                'name' => $m->name,
                'description' => $m->description,
                'price' => $m->price,
                'stock_qty' => $m->stock_qty,
                'reserved_qty' => (int) ($m->reserved_qty ?? 0),
                'available_stock' => $m->availableStock(),
                'image_path' => $m->image_path,
                'is_available' => $m->is_available,
            ]);

        $allTenants = $request->user()->isAdmin()
            ? Tenant::where('is_active', true)->orderBy('name')->get(['id', 'name', 'booth_number'])
            : collect();

        return Inertia::render('tenant/Index', [
            'tenant' => [
                'id' => $tenant->id,
                'event_id' => $tenant->event_id,
                'name' => $tenant->name,
                'category' => $tenant->category,
                'booth_number' => $tenant->booth_number,
                'logo_path' => $tenant->logo_path,
                'description' => $tenant->description,
                'is_open' => $tenant->is_open,
                'is_active' => $tenant->is_active,
            ],
            'stats' => $stats,
            'orders' => $orders,
            'salesHistory' => $salesHistory,
            'menuSales' => $menuSales,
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

    public function updateProfile(Request $request): RedirectResponse
    {
        $tenant = $this->resolveTenant($request, $request->integer('tenant_id') ?: null, false);

        $validated = $request->validate([
            'name' => 'required|string|max:120',
            'category' => 'nullable|string|max:80',
            'description' => 'nullable|string|max:500',
            'logo' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:4096',
            'remove_logo' => 'nullable|boolean',
        ]);

        $logoPath = $tenant->logo_path;
        if ($uploadedLogo = $this->storeTenantLogo($request)) {
            $logoPath = $uploadedLogo;
        } elseif (! empty($validated['remove_logo'])) {
            $logoPath = null;
        }

        $tenant->update([
            'name' => trim($validated['name']),
            'category' => ! empty($validated['category']) ? trim((string) $validated['category']) : ($tenant->category ?: 'Kuliner'),
            'description' => isset($validated['description']) && trim((string) $validated['description']) !== ''
                ? trim((string) $validated['description'])
                : null,
            'logo_path' => $logoPath,
        ]);

        return back()->with('success', "Profil usaha {$tenant->name} berhasil diperbarui.");
    }

    public function toggleMenuAvailability(Request $request, MenuItem $menuItem): RedirectResponse
    {
        $tenant = $this->resolveTenant($request, $menuItem->tenant_id, true);
        abort_unless($menuItem->tenant_id === $tenant->id, 403);

        if (! $menuItem->is_available && $menuItem->stock_qty !== null && $menuItem->availableStock() <= 0) {
            return back()->withErrors(['menu' => "Stok {$menuItem->name} masih 0. Tambah stok dulu sebelum menandai Tersedia."]);
        }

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
        $stockQty = $validated['stock_qty'] ?? null;

        MenuItem::create([
            'tenant_id' => $tenant->id,
            'name' => trim($validated['name']),
            'description' => isset($validated['description']) ? trim((string) $validated['description']) : null,
            'price' => (int) $validated['price'],
            'stock_qty' => $stockQty,
            'image_path' => $imagePath,
            'sort_order' => (int) MenuItem::where('tenant_id', $tenant->id)->max('sort_order') + 1,
            'is_available' => $stockQty === null || (int) $stockQty > 0,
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

        $stockQty = $validated['stock_qty'] ?? null;
        $nextAvailable = (bool) ($validated['is_available'] ?? $menuItem->is_available);
        if ($stockQty !== null && (int) $stockQty <= 0) {
            $nextAvailable = false;
        }

        $menuItem->update([
            'name' => trim($validated['name']),
            'description' => isset($validated['description']) ? trim((string) $validated['description']) : null,
            'price' => (int) $validated['price'],
            'stock_qty' => $stockQty,
            'image_path' => $imagePath,
            'is_available' => $nextAvailable,
        ]);

        return back()->with('success', "Menu \"{$menuItem->name}\" diperbarui.");
    }

    public function destroyMenuItem(Request $request, MenuItem $menuItem): RedirectResponse
    {
        $tenant = $this->resolveTenant($request, $menuItem->tenant_id, true);
        abort_unless($menuItem->tenant_id === $tenant->id, 403);

        $hasActiveOrders = FoodOrderItem::query()
            ->where('menu_item_id', $menuItem->id)
            ->whereHas('order', fn ($q) => $q->whereIn('status', [
                FoodOrderStatus::PENDING_PAYMENT->value,
                FoodOrderStatus::WAITING_TENANT->value,
                FoodOrderStatus::PREPARING->value,
                FoodOrderStatus::READY_FOR_PICKUP->value,
                FoodOrderStatus::CLAIMED_BY_RUNNER->value,
                FoodOrderStatus::ON_DELIVERY->value,
                FoodOrderStatus::ARRIVED_AT_HUB->value,
            ]))
            ->exists();

        if ((int) ($menuItem->reserved_qty ?? 0) > 0 || $hasActiveOrders) {
            return back()->withErrors([
                'menu' => "Menu \"{$menuItem->name}\" sedang ada di pesanan aktif/pembayaran berjalan. Selesaikan pesanan atau tandai Habis terlebih dahulu.",
            ]);
        }

        $menuName = $menuItem->name;
        if (FoodOrderItem::where('menu_item_id', $menuItem->id)->exists()) {
            $menuItem->delete();
        } else {
            $menuItem->forceDelete();
        }

        return back()->with('success', "Menu \"{$menuName}\" berhasil dihapus.");
    }

    private function storeTenantLogo(Request $request): ?string
    {
        if (! $request->hasFile('logo')) {
            return null;
        }

        $targetDir = public_path('images/galaksi/uploads/tenants');
        if (! is_dir($targetDir)) {
            mkdir($targetDir, 0755, true);
        }

        $file = $request->file('logo');
        $ext = strtolower($file->getClientOriginalExtension() ?: 'jpg');
        $filename = 'tenant-'.now()->format('YmdHis').'-'.Str::random(6).'.'.$ext;
        $file->move($targetDir, $filename);

        return "/images/galaksi/uploads/tenants/{$filename}";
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
        $activeEventId = Event::where('is_active', true)->value('id');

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
