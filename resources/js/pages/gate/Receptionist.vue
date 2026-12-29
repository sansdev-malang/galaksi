<script setup lang="ts">
import FloatingSelect from '@/components/FloatingSelect.vue';
import { ROLE_THEMES } from '@/composables/useRoleTheme';
import AppLayout from '@/layouts/AppLayout.vue';
import { formatRupiah, tierLightThemeClasses, wristbandLabel } from '@/lib/galaksiFormat';
import { Head, router } from '@inertiajs/vue3';
import axios from 'axios';
import { Html5Qrcode } from 'html5-qrcode';
import {
    AlertTriangle,
    BarChart3,
    Camera,
    CameraOff,
    CheckCircle2,
    ChevronRight,
    Clock,
    Crown,
    MapPin,
    QrCode,
    RefreshCw,
    ScanLine,
    Search,
    ShieldAlert,
    SlidersHorizontal,
    Ticket,
    UserCheck,
    Users,
    X,
} from 'lucide-vue-next';
import { computed, onBeforeUnmount, ref } from 'vue';

interface TierStat {
    id: number;
    name: string;
    code: string;
    level: number;
    wristband_color: string | null;
    wristband_label?: string | null;
    sold_count: number;
    checked_in_count: number;
}

interface ReadyTicketItem {
    id: number;
    ticket_code: string;
    holder_name: string;
    holder_phone: string | null;
    seat_code: string | null;
    tier_name: string | null;
    wristband_color: string | null;
    status: string;
}

interface RecentLog {
    id: number;
    ticket_code: string | null;
    holder_name: string | null;
    action: string;
    tier: string | null;
    wristband_color: string | null;
    gate_label: string | null;
    scanned_by: string | null;
    scanned_at: string | null;
}

interface LookupTicket {
    id: number;
    ticket_code: string;
    holder_name: string;
    holder_phone: string | null;
    buyer_name: string | null;
    seat_code: string | null;
    channel: string;
    family_name: string | null;
    status: string;
    tier: {
        id: number;
        name: string;
        code: string;
        level: number;
        wristband_color: string | null;
        wristband_label?: string | null;
        benefits: string[];
    };
    initial_tier_name: string | null;
    total_paid_amount: number;
    checked_in_at: string | null;
    checked_in_by: string | null;
    unfulfilled_upgrade: {
        id: number;
        upgrade_number: string;
        from_tier: string | null;
        to_tier: string | null;
        paid_at: string | null;
    } | null;
    verification: {
        state: string;
        headline: string;
        message: string;
        can_confirm: boolean;
        action_type: string | null;
    };
}

interface Props {
    event: { id: number; name: string };
    tiers: TierStat[];
    readyTickets?: ReadyTicketItem[];
    recentLogs: RecentLog[];
}

const props = withDefaults(defineProps<Props>(), {
    readyTickets: () => [],
});

const deskMode = ref<'main_desk' | 'zone_usher'>('main_desk');
const requiredMinLevel = ref<number>(3);
const gateLabel = ref('Meja Resepsionis Utama');
const mobileTab = ref<'scan' | 'queue' | 'stats' | 'logs'>('scan');
const showMobilePosEditor = ref(false);
const queueSearch = ref('');
const searchQuery = ref('');
const searchInputRef = ref<HTMLInputElement | null>(null);

const isSearching = ref(false);
const isConfirming = ref(false);
const isRefreshing = ref(false);
const inspectedTicket = ref<LookupTicket | null>(null);
const candidates = ref<
    Array<{
        id: number;
        ticket_code: string;
        holder_name: string;
        holder_phone: string | null;
        tier_name: string | null;
        wristband_color: string | null;
        status: string;
    }>
>([]);
const actionFeedback = ref<{ ok: boolean; text: string; detail?: string } | null>(null);
let feedbackTimer: number | null = null;

function pushFeedbackToast(ok: boolean, text: string, detail?: string) {
    actionFeedback.value = { ok, text, detail };
    if (feedbackTimer !== null && typeof window !== 'undefined') {
        window.clearTimeout(feedbackTimer);
    }
    if (typeof window !== 'undefined') {
        feedbackTimer = window.setTimeout(() => {
            actionFeedback.value = null;
        }, 4200);
    }
}

// Camera QR Scanner state
const cameraActive = ref(false);
const cameraError = ref<string | null>(null);
let html5Scanner: Html5Qrcode | null = null;
let lastScannedToken = '';
let lastScannedAt = 0;

function playTone(kind: 'ok' | 'vip' | 'error') {
    try {
        const AudioCtx = window.AudioContext || (window as unknown as { webkitAudioContext: typeof AudioContext }).webkitAudioContext;
        const ctx = new AudioCtx();
        const osc = ctx.createOscillator();
        const gain = ctx.createGain();
        osc.connect(gain);
        gain.connect(ctx.destination);

        if (kind === 'error') {
            osc.type = 'sawtooth';
            osc.frequency.setValueAtTime(220, ctx.currentTime);
            gain.gain.setValueAtTime(0.15, ctx.currentTime);
            osc.start();
            osc.stop(ctx.currentTime + 0.28);
        } else if (kind === 'vip') {
            osc.type = 'sine';
            osc.frequency.setValueAtTime(660, ctx.currentTime);
            osc.frequency.setValueAtTime(880, ctx.currentTime + 0.1);
            gain.gain.setValueAtTime(0.15, ctx.currentTime);
            osc.start();
            osc.stop(ctx.currentTime + 0.25);
        } else {
            osc.type = 'sine';
            osc.frequency.setValueAtTime(740, ctx.currentTime);
            gain.gain.setValueAtTime(0.12, ctx.currentTime);
            osc.start();
            osc.stop(ctx.currentTime + 0.15);
        }
    } catch {
        // Ignore WebAudio restrictions if blocked
    }
}

function refreshData() {
    isRefreshing.value = true;
    router.reload({
        only: ['tiers', 'readyTickets', 'recentLogs'],
        onFinish: () => {
            isRefreshing.value = false;
        },
    });
}

function resetInspector() {
    inspectedTicket.value = null;
    candidates.value = [];
    actionFeedback.value = null;
    searchQuery.value = '';
    searchInputRef.value?.focus();
}

async function performLookup(rawQuery?: string) {
    const q = (rawQuery ?? searchQuery.value).trim();
    if (!q) return;

    isSearching.value = true;

    try {
        const { data } = await axios.post('/gate/lookup', {
            query: q,
            mode: deskMode.value,
            required_min_level: deskMode.value === 'zone_usher' ? requiredMinLevel.value : null,
        });

        if (data.match_type === 'exact' && data.ticket) {
            inspectedTicket.value = data.ticket;
            candidates.value = [];
            const st = data.ticket.verification.state;
            if (st === 'already_checked_in' || st === 'invalid' || st === 'zone_denied') {
                playTone('error');
            } else if (data.ticket.tier.level >= 3) {
                playTone('vip');
            } else {
                playTone('ok');
            }
        } else {
            inspectedTicket.value = null;
            candidates.value = data.candidates || [];
            if (candidates.value.length === 0) {
                playTone('error');
                pushFeedbackToast(false, `Tiket "${q}" tidak ditemukan.`);
            }
        }
    } catch {
        playTone('error');
        pushFeedbackToast(false, 'Gagal mencari tiket. Cek koneksi jaringan.');
    } finally {
        isSearching.value = false;
    }
}

