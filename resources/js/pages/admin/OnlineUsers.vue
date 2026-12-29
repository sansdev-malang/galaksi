<script setup lang="ts">
import { useRoleTheme } from '@/composables/useRoleTheme';
import AppLayout from '@/layouts/AppLayout.vue';
import { Head } from '@inertiajs/vue3';
import axios from 'axios';
import { Activity, Clock, Globe, MonitorSmartphone, Pause, Play, Radio, RefreshCw, Search, ShieldCheck, Users, UserX, Wifi } from 'lucide-vue-next';
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';

interface PresenceEntry {
    actor_key: string;
    actor_type: 'user' | 'family' | 'buyer';
    user_id: number | null;
    name: string;
    role: string;
    role_label: string;
    contact: string | null;
    context_label: string | null;
    current_path: string | null;
    page_label: string;
    ip_address: string | null;
    device_label: string | null;
    status: 'online' | 'idle' | 'offline';
    last_seen_at_iso: string | null;
    last_seen_time: string | null;
    last_seen_human: string;
    seconds_ago: number | null;
}

interface PresenceSummary {
    total_online: number;
    total_idle: number;
    total_active: number;
    staff_online: number;
    visitor_online: number;
    offline_staff_count: number;
    by_role: Record<string, number>;
    generated_at: string;
    generated_at_iso: string;
}

interface PresenceSnapshot {
    summary: PresenceSummary;
    active_sessions: PresenceEntry[];
    offline_staff: PresenceEntry[];
    recent_offline: PresenceEntry[];
}

const props = defineProps<{
    snapshot: PresenceSnapshot;
}>();

const { roleTheme } = useRoleTheme();

const liveSnapshot = ref<PresenceSnapshot>(props.snapshot);
const isLoading = ref(false);
const autoRefresh = ref(true);
const activeTab = ref<'active' | 'offline_staff' | 'recent_offline'>('active');
const selectedRole = ref<string>('all');
const searchQuery = ref('');

let pollTimer: number | null = null;

async function fetchSnapshot() {
    if (isLoading.value) return;
    isLoading.value = true;
    try {
        const res = await axios.get<PresenceSnapshot>('/admin/online-users/feed', {
            headers: { Accept: 'application/json' },
        });
        if (res.data && res.data.summary) {
            liveSnapshot.value = res.data;
        }
    } catch {
        // Ignore transient network errors on background poll
    } finally {
        isLoading.value = false;
    }
}

onMounted(() => {
    pollTimer = window.setInterval(() => {
        if (!autoRefresh.value || document.visibilityState !== 'visible') return;
        void fetchSnapshot();
    }, 10_000);
});

onBeforeUnmount(() => {
    if (pollTimer !== null) {
        window.clearInterval(pollTimer);
        pollTimer = null;
    }
});

const roleFilterOptions = computed(() => {
    const byRole = liveSnapshot.value.summary.by_role || {};

    return [
        { key: 'all', label: 'Semua', count: liveSnapshot.value.summary.total_active },
        { key: 'super_admin', label: 'Super Admin', count: byRole.super_admin ?? 0 },
        { key: 'admin', label: 'Admin Panitia', count: byRole.admin ?? 0 },
        { key: 'gate_officer', label: 'Petugas Gate', count: byRole.gate_officer ?? 0 },
        { key: 'hub_officer', label: 'Petugas Hub', count: byRole.hub_officer ?? 0 },
        { key: 'tenant', label: 'Tenant F&B', count: byRole.tenant ?? 0 },
        { key: 'runner', label: 'Runner / Kurir', count: byRole.runner ?? 0 },
        { key: 'parent', label: 'Wali Murid', count: byRole.parent ?? 0 },
        { key: 'buyer', label: 'Pengunjung', count: byRole.buyer ?? 0 },
    ];
});

const currentList = computed<PresenceEntry[]>(() => {
    const source =
        activeTab.value === 'active'
            ? liveSnapshot.value.active_sessions
            : activeTab.value === 'offline_staff'
              ? liveSnapshot.value.offline_staff
              : liveSnapshot.value.recent_offline;

    const q = searchQuery.value.trim().toLowerCase();

    return source.filter((item) => {
        if (selectedRole.value !== 'all' && item.role !== selectedRole.value) {
            return false;
        }
        if (q === '') return true;
        return [item.name, item.role_label, item.contact, item.context_label, item.page_label, item.current_path, item.ip_address, item.device_label]
            .filter(Boolean)
            .some((val) => String(val).toLowerCase().includes(q));
    });
});

function roleBadgeClasses(role: string): string {
    switch (role) {
        case 'super_admin':
            return 'bg-indigo-500/12 text-indigo-700 ring-1 ring-indigo-500/25 dark:bg-indigo-500/20 dark:text-indigo-200';
        case 'admin':
            return 'bg-emerald-500/12 text-emerald-700 ring-1 ring-emerald-500/25 dark:bg-emerald-500/20 dark:text-emerald-200';
        case 'gate_officer':
            return 'bg-sky-500/12 text-sky-700 ring-1 ring-sky-500/25 dark:bg-sky-500/20 dark:text-sky-200';
        case 'hub_officer':
            return 'bg-teal-500/12 text-teal-700 ring-1 ring-teal-500/25 dark:bg-teal-500/20 dark:text-teal-200';
        case 'tenant':
            return 'bg-amber-500/15 text-amber-800 ring-1 ring-amber-500/25 dark:bg-amber-500/20 dark:text-amber-200';
        case 'runner':
            return 'bg-orange-500/15 text-orange-700 ring-1 ring-orange-500/25 dark:bg-orange-500/20 dark:text-orange-200';
        case 'parent':
            return 'bg-[#FFF5EC] text-[#9A4E16] ring-1 ring-[#F47B25]/25 dark:bg-orange-500/20 dark:text-orange-200';
        default:
            return 'bg-slate-500/12 text-slate-700 ring-1 ring-slate-500/20 dark:bg-slate-500/20 dark:text-slate-200';
    }
}

function initialsOf(name: string): string {
    const parts = name.trim().split(/\s+/).filter(Boolean);
    if (parts.length === 0) return 'U';
    if (parts.length === 1) return parts[0].slice(0, 2).toUpperCase();
    return (parts[0][0] + parts[parts.length - 1][0]).toUpperCase();
}
</script>