async function confirmVerification() {
    if (!inspectedTicket.value || !inspectedTicket.value.verification.can_confirm || !inspectedTicket.value.verification.action_type) {
        return;
    }

    const activeTicket = inspectedTicket.value;
    isConfirming.value = true;
    try {
        const { data } = await axios.post('/gate/verify', {
            ticket_id: activeTicket.id,
            action: activeTicket.verification.action_type,
            gate_label: gateLabel.value,
        });

        if (data.ok) {
            playTone(activeTicket.tier.level >= 3 ? 'vip' : 'ok');
            pushFeedbackToast(true, data.message, `${activeTicket.ticket_code} · ${activeTicket.holder_name}`);
            inspectedTicket.value = null;
            candidates.value = [];
            searchQuery.value = '';
            router.reload({ only: ['tiers', 'readyTickets', 'recentLogs'] });
            searchInputRef.value?.focus();
            return;
        }

        if (data.ticket) {
            inspectedTicket.value = data.ticket;
        }
        playTone('error');
        pushFeedbackToast(false, data.message);
    } catch (err: unknown) {
        const resp = (err as { response?: { data?: { message?: string; ticket?: LookupTicket } } })?.response?.data;
        if (resp?.ticket) inspectedTicket.value = resp.ticket;
        playTone('error');
        pushFeedbackToast(false, resp?.message || 'Verifikasi gagal.');
    } finally {
        isConfirming.value = false;
    }
}

async function startCamera() {
    cameraError.value = null;
    mobileTab.value = 'scan';
    try {
        html5Scanner = new Html5Qrcode('galaksi-qr-reader');
        cameraActive.value = true;
        if (typeof window !== 'undefined') {
            window.scrollTo({ top: 0, behavior: 'smooth' });
        }
        await html5Scanner.start(
            { facingMode: 'environment' },
            { fps: 10, qrbox: { width: 220, height: 220 } },
            (decodedText) => {
                const now = Date.now();
                if (decodedText === lastScannedToken && now - lastScannedAt < 3000) return;
                lastScannedToken = decodedText;
                lastScannedAt = now;
                searchQuery.value = decodedText;
                performLookup(decodedText);
            },
            () => {},
        );
    } catch {
        cameraActive.value = false;
        cameraError.value = 'Kamera tidak dapat diakses. Pastikan situs dibuka lewat HTTPS (Herd Secure) & izin kamera diaktifkan.';
    }
}

async function stopCamera() {
    if (html5Scanner && cameraActive.value) {
        try {
            await html5Scanner.stop();
            await html5Scanner.clear();
        } catch {
            // Ignore cleanup failure
        }
    }
    cameraActive.value = false;
}

onBeforeUnmount(() => {
    stopCamera();
    if (feedbackTimer !== null && typeof window !== 'undefined') {
        window.clearTimeout(feedbackTimer);
    }
});

const totalSold = computed(() => props.tiers.reduce((acc, t) => acc + t.sold_count, 0));
const totalCheckedIn = computed(() => props.tiers.reduce((acc, t) => acc + t.checked_in_count, 0));
const totalAttendancePercent = computed(() => (totalSold.value > 0 ? Math.min(100, Math.round((totalCheckedIn.value / totalSold.value) * 100)) : 0));

const filteredReadyTickets = computed(() => {
    const q = queueSearch.value.trim().toLowerCase();
    if (!q) return props.readyTickets;
    return props.readyTickets.filter(
        (rt) =>
            rt.ticket_code.toLowerCase().includes(q) ||
            rt.holder_name.toLowerCase().includes(q) ||
            (rt.holder_phone || '').toLowerCase().includes(q) ||
            (rt.seat_code || '').toLowerCase().includes(q),
    );
});

function tierDotClass(color?: string | null): string {
    switch (color) {
        case 'amber':
            return 'bg-[#D4A024]';
        case 'violet':
            return 'bg-[#B91C1C]';
        case 'sky':
            return 'bg-[#155E95]';
        default:
            return 'bg-[#007B69]';
    }
}

function tierProgressPercent(t: TierStat): number {
    if (t.sold_count <= 0) return 0;
    return Math.min(100, Math.round((t.checked_in_count / t.sold_count) * 100));
}

const statusBannerClass = computed(() => {
    const st = inspectedTicket.value?.verification.state;
    if (st === 'valid_checkin' || st === 'zone_allowed') return 'border-emerald-500/40 bg-emerald-50 text-emerald-950';
    if (st === 'upgrade_exchange_pending') return 'border-amber-500/40 bg-amber-50 text-amber-950';
    if (st === 'already_checked_in') return 'border-orange-400/50 bg-orange-50 text-orange-950';
    return 'border-rose-400/50 bg-rose-50 text-rose-950';
});

function actionLabel(action: string): string {
    switch (action) {
        case 'main_checkin':
            return 'Check-in Masuk';
        case 'upgrade_exchange':
            return 'Tukar Gelang Upgrade';
        case 'zone_verify':
            return 'Cek Zona';
        case 'duplicate_blocked':
            return 'Diblokir (Sudah Masuk)';
        default:
            return action;
    }
}

const portalTheme = ROLE_THEMES.gate_officer;
</script>

<template>
    <Head :title="`Meja Resepsionis & Check-in — ${event.name}`" />

    <AppLayout :breadcrumbs="[{ title: 'Meja Resepsionis / Gate', href: '/gate' }]">
        <div class="flex w-full flex-col gap-4 p-3.5 pb-[calc(5.5rem+env(safe-area-inset-bottom))] sm:p-5 lg:gap-5 lg:p-6">
            <!-- Mobile Android App Status Hero (< lg, sits below scanner and hides while camera is open) -->
            <div
                v-show="!cameraActive && mobileTab === 'scan'"
                :class="['order-2 rounded-3xl bg-gradient-to-br p-4 text-white shadow-md lg:hidden', portalTheme.heroGradient]"
            >
                <div class="flex items-start justify-between gap-3">
                    <div class="min-w-0">
                        <div
                            :class="[
                                'inline-flex items-center gap-1.5 rounded-full px-2.5 py-0.5 text-[10px] font-extrabold tracking-wide',
                                portalTheme.heroBadgeClass,
                            ]"
                        >
                            <MapPin class="h-3 w-3 shrink-0" />
                            <span class="truncate">{{ gateLabel || 'Meja Utama' }}</span>
                        </div>
                        <h1 class="mt-1.5 text-lg font-black tracking-tight">Resepsionis &amp; Gate</h1>
                        <p :class="['text-[11px]', portalTheme.heroSubtextClass]">
                            {{
                                deskMode === 'main_desk' ? 'Mode Meja Utama · Check-in & Tukar Gelang' : `Usher Zona · Min. Level ${requiredMinLevel}`
                            }}
                        </p>
                    </div>
                    <div class="flex shrink-0 items-center gap-1.5">
                        <button
                            type="button"
                            @click="showMobilePosEditor = !showMobilePosEditor"
                            aria-label="Pengaturan Pos"
                            class="flex h-9 w-9 cursor-pointer items-center justify-center rounded-2xl bg-white/15 text-white transition active:scale-90"
                        >
                            <SlidersHorizontal class="h-4 w-4" />
                        </button>
                        <button
                            type="button"
                            @click="refreshData"
                            :disabled="isRefreshing"
                            aria-label="Muat ulang data"
                            class="flex h-9 w-9 cursor-pointer items-center justify-center rounded-2xl bg-white/15 text-white transition active:scale-90 disabled:opacity-50"
                        >
                            <RefreshCw :class="['h-4 w-4', isRefreshing ? 'animate-spin' : '']" />
                        </button>
                    </div>
                </div>

                <!-- Compact Attendance Pill Bar -->
                <div class="mt-3.5 rounded-2xl bg-black/20 p-3">
                    <div class="flex items-center justify-between text-xs">
                        <span :class="['font-semibold', portalTheme.heroSecondaryTextClass]">Kehadiran Check-in</span>
                        <span class="font-black tabular-nums">
                            {{ totalCheckedIn }} <span :class="['font-normal', portalTheme.heroSubtextClass]">/ {{ totalSold }}</span>
                            <span class="ml-1.5 rounded-full bg-[#FDE047] px-2 py-0.5 text-[10px] font-black text-slate-900">
                                {{ totalAttendancePercent }}%
                            </span>
                        </span>
                    </div>
                    <div class="mt-2 h-1.5 w-full overflow-hidden rounded-full bg-white/15">
                        <div class="h-full rounded-full bg-[#FDE047] transition-all" :style="{ width: `${totalAttendancePercent}%` }" />
                    </div>
                </div>

                <!-- Collapsible Android Quick Pos / Mode Settings -->
                <div v-if="showMobilePosEditor" class="backdrop-blur-xs mt-3 space-y-2.5 rounded-2xl bg-white/10 p-3">
                    <div class="grid grid-cols-2 gap-1.5 rounded-xl bg-black/20 p-1">
                        <button
                            type="button"
                            @click="
                                deskMode = 'main_desk';
                                gateLabel = 'Meja Resepsionis Utama';
                            "
                            :class="[
                                'cursor-pointer rounded-lg py-1.5 text-[11px] font-extrabold transition',
                                deskMode === 'main_desk' ? 'bg-white text-[#064E3B]' : 'text-white/80',
                            ]"
                        >
                            Meja Utama
                        </button>
                        <button
                            type="button"
                            @click="
                                deskMode = 'zone_usher';
                                gateLabel = 'Pintu Zona VIP';
                            "
                            :class="[
                                'cursor-pointer rounded-lg py-1.5 text-[11px] font-extrabold transition',
                                deskMode === 'zone_usher' ? 'bg-white text-[#064E3B]' : 'text-white/80',
                            ]"
                        >
                            Usher Zona
                        </button>
                    </div>
                    <FloatingSelect
                        v-if="deskMode === 'zone_usher'"
                        v-model="requiredMinLevel"
                        compact
                        theme="hero"
                        :options="[
                            { value: 2, label: 'Minimal Zona VIP 2 (Level 2+)' },
                            { value: 3, label: 'Minimal Zona VIP 1 (Level 3+)' },
                            { value: 4, label: 'Khusus Zona VVIP (Level 4)' },
                        ]"
                    />
                    <div class="flex items-center gap-2 rounded-xl bg-white/95 px-3 py-2 text-slate-900">
                        <MapPin class="h-3.5 w-3.5 shrink-0 text-[#B57710]" />
                        <input
                            v-model="gateLabel"
                            type="text"
                            placeholder="Nama Meja / Pintu"
                            class="w-full bg-transparent text-xs font-bold outline-none"
                        />
                    </div>
                </div>
            </div>

            <!-- Desktop Header Bar (>= lg) -->
            <div
                :class="[
                    'shadow-2xs order-1 hidden flex-col justify-between gap-4 rounded-2xl border bg-card p-5 sm:flex-row sm:items-center lg:flex',
                    portalTheme.desktopBorderAccentClass,
                ]"
            >
                <div>
                    <div class="flex items-center gap-2">
                        <span :class="['text-[11px] font-extrabold uppercase tracking-[0.14em]', portalTheme.desktopEyebrowClass]">
                            Portal Resepsionis &amp; Gate · {{ event.name }}
                        </span>
                        <span :class="['rounded-full px-2 py-0.5 text-[10px] font-extrabold uppercase tracking-wider', portalTheme.badgeClass]">
                            {{ portalTheme.badgeLabel }}
                        </span>
                    </div>
                    <h1 class="mt-0.5 text-xl font-extrabold tracking-tight text-foreground sm:text-2xl">
                        Meja Resepsionis &amp; Check-in Pengunjung
                    </h1>
                    <p class="mt-0.5 text-xs text-muted-foreground">
                        Pindai QR Code e-Ticket, serahkan gelang sesuai kategori kursi, dan verifikasi penukaran gelang upgrade.
                    </p>
                </div>

                <div class="flex flex-wrap items-center gap-2.5">
                    <button
                        type="button"
                        @click="refreshData"
                        :disabled="isRefreshing"
                        class="inline-flex cursor-pointer items-center gap-1.5 rounded-xl border bg-background px-3.5 py-2 text-xs font-bold text-foreground transition hover:border-primary hover:text-primary disabled:opacity-50"
                    >
                        <RefreshCw :class="['h-3.5 w-3.5', isRefreshing ? 'animate-spin' : '']" />
                        <span>Muat Ulang</span>
                    </button>
                    <button
                        v-if="!cameraActive"
                        type="button"
                        @click="startCamera"
                        class="shadow-xs inline-flex cursor-pointer items-center gap-1.5 rounded-xl bg-primary px-4 py-2 text-xs font-bold text-primary-foreground transition hover:opacity-90"
                    >
                        <Camera class="h-3.5 w-3.5" />
                        <span>Buka Kamera QR</span>
                    </button>
                    <button
                        v-else
                        type="button"
                        @click="stopCamera"
                        class="shadow-xs inline-flex cursor-pointer items-center gap-1.5 rounded-xl bg-destructive px-4 py-2 text-xs font-bold text-white"
                    >
                        <CameraOff class="h-3.5 w-3.5" />
                        <span>Tutup Kamera</span>
                    </button>
                </div>
            </div>

            <!-- Attendance Counters per Tier (Always on desktop, or mobile 'stats' tab; moves below camera when active) -->
            <div
                :class="[
                    'grid-cols-2 gap-3 lg:grid lg:grid-cols-5 lg:gap-3.5',
                    mobileTab === 'stats' ? 'grid' : 'hidden',
                    cameraActive ? 'order-3 lg:order-3' : 'order-3 lg:order-2',
                ]"
            >
                <div
                    class="shadow-2xs col-span-2 flex flex-col justify-between rounded-3xl border border-slate-200/80 bg-card p-4 dark:border-border lg:col-span-1 lg:rounded-2xl"
                >
                    <div class="flex items-center justify-between">
                        <span class="text-xs font-bold text-muted-foreground">Total Kehadiran</span>
                        <span class="flex h-7 w-7 items-center justify-center rounded-lg bg-accent text-accent-foreground">
                            <Users class="h-3.5 w-3.5" />
                        </span>
                    </div>
                    <div class="mt-2 flex items-baseline justify-between gap-2">
                        <div class="text-2xl font-black tabular-nums text-foreground">
                            {{ totalCheckedIn }} <span class="text-sm font-semibold text-muted-foreground">/ {{ totalSold }}</span>
                        </div>
                        <span class="text-[11px] font-extrabold tabular-nums text-[#007B69]">{{ totalAttendancePercent }}%</span>
                    </div>
                    <div class="mt-2.5 h-1.5 w-full overflow-hidden rounded-full bg-muted">
                        <div class="h-full rounded-full bg-[#007B69] transition-all" :style="{ width: `${totalAttendancePercent}%` }" />
                    </div>
                </div>

                <div
                    v-for="t in tiers"
                    :key="t.id"
                    class="shadow-2xs flex flex-col justify-between rounded-3xl border border-slate-200/80 bg-card p-4 dark:border-border lg:rounded-2xl"
                >
                    <div class="flex items-start justify-between gap-2">
                        <div class="min-w-0">
                            <div class="truncate text-xs font-extrabold text-foreground">{{ t.name }}</div>
                            <div class="mt-0.5 inline-flex items-center gap-1.5 text-[10px] font-semibold text-muted-foreground">
                                <span :class="['h-2 w-2 shrink-0 rounded-full', tierDotClass(t.wristband_color)]" />
                                <span class="truncate">{{ wristbandLabel(t.wristband_color, t.wristband_label) }}</span>
                            </div>
                        </div>
                    </div>
                    <div class="mt-2 flex items-baseline justify-between gap-2">
                        <div class="text-xl font-black tabular-nums text-foreground">
                            {{ t.checked_in_count }} <span class="text-xs font-semibold text-muted-foreground">/ {{ t.sold_count }}</span>
                        </div>
                        <span class="text-[10px] font-bold tabular-nums text-muted-foreground">{{ tierProgressPercent(t) }}%</span>
                    </div>
                    <div class="mt-2.5 h-1.5 w-full overflow-hidden rounded-full bg-muted">
                        <div
                            :class="['h-full rounded-full transition-all', tierLightThemeClasses(t.wristband_color).progress]"
                            :style="{ width: `${tierProgressPercent(t)}%` }"
                        />
                    </div>
                </div>
            </div>

            <!-- Desktop Mode Selector Bar (>= lg) -->
            <div
                :class="[
                    'shadow-2xs hidden flex-col justify-between gap-3 rounded-2xl border bg-card p-3.5 lg:flex lg:flex-row lg:items-center',
                    cameraActive ? 'lg:order-4' : 'lg:order-3',
                ]"
            >
                <div class="grid w-full grid-cols-2 gap-1 rounded-xl bg-muted/80 p-1 sm:inline-flex sm:w-auto">
                    <button
                        type="button"
                        @click="
                            deskMode = 'main_desk';
                            gateLabel = 'Meja Resepsionis Utama';
                        "
                        :class="[
                            'cursor-pointer rounded-lg px-2.5 py-2 text-[11px] font-bold transition sm:px-3.5 sm:text-xs',
                            deskMode === 'main_desk' ? 'shadow-xs bg-card text-foreground' : 'text-muted-foreground hover:text-foreground',
                        ]"
                    >
                        <span class="sm:hidden">Meja Utama</span>
                        <span class="hidden sm:inline">Meja Resepsionis Utama (Check-in &amp; Tukar Gelang)</span>
                    </button>
                    <button
                        type="button"
                        @click="
                            deskMode = 'zone_usher';
                            gateLabel = 'Pintu Zona VIP';
                        "
                        :class="[
                            'cursor-pointer rounded-lg px-2.5 py-2 text-[11px] font-bold transition sm:px-3.5 sm:text-xs',
                            deskMode === 'zone_usher' ? 'shadow-xs bg-card text-foreground' : 'text-muted-foreground hover:text-foreground',
                        ]"
                    >
                        <span class="sm:hidden">Usher Zona</span>
                        <span class="hidden sm:inline">Usher Pintu Zona (VIP / VVIP)</span>
                    </button>
                </div>

                <div class="flex flex-wrap items-center gap-2.5">
                    <div v-if="deskMode === 'zone_usher'" class="w-56">
                        <FloatingSelect
                            v-model="requiredMinLevel"
                            compact
                            theme="admin"
                            :options="[
                                { value: 2, label: 'Minimal Zona VIP 2 (Level 2+)' },
                                { value: 3, label: 'Minimal Zona VIP 1 (Level 3+)' },
                                { value: 4, label: 'Khusus Zona VVIP (Level 4)' },
                            ]"
                        />
                    </div>
                    <div class="flex items-center gap-2 rounded-xl border bg-background px-3 py-1.5">
                        <MapPin class="h-3.5 w-3.5 shrink-0 text-[#B57710]" />
                        <span class="text-[11px] font-bold text-muted-foreground">Pos:</span>
                        <input
                            v-model="gateLabel"
                            type="text"
                            placeholder="Nama Meja / Pintu"
                            class="w-44 bg-transparent text-xs font-bold text-foreground outline-none"
                        />
                    </div>
                </div>
            </div>

            <!-- Main Split Workspace (Topmost on mobile scan/queue & moves above KPIs when camera is open on desktop) -->
            <div
                :class="[
                    'grid-cols-1 items-start gap-5 lg:grid lg:grid-cols-12',
                    mobileTab === 'scan' || mobileTab === 'queue' ? 'grid' : 'hidden',
                    cameraActive ? 'order-1 lg:order-2' : 'order-1 lg:order-4',
                ]"
            >
                <!-- Left: Scanner, Manual Search & Ready Queue -->
                <div
                    class="shadow-2xs space-y-3.5 rounded-3xl border border-slate-200/80 bg-card p-4 dark:border-border sm:p-5 lg:col-span-5 lg:space-y-4 lg:rounded-2xl"
                >
                    <!-- Mobile Scan Tab Controls -->
                    <div :class="['space-y-3.5 lg:space-y-4', mobileTab === 'scan' ? 'block' : 'hidden lg:block']">
                        <div class="hidden items-center justify-between border-b pb-3 lg:flex">
                            <div class="flex items-center gap-2">
                                <span class="flex h-8 w-8 items-center justify-center rounded-xl bg-accent text-accent-foreground">
                                    <ScanLine class="h-4 w-4" />
                                </span>
                                <div>
                                    <h2 class="text-sm font-extrabold text-foreground">Scan QR atau Cari Pengunjung</h2>
                                    <p class="text-[11px] text-muted-foreground">Ketik kode tiket (GLK-...), nama, atau No. HP</p>
                                </div>
                            </div>
                        </div>

                        <!-- Live Camera Viewport (Always first when active on both mobile & desktop) -->
                        <div v-show="cameraActive" class="space-y-2.5">
                            <div class="flex items-center justify-between gap-2 rounded-2xl bg-[#064E3B] px-3.5 py-2 text-white lg:hidden">
                                <div class="flex min-w-0 items-center gap-2">
                                    <span class="h-2 w-2 shrink-0 animate-pulse rounded-full bg-emerald-400" />
                                    <span class="truncate text-xs font-extrabold">Kamera Aktif · {{ gateLabel }}</span>
                                </div>
                                <button
                                    type="button"
                                    @click="stopCamera"
                                    class="inline-flex shrink-0 cursor-pointer items-center gap-1 rounded-full bg-rose-600 px-3 py-1 text-[11px] font-extrabold text-white active:scale-95"
                                >
                                    <CameraOff class="h-3.5 w-3.5" />
                                    <span>Tutup</span>
                                </button>
                            </div>
                            <div class="relative overflow-hidden rounded-2xl border bg-black">
                                <div id="galaksi-qr-reader" class="w-full" />
                            </div>
                        </div>

                        <!-- Mobile Android Camera Trigger Card (< lg, when inactive) -->
                        <div v-if="!cameraActive" class="lg:hidden">
                            <button
                                type="button"
                                @click="startCamera"
                                class="flex w-full cursor-pointer items-center justify-between gap-3 rounded-2xl border border-dashed border-[#007B69]/40 bg-[#EBF6F3] px-4 py-3.5 text-left transition active:scale-[0.98]"
                            >
                                <div class="flex items-center gap-3">
                                    <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-2xl bg-[#007B69] text-white shadow-sm">
                                        <QrCode class="h-5 w-5" />
                                    </span>
                                    <div>
                                        <div class="text-sm font-black text-[#064E3B]">Pindai QR e-Ticket</div>
                                        <div class="text-[11px] font-medium text-[#3F514E]">Ketuk untuk buka kamera belakang HP</div>
                                    </div>
                                </div>
                                <span class="rounded-full bg-[#007B69] px-3 py-1.5 text-[11px] font-extrabold text-white">Buka</span>
                            </button>
                        </div>

                        <p v-if="cameraError" class="rounded-2xl border border-amber-300 bg-amber-50 p-3 text-xs font-medium text-amber-800">
                            {{ cameraError }}
                        </p>

                        <form @submit.prevent="performLookup()" class="flex gap-2">
                            <div class="relative flex-1">
                                <Search class="pointer-events-none absolute left-3.5 top-3 h-4 w-4 text-muted-foreground lg:left-3 lg:top-2.5" />
                                <input
                                    ref="searchInputRef"
                                    v-model="searchQuery"
                                    type="text"
                                    autofocus
                                    placeholder="Kode GLK-..., Nama, atau No. WA"
                                    class="h-10 w-full rounded-2xl border bg-background pl-9 pr-8 text-xs font-semibold outline-none focus:border-primary lg:h-9 lg:rounded-xl"
                                />
                                <button
                                    v-if="searchQuery"
                                    type="button"
                                    @click="
                                        searchQuery = '';
                                        candidates = [];
                                    "
                                    class="absolute right-2.5 top-3 cursor-pointer text-muted-foreground hover:text-foreground lg:top-2.5"
                                >
                                    <X class="h-4 w-4" />
                                </button>
                            </div>
                            <button
                                type="submit"
                                :disabled="isSearching"
                                class="cursor-pointer rounded-2xl bg-primary px-4 text-xs font-extrabold text-primary-foreground transition hover:opacity-90 active:scale-95 disabled:opacity-50 lg:rounded-xl"
                            >
                                {{ isSearching ? '...' : 'Cek' }}
                            </button>
                        </form>
                    </div>

                    <!-- Candidate list when searching by name/WA -->
                    <div v-if="candidates.length > 0" :class="['space-y-2 border-t pt-3', mobileTab === 'scan' ? 'block' : 'hidden lg:block']">
                        <div class="text-[11px] font-bold text-muted-foreground">Hasil Pencarian ({{ candidates.length }} tiket):</div>
                        <div class="max-h-72 space-y-2 overflow-y-auto pr-1">
                            <button
                                v-for="c in candidates"
                                :key="c.id"
                                type="button"
                                @click="performLookup(c.ticket_code)"
                                class="flex w-full cursor-pointer items-center justify-between rounded-2xl border bg-background p-3 text-left transition hover:border-[#B57710] active:scale-[0.99] lg:rounded-xl"
                            >
                                <div class="min-w-0">
                                    <div class="truncate text-xs font-bold text-foreground">{{ c.holder_name }}</div>
                                    <div class="mt-0.5 font-mono text-[11px] text-muted-foreground">
                                        {{ c.ticket_code }} · {{ c.holder_phone || '-' }}
                                    </div>
                                </div>
                                <span
                                    class="ml-2 inline-flex shrink-0 items-center gap-1.5 rounded-full bg-muted px-2.5 py-1 text-[10px] font-bold text-foreground"
                                >
                                    <span :class="['h-2 w-2 rounded-full', tierDotClass(c.wristband_color)]" />
                                    <span>{{ c.tier_name }}</span>
                                </span>
                            </button>
                        </div>
                    </div>

                    <!-- Ready-to-Check-in Queue -->
                    <div v-else class="space-y-2.5 border-t pt-3 lg:border-t">
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-[11px] font-extrabold uppercase tracking-wider text-muted-foreground">
                                Antrean Siap Check-in ({{ readyTickets.length }})
                            </span>
                            <button
                                v-if="mobileTab === 'scan' && readyTickets.length > 3"
                                type="button"
                                @click="mobileTab = 'queue'"
                                class="inline-flex cursor-pointer items-center gap-0.5 text-[11px] font-extrabold text-[#007B69] lg:hidden"
                            >
                                <span>Semua</span>
                                <ChevronRight class="h-3.5 w-3.5" />
                            </button>
                            <span class="hidden text-[10px] font-semibold text-muted-foreground lg:inline">Klik untuk verifikasi cepat</span>
                        </div>

                        <!-- Search within queue on Android Queue tab -->
                        <div v-if="mobileTab === 'queue'" class="relative lg:hidden">
                            <Search class="pointer-events-none absolute left-3 top-2.5 h-3.5 w-3.5 text-muted-foreground" />
                            <input
                                v-model="queueSearch"
                                type="text"
                                placeholder="Filter nama, kode GLK, atau kursi..."
                                class="h-9 w-full rounded-2xl border bg-background pl-8 pr-3 text-xs font-semibold outline-none focus:border-primary"
                            />
                        </div>

                        <div
                            v-if="(mobileTab === 'queue' ? filteredReadyTickets : readyTickets).length === 0"
                            class="rounded-2xl border border-dashed bg-muted/20 px-4 py-6 text-center text-xs text-muted-foreground"
                        >
                            Semua tiket aktif sudah check-in atau belum ada tiket cocok.
                        </div>

                        <!-- Mobile: shows top 4 on 'scan' tab, full list on 'queue' tab; Desktop: full scrollable list -->
                        <div v-else class="space-y-2 lg:max-h-72 lg:overflow-y-auto lg:pr-1">
                            <button
                                v-for="(rt, idx) in mobileTab === 'queue' ? filteredReadyTickets : readyTickets"
                                :key="rt.id"
                                type="button"
                                @click="
                                    searchQuery = rt.ticket_code;
                                    performLookup(rt.ticket_code);
                                "
                                :class="[
                                    'w-full cursor-pointer items-center justify-between rounded-2xl border px-3.5 py-2.5 text-left transition active:scale-[0.99] lg:rounded-xl',
                                    inspectedTicket?.id === rt.id
                                        ? 'border-[#B57710] bg-[#FAF6EC]'
                                        : 'bg-background hover:border-primary/40 hover:bg-muted/30',
                                    mobileTab !== 'queue' && idx >= 4 ? 'hidden lg:flex' : 'flex',
                                ]"
                            >
                                <div class="min-w-0">
                                    <div class="flex items-center gap-2">
                                        <span class="truncate text-xs font-extrabold text-foreground">{{ rt.holder_name }}</span>
                                        <span
                                            v-if="rt.seat_code"
                                            class="rounded bg-amber-100 px-1.5 py-0.5 font-mono text-[10px] font-bold text-amber-800"
                                        >
                                            {{ rt.seat_code }}
                                        </span>
                                    </div>
                                    <div class="mt-0.5 font-mono text-[11px] text-muted-foreground">
                                        {{ rt.ticket_code }} <span v-if="rt.holder_phone">· {{ rt.holder_phone }}</span>
                                    </div>
                                </div>
                                <span
                                    class="ml-2 inline-flex shrink-0 items-center gap-1.5 rounded-full bg-muted px-2.5 py-1 text-[10px] font-bold text-foreground"
                                >
                                    <span :class="['h-2 w-2 rounded-full', tierDotClass(rt.wristband_color)]" />
                                    <span>{{ rt.tier_name }}</span>
                                </span>
                            </button>
                        </div>
                    </div>
                </div>

                <!-- Right: Big Verification Card (Desktop >= lg) -->
                <div class="shadow-2xs hidden rounded-2xl border bg-card p-5 lg:col-span-7 lg:block">
                    <div
                        v-if="!inspectedTicket"
                        class="flex min-h-[340px] flex-col items-center justify-center rounded-2xl border border-dashed bg-muted/15 p-6 text-center"
                    >
                        <div class="flex h-14 w-14 items-center justify-center rounded-2xl bg-accent text-accent-foreground">
                            <UserCheck class="h-7 w-7" />
                        </div>
                        <div class="mt-3 text-base font-extrabold text-foreground">Siap Memverifikasi Pengunjung</div>
                        <p class="mt-1 max-w-sm text-xs leading-relaxed text-muted-foreground">
                            Scan QR Code dari HP pengunjung menggunakan kamera, cari kode tiket di kolom kiri, atau pilih langsung dari daftar
                            antrean.
                        </p>
                        <div class="mt-5 grid w-full max-w-md grid-cols-3 gap-2 text-left text-[11px]">
                            <div class="rounded-xl border bg-card p-3">
                                <div class="font-extrabold text-[#007B69]">1. Scan / Cari</div>
                                <div class="mt-0.5 text-muted-foreground">QR e-Ticket atau kode GLK</div>
                            </div>
                            <div class="rounded-xl border bg-card p-3">
                                <div class="font-extrabold text-[#B57710]">2. Cek Gelang</div>
                                <div class="mt-0.5 text-muted-foreground">Cocokkan warna &amp; kursi</div>
                            </div>
                            <div class="rounded-xl border bg-card p-3">
                                <div class="font-extrabold text-foreground">3. Konfirmasi</div>
                                <div class="mt-0.5 text-muted-foreground">Catat masuk di sistem</div>
                            </div>
                        </div>
                    </div>

                    <div v-else class="space-y-4">
                        <!-- Top Bar Header + Clear -->
                        <div
                            :class="[
                                'shadow-xs flex items-center justify-between rounded-2xl px-5 py-4 text-white',
                                tierLightThemeClasses(inspectedTicket.tier.wristband_color).topBar,
                            ]"
                        >
                            <div class="flex items-center gap-3">
                                <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-black/15">
                                    <Crown class="h-5 w-5" />
                                </div>
                                <div>
                                    <div class="text-[10px] font-bold uppercase tracking-wider opacity-85">Kelas Tiket Aktif</div>
                                    <div class="text-lg font-extrabold tracking-tight">{{ inspectedTicket.tier.name }}</div>
                                </div>
                            </div>
                            <div class="flex items-center gap-3 text-right">
                                <div>
                                    <div class="font-mono text-sm font-extrabold">{{ inspectedTicket.ticket_code }}</div>
                                    <div class="text-[11px] font-semibold opacity-90">
                                        {{ wristbandLabel(inspectedTicket.tier.wristband_color, inspectedTicket.tier.wristband_label) }}
                                    </div>
                                </div>
                                <button
                                    type="button"
                                    @click="resetInspector"
                                    class="cursor-pointer rounded-full bg-black/20 p-1.5 text-white transition hover:bg-black/35"
                                    title="Bersihkan panel verifikasi"
                                >
                                    <X class="h-4 w-4" />
                                </button>
                            </div>
                        </div>

                        <!-- Verification Decision Banner -->
                        <div :class="['rounded-2xl border-2 p-4', statusBannerClass]">
                            <div class="flex items-start gap-3">
                                <ShieldAlert v-if="!inspectedTicket.verification.can_confirm" class="mt-0.5 h-5 w-5 shrink-0" />
                                <CheckCircle2 v-else class="mt-0.5 h-5 w-5 shrink-0" />
                                <div>
                                    <div class="text-base font-extrabold">{{ inspectedTicket.verification.headline }}</div>
                                    <div class="mt-0.5 text-xs font-medium opacity-90">{{ inspectedTicket.verification.message }}</div>
                                </div>
                            </div>
                        </div>

                        <!-- Holder Details & Benefits -->
                        <div class="grid grid-cols-1 gap-3.5 rounded-2xl border bg-muted/20 p-4 text-xs sm:grid-cols-2">
                            <div>
                                <div class="text-[10px] font-bold uppercase tracking-wider text-muted-foreground">Nama Pemegang Tiket</div>
                                <div class="mt-0.5 text-sm font-extrabold text-foreground">{{ inspectedTicket.holder_name }}</div>
                                <div class="mt-0.5 text-muted-foreground">{{ inspectedTicket.holder_phone || '-' }}</div>
                                <div
                                    v-if="inspectedTicket.buyer_name && inspectedTicket.buyer_name !== inspectedTicket.holder_name"
                                    class="mt-1 text-[11px] text-muted-foreground"
                                >
                                    Akun Pembeli: {{ inspectedTicket.buyer_name }}
                                </div>
                            </div>
                            <div class="space-y-1">
                                <div class="text-[10px] font-bold uppercase tracking-wider text-muted-foreground">Info Tiket &amp; Gelang</div>
                                <div class="font-bold text-foreground">Nilai Total: {{ formatRupiah(inspectedTicket.total_paid_amount) }}</div>
                                <div v-if="inspectedTicket.seat_code" class="font-extrabold text-[#9A6E14]">
                                    Kursi VVIP: {{ inspectedTicket.seat_code }}
                                </div>
                                <div v-if="inspectedTicket.family_name" class="text-muted-foreground">
                                    Wali Murid KK: {{ inspectedTicket.family_name }}
                                </div>
                                <div v-if="inspectedTicket.checked_in_at" class="text-muted-foreground">
                                    Check-in: {{ inspectedTicket.checked_in_at }} ({{ inspectedTicket.checked_in_by }})
                                </div>
                            </div>
                        </div>

                        <div
                            v-if="inspectedTicket.unfulfilled_upgrade"
                            class="rounded-xl border border-amber-300 bg-amber-50 p-3.5 text-xs text-amber-950"
                        >
                            <div class="font-extrabold">
                                Riwayat Upgrade Belum Tukar Gelang ({{ inspectedTicket.unfulfilled_upgrade.upgrade_number }})
                            </div>
                            <div class="mt-0.5">
                                {{ inspectedTicket.unfulfilled_upgrade.from_tier }} → {{ inspectedTicket.unfulfilled_upgrade.to_tier }} (Lunas jam
                                {{ inspectedTicket.unfulfilled_upgrade.paid_at }})
                            </div>
                        </div>

                        <!-- Confirm Action Button -->
                        <button
                            v-if="inspectedTicket.verification.can_confirm"
                            type="button"
                            :disabled="isConfirming"
                            @click="confirmVerification"
                            class="flex w-full cursor-pointer items-center justify-center gap-2 rounded-2xl bg-[#007B69] px-5 py-3.5 text-sm font-extrabold text-white shadow-md transition hover:bg-[#006153] disabled:opacity-50"
                        >
                            <CheckCircle2 class="h-5 w-5" />
                            <span>
                                {{
                                    isConfirming
                                        ? 'Menyimpan...'
                                        : inspectedTicket.verification.action_type === 'upgrade_exchange'
                                          ? 'Konfirmasi Upgrade & Serahkan Gelang Baru'
                                          : inspectedTicket.verification.action_type === 'zone_verify'
                                            ? 'Catat Akses Zona Diizinkan'
                                            : 'Konfirmasi Check-in & Serahkan Gelang'
                                }}
                            </span>
                        </button>
                    </div>
                </div>
            </div>

            <!-- Recent Scans Log (Desktop always, Mobile only on 'logs' tab) -->
            <div
                :class="[
                    'shadow-2xs order-5 rounded-3xl border border-slate-200/80 bg-card p-4 dark:border-border sm:p-5 lg:rounded-2xl',
                    mobileTab === 'logs' ? 'block' : 'hidden lg:block',
                ]"
            >
                <div class="mb-3 flex items-center justify-between gap-2">
                    <div class="flex items-center gap-2">
                        <Clock class="h-4 w-4 text-[#B57710]" />
                        <h3 class="text-sm font-extrabold text-foreground">15 Aktivitas Scan Terakhir</h3>
                    </div>
                    <span class="rounded-full bg-muted px-2.5 py-0.5 text-[11px] font-bold text-muted-foreground">
                        {{ recentLogs.length }} catatan
                    </span>
                </div>

                <!-- Mobile Android Activity Cards (< lg) -->
                <div class="table-scrollbar max-h-[55vh] space-y-2.5 overflow-y-auto pr-1 lg:hidden">
                    <div
                        v-for="(log, idx) in recentLogs"
                        :key="`mob-log-${log.id}`"
                        class="space-y-1.5 rounded-2xl border border-slate-200/80 bg-muted/20 p-3.5 text-xs dark:border-border"
                    >
                        <div class="flex items-start justify-between gap-2">
                            <div>
                                <div class="flex items-center gap-1.5 font-bold text-foreground">
                                    <span class="rounded bg-muted px-1.5 py-0.5 font-mono text-[10px] text-muted-foreground">#{{ idx + 1 }}</span>
                                    <span>{{ log.holder_name || 'Pengunjung' }}</span>
                                </div>
                                <div class="font-mono text-[11px] font-semibold text-primary">{{ log.ticket_code }} · {{ log.scanned_at }}</div>
                            </div>
                            <span
                                :class="[
                                    'shrink-0 rounded-full px-2.5 py-0.5 text-[10px] font-bold',
                                    log.action === 'duplicate_blocked' ? 'bg-rose-100 text-rose-700' : 'bg-emerald-100 text-emerald-700',
                                ]"
                            >
                                {{ actionLabel(log.action) }}
                            </span>
                        </div>
                        <div class="flex items-center justify-between border-t pt-1.5 text-[11px] text-muted-foreground">
                            <span class="inline-flex items-center gap-1.5 font-semibold text-foreground">
                                <span :class="['h-2 w-2 rounded-full', tierDotClass(log.wristband_color)]" />
                                <span>{{ log.tier }}</span>
                            </span>
                            <span class="truncate">{{ log.gate_label }} · {{ log.scanned_by }}</span>
                        </div>
                    </div>
                    <div v-if="recentLogs.length === 0" class="py-8 text-center text-xs text-muted-foreground">
                        <Ticket class="mx-auto mb-1.5 h-6 w-6 opacity-40" />
                        Belum ada aktivitas scan check-in.
                    </div>
                </div>

                <div class="table-scrollbar hidden max-h-[55vh] overflow-auto rounded-xl border border-slate-200/80 dark:border-border lg:block">
                    <table class="w-full text-left text-xs">
                        <thead class="sticky top-0 z-10 border-b bg-slate-50 dark:bg-slate-900">
                            <tr class="text-[11px] uppercase tracking-wider text-muted-foreground">
                                <th class="w-12 py-2.5 pl-3 pr-2">No</th>
                                <th class="py-2.5 pr-4">Jam</th>
                                <th class="py-2.5 pr-4">Kode Tiket</th>
                                <th class="py-2.5 pr-4">Pengunjung</th>
                                <th class="py-2.5 pr-4">Kelas</th>
                                <th class="py-2.5 pr-4">Aksi</th>
                                <th class="py-2.5 pr-3">Meja / Petugas</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y">
                            <tr v-for="(log, idx) in recentLogs" :key="log.id" class="hover:bg-muted/20">
                                <td class="py-2.5 pl-3 pr-2 font-mono text-[11px] tabular-nums text-muted-foreground">{{ idx + 1 }}</td>
                                <td class="py-2.5 pr-4 font-mono text-muted-foreground">{{ log.scanned_at }}</td>
                                <td class="py-2.5 pr-4 font-mono font-bold text-foreground">{{ log.ticket_code }}</td>
                                <td class="py-2.5 pr-4 font-semibold text-foreground">{{ log.holder_name }}</td>
                                <td class="py-2.5 pr-4">
                                    <span class="inline-flex items-center gap-1.5 font-semibold text-foreground">
                                        <span :class="['h-2 w-2 rounded-full', tierDotClass(log.wristband_color)]" />
                                        <span>{{ log.tier }}</span>
                                    </span>
                                </td>
                                <td class="py-2.5 pr-4">
                                    <span
                                        :class="[
                                            'rounded-full px-2.5 py-0.5 text-[10px] font-bold',
                                            log.action === 'duplicate_blocked' ? 'bg-rose-100 text-rose-700' : 'bg-emerald-100 text-emerald-700',
                                        ]"
                                    >
                                        {{ actionLabel(log.action) }}
                                    </span>
                                </td>
                                <td class="py-2.5 text-muted-foreground">{{ log.gate_label }} · {{ log.scanned_by }}</td>
                            </tr>
                            <tr v-if="recentLogs.length === 0">
                                <td colspan="7" class="py-8 text-center text-muted-foreground">
                                    <Ticket class="mx-auto mb-1.5 h-6 w-6 opacity-40" />
                                    Belum ada aktivitas scan check-in.
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- Mobile Android Bottom Sheet: Ticket Inspection & Confirm Check-in (< lg) -->
        <Teleport to="body">
            <div
                v-if="inspectedTicket"
                class="backdrop-blur-xs fixed inset-0 z-50 flex items-end justify-center bg-slate-950/60 lg:hidden"
                @click.self="resetInspector"
            >
                <div
                    class="galaksi-sheet-enter max-h-[90dvh] w-full overflow-y-auto rounded-t-3xl border-t border-slate-200 bg-card p-4 pb-[calc(1.5rem+env(safe-area-inset-bottom))] shadow-2xl dark:border-border"
                >
                    <div class="mx-auto mb-3 h-1 w-10 rounded-full bg-muted-foreground/25" />

                    <div class="space-y-3.5">
                        <div
                            :class="[
                                'shadow-xs flex items-center justify-between rounded-2xl px-4 py-3.5 text-white',
                                tierLightThemeClasses(inspectedTicket.tier.wristband_color).topBar,
                            ]"
                        >
                            <div class="flex items-center gap-2.5">
                                <div class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-black/15">
                                    <Crown class="h-4 w-4" />
                                </div>
                                <div>
                                    <div class="text-[10px] font-bold uppercase tracking-wider opacity-85">Kelas Tiket Aktif</div>
                                    <div class="text-base font-black tracking-tight">{{ inspectedTicket.tier.name }}</div>
                                </div>
                            </div>
                            <div class="flex items-center gap-2.5 text-right">
                                <div>
                                    <div class="font-mono text-xs font-extrabold">{{ inspectedTicket.ticket_code }}</div>
                                    <div class="text-[10px] font-semibold opacity-90">
                                        {{ wristbandLabel(inspectedTicket.tier.wristband_color, inspectedTicket.tier.wristband_label) }}
                                    </div>
                                </div>
                                <button
                                    type="button"
                                    @click="resetInspector"
                                    class="flex h-8 w-8 cursor-pointer items-center justify-center rounded-full bg-black/25 text-white"
                                >
                                    <X class="h-4 w-4" />
                                </button>
                            </div>
                        </div>

                        <div :class="['rounded-2xl border-2 p-3.5', statusBannerClass]">
                            <div class="flex items-start gap-2.5">
                                <ShieldAlert v-if="!inspectedTicket.verification.can_confirm" class="mt-0.5 h-5 w-5 shrink-0" />
                                <CheckCircle2 v-else class="mt-0.5 h-5 w-5 shrink-0" />
                                <div>
                                    <div class="text-sm font-black">{{ inspectedTicket.verification.headline }}</div>
                                    <div class="mt-0.5 text-xs font-medium opacity-90">{{ inspectedTicket.verification.message }}</div>
                                </div>
                            </div>
                        </div>

                        <div class="grid grid-cols-1 gap-2.5 rounded-2xl border bg-muted/20 p-3.5 text-xs">
                            <div>
                                <div class="text-[10px] font-bold uppercase tracking-wider text-muted-foreground">Nama Pemegang Tiket</div>
                                <div class="mt-0.5 text-sm font-extrabold text-foreground">{{ inspectedTicket.holder_name }}</div>
                                <div class="text-muted-foreground">{{ inspectedTicket.holder_phone || '-' }}</div>
                                <div
                                    v-if="inspectedTicket.buyer_name && inspectedTicket.buyer_name !== inspectedTicket.holder_name"
                                    class="mt-0.5 text-[11px] text-muted-foreground"
                                >
                                    Akun Pembeli: {{ inspectedTicket.buyer_name }}
                                </div>
                            </div>
                            <div class="space-y-1 border-t pt-2">
                                <div class="flex items-center justify-between">
                                    <span class="text-muted-foreground">Nilai Total</span>
                                    <span class="font-bold text-foreground">{{ formatRupiah(inspectedTicket.total_paid_amount) }}</span>
                                </div>
                                <div v-if="inspectedTicket.seat_code" class="flex items-center justify-between">
                                    <span class="text-muted-foreground">Kursi VVIP</span>
                                    <span class="font-black text-[#9A6E14]">{{ inspectedTicket.seat_code }}</span>
                                </div>
                                <div v-if="inspectedTicket.family_name" class="flex items-center justify-between">
                                    <span class="text-muted-foreground">Wali Murid KK</span>
                                    <span class="font-semibold text-foreground">{{ inspectedTicket.family_name }}</span>
                                </div>
                                <div v-if="inspectedTicket.checked_in_at" class="text-[11px] text-muted-foreground">
                                    Check-in: {{ inspectedTicket.checked_in_at }} ({{ inspectedTicket.checked_in_by }})
                                </div>
                            </div>
                        </div>

                        <div
                            v-if="inspectedTicket.unfulfilled_upgrade"
                            class="rounded-2xl border border-amber-300 bg-amber-50 p-3 text-xs text-amber-950"
                        >
                            <div class="font-extrabold">Upgrade Belum Tukar Gelang ({{ inspectedTicket.unfulfilled_upgrade.upgrade_number }})</div>
                            <div class="mt-0.5">
                                {{ inspectedTicket.unfulfilled_upgrade.from_tier }} → {{ inspectedTicket.unfulfilled_upgrade.to_tier }} (Lunas
                                {{ inspectedTicket.unfulfilled_upgrade.paid_at }})
                            </div>
                        </div>

                        <div class="space-y-2 pt-1">
                            <button
                                v-if="inspectedTicket.verification.can_confirm"
                                type="button"
                                :disabled="isConfirming"
                                @click="confirmVerification"
                                class="flex w-full cursor-pointer items-center justify-center gap-2 rounded-2xl bg-[#007B69] px-5 py-3.5 text-sm font-black text-white shadow-md transition active:scale-[0.99] disabled:opacity-50"
                            >
                                <CheckCircle2 class="h-5 w-5" />
                                <span>
                                    {{
                                        isConfirming
                                            ? 'Menyimpan...'
                                            : inspectedTicket.verification.action_type === 'upgrade_exchange'
                                              ? 'Konfirmasi & Tukar Gelang'
                                              : inspectedTicket.verification.action_type === 'zone_verify'
                                                ? 'Catat Akses Zona'
                                                : 'Konfirmasi Check-in & Gelang'
                                    }}
                                </span>
                            </button>

                            <button
                                type="button"
                                @click="resetInspector"
                                class="flex w-full cursor-pointer items-center justify-center gap-2 rounded-2xl border bg-background px-4 py-3 text-xs font-extrabold text-foreground active:scale-[0.99]"
                            >
                                <ScanLine class="h-4 w-4 text-[#007B69]" />
                                <span>{{ inspectedTicket.verification.can_confirm ? 'Batal / Scan Lainnya' : 'Scan Tiket Berikutnya' }}</span>
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </Teleport>

        <!-- Floating Toast Feedback (Non-blocking, auto-dismiss) -->
        <Teleport to="body">
            <div
                v-if="actionFeedback"
                role="status"
                :class="[
                    'fixed inset-x-4 top-16 z-[95] flex items-start gap-2.5 rounded-2xl border px-4 py-3 text-xs shadow-xl backdrop-blur-md transition sm:inset-x-auto sm:right-5 sm:top-5 sm:w-full sm:max-w-sm',
                    actionFeedback.ok ? 'border-emerald-300/80 bg-[#EBF6F3]/95 text-[#005E50]' : 'border-rose-300/80 bg-rose-50/95 text-rose-800',
                ]"
            >
                <CheckCircle2 v-if="actionFeedback.ok" class="mt-0.5 h-4 w-4 shrink-0 text-[#007B69]" />
                <AlertTriangle v-else class="mt-0.5 h-4 w-4 shrink-0 text-rose-600" />
                <div class="min-w-0 flex-1">
                    <div class="font-extrabold leading-snug">{{ actionFeedback.text }}</div>
                    <div v-if="actionFeedback.detail" class="mt-0.5 truncate text-[11px] font-semibold opacity-85">
                        {{ actionFeedback.detail }}
                    </div>
                </div>
                <button
                    type="button"
                    @click="actionFeedback = null"
                    aria-label="Tutup notifikasi"
                    class="cursor-pointer rounded-full p-0.5 opacity-70 transition hover:opacity-100"
                >
                    <X class="h-3.5 w-3.5" />
                </button>
            </div>
        </Teleport>

        <!-- Android-style Bottom Navigation Bar (< lg) -->
        <nav
            aria-label="Navigasi Resepsionis Android"
            class="safe-pb-nav fixed inset-x-0 bottom-0 z-40 border-t border-slate-200/80 bg-white/95 backdrop-blur-lg dark:border-border dark:bg-card/95 lg:hidden"
        >
            <div class="mx-auto grid max-w-md grid-cols-4 items-center px-2 pt-1.5">
                <button
                    type="button"
                    @click="mobileTab = 'scan'"
                    :class="[
                        'flex cursor-pointer flex-col items-center justify-center gap-0.5 rounded-2xl py-1.5 text-[10px] font-bold transition active:scale-95',
                        mobileTab === 'scan' ? portalTheme.bottomNavActiveTextClass : 'text-muted-foreground',
                    ]"
                >
                    <span
                        :class="[
                            'flex h-7 w-12 items-center justify-center rounded-full transition',
                            mobileTab === 'scan' ? portalTheme.bottomNavActivePillClass : '',
                        ]"
                    >
                        <ScanLine class="h-4 w-4" />
                    </span>
                    <span>Scan QR</span>
                </button>

                <button
                    type="button"
                    @click="mobileTab = 'queue'"
                    :class="[
                        'relative flex cursor-pointer flex-col items-center justify-center gap-0.5 rounded-2xl py-1.5 text-[10px] font-bold transition active:scale-95',
                        mobileTab === 'queue' ? portalTheme.bottomNavActiveTextClass : 'text-muted-foreground',
                    ]"
                >
                    <span
                        :class="[
                            'relative flex h-7 w-12 items-center justify-center rounded-full transition',
                            mobileTab === 'queue' ? portalTheme.bottomNavActivePillClass : '',
                        ]"
                    >
                        <Ticket class="h-4 w-4" />
                        <span
                            v-if="readyTickets.length > 0"
                            class="py-0.2 absolute -right-0.5 -top-0.5 rounded-full bg-[#D4A024] px-1.5 text-[9px] font-black leading-tight text-white"
                        >
                            {{ readyTickets.length }}
                        </span>
                    </span>
                    <span>Antrean</span>
                </button>

                <button
                    type="button"
                    @click="mobileTab = 'stats'"
                    :class="[
                        'flex cursor-pointer flex-col items-center justify-center gap-0.5 rounded-2xl py-1.5 text-[10px] font-bold transition active:scale-95',
                        mobileTab === 'stats' ? portalTheme.bottomNavActiveTextClass : 'text-muted-foreground',
                    ]"
                >
                    <span
                        :class="[
                            'flex h-7 w-12 items-center justify-center rounded-full transition',
                            mobileTab === 'stats' ? portalTheme.bottomNavActivePillClass : '',
                        ]"
                    >
                        <BarChart3 class="h-4 w-4" />
                    </span>
                    <span>Kehadiran</span>
                </button>

                <button
                    type="button"
                    @click="mobileTab = 'logs'"
                    :class="[
                        'flex cursor-pointer flex-col items-center justify-center gap-0.5 rounded-2xl py-1.5 text-[10px] font-bold transition active:scale-95',
                        mobileTab === 'logs' ? portalTheme.bottomNavActiveTextClass : 'text-muted-foreground',
                    ]"
                >
                    <span
                        :class="[
                            'flex h-7 w-12 items-center justify-center rounded-full transition',
                            mobileTab === 'logs' ? portalTheme.bottomNavActivePillClass : '',
                        ]"
                    >
                        <Clock class="h-4 w-4" />
                    </span>
                    <span>Riwayat</span>
                </button>
            </div>
        </nav>
    </AppLayout>
</template>