<template>
    <Head title="User Online — Admin Panel GALAKSI" />

    <AppLayout
        :breadcrumbs="[
            { title: 'Admin Panel', href: '/admin' },
            { title: 'User Online', href: '/admin/online-users' },
        ]"
    >
        <div class="w-full space-y-5 p-3.5 sm:p-6">
            <!-- Header -->
            <div
                class="flex flex-col justify-between gap-3 rounded-2xl border border-border bg-card p-4 shadow-sm sm:flex-row sm:items-center sm:p-5"
            >
                <div class="flex items-start gap-3">
                    <div :class="['flex h-11 w-11 shrink-0 items-center justify-center rounded-2xl shadow-sm', roleTheme.desktopIconBoxClass]">
                        <Radio class="h-5 w-5" />
                    </div>
                    <div>
                        <div class="flex flex-wrap items-center gap-2">
                            <h1 class="text-lg font-extrabold tracking-tight text-foreground sm:text-xl">Monitor User Online</h1>
                            <span
                                :class="[
                                    'inline-flex items-center gap-1.5 rounded-full px-2.5 py-0.5 text-[11px] font-extrabold',
                                    autoRefresh
                                        ? 'bg-emerald-500/15 text-emerald-700 ring-1 ring-emerald-500/30 dark:text-emerald-300'
                                        : 'bg-muted text-muted-foreground ring-1 ring-border',
                                ]"
                            >
                                <span :class="['h-2 w-2 rounded-full', autoRefresh ? 'animate-pulse bg-emerald-500' : 'bg-muted-foreground/60']" />
                                <span>{{ autoRefresh ? 'Live · 10 dtk' : 'Dijeda' }}</span>
                            </span>
                        </div>
                        <p class="mt-0.5 text-xs text-muted-foreground">
                            Pantau tim panitia, petugas Gate/Hub/Runner, tenant, wali murid, dan pengunjung portal yang aktif secara real-time.
                        </p>
                    </div>
                </div>

                <div class="flex flex-wrap items-center gap-2">
                    <span class="rounded-full bg-muted px-3 py-1.5 font-mono text-[11px] font-semibold text-muted-foreground">
                        Update {{ liveSnapshot.summary.generated_at }}
                    </span>

                    <button
                        type="button"
                        @click="autoRefresh = !autoRefresh"
                        class="inline-flex cursor-pointer items-center gap-1.5 rounded-xl border border-border bg-background px-3 py-2 text-xs font-bold text-foreground transition hover:bg-muted"
                    >
                        <Pause v-if="autoRefresh" class="h-3.5 w-3.5" />
                        <Play v-else class="h-3.5 w-3.5" />
                        <span>{{ autoRefresh ? 'Jeda' : 'Lanjutkan' }}</span>
                    </button>

                    <button
                        type="button"
                        :disabled="isLoading"
                        @click="fetchSnapshot"
                        :class="[
                            'inline-flex cursor-pointer items-center gap-1.5 rounded-xl px-3.5 py-2 text-xs font-extrabold shadow-sm transition disabled:opacity-60',
                            roleTheme.pillBgClass,
                        ]"
                    >
                        <RefreshCw :class="['h-3.5 w-3.5', isLoading ? 'animate-spin' : '']" />
                        <span>Refresh</span>
                    </button>
                </div>
            </div>

            <!-- KPI Cards -->
            <div class="grid grid-cols-2 gap-3 lg:grid-cols-4">
                <div class="rounded-2xl border border-border bg-card p-4 shadow-sm">
                    <div class="flex items-center justify-between text-xs font-semibold text-muted-foreground">
                        <span>Online Aktif (&lt; 2 mnt)</span>
                        <Wifi class="h-4 w-4 text-emerald-500" />
                    </div>
                    <div class="mt-2 font-mono text-2xl font-extrabold tabular-nums text-foreground">
                        {{ liveSnapshot.summary.total_online }}
                    </div>
                    <div class="mt-0.5 text-[11px] text-emerald-600 dark:text-emerald-400">Aktif membuka halaman</div>
                </div>

                <div class="rounded-2xl border border-border bg-card p-4 shadow-sm">
                    <div class="flex items-center justify-between text-xs font-semibold text-muted-foreground">
                        <span>Idle / Diam (2–5 mnt)</span>
                        <Clock class="h-4 w-4 text-amber-500" />
                    </div>
                    <div class="mt-2 font-mono text-2xl font-extrabold tabular-nums text-foreground">
                        {{ liveSnapshot.summary.total_idle }}
                    </div>
                    <div class="mt-0.5 text-[11px] text-muted-foreground">Total aktif ≤ 5 mnt: {{ liveSnapshot.summary.total_active }}</div>
                </div>

                <div class="rounded-2xl border border-border bg-card p-4 shadow-sm">
                    <div class="flex items-center justify-between text-xs font-semibold text-muted-foreground">
                        <span>Tim &amp; Panitia Aktif</span>
                        <ShieldCheck class="h-4 w-4 text-sky-500" />
                    </div>
                    <div class="mt-2 font-mono text-2xl font-extrabold tabular-nums text-foreground">
                        {{ liveSnapshot.summary.staff_online }}
                    </div>
                    <div class="mt-0.5 text-[11px] text-muted-foreground">{{ liveSnapshot.summary.offline_staff_count }} akun tim sedang offline</div>
                </div>

                <div class="rounded-2xl border border-border bg-card p-4 shadow-sm">
                    <div class="flex items-center justify-between text-xs font-semibold text-muted-foreground">
                        <span>Wali Murid &amp; Pengunjung</span>
                        <Users class="h-4 w-4 text-[#F47B25]" />
                    </div>
                    <div class="mt-2 font-mono text-2xl font-extrabold tabular-nums text-foreground">
                        {{ liveSnapshot.summary.visitor_online }}
                    </div>
                    <div class="mt-0.5 text-[11px] text-muted-foreground">Akun &amp; portal tiket/bazar</div>
                </div>
            </div>

            <!-- Controls: Tabs, Search, Role Chips -->
            <div class="space-y-3 rounded-2xl border border-border bg-card p-4 shadow-sm">
                <div class="flex flex-col justify-between gap-3 md:flex-row md:items-center">
                    <div class="inline-flex flex-wrap gap-1.5 rounded-xl bg-muted/60 p-1">
                        <button
                            type="button"
                            @click="activeTab = 'active'"
                            :class="[
                                'inline-flex cursor-pointer items-center gap-1.5 rounded-lg px-3 py-1.5 text-xs font-bold transition',
                                activeTab === 'active' ? 'bg-card text-foreground shadow-sm' : 'text-muted-foreground hover:text-foreground',
                            ]"
                        >
                            <Activity class="h-3.5 w-3.5 text-emerald-500" />
                            <span>Sedang Aktif ({{ liveSnapshot.active_sessions.length }})</span>
                        </button>
                        <button
                            type="button"
                            @click="activeTab = 'offline_staff'"
                            :class="[
                                'inline-flex cursor-pointer items-center gap-1.5 rounded-lg px-3 py-1.5 text-xs font-bold transition',
                                activeTab === 'offline_staff' ? 'bg-card text-foreground shadow-sm' : 'text-muted-foreground hover:text-foreground',
                            ]"
                        >
                            <UserX class="h-3.5 w-3.5 text-amber-500" />
                            <span>Tim Belum Online ({{ liveSnapshot.offline_staff.length }})</span>
                        </button>
                        <button
                            type="button"
                            @click="activeTab = 'recent_offline'"
                            :class="[
                                'inline-flex cursor-pointer items-center gap-1.5 rounded-lg px-3 py-1.5 text-xs font-bold transition',
                                activeTab === 'recent_offline' ? 'bg-card text-foreground shadow-sm' : 'text-muted-foreground hover:text-foreground',
                            ]"
                        >
                            <Clock class="h-3.5 w-3.5 text-slate-400" />
                            <span>Baru Offline ({{ liveSnapshot.recent_offline.length }})</span>
                        </button>
                    </div>

                    <div class="relative w-full md:w-72">
                        <Search class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-muted-foreground" />
                        <input
                            v-model="searchQuery"
                            type="search"
                            placeholder="Cari nama, kontak, halaman, IP..."
                            class="w-full rounded-xl border border-border bg-background py-2 pl-9 pr-3 text-xs text-foreground placeholder:text-muted-foreground focus:border-primary focus:outline-none focus:ring-1 focus:ring-primary"
                        />
                    </div>
                </div>

                <!-- Role Filter Chips -->
                <div class="flex flex-wrap gap-1.5">
                    <button
                        v-for="opt in roleFilterOptions"
                        :key="opt.key"
                        type="button"
                        @click="selectedRole = opt.key"
                        :class="[
                            'inline-flex cursor-pointer items-center gap-1.5 rounded-full px-3 py-1 text-[11px] font-bold transition',
                            selectedRole === opt.key
                                ? 'bg-foreground text-background'
                                : 'bg-muted/70 text-muted-foreground hover:bg-muted hover:text-foreground',
                        ]"
                    >
                        <span>{{ opt.label }}</span>
                        <span
                            v-if="activeTab === 'active'"
                            :class="[
                                'py-0.2 rounded-full px-1.5 font-mono text-[10px]',
                                selectedRole === opt.key ? 'bg-background/20 text-background' : 'bg-background text-foreground',
                            ]"
                        >
                            {{ opt.count }}
                        </span>
                    </button>
                </div>
            </div>

            <!-- Empty State -->
            <div
                v-if="currentList.length === 0"
                class="flex flex-col items-center justify-center rounded-2xl border border-dashed border-border bg-card/60 px-6 py-12 text-center"
            >
                <Users class="h-9 w-9 text-muted-foreground/50" />
                <div class="mt-2.5 text-sm font-extrabold text-foreground">Belum ada user yang sesuai filter</div>
                <p class="mt-1 max-w-md text-xs text-muted-foreground">
                    Daftar otomatis diperbarui setiap 10 detik saat ada panitia, petugas, wali murid, atau pengunjung yang membuka aplikasi.
                </p>
            </div>

            <!-- Desktop Table + Mobile Card List -->
            <template v-else>
                <!-- Mobile Cards -->
                <div class="space-y-2.5 lg:hidden">
                    <div v-for="entry in currentList" :key="entry.actor_key" class="rounded-2xl border border-border bg-card p-3.5 shadow-sm">
                        <div class="flex items-start justify-between gap-2.5">
                            <div class="flex min-w-0 items-start gap-2.5">
                                <div class="relative flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-muted text-xs font-extrabold">
                                    {{ initialsOf(entry.name) }}
                                    <span
                                        :class="[
                                            'absolute -bottom-0.5 -right-0.5 h-3 w-3 rounded-full ring-2 ring-card',
                                            entry.status === 'online' ? 'bg-emerald-500' : entry.status === 'idle' ? 'bg-amber-400' : 'bg-slate-400',
                                        ]"
                                    />
                                </div>
                                <div class="min-w-0">
                                    <div class="truncate text-sm font-extrabold text-foreground">{{ entry.name }}</div>
                                    <div class="mt-0.5 flex flex-wrap items-center gap-1.5">
                                        <span :class="['rounded-full px-2 py-0.5 text-[10px] font-bold', roleBadgeClasses(entry.role)]">
                                            {{ entry.role_label }}
                                        </span>
                                        <span v-if="entry.contact" class="truncate font-mono text-[10.5px] text-muted-foreground">
                                            {{ entry.contact }}
                                        </span>
                                    </div>
                                    <div v-if="entry.context_label" class="mt-1 truncate text-[11px] font-semibold text-muted-foreground">
                                        {{ entry.context_label }}
                                    </div>
                                </div>
                            </div>

                            <span
                                :class="[
                                    'shrink-0 rounded-full px-2 py-0.5 text-[10px] font-extrabold',
                                    entry.status === 'online'
                                        ? 'bg-emerald-500/15 text-emerald-700 dark:text-emerald-300'
                                        : entry.status === 'idle'
                                          ? 'bg-amber-500/15 text-amber-700 dark:text-amber-300'
                                          : 'bg-muted text-muted-foreground',
                                ]"
                            >
                                {{ entry.last_seen_human }}
                            </span>
                        </div>

                        <div
                            class="mt-2.5 flex flex-wrap items-center justify-between gap-2 border-t border-border/70 pt-2 text-[11px] text-muted-foreground"
                        >
                            <div class="flex min-w-0 items-center gap-1.5">
                                <Globe class="h-3.5 w-3.5 shrink-0 text-primary" />
                                <span class="truncate font-semibold text-foreground">{{ entry.page_label }}</span>
                                <span v-if="entry.current_path" class="truncate font-mono text-[10px]">({{ entry.current_path }})</span>
                            </div>
                            <div v-if="entry.device_label || entry.ip_address" class="flex items-center gap-1 font-mono text-[10px]">
                                <MonitorSmartphone class="h-3 w-3" />
                                <span>{{ entry.device_label || '-' }}</span>
                                <span v-if="entry.ip_address">· {{ entry.ip_address }}</span>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Desktop Table -->
                <div class="hidden overflow-hidden rounded-2xl border border-border bg-card shadow-sm lg:block">
                    <div class="overflow-x-auto">
                        <table class="w-full text-left text-xs">
                            <thead
                                class="border-b border-border bg-muted/40 text-[11px] font-extrabold uppercase tracking-wider text-muted-foreground"
                            >
                                <tr>
                                    <th class="px-4 py-3">Pengguna</th>
                                    <th class="px-4 py-3">Peran &amp; Konteks</th>
                                    <th class="px-4 py-3">Halaman Aktif</th>
                                    <th class="px-4 py-3">Perangkat &amp; IP</th>
                                    <th class="px-4 py-3 text-right">Status / Terakhir Aktif</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-border/70">
                                <tr v-for="entry in currentList" :key="entry.actor_key" class="transition hover:bg-muted/30">
                                    <td class="px-4 py-3">
                                        <div class="flex items-center gap-3">
                                            <div
                                                class="relative flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-muted text-xs font-extrabold text-foreground"
                                            >
                                                {{ initialsOf(entry.name) }}
                                                <span
                                                    :class="[
                                                        'absolute -bottom-0.5 -right-0.5 h-3 w-3 rounded-full ring-2 ring-card',
                                                        entry.status === 'online'
                                                            ? 'bg-emerald-500'
                                                            : entry.status === 'idle'
                                                              ? 'bg-amber-400'
                                                              : 'bg-slate-400',
                                                    ]"
                                                />
                                            </div>
                                            <div class="min-w-0">
                                                <div class="truncate font-extrabold text-foreground">{{ entry.name }}</div>
                                                <div class="truncate font-mono text-[11px] text-muted-foreground">
                                                    {{ entry.contact || entry.actor_key }}
                                                </div>
                                            </div>
                                        </div>
                                    </td>
                                    <td class="px-4 py-3">
                                        <span :class="['inline-flex rounded-full px-2.5 py-0.5 text-[11px] font-bold', roleBadgeClasses(entry.role)]">
                                            {{ entry.role_label }}
                                        </span>
                                        <div v-if="entry.context_label" class="mt-1 text-[11px] text-muted-foreground">
                                            {{ entry.context_label }}
                                        </div>
                                    </td>
                                    <td class="px-4 py-3">
                                        <div class="font-bold text-foreground">{{ entry.page_label }}</div>
                                        <div v-if="entry.current_path" class="mt-0.5 font-mono text-[11px] text-muted-foreground">
                                            {{ entry.current_path }}
                                        </div>
                                    </td>
                                    <td class="px-4 py-3">
                                        <div class="text-foreground">{{ entry.device_label || '-' }}</div>
                                        <div v-if="entry.ip_address" class="mt-0.5 font-mono text-[11px] text-muted-foreground">
                                            {{ entry.ip_address }}
                                        </div>
                                    </td>
                                    <td class="px-4 py-3 text-right">
                                        <span
                                            :class="[
                                                'inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-[11px] font-extrabold',
                                                entry.status === 'online'
                                                    ? 'bg-emerald-500/15 text-emerald-700 dark:text-emerald-300'
                                                    : entry.status === 'idle'
                                                      ? 'bg-amber-500/15 text-amber-700 dark:text-amber-300'
                                                      : 'bg-muted text-muted-foreground',
                                            ]"
                                        >
                                            <span
                                                :class="[
                                                    'h-1.5 w-1.5 rounded-full',
                                                    entry.status === 'online'
                                                        ? 'bg-emerald-500'
                                                        : entry.status === 'idle'
                                                          ? 'bg-amber-500'
                                                          : 'bg-slate-400',
                                                ]"
                                            />
                                            <span>
                                                {{ entry.status === 'online' ? 'Online' : entry.status === 'idle' ? 'Idle' : 'Offline' }}
                                                · {{ entry.last_seen_human }}
                                            </span>
                                        </span>
                                        <div v-if="entry.last_seen_time" class="mt-1 font-mono text-[10px] text-muted-foreground">
                                            Pukul {{ entry.last_seen_time }}
                                        </div>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </template>
        </div>
    </AppLayout>
</template>
