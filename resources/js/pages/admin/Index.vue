<script setup lang="ts">
import AuditoriumSeatPicker, { type VipSeatMapPayload } from '@/components/AuditoriumSeatPicker.vue';
import FloatingSelect from '@/components/FloatingSelect.vue';
import QrCodeCanvas from '@/components/QrCodeCanvas.vue';
import TicketPriceMaskToggleCard from '@/components/TicketPriceMaskToggleCard.vue';
import TicketScheduleFlyerModal, { type TicketScheduleFlyerPayload } from '@/components/TicketScheduleFlyerModal.vue';
import { useRoleTheme } from '@/composables/useRoleTheme';
import AppLayout from '@/layouts/AppLayout.vue';
import {
    defaultNotificationSounds,
    NOTIFICATION_CHANNELS,
    previewChannelConfig,
    previewCustomAudio,
    previewSoundPreset,
    SOUND_PRESETS,
    VIBRATE_PATTERNS,
    type NotificationAudioLibraryItem,
    type NotificationChannelKey,
    type NotificationSoundsSettings,
} from '@/lib/galaksiAudio';
import { formatRupiah } from '@/lib/galaksiFormat';
import { Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import { useEcho } from '@laravel/echo-vue';
import axios from 'axios';
import {
    AlertTriangle,
    ArrowDown,
    ArrowUp,
    Award,
    Ban,
    Bike,
    BookOpenText,
    Building2,
    Calendar,
    Camera,
    Check,
    ChevronDown,
    ChevronRight,
    Clock,
    Copy,
    Crown,
    Download,
    ExternalLink,
    Eye,
    FileSpreadsheet,
    FlaskConical,
    KeyRound,
    Loader2,
    MapPin,
    Pencil,
    Play,
    Plus,
    Power,
    QrCode,
    RefreshCw,
    RotateCcw,
    Save,
    Search,
    Send,
    ShieldCheck,
    Sliders,
    Store,
    Ticket,
    Trash2,
    Upload,
    UserCog,
    UtensilsCrossed,
    Volume2,
    VolumeX,
    X,
    Zap,
} from 'lucide-vue-next';
import { computed, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue';

interface Props {
    initialSection: string;
    initialFinanceSub?: string;
    event: {
        id: number;
        code: string;
        name: string;
        edition_year?: number;
        edition_label?: string;
        tagline: string | null;
        description: string | null;
        start_at: string | null;
        end_at: string | null;
        venue_name: string | null;
        venue_address: string | null;
        ticket_sales_open: boolean;
        parent_ticket_sales_start_at: string | null;
        parent_ticket_sales_end_at: string | null;
        public_ticket_sales_start_at: string | null;
        public_ticket_sales_end_at: string | null;
        parent_purchase_status?: { is_open: boolean; reason: string; message: string };
        public_purchase_status?: { is_open: boolean; reason: string; message: string };
        fb_sales_open: boolean;
        fb_require_checkin: boolean;
        fb_commission_percent: number;
        qris_fee_percent: number;
        fb_runner_fee: number;
        fb_runner_dispatch_mode?: 'open_pool' | 'auto_assign';
        fb_runner_max_active?: number;
        payment_expiry_minutes: number;
        auto_complete_hub_minutes: number;
    };
    stats: {
        tickets_sold: number;
        tickets_checked_in: number;
        ticket_revenue: number;
        vvip_donation_total: number;
        fb_orders_active: number;
        fb_gross: number;
        fb_commission: number;
        runner_fee_total: number;
        qris_fee_total: number;
    };
    tiers: Array<{
        id: number;
        code: string;
        name: string;
        level: number;
        pricing_type: 'fixed' | 'donation';
        price: number;
        kk_upgrade_price: number;
        public_price: number;
        min_price: number;
        is_public_purchasable: boolean;
        quota: number;
        sold_count: number;
        reserved_count: number;
        available_quota: number;
        checked_in_count: number;
        default_hub_id: number | null;
        wristband_color: string | null;
        wristband_label: string | null;
        ticket_type_label: string | null;
        open_gate_label: string | null;
        gate_label: string | null;
        zone_label: string | null;
        benefits: string[];
        allow_checkin_upgrade: boolean;
        is_active: boolean;
    }>;
    upgradeRules: Array<{
        id: number;
        from_name: string | null;
        to_name: string | null;
        calculation_mode: 'diff_plus_fee' | 'fixed_amount';
        upgrade_fee: number;
        fixed_upgrade_price: number | null;
        is_active: boolean;
    }>;
    families: Array<{
        id: number;
        kk_number: string;
        access_code: string;
        parent_name: string;
        phone: string | null;
        children: Array<{ name: string; unit: string; class_name?: string; nis?: string; birth_date?: string }>;
        max_free_tickets: number;
        claimed_count: number;
        is_active: boolean;
    }>;
    editions?: Array<{
        id: number;
        code: string;
        name: string;
        edition_year: number;
        edition_label: string;
        tagline: string | null;
        venue_name: string | null;
        venue_address: string | null;
        start_at_label: string | null;
        start_at_input: string | null;
        end_at_input: string | null;
        is_active: boolean;
        families_count: number;
        tickets_count: number;
        food_orders_count: number;
        sponsors_count: number;
    }>;
    users?: Array<{
        id: number;
        name: string;
        email: string;
        phone: string | null;
        role: string;
        role_label: string;
        is_parent?: boolean;
        linked_family_label?: string | null;
        is_active: boolean;
        created_at: string | null;
    }>;
    userRoles?: Array<{ value: string; label: string }>;
    loginDemoSettings?: {
        enabled: boolean;
        selection_mode: 'auto' | 'custom';
        demo_user_ids: number[];
        show_parent_demo_families: boolean;
        show_buyer_demo_tickets: boolean;
        demo_password_hint: string;
    } | null;
    currentUserId?: number | null;
    currentUserRole?: string;
    vvipSeatStats: {
        available: number;
        held: number;
        sold: number;
    };
    vvipSeats: Array<{
        id: number;
        seat_code: string;
        row_label: string;
        seat_number: number;
        side: string;
        status: 'AVAILABLE' | 'HELD' | 'SOLD';
        ticket_code: string | null;
        holder_name: string | null;
    }>;
    vipSeatMap?: VipSeatMapPayload;
    ticketOrders: Array<{
        id: number;
        order_number: string;
        channel: string;
        is_manual?: boolean;
        family_id?: number | null;
        buyer_name: string;
        buyer_phone: string;
        buyer_email?: string | null;
        portal_token: string | null;
        kk_number: string | null;
        tickets_count: number;
        tier_summary: string;
        seat_codes: string[];
        total_amount: number;
        status: string;
        payment_code: string | null;
        payment_gateway: string | null;
        created_at: string | null;
        paid_at: string | null;
        tickets?: Array<{
            id: number;
            ticket_code: string;
            holder_name: string;
            holder_phone: string | null;
            tier_id: number;
            tier_name: string | null;
            seat_code: string | null;
            status: string;
            checked_in_at?: string | null;
            total_paid_amount: number;
        }>;
    }>;
    issuedTickets: Array<{
        id: number;
        ticket_order_id?: number;
        order_number?: string | null;
        order_channel?: string | null;
        order_status?: string | null;
        ticket_code: string;
        holder_name: string;
        holder_phone: string | null;
        portal_token: string | null;
        channel: string;
        current_tier_id?: number;
        tier_code?: string | null;
        tier_name: string | null;
        initial_tier_name: string | null;
        wristband_color: string | null;
        seat_code: string | null;
        total_paid_amount: number;
        status: string;
        checked_in_at: string | null;
        created_at: string | null;
    }>;
    ticketUpgrades: Array<{
        id: number;
        upgrade_number: string;
        ticket_code: string | null;
        holder_name: string | null;
        from_tier: string | null;
        to_tier: string | null;
        total_amount: number;
        status: string;
        payment_code: string | null;
        paid_at: string | null;
        fulfilled_at: string | null;
    }>;
    hubs: Array<{ id: number; code: string; name: string; zone_note: string | null; is_active: boolean }>;
    tenants: Array<{
        id: number;
        code: string;
        name: string;
        category: string | null;
        booth_number: string | null;
        logo_path?: string | null;
        description?: string | null;
        is_open: boolean;
        is_active: boolean;
        operator_name?: string | null;
        operator_phone?: string | null;
        operator_email: string | null;
        created_at?: string | null;
        menu_items: Array<{
            id: number;
            name: string;
            description?: string | null;
            image_path?: string | null;
            price: number;
            stock_qty: number | null;
            reserved_qty?: number;
            available_stock?: number | null;
            is_available: boolean;
        }>;
    }>;
    availableBooths?: Array<{ code: string; zone: string; zone_title: string }>;
    runners: Array<{
        id: number;
        code: string;
        name: string | null;
        email: string | null;
        phone: string | null;
        zone_note: string | null;
        availability_status: string;
        completed_deliveries_count: number;
    }>;
    liveFoodOrders: Array<{
        id: number;
        order_number: string;
        status: string;
        status_label: string;
        subtotal_amount: number;
        tenant_name: string | null;
        hub_name: string | null;
        buyer_name: string | null;
        runner_name: string | null;
        paid_at: string | null;
        items_count: number;
        is_delayed: boolean;
    }>;
    tenantSettlement: Array<{
        tenant_id: number;
        tenant_name: string | null;
        booth_number: string | null;
        category?: string | null;
        logo_path?: string | null;
        total_orders: number;
        gross: number;
        commission: number;
        net_payout: number;
        orders?: Array<{
            id: number;
            order_number: string;
            status_label: string;
            buyer_name: string;
            hub_name: string;
            runner_name: string | null;
            paid_at: string | null;
            subtotal_amount: number;
            commission_amount: number;
            tenant_net_amount: number;
            items: Array<{ name: string; qty: number; line_total: number }>;
        }>;
    }>;
    runnerFinance?: {
        summary: {
            total_deliveries: number;
            active_deliveries: number;
            completed_batches: number;
            total_runner_earnings: number;
            paid_batch_runner_fee: number;
            fee_per_tx: number;
        };
        by_runner: Array<{
            runner_id: number;
            code: string;
            name: string;
            phone: string | null;
            zone_note: string | null;
            availability_status: string;
            deliveries_count: number;
            active_count: number;
            batches_count: number;
            total_earnings: number;
            deliveries: Array<{
                id: number;
                order_number: string;
                batch_number: string;
                tenant_name: string;
                booth_number: string;
                hub_name: string;
                buyer_name: string;
                status_label: string;
                arrived_at: string | null;
                fee_counted: number;
                batch_fee_total: number;
                items_summary: string;
            }>;
        }>;
    };
    ticketFinance?: {
        summary: {
            ticket_gross: number;
            upgrade_gross: number;
            total_revenue: number;
            vvip_donation_total: number;
            qris_fee_total: number;
            paid_orders_count: number;
            active_tickets_count: number;
            free_kk_tickets_count: number;
            paid_tickets_count: number;
            checked_in_count: number;
            upgrades_count: number;
        };
        by_tier: Array<{
            tier_id: number;
            code: string;
            name: string;
            wristband_color: string | null;
            quota: number;
            sold_count: number;
            reserved_count: number;
            available_quota: number;
            checked_in_count: number;
            free_kk_count: number;
            paid_initial_count: number;
            initial_revenue: number;
            upgrade_in_count: number;
            upgrade_in_revenue: number;
            total_revenue: number;
            transactions: Array<{
                id: string;
                ref_number: string;
                type: string;
                buyer_name: string;
                qty: number;
                seat_codes: string;
                amount: number;
                qris_fee_amount: number;
                paid_at: string | null;
            }>;
        }>;
        upgrades_by_path: Array<{
            path: string;
            count: number;
            base_diff_total: number;
            upgrade_fee_total: number;
            extra_donation_total: number;
            qris_fee_total: number;
            total_amount: number;
        }>;
    };
    sponsors: Array<{
        id: number;
        name: string;
        tier_type: 'main' | 'partner';
        role_label: string | null;
        image_path: string;
        website_url: string | null;
        sort_order: number;
        is_active: boolean;
    }>;
    sponsorInquiries: Array<{
        id: number;
        brand_name: string;
        pic_name: string;
        contact_info: string;
        support_type: string;
        notes: string | null;
        status: string;
        created_at: string | null;
    }>;
    coverages: Array<{
        id: number;
        title: string;
        media_type: 'photo' | 'video' | 'article';
        category: string | null;
        media_url: string | null;
        thumbnail_url: string | null;
        summary: string | null;
        published_label: string | null;
        is_featured: boolean;
        sort_order: number;
        is_active: boolean;
    }>;
    cms: {
        organizer_name: string;
        open_gate_label: string;
        event_date_label: string;
        parent_dialog_title: string;
        parent_dialog_body: string;
        parent_dialog_button: string;
        promo_cards: Array<{
            slug?: string;
            badge?: string;
            title: string;
            subtitle: string;
            detail?: string;
            highlights?: string[];
            widget?: 'rundown' | 'tiers' | 'bazar_zones' | 'venue_guides' | 'none';
            cta_label?: string;
            cta_href?: string;
            secondary_cta_label?: string;
            secondary_cta_href?: string;
            href: string;
            image: string;
            is_active?: boolean;
            show_on_home?: boolean;
        }>;
        rundown_items: Array<{ time: string; title: string; desc: string; is_active?: boolean }>;
        venue_guides: Array<{ key: string; title: string; desc: string; badgeClass: string; is_active?: boolean }>;
        public_visibility?: {
            disabled_behavior?: 'redirect_home' | 'coming_soon';
            ticket_price_mask?: 'auto' | 'always' | 'off';
            pages?: Record<string, boolean>;
            home_sections?: Record<string, boolean>;
        };
        notification_sounds?: NotificationSoundsSettings;
        tier_notes: Record<string, string>;
        bazar_eyebrow: string;
        bazar_heading: string;
        bazar_subheading: string;
        bazar_zones: Array<{ code: string; title: string; booths: string; dotClass: string }>;
        eticket_headline: string;
        eticket_subheadline: string;
        infobooth_headline: string;
        infobooth_subheadline: string;
        liputan_eyebrow: string;
        liputan_headline: string;
        liputan_subheadline: string;
        livestream_enabled?: boolean;
        livestream_title: string;
        livestream_status: string;
        livestream_url: string;
        livestream_is_live: boolean;
        social_links_enabled?: boolean;
        social_links: Array<{ platform: string; label: string; url: string; is_active?: boolean }>;
        sponsor_hero_eyebrow: string;
        sponsor_hero_title: string;
        sponsor_hero_desc: string;
        sponsor_impacts: Array<{ key: string; title: string; desc: string; badgeClass: string }>;
        ticket_schedule_flyer?: {
            enabled?: boolean;
            vvip_whatsapp?: string;
            vvip_contact_name?: string;
            vvip_note?: string;
        };
    };
    envSettings?: Record<string, string | boolean | undefined> | null;
    paymentMode?: {
        active_mode: 'manual_sim' | 'winpay_sandbox' | 'winpay_production';
        payment_driver: string;
        winpay_env: string;
        sandbox_ready: boolean;
        production_ready: boolean;
        sandbox_missing: string[];
        production_missing: string[];
    };
    paymentChannelSettings?: {
        ticketing_mode: 'qris_only' | 'va_only' | 'both';
        vvip_ticketing_mode: 'qris_only' | 'va_only' | 'both';
        bazar_mode: 'qris_only' | 'va_only' | 'both';
        enabled_va_channels: string[];
        va_fee_amount: number;
        va_fee_charged_to_buyer: boolean;
        available_va_channels: Array<{
            code: string;
            name: string;
            short: string;
            tier: string;
            supports_open_recurring: boolean;
            group: string;
            accent: string;
            guide: string;
        }>;
        active_va_channels: Array<{
            code: string;
            name: string;
            short: string;
            tier: string;
            supports_open_recurring: boolean;
            group: string;
            accent: string;
            guide: string;
        }>;
    };
    paymentTests?: Array<{
        id: number;
        test_code: string;
        tester_name: string;
        mode: string;
        gateway: string;
        method?: string | null;
        method_label?: string | null;
        is_va?: boolean;
        va_channel?: string | null;
        va_number?: string | null;
        va_name?: string | null;
        amount: number;
        status: 'pending' | 'paid' | 'expired' | 'cancelled' | string;
        external_id?: string | null;
        qr_string?: string | null;
        payment_url?: string | null;
        raw_payload?: Record<string, unknown> | null;
        notes?: string | null;
        expires_at?: string | null;
        paid_at?: string | null;
        reimbursed_at?: string | null;
        reimbursed_note?: string | null;
        created_at?: string | null;
    }>;
    paymentTestSummary?: {
        total_tests: number;
        paid_count: number;
        paid_total: number;
        reimbursed_total: number;
        unreimbursed_total: number;
        unreimbursed_count: number;
    };
    resetStats?: {
        ticketing: {
            tickets_all: number;
            ticket_orders: number;
            ticket_pending: number;
            ticket_upgrades: number;
            vvip_seats_occupied: number;
            ticket_checkins: number;
        };
        families: {
            total_families: number;
            claimed_families: number;
            linked_accounts: number;
            unit_students: Record<'PAUD' | 'SD' | 'SMP', number>;
            unit_families: Record<'PAUD' | 'SD' | 'SMP', number>;
        };
        bazar: {
            food_orders: number;
            food_batches: number;
            bazar_vouchers_used: number;
            bazar_vouchers_all: number;
            menu_unavailable_or_reserved: number;
            tenants: number;
            menu_items: number;
            runners: number;
        };
        users: {
            buyer_accounts: number;
            operator_accounts: number;
        };
        content: {
            sponsor_inquiries: number;
            sponsors: number;
            coverages: number;
        };
        logs_and_tests: {
            notification_logs: number;
            payment_tests_pending: number;
            payment_tests_all: number;
        };
    } | null;
}

const props = defineProps<Props>();

const sectionAliases: Record<string, string> = {
    event: 'eticket',
    tenants: 'bazar',
    cms: 'landing',
};

const sectionTitles: Record<string, string> = {
    overview: 'Monitor Live Order',
    'ticket-sales': 'Sisa Kursi & Transaksi Tiket',
    eticket: 'Kelas, Harga & Konten e-Ticket',
    families: 'Wali Murid',
    bazar: 'Tenant, Menu & Info Booth',
    logistics: 'Hub, Runner & Komisi F&B',
    visibility: 'Menu & Visibilitas Publik',
    notifications: 'Suara & Nada Notifikasi',
    landing: 'Beranda, Jadwal & Rundown',
    'info-pages': 'Informasi Acara & Venue',
    coverages: 'Liputan, Foto & Video',
    sponsors: 'Sponsor & Mitra',
    'payment-tests': 'Uji Bayar QRIS & Reimburse',
    editions: 'Edisi & Periode Acara',
    'data-reset': 'Reset Data Per Modul',
    integrations: 'Integrasi & .env',
    finance: 'Rekap Keuangan Bazar & Ticketing',
    users: 'Manajemen User & Operator',
};

const sectionDescriptions: Record<string, string> = {
    overview: 'Pantau pesanan bazar F&B aktif beserta progres runner secara real-time.',
    'ticket-sales': 'Cek status pembayaran transaksi, daftar e-Ticket, upgrade kelas, dan denah VVIP.',
    eticket: 'Atur kuota kursi, harga publik & KK, aturan upgrade, dan teks halaman e-Ticket.',
    families: 'Kelola & import data siswa Wali Murid lintas unit PAUD, SD, dan SMP beserta kuota tiket gratis.',
    bazar: 'Setujui pendaftaran tenant baru, kelola daftar menu, gambar produk, dan Info Booth.',
    logistics: 'Atur titik pengambilan Hub Bazar, daftar kurir runner, dan persentase komisi.',
    visibility: 'Aktifkan atau nonaktifkan menu navbar, halaman publik, dan bagian konten di Beranda secara real-time.',
    notifications: 'Pilih nada notifikasi bawaan, upload audio MP3/WAV kustom, dan sesuaikan suara untuk setiap peran & peruntukan.',
    landing: 'Edit informasi acara, rundown, dan dialog beranda.',
    'info-pages': 'Kelola kartu gambar beranda dan halaman detail informasi acara, venue, zona kursi, serta bazar (bukan liputan).',
    coverages: 'Publikasikan foto, video highlight, artikel berita, serta tautan Live Streaming.',
    sponsors: 'Kelola logo sponsor & mitra resmi serta tindak lanjut pengajuan sponsor masuk.',
    'payment-tests': 'Uji coba pembayaran QRIS (Sandbox/Production) nominal bebas tanpa mencampuri data transaksi riil, plus catatan reimburse.',
    editions: 'Buat edisi / tahun acara baru (mis. 2029), arsip data per periode, dan pindah edisi aktif tanpa menghapus data tahun sebelumnya.',
    'data-reset':
        'Kosongkan atau pulihkan data secara selektif per modul dan per unit (Ticketing, Wali Murid, Bazar F&B, Akun, Konten, Log) tanpa menghapus data lain.',
    integrations: 'Atur mode Sandbox/Production WINPAY SNAP API, WhatsApp Fonnte, Reverb, & .env.',
    finance: 'Rekap pemasukan & rincian transaksi Tenant/Booth, Runner Bazar, serta penjualan & upgrade Ticketing.',
    users: 'Kelola akun Super Admin, Admin Panitia, Resepsionis, Hub, Tenant, Runner & Pembeli.',
};

const isSuperAdmin = computed(() => props.currentUserRole === 'super_admin');

const activeSection = computed(() => {
    const raw = props.initialSection || 'overview';
    const resolved = sectionAliases[raw] ?? raw;
    if (['integrations', 'data-reset'].includes(resolved) && !isSuperAdmin.value) {
        return 'overview';
    }
    return resolved;
});
const activeSectionLabel = computed(() => sectionTitles[activeSection.value] || 'Monitor Live Order');
const activeSectionDesc = computed(() => sectionDescriptions[activeSection.value] || '');

const mobileAdminSections = computed(() => [
    { id: 'overview', label: 'Live Order', href: '/admin' },
    { id: 'ticket-sales', label: 'Transaksi & Kursi', href: '/admin?tab=ticket-sales' },
    { id: 'eticket', label: 'Kelas & Kuota', href: '/admin?tab=eticket' },
    { id: 'families', label: 'Wali Murid', href: '/admin?tab=families' },
    { id: 'users', label: 'Manajemen User', href: '/admin?tab=users' },
    { id: 'bazar', label: 'Tenant & Menu', href: '/admin?tab=bazar' },
    { id: 'logistics', label: 'Hub & Runner', href: '/admin?tab=logistics' },
    { id: 'finance', label: 'Keuangan', href: '/admin?tab=finance' },
    { id: 'sponsors', label: 'Sponsor', href: '/admin?tab=sponsors' },
    { id: 'visibility', label: 'Visibilitas', href: '/admin?tab=visibility' },
    { id: 'notifications', label: 'Suara Notif', href: '/admin?tab=notifications' },
    { id: 'landing', label: 'Beranda & Rundown', href: '/admin?tab=landing' },
    { id: 'info-pages', label: 'Info Acara', href: '/admin?tab=info-pages' },
    { id: 'coverages', label: 'Liputan', href: '/admin?tab=coverages' },
    { id: 'payment-tests', label: 'Uji Bayar', href: '/admin?tab=payment-tests' },
    { id: 'editions', label: 'Edisi Acara', href: '/admin?tab=editions' },
    ...(isSuperAdmin.value
        ? [
              { id: 'data-reset', label: 'Reset Data', href: '/admin?tab=data-reset' },
              { id: 'integrations', label: 'Integrasi .env', href: '/admin?tab=integrations' },
          ]
        : []),
]);

useEcho(`admin.event.${props.event.id}`, '.food-order.updated', () => {
    router.reload({ only: ['stats', 'liveFoodOrders', 'tenantSettlement', 'runnerFinance'] });
});

// Ticket Sales, VVIP Seat & Family Filters
const isRefreshingSection = ref(false);
function refreshAdminSection() {
    isRefreshingSection.value = true;
    router.reload({
        onFinish: () => {
            isRefreshingSection.value = false;
        },
    });
}

const ticketSalesTab = ref<'orders' | 'tickets' | 'upgrades' | 'vvip'>('orders');
const ticketSearch = ref('');
const ticketStatusFilter = ref<'paid' | 'manual' | 'pending_payment' | 'expired' | 'cancelled' | 'all'>('paid');
const issuedTicketStatusFilter = ref<'active_only' | 'active' | 'checked_in' | 'manual' | 'pending_payment' | 'cancelled' | 'all'>('active_only');
const vvipSeatStatusFilter = ref<'ALL' | 'AVAILABLE' | 'HELD' | 'SOLD'>('ALL');
const familySearch = ref('');
const familyUnitFilter = ref<'ALL' | 'PAUD' | 'SD' | 'SMP' | 'MULTI'>('ALL');
const userSearch = ref('');
const userRoleFilter = ref<string>('all');
const usersTab = ref<'accounts' | 'demo'>('accounts');
const financeMainTab = ref<'bazar' | 'tickets'>(props.initialFinanceSub === 'tickets' ? 'tickets' : 'bazar');
const bazarFinanceSubTab = ref<'tenants' | 'runners'>('tenants');
const expandedTenantId = ref<number | null>(null);
const expandedRunnerId = ref<number | null>(null);
const expandedTierId = ref<number | null>(null);

watch(
    () => props.initialFinanceSub,
    (sub) => {
        if (sub === 'tickets' || sub === 'bazar') {
            financeMainTab.value = sub;
        }
    },
);

const page = usePage<{
    flash?: {
        importSummary?: {
            imported_rows: number;
            families_created: number;
            families_updated: number;
            children_added: number;
            skipped_rows: number;
            warnings: string[];
        } | null;
    };
}>();
const importSummary = computed(() => page.props.flash?.importSummary ?? null);

function normalizeChildUnit(unit?: string | null): 'PAUD' | 'SD' | 'SMP' {
    const u = (unit || '').toUpperCase().trim();
    if (u.includes('SMP') || u.includes('JUNIOR')) return 'SMP';
    if (u.startsWith('SD') || u.startsWith('MI')) return 'SD';
    return 'PAUD';
}

const activeTicketOrdersCount = computed(() => props.ticketOrders.filter((o) => o.status === 'paid').length);
const activeIssuedTicketsCount = computed(() => props.issuedTickets.filter((t) => t.status === 'active' || t.status === 'checked_in').length);
const activeOrdersTabLabel = computed(() =>
    activeTicketOrdersCount.value !== props.ticketOrders.length
        ? `${activeTicketOrdersCount.value} Aktif / ${props.ticketOrders.length}`
        : `${activeTicketOrdersCount.value}`,
);
const activeTicketsTabLabel = computed(() =>
    activeIssuedTicketsCount.value !== props.issuedTickets.length
        ? `${activeIssuedTicketsCount.value} Aktif / ${props.issuedTickets.length}`
        : `${activeIssuedTicketsCount.value}`,
);

const filteredTicketOrders = computed(() => {
    const q = ticketSearch.value.trim().toLowerCase();
    return props.ticketOrders.filter((o) => {
        if (ticketStatusFilter.value === 'manual') {
            if (o.channel !== 'manual') return false;
        } else if (ticketStatusFilter.value !== 'all' && o.status !== ticketStatusFilter.value) {
            return false;
        }
        if (!q) return true;
        return (
            o.order_number.toLowerCase().includes(q) ||
            o.buyer_name.toLowerCase().includes(q) ||
            o.buyer_phone.toLowerCase().includes(q) ||
            (o.payment_code || '').toLowerCase().includes(q) ||
            (o.kk_number || '').toLowerCase().includes(q) ||
            o.seat_codes.some((s) => s.toLowerCase().includes(q)) ||
            (o.tickets ?? []).some((t) => t.ticket_code.toLowerCase().includes(q))
        );
    });
});

const filteredIssuedTickets = computed(() => {
    const q = ticketSearch.value.trim().toLowerCase();
    return props.issuedTickets.filter((t) => {
        if (issuedTicketStatusFilter.value === 'active_only') {
            if (t.status !== 'active' && t.status !== 'checked_in') return false;
        } else if (issuedTicketStatusFilter.value === 'manual') {
            if (t.channel !== 'manual' || t.status === 'cancelled') return false;
        } else if (issuedTicketStatusFilter.value !== 'all' && t.status !== issuedTicketStatusFilter.value) {
            return false;
        }
        if (!q) return true;
        return (
            t.ticket_code.toLowerCase().includes(q) ||
            (t.order_number || '').toLowerCase().includes(q) ||
            t.holder_name.toLowerCase().includes(q) ||
            (t.holder_phone || '').toLowerCase().includes(q) ||
            (t.seat_code || '').toLowerCase().includes(q) ||
            (t.tier_name || '').toLowerCase().includes(q)
        );
    });
});

const filteredTicketUpgrades = computed(() => {
    const q = ticketSearch.value.trim().toLowerCase();
    if (!q) return props.ticketUpgrades;
    return props.ticketUpgrades.filter(
        (u) =>
            u.upgrade_number.toLowerCase().includes(q) ||
            (u.ticket_code || '').toLowerCase().includes(q) ||
            (u.holder_name || '').toLowerCase().includes(q),
    );
});

const filteredVvipSeats = computed(() => {
    if (vvipSeatStatusFilter.value === 'ALL') return props.vvipSeats;
    return props.vvipSeats.filter((s) => s.status === vvipSeatStatusFilter.value);
});

const groupedVvipSeatsByRow = computed(() => {
    const groups = new Map<string, typeof props.vvipSeats>();
    filteredVvipSeats.value.forEach((seat) => {
        const list = groups.get(seat.row_label) ?? [];
        list.push(seat);
        groups.set(seat.row_label, list);
    });
    return Array.from(groups.entries())
        .sort(([a], [b]) => a.localeCompare(b))
        .map(([rowLabel, seats]) => ({ rowLabel, seats }));
});

const vvipIssuedTickets = computed(() =>
    props.issuedTickets.filter((t) => (t.tier_code === 'VVIP' || (t.tier_name || '').toUpperCase() === 'VVIP') && t.status !== 'cancelled'),
);

const availableVvipSeatsForAssign = computed(() => props.vvipSeats.filter((s) => s.status === 'AVAILABLE'));

const assigningTicketId = ref<number | null>(null);
function assignTicketVvipSeat(ticketId: number, seatIdValue: string) {
    assigningTicketId.value = ticketId;
    const parsedSeatId = seatIdValue ? Number(seatIdValue) : null;
    router.post(
        `/admin/tickets/${ticketId}/assign-vvip-seat`,
        { vvip_seat_id: parsedSeatId },
        {
            preserveScroll: true,
            onFinish: () => {
                assigningTicketId.value = null;
            },
        },
    );
}

const filteredFamilies = computed(() => {
    const q = familySearch.value.trim().toLowerCase();
    return props.families.filter((fam) => {
        if (familyUnitFilter.value === 'MULTI' && fam.children.length <= 1) {
            return false;
        }
        if (familyUnitFilter.value === 'PAUD' || familyUnitFilter.value === 'SD' || familyUnitFilter.value === 'SMP') {
            const hasUnit = fam.children.some((c) => normalizeChildUnit(c.unit) === familyUnitFilter.value);
            if (!hasUnit) return false;
        }
        if (!q) return true;
        return (
            fam.kk_number.toLowerCase().includes(q) ||
            fam.access_code.toLowerCase().includes(q) ||
            fam.parent_name.toLowerCase().includes(q) ||
            (fam.phone || '').toLowerCase().includes(q) ||
            fam.children.some(
                (c) => c.name.toLowerCase().includes(q) || c.unit.toLowerCase().includes(q) || (c.class_name || '').toLowerCase().includes(q),
            )
        );
    });
});

const familyStats = computed(() => {
    let paud = 0;
    let sd = 0;
    let smp = 0;
    let multiChild = 0;
    for (const fam of props.families) {
        if (fam.children.length > 1) multiChild++;
        for (const c of fam.children) {
            const u = normalizeChildUnit(c.unit);
            if (u === 'PAUD') paud++;
            else if (u === 'SD') sd++;
            else smp++;
        }
    }
    return {
        totalKk: props.families.length,
        totalStudents: paud + sd + smp,
        paud,
        sd,
        smp,
        multiChild,
    };
});

function isParentAccount(u: NonNullable<Props['users']>[number]): boolean {
    return Boolean(u.is_parent || u.linked_family_label);
}

const userRoleFilterOptions = computed(() => {
    const list = props.users ?? [];
    const options: Array<{ value: string; label: string }> = [{ value: 'all', label: `Semua Akun (${list.length})` }];

    for (const r of props.userRoles ?? []) {
        if (r.value === 'buyer') continue;
        const count = list.filter((u) => u.role === r.value).length;
        options.push({ value: r.value, label: `${r.label} (${count})` });
    }

    const parentCount = list.filter((u) => u.role === 'buyer' && isParentAccount(u)).length;
    const publicCount = list.filter((u) => u.role === 'buyer' && !isParentAccount(u)).length;
    options.push({ value: 'buyer_parent', label: `Wali Murid SAANS (${parentCount})` });
    options.push({ value: 'buyer_public', label: `Pengunjung Umum (${publicCount})` });

    return options;
});

const filteredUsers = computed(() => {
    const list = props.users ?? [];
    const q = userSearch.value.trim().toLowerCase();
    return list.filter((u) => {
        if (userRoleFilter.value === 'buyer_parent') {
            if (u.role !== 'buyer' || !isParentAccount(u)) return false;
        } else if (userRoleFilter.value === 'buyer_public') {
            if (u.role !== 'buyer' || isParentAccount(u)) return false;
        } else if (userRoleFilter.value !== 'all' && u.role !== userRoleFilter.value) {
            return false;
        }
        if (!q) return true;
        const visitorType = u.role === 'buyer' ? (isParentAccount(u) ? 'wali murid saans' : 'pengunjung umum') : '';
        return (
            u.name.toLowerCase().includes(q) ||
            u.email.toLowerCase().includes(q) ||
            (u.phone || '').toLowerCase().includes(q) ||
            u.role_label.toLowerCase().includes(q) ||
            (u.linked_family_label || '').toLowerCase().includes(q) ||
            visitorType.includes(q)
        );
    });
});

const availableRoleOptions = computed(() => {
    const roles = props.userRoles ?? [];
    if (props.currentUserRole === 'super_admin') return roles;
    return roles.filter((r) => r.value !== 'super_admin');
});

function channelLabel(ch: string): string {
    switch (ch) {
        case 'kk_claim':
            return 'Klaim Wali Murid (KK)';
        case 'kk_vvip':
            return 'KK Seat Map VVIP';
        case 'vvip':
            return 'VVIP Wali Murid';
        case 'manual':
            return 'Manual Admin';
        default:
            return 'Umum / Publik';
    }
}

// Admin Manual Ticket Purchase & CRUD Modals
const showManualTicketModal = ref(false);
const showManualVipSeatPicker = ref(false);
const manualBuyerMode = ref<'public' | 'parent'>('public');
const manualFamilyQuery = ref('');
const manualAmountTouched = ref(false);

const manualTicketForm = useForm({
    family_id: '' as string | number,
    buyer_name: '',
    buyer_phone: '',
    buyer_email: '',
    tier_id: props.tiers.find((t) => t.is_active)?.id ?? props.tiers[0]?.id ?? 0,
    qty: 1,
    total_amount: 0,
    seat_codes: [] as string[],
    send_notification: false,
    create_account: true,
    account_password: 'galaksi2027',
});

const selectedManualTier = computed(() => props.tiers.find((t) => t.id === Number(manualTicketForm.tier_id)) ?? null);

function formatFamilyDropdownOption(f: Props['families'][number]) {
    const childList = (f.children ?? [])
        .map((c) => {
            const cls = c.class_name || c.unit;
            return cls ? `${c.name} (${cls})` : c.name;
        })
        .filter(Boolean)
        .join(', ');

    return {
        value: String(f.id),
        label: childList || f.parent_name,
        description: `Wali: ${f.parent_name}${f.phone ? ` · ${f.phone}` : ''}`,
    };
}

function filterFamiliesByStudentQuery(query: string) {
    const q = query.trim().toLowerCase();
    const active = props.families.filter((f) => f.is_active);
    if (!q) return active.slice(0, 80);
    return active
        .filter(
            (f) =>
                f.children.some(
                    (c) =>
                        c.name.toLowerCase().includes(q) ||
                        (c.class_name || '').toLowerCase().includes(q) ||
                        (c.unit || '').toLowerCase().includes(q) ||
                        (c.nis || '').toLowerCase().includes(q),
                ) ||
                f.parent_name.toLowerCase().includes(q) ||
                (f.phone || '').toLowerCase().includes(q) ||
                f.kk_number.toLowerCase().includes(q),
        )
        .slice(0, 80);
}

const manualFamilyOptions = computed(() => [
    { value: '', label: 'Pilih Siswa / Anak (Wali Murid)...' },
    ...filterFamiliesByStudentQuery(manualFamilyQuery.value).map(formatFamilyDropdownOption),
]);

const manualTierOptions = computed(() =>
    props.tiers
        .filter((t) => t.is_active)
        .map((t) => ({
            value: String(t.id),
            label: `${t.name} (${t.code}) — Sisa ${t.available_quota}`,
        })),
);

function suggestedManualUnitPrice(): number {
    const tier = selectedManualTier.value;
    if (!tier) return 0;
    if (tier.code === 'VVIP') {
        return Math.round((tier.min_price || tier.price || 1000000) / 2);
    }
    if (manualBuyerMode.value === 'parent') {
        if (tier.code === 'FESTIVAL') return 0;
        return Number(tier.kk_upgrade_price || tier.public_price || tier.price || 0);
    }
    return Number(tier.public_price || tier.price || 0);
}

function recalculateManualAmount(force = false) {
    if (manualAmountTouched.value && !force) return;
    const tier = selectedManualTier.value;
    const qty = Math.max(1, Number(manualTicketForm.qty || 1));
    if (tier?.code === 'VVIP') {
        manualTicketForm.total_amount = Math.max(Number(tier.min_price || 1000000), suggestedManualUnitPrice() * qty);
        return;
    }
    manualTicketForm.total_amount = suggestedManualUnitPrice() * qty;
}

function openManualTicketModal(defaultTierId?: number) {
    manualTicketForm.clearErrors();
    manualBuyerMode.value = 'public';
    manualFamilyQuery.value = '';
    manualAmountTouched.value = false;
    showManualVipSeatPicker.value = false;
    manualTicketForm.family_id = '';
    manualTicketForm.buyer_name = '';
    manualTicketForm.buyer_phone = '';
    manualTicketForm.buyer_email = '';
    manualTicketForm.tier_id = defaultTierId ?? props.tiers.find((t) => t.is_active)?.id ?? props.tiers[0]?.id ?? 0;
    manualTicketForm.qty = selectedManualTier.value?.code === 'VVIP' ? 2 : 1;
    manualTicketForm.seat_codes = [];
    manualTicketForm.send_notification = false;
    manualTicketForm.create_account = true;
    manualTicketForm.account_password = 'galaksi2027';
    recalculateManualAmount(true);
    showManualTicketModal.value = true;
}

watch(
    () => manualTicketForm.family_id,
    (famId) => {
        if (!famId) return;
        const fam = props.families.find((f) => String(f.id) === String(famId));
        if (fam) {
            manualTicketForm.buyer_name = fam.parent_name;
            manualTicketForm.buyer_phone = fam.phone || '';
        }
    },
);

watch(
    () => [manualTicketForm.tier_id, manualTicketForm.qty, manualBuyerMode.value],
    ([newTier], [oldTier]) => {
        if (newTier !== oldTier) {
            manualTicketForm.seat_codes = [];
            showManualVipSeatPicker.value = false;
        } else if (manualTicketForm.seat_codes.length > Number(manualTicketForm.qty || 1)) {
            manualTicketForm.seat_codes = manualTicketForm.seat_codes.slice(0, Number(manualTicketForm.qty || 1));
        }
        recalculateManualAmount(false);
    },
);

function toggleManualVvipSeat(seatCode: string) {
    const idx = manualTicketForm.seat_codes.indexOf(seatCode);
    if (idx >= 0) {
        manualTicketForm.seat_codes.splice(idx, 1);
        return;
    }
    const maxQty = Math.max(1, Number(manualTicketForm.qty || 1));
    if (manualTicketForm.seat_codes.length >= maxQty) {
        manualTicketForm.seat_codes = [...manualTicketForm.seat_codes.slice(1), seatCode];
    } else {
        manualTicketForm.seat_codes.push(seatCode);
    }
}

function submitManualTicketOrder() {
    manualTicketForm.post('/admin/ticket-orders/manual', {
        preserveScroll: true,
        onSuccess: () => {
            showManualTicketModal.value = false;
            showManualVipSeatPicker.value = false;
        },
    });
}

// Edit Order Modal
const editingTicketOrder = ref<Props['ticketOrders'][number] | null>(null);
const editOrderFamilyQuery = ref('');
const orderEditForm = useForm({
    family_id: '' as string | number,
    buyer_name: '',
    buyer_phone: '',
    buyer_email: '',
    total_amount: 0,
    tickets: [] as Array<{ id: number; ticket_code: string; holder_name: string; holder_phone: string }>,
});

const editOrderFamilyOptions = computed(() => {
    const matched = filterFamiliesByStudentQuery(editOrderFamilyQuery.value);
    const currentFamId = String(orderEditForm.family_id || '');
    if (currentFamId !== '' && !matched.some((f) => String(f.id) === currentFamId)) {
        const currentFam = props.families.find((f) => String(f.id) === currentFamId);
        if (currentFam) matched.unshift(currentFam);
    }
    return [{ value: '', label: 'Bukan Wali Murid (Pengunjung Umum)' }, ...matched.map(formatFamilyDropdownOption)];
});

function openEditTicketOrder(o: Props['ticketOrders'][number]) {
    orderEditForm.clearErrors();
    editOrderFamilyQuery.value = '';
    orderEditForm.family_id = o.family_id ? String(o.family_id) : '';
    orderEditForm.buyer_name = o.buyer_name === '-' ? '' : o.buyer_name;
    orderEditForm.buyer_phone = o.buyer_phone === '-' ? '' : o.buyer_phone;
    orderEditForm.buyer_email = o.buyer_email || '';
    orderEditForm.total_amount = o.total_amount;
    orderEditForm.tickets = (o.tickets || []).map((tk) => ({
        id: tk.id,
        ticket_code: tk.ticket_code,
        holder_name: tk.holder_name,
        holder_phone: tk.holder_phone || '',
    }));
    editingTicketOrder.value = o;
}

function submitEditTicketOrder() {
    if (!editingTicketOrder.value) return;
    orderEditForm.post(`/admin/ticket-orders/${editingTicketOrder.value.id}/update`, {
        preserveScroll: true,
        onSuccess: () => {
            editingTicketOrder.value = null;
        },
    });
}

const deletingTicketOrderId = ref<number | null>(null);
function confirmDeleteTicketOrder(o: Props['ticketOrders'][number]) {
    if (!window.confirm(`Hapus order ${o.order_number} (${o.buyer_name})? Kuota dan kursi tiket terkait akan dikembalikan.`)) return;
    deletingTicketOrderId.value = o.id;
    router.post(
        `/admin/ticket-orders/${o.id}/delete`,
        {},
        {
            preserveScroll: true,
            onFinish: () => {
                deletingTicketOrderId.value = null;
            },
        },
    );
}

// Edit Single e-Ticket Modal
const editingTicket = ref<Props['issuedTickets'][number] | null>(null);
const ticketEditForm = useForm({
    holder_name: '',
    holder_phone: '',
    tier_id: 0,
    seat_code: '',
    total_paid_amount: 0,
});

function openEditTicket(tk: Props['issuedTickets'][number]) {
    ticketEditForm.clearErrors();
    ticketEditForm.holder_name = tk.holder_name;
    ticketEditForm.holder_phone = tk.holder_phone || '';
    ticketEditForm.tier_id = tk.current_tier_id ?? props.tiers.find((t) => t.code === tk.tier_code)?.id ?? props.tiers[0]?.id ?? 0;
    ticketEditForm.seat_code = tk.seat_code || '';
    ticketEditForm.total_paid_amount = tk.total_paid_amount;
    editingTicket.value = tk;
}

const ticketEditTargetTier = computed(() => props.tiers.find((t) => t.id === Number(ticketEditForm.tier_id)) ?? null);

const ticketEditSeatOptions = computed(() => {
    const tierCode = ticketEditTargetTier.value?.code;
    const currentSeat = editingTicket.value?.seat_code || '';
    const sameTier = editingTicket.value?.tier_code === tierCode;

    if (tierCode === 'FESTIVAL' || !tierCode) {
        return [{ value: '', label: 'Tanpa kursi (Area Festival)' }];
    }

    if (tierCode === 'VVIP') {
        const opts = props.vvipSeats
            .filter((s) => s.status === 'AVAILABLE' || (sameTier && s.seat_code === currentSeat))
            .map((s) => ({
                value: s.seat_code,
                label: s.seat_code === currentSeat ? `${s.seat_code} (Kursi Saat Ini)` : s.seat_code,
            }));
        return [{ value: '', label: 'Belum ditentukan / Kosongkan kursi VVIP' }, ...opts];
    }

    const vipNodes =
        tierCode === 'VIP1'
            ? (props.vipSeatMap?.vip1Rows ?? []).flatMap((r) => [...r.leftSeats, ...r.rightSeats])
            : (props.vipSeatMap?.vip2Rows ?? []).flatMap((r) => [...r.leftSeats, ...r.rightSeats]);

    const availableVip = vipNodes
        .filter((s) => s.status === 'AVAILABLE' || (sameTier && s.seat_code === currentSeat))
        .map((s) => ({
            value: s.seat_code,
            label: s.seat_code === currentSeat ? `${s.seat_code} (Kursi Saat Ini)` : s.seat_code,
        }));

    return [{ value: '', label: 'Otomatis pilih kursi tersedia terdepan' }, ...availableVip];
});

watch(
    () => ticketEditForm.tier_id,
    (newTierId) => {
        if (!editingTicket.value) return;
        const newTier = props.tiers.find((t) => t.id === Number(newTierId));
        if (newTier && newTier.code !== editingTicket.value.tier_code) {
            ticketEditForm.seat_code = '';
        } else if (newTier && newTier.code === editingTicket.value.tier_code) {
            ticketEditForm.seat_code = editingTicket.value.seat_code || '';
        }
    },
);

function submitEditTicket() {
    if (!editingTicket.value) return;
    ticketEditForm.post(`/admin/tickets/${editingTicket.value.id}/update`, {
        preserveScroll: true,
        onSuccess: () => {
            editingTicket.value = null;
        },
    });
}

const deletingTicketId = ref<number | null>(null);
function confirmDeleteTicket(tk: Props['issuedTickets'][number]) {
    if (!window.confirm(`Hapus e-Ticket ${tk.ticket_code} (${tk.holder_name})? Kursi dan kuota akan dikembalikan.`)) return;
    deletingTicketId.value = tk.id;
    router.post(
        `/admin/tickets/${tk.id}/delete`,
        {},
        {
            preserveScroll: true,
            onFinish: () => {
                deletingTicketId.value = null;
            },
        },
    );
}

// Event Settings Form
const eventForm = useForm({
    name: props.event.name,
    tagline: props.event.tagline || '',
    description: props.event.description || '',
    start_at: props.event.start_at || '',
    end_at: props.event.end_at || '',
    venue_name: props.event.venue_name || '',
    venue_address: props.event.venue_address || '',
    ticket_sales_open: props.event.ticket_sales_open,
    parent_ticket_sales_start_at: props.event.parent_ticket_sales_start_at || '',
    parent_ticket_sales_end_at: props.event.parent_ticket_sales_end_at || '',
    public_ticket_sales_start_at: props.event.public_ticket_sales_start_at || '',
    public_ticket_sales_end_at: props.event.public_ticket_sales_end_at || '',
    fb_sales_open: props.event.fb_sales_open,
    fb_require_checkin: Boolean(props.event.fb_require_checkin ?? true),
    fb_commission_percent: props.event.fb_commission_percent,
    qris_fee_percent: props.event.qris_fee_percent ?? 0.7,
    fb_runner_fee: props.event.fb_runner_fee ?? 2000,
    fb_runner_dispatch_mode: props.event.fb_runner_dispatch_mode || 'open_pool',
    fb_runner_max_active: props.event.fb_runner_max_active ?? 2,
    payment_expiry_minutes: props.event.payment_expiry_minutes,
    auto_complete_hub_minutes: props.event.auto_complete_hub_minutes,
    flyer_enabled: props.cms.ticket_schedule_flyer?.enabled ?? true,
    flyer_vvip_whatsapp: props.cms.ticket_schedule_flyer?.vvip_whatsapp || '',
    flyer_vvip_contact_name: props.cms.ticket_schedule_flyer?.vvip_contact_name || 'Panitia Ticketing & VVIP',
    flyer_vvip_note:
        props.cms.ticket_schedule_flyer?.vvip_note ||
        'Khusus tiket VVIP dapat dipesan kapan saja meskipun periode pembelian reguler belum dibuka dengan menghubungi panitia.',
});

const savingKey = ref<string | null>(null);
const savedKey = ref<string | null>(null);
let savedKeyTimer: number | null = null;

function markSaved(key: string) {
    savedKey.value = key;
    if (savedKeyTimer !== null && typeof window !== 'undefined') {
        window.clearTimeout(savedKeyTimer);
    }
    if (typeof window !== 'undefined') {
        savedKeyTimer = window.setTimeout(() => {
            if (savedKey.value === key) savedKey.value = null;
            savedKeyTimer = null;
        }, 1600);
    }
}

function postRowSave(key: string, url: string, payload: Record<string, unknown>) {
    if (savingKey.value === key) return;
    savingKey.value = key;
    if (savedKey.value === key) savedKey.value = null;
    router.post(url, payload, {
        preserveScroll: true,
        onSuccess: () => markSaved(key),
        onFinish: () => {
            if (savingKey.value === key) savingKey.value = null;
        },
    });
}

function saveEvent() {
    eventForm.post('/admin/event', {
        preserveScroll: true,
        onSuccess: () => markSaved('event'),
    });
}

const showFlyerPreview = ref(false);

function formatScheduleDatePreview(raw: string): string | null {
    if (!raw) return null;
    const d = new Date(raw);
    if (Number.isNaN(d.getTime())) return raw;
    const formatted = new Intl.DateTimeFormat('id-ID', {
        day: '2-digit',
        month: 'short',
        year: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
        hour12: false,
    }).format(d);
    return `${formatted.replace('.', ':')} WIB`;
}

function buildPreviewWaUrl(rawPhone: string, contactName: string, eventName: string): string | null {
    let digits = rawPhone.replace(/\D+/g, '');
    if (digits.length < 8) return null;
    if (digits.startsWith('0062')) digits = `62${digits.slice(4)}`;
    else if (digits.startsWith('0')) digits = `62${digits.slice(1)}`;
    else if (digits.startsWith('8')) digits = `62${digits}`;
    const msg = `Halo ${contactName || 'Panitia Ticketing & VVIP'}, saya ingin menanyakan pemesanan tiket VVIP ${eventName}.`;
    return `https://wa.me/${digits}?text=${encodeURIComponent(msg)}`;
}

const previewFlyerPayload = computed<TicketScheduleFlyerPayload>(() => {
    const shellFlyer = (page.props.publicShell as { ticket_schedule_flyer?: TicketScheduleFlyerPayload | null } | undefined)?.ticket_schedule_flyer;
    const parentStartLabel = formatScheduleDatePreview(eventForm.parent_ticket_sales_start_at) ?? shellFlyer?.parent_status?.starts_at_label ?? null;
    const parentEndLabel = formatScheduleDatePreview(eventForm.parent_ticket_sales_end_at) ?? shellFlyer?.parent_status?.ends_at_label ?? null;
    const publicStartLabel = formatScheduleDatePreview(eventForm.public_ticket_sales_start_at) ?? shellFlyer?.public_status?.starts_at_label ?? null;
    const publicEndLabel = formatScheduleDatePreview(eventForm.public_ticket_sales_end_at) ?? shellFlyer?.public_status?.ends_at_label ?? null;
    const contactName = (eventForm.flyer_vvip_contact_name || '').trim() || 'Panitia Ticketing & VVIP';

    return {
        enabled: Boolean(eventForm.flyer_enabled),
        has_upcoming: shellFlyer?.has_upcoming ?? true,
        signature: shellFlyer?.signature || 'admin-preview',
        event_id: props.event.id,
        event_name: eventForm.name || props.event.name,
        event_date_label: shellFlyer?.event_date_label || 'Sabtu, 16 Januari 2027',
        open_gate_label: shellFlyer?.open_gate_label || 'Open Gate 07.30 WIB',
        venue_name: eventForm.venue_name || props.event.venue_name || 'Graha Cakrawala UM',
        vvip_contact_name: contactName,
        vvip_whatsapp: eventForm.flyer_vvip_whatsapp,
        vvip_whatsapp_url: buildPreviewWaUrl(eventForm.flyer_vvip_whatsapp || '', contactName, eventForm.name || props.event.name),
        vvip_note:
            (eventForm.flyer_vvip_note || '').trim() ||
            'Khusus tiket VVIP dapat dipesan kapan saja meskipun periode pembelian reguler belum dibuka dengan menghubungi panitia.',
        parent_status: {
            audience: 'parent',
            audience_label: 'Wali Murid',
            is_open: props.event.parent_purchase_status?.is_open ?? false,
            reason: (props.event.parent_purchase_status?.reason as 'open' | 'closed_by_admin' | 'upcoming' | 'ended') || 'upcoming',
            starts_at: eventForm.parent_ticket_sales_start_at || shellFlyer?.parent_status?.starts_at || null,
            ends_at: eventForm.parent_ticket_sales_end_at || shellFlyer?.parent_status?.ends_at || null,
            starts_at_label: parentStartLabel,
            ends_at_label: parentEndLabel,
            message: props.event.parent_purchase_status?.message || 'Jadwal pembelian & upgrade Wali Murid SAANS.',
        },
        public_status: {
            audience: 'public',
            audience_label: 'Pengunjung Umum',
            is_open: props.event.public_purchase_status?.is_open ?? false,
            reason: (props.event.public_purchase_status?.reason as 'open' | 'closed_by_admin' | 'upcoming' | 'ended') || 'upcoming',
            starts_at: eventForm.public_ticket_sales_start_at || shellFlyer?.public_status?.starts_at || null,
            ends_at: eventForm.public_ticket_sales_end_at || shellFlyer?.public_status?.ends_at || null,
            starts_at_label: publicStartLabel,
            ends_at_label: publicEndLabel,
            message: props.event.public_purchase_status?.message || 'Jadwal pembelian & upgrade Pengunjung Umum.',
        },
    };
});

// Editable copies of tiers & upgrade rules
const WRISTBAND_COLOR_OPTIONS = [
    { value: 'emerald', label: 'Hijau Zamrud' },
    { value: 'sky', label: 'Biru Safir' },
    { value: 'violet', label: 'Merah Marun' },
    { value: 'amber', label: 'Gold (Emas)' },
];

const DEFAULT_WRISTBAND_LABELS: Record<string, string> = {
    emerald: 'Gelang Hijau Zamrud',
    sky: 'Gelang Biru Safir',
    violet: 'Gelang Merah Marun / VIP 1',
    amber: 'Gelang Gold (Emas)',
};

const DEFAULT_GATE_LABELS: Record<string, string> = {
    FESTIVAL: 'Gate Utama Timur',
    VIP2: 'Gate VIP Selatan',
    VIP1: 'Gate VIP Selatan',
    VVIP: 'Lounge VVIP Selatan',
};

function mapEditableTier(t: Props['tiers'][number]) {
    const color = t.wristband_color || 'emerald';
    return {
        ...t,
        wristband_color: color,
        wristband_label: t.wristband_label || DEFAULT_WRISTBAND_LABELS[color] || 'Gelang Peserta',
        ticket_type_label: t.ticket_type_label || (t.code === 'VVIP' ? 'Paket 2 Kursi' : 'Per Kursi'),
        open_gate_label: t.open_gate_label || '',
        gate_label: t.gate_label || DEFAULT_GATE_LABELS[t.code] || 'Gate Utama Timur',
        zone_label: t.zone_label || '',
        benefits: Array.isArray(t.benefits) && t.benefits.length > 0 ? [...t.benefits] : [''],
    };
}

const tierEdits = reactive(props.tiers.map(mapEditableTier));
const ruleEdits = reactive(props.upgradeRules.map((r) => ({ ...r })));

watch(
    () => props.tiers,
    (nextTiers) => {
        tierEdits.splice(0, tierEdits.length, ...nextTiers.map(mapEditableTier));
    },
    { deep: true },
);

function onTierWristbandColorChange(t: (typeof tierEdits)[number], nextColor: string | number | null) {
    const normalized = String(nextColor || 'emerald');
    const prevDefaults = Object.values(DEFAULT_WRISTBAND_LABELS);
    const currentText = (t.wristband_label || '').trim();
    t.wristband_color = normalized;
    if (currentText === '' || prevDefaults.includes(currentText)) {
        t.wristband_label = DEFAULT_WRISTBAND_LABELS[normalized] || 'Gelang Peserta';
    }
}

function addTierBenefit(t: (typeof tierEdits)[number]) {
    if (t.benefits.length >= 12) return;
    t.benefits.push('');
}

function removeTierBenefit(t: (typeof tierEdits)[number], index: number) {
    t.benefits.splice(index, 1);
}

function saveTier(t: (typeof tierEdits)[number]) {
    postRowSave(`tier-${t.id}`, `/admin/tiers/${t.id}`, {
        ...t,
        benefits: t.benefits.map((b) => b.trim()).filter(Boolean),
    });
}

function saveRule(r: (typeof ruleEdits)[number]) {
    postRowSave(`rule-${r.id}`, `/admin/upgrade-rules/${r.id}`, r);
}

// Hub Form
const hubForm = useForm({ code: '', name: '', zone_note: '' });
const editingHubId = ref<number | null>(null);
const hubEditForm = useForm({ code: '', name: '', zone_note: '' });
function createHub() {
    hubForm.post('/admin/hubs', {
        preserveScroll: true,
        onSuccess: () => hubForm.reset(),
    });
}
function startEditHub(h: Props['hubs'][number]) {
    editingHubId.value = h.id;
    hubEditForm.code = h.code;
    hubEditForm.name = h.name;
    hubEditForm.zone_note = h.zone_note || '';
}
function cancelEditHub() {
    editingHubId.value = null;
    hubEditForm.reset();
    hubEditForm.clearErrors();
}
function saveHubEdit(id: number) {
    hubEditForm.post(`/admin/hubs/${id}/update`, {
        preserveScroll: true,
        onSuccess: () => {
            editingHubId.value = null;
        },
    });
}
function deleteHub(h: Props['hubs'][number]) {
    if (!window.confirm(`Hapus titik Hub "${h.name}" (${h.code})? Hub yang sudah memiliki riwayat pesanan tidak dapat dihapus.`)) {
        return;
    }
    router.post(`/admin/hubs/${h.id}/delete`, {}, { preserveScroll: true });
}
function toggleHub(id: number) {
    router.post(`/admin/hubs/${id}/toggle`, {}, { preserveScroll: true });
}

// Tenant Form & Management
const tenantForm = useForm({
    name: '',
    category: 'Makanan Berat',
    booth_number: '',
    logo_path: '',
    description: '',
    operator_name: '',
    operator_email: '',
    operator_password: 'password',
});
function createTenant() {
    tenantForm.post('/admin/tenants', {
        preserveScroll: true,
        onSuccess: () => tenantForm.reset('name', 'booth_number', 'logo_path', 'description', 'operator_name', 'operator_email'),
    });
}
const pendingTenants = computed(() => (props.tenants ?? []).filter((t) => !t.is_active));
const activeTenants = computed(() => (props.tenants ?? []).filter((t) => t.is_active));
const approveBoothOverrides = reactive<Record<number, string>>({});
function extractBoothCode(boothNumber?: string | null): string {
    const m = String(boothNumber || '').match(/\b([A-Z]+-\d{2,3})\b/i);
    return m ? `Booth ${m[1].toUpperCase()}` : '';
}
function getApproveBoothValue(t: Props['tenants'][number]): string {
    if (approveBoothOverrides[t.id] !== undefined) return approveBoothOverrides[t.id];
    const code = extractBoothCode(t.booth_number);
    return code || (props.availableBooths?.[0] ? `Booth ${props.availableBooths[0].code}` : '');
}
function approveTenant(t: Props['tenants'][number]) {
    router.post(`/admin/tenants/${t.id}/approve`, { booth_number: getApproveBoothValue(t) || undefined }, { preserveScroll: true });
}
function rejectPendingTenant(t: Props['tenants'][number]) {
    if (!window.confirm(`Tolak dan hapus pendaftaran tenant ${t.name}?`)) return;
    router.post(`/admin/tenants/${t.id}/reject`, {}, { preserveScroll: true });
}
function toggleTenantOpen(tenantId: number) {
    router.post(`/admin/tenants/${tenantId}/toggle-open`, {}, { preserveScroll: true });
}
function saveTenantProfile(t: Props['tenants'][number]) {
    postRowSave(`tenant-${t.id}`, `/admin/tenants/${t.id}/update`, {
        name: t.name,
        category: t.category ?? 'Kuliner',
        booth_number: t.booth_number ?? '',
        logo_path: t.logo_path ?? '',
        description: t.description ?? '',
    });
}

// Add & Edit Menu Item per tenant
const menuForms = reactive<Record<number, { name: string; price: number; stock_qty: number | null; description: string; image_path: string }>>({});
function ensureMenuForm(tenantId: number) {
    if (!menuForms[tenantId]) {
        menuForms[tenantId] = { name: '', price: 20000, stock_qty: null, description: '', image_path: '' };
    }
    return menuForms[tenantId];
}
function createMenuItem(tenantId: number) {
    const f = ensureMenuForm(tenantId);
    router.post(`/admin/tenants/${tenantId}/menu-items`, f, {
        preserveScroll: true,
        onSuccess: () => {
            menuForms[tenantId] = { name: '', price: 20000, stock_qty: null, description: '', image_path: '' };
        },
    });
}
function saveMenuItem(m: {
    id: number;
    name: string;
    price: number;
    stock_qty: number | null;
    description?: string | null;
    image_path?: string | null;
}) {
    postRowSave(`menu-${m.id}`, `/admin/menu-items/${m.id}/update`, {
        name: m.name,
        price: m.price,
        stock_qty: m.stock_qty,
        description: m.description ?? '',
        image_path: m.image_path ?? '',
    });
}
function toggleMenuItem(menuId: number) {
    router.post(`/admin/menu-items/${menuId}/toggle`, {}, { preserveScroll: true });
}

// Runner Form
const runnerForm = useForm({
    name: '',
    email: '',
    phone: '',
    password: 'password',
    zone_note: 'Semua Area',
});
function createRunner() {
    runnerForm.post('/admin/runners', {
        preserveScroll: true,
        onSuccess: () => runnerForm.reset('name', 'email', 'phone'),
    });
}

// Family (KK) & Multi-Child Form
const familiesTab = ref<'list' | 'create' | 'import'>('list');
const editingFamilyKk = ref<string | null>(null);
const familyForm = useForm({
    family_id: null as number | null,
    kk_number: '',
    access_code: '',
    parent_name: '',
    phone: '',
    max_free_tickets: 2,
    children: [{ name: '', unit: 'PAUD', class_name: '', nis: '', birth_date: '' }] as Array<{
        name: string;
        unit: string;
        class_name: string;
        nis: string;
        birth_date: string;
    }>,
});
function addChildRow() {
    familyForm.children.push({ name: '', unit: 'SD', class_name: '', nis: '', birth_date: '' });
}
function removeChildRow(idx: number) {
    if (familyForm.children.length <= 1) {
        familyForm.children[0] = { name: '', unit: 'PAUD', class_name: '', nis: '', birth_date: '' };
        return;
    }
    familyForm.children.splice(idx, 1);
}
function resetFamilyForm() {
    editingFamilyKk.value = null;
    familyForm.reset();
    familyForm.clearErrors();
    familyForm.family_id = null;
    familyForm.access_code = '';
    familyForm.max_free_tickets = 2;
    familyForm.children = [{ name: '', unit: 'PAUD', class_name: '', nis: '', birth_date: '' }];
}
function editFamilyRow(fam: Props['families'][number]) {
    familyForm.clearErrors();
    editingFamilyKk.value = fam.kk_number;
    familyForm.family_id = fam.id;
    familyForm.kk_number = fam.kk_number;
    familyForm.access_code = fam.access_code;
    familyForm.parent_name = fam.parent_name;
    familyForm.phone = fam.phone || '';
    familyForm.max_free_tickets = fam.max_free_tickets;
    familyForm.children =
        fam.children.length > 0
            ? fam.children.map((c) => ({
                  name: c.name,
                  unit: normalizeChildUnit(c.unit),
                  class_name: c.class_name || '',
                  nis: c.nis || '',
                  birth_date: c.birth_date || '',
              }))
            : [{ name: '', unit: 'PAUD', class_name: '', nis: '', birth_date: '' }];
    familiesTab.value = 'create';
    window.scrollTo({ top: 0, behavior: 'smooth' });
}
function cancelFamilyEdit() {
    resetFamilyForm();
    familiesTab.value = 'list';
}
function createFamily() {
    familyForm.post('/admin/families', {
        preserveScroll: true,
        onSuccess: () => {
            resetFamilyForm();
            familiesTab.value = 'list';
        },
    });
}
function toggleFamilyStatus(id: number) {
    router.post(`/admin/families/${id}/toggle`, {}, { preserveScroll: true });
}
function deleteFamilyRow(fam: Props['families'][number]) {
    if (!window.confirm(`Hapus data KK ${fam.parent_name} (${fam.kk_number})?`)) return;
    router.post(`/admin/families/${fam.id}/delete`, {}, { preserveScroll: true });
}

const familyImportForm = useForm({
    file: null as File | null,
    default_unit: 'AUTO' as 'AUTO' | 'PAUD' | 'SD' | 'SMP',
    default_max_free_tickets: 2,
});
function onFamilyImportFileChange(e: Event) {
    const input = e.target as HTMLInputElement;
    familyImportForm.file = input.files?.[0] ?? null;
}
function submitFamilyImport() {
    if (!familyImportForm.file) return;
    familyImportForm.post('/admin/families/import', {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => {
            familyImportForm.reset('file');
        },
    });
}

// User Management Form & Actions
const userCreateForm = useForm({
    name: '',
    email: '',
    phone: '',
    role: 'gate_officer',
    password: 'password',
    is_active: true,
});
function submitCreateUser() {
    userCreateForm.post('/admin/users', {
        preserveScroll: true,
        onSuccess: () => userCreateForm.reset('name', 'email', 'phone'),
    });
}

const editingUser = ref<NonNullable<Props['users']>[number] | null>(null);
const userEditForm = useForm({
    name: '',
    email: '',
    phone: '',
    role: 'gate_officer',
    password: '',
    is_active: true,
});
function openEditUser(user: NonNullable<Props['users']>[number]) {
    editingUser.value = user;
    userEditForm.clearErrors();
    userEditForm.name = user.name;
    userEditForm.email = user.email;
    userEditForm.phone = user.phone || '';
    userEditForm.role = user.role;
    userEditForm.password = '';
    userEditForm.is_active = user.is_active;
}
function submitEditUser() {
    if (!editingUser.value) return;
    userEditForm.post(`/admin/users/${editingUser.value.id}/update`, {
        preserveScroll: true,
        onSuccess: () => {
            editingUser.value = null;
        },
    });
}
function toggleUserStatus(user: NonNullable<Props['users']>[number]) {
    router.post(`/admin/users/${user.id}/toggle`, {}, { preserveScroll: true });
}
function unlinkUserFamilyRow(user: NonNullable<Props['users']>[number]) {
    const info = user.linked_family_label ? ` (${user.linked_family_label})` : '';
    if (
        !window.confirm(
            `Lepas tautan Wali Murid dari akun ${user.name}${info}?\n\nAkun ini akan kembali ke status awal dan dapat memilih jenis akun / verifikasi ulang.`,
        )
    ) {
        return;
    }
    router.post(`/admin/users/${user.id}/unlink-family`, {}, { preserveScroll: true });
}
function deleteUserRow(user: NonNullable<Props['users']>[number]) {
    if (!window.confirm(`Hapus akun ${user.name} (${user.email})?`)) return;
    router.post(`/admin/users/${user.id}/delete`, {}, { preserveScroll: true });
}
function canManageUserRow(user: NonNullable<Props['users']>[number]): boolean {
    if (props.currentUserRole === 'super_admin') return true;
    return user.role !== 'super_admin';
}

// Super Admin: Login Page Demo Account Picker
const loginDemoForm = useForm({
    enabled: Boolean(props.loginDemoSettings?.enabled ?? false),
    selection_mode: (props.loginDemoSettings?.selection_mode ?? 'auto') as 'auto' | 'custom',
    demo_user_ids: [...(props.loginDemoSettings?.demo_user_ids ?? [])] as number[],
    show_parent_demo_families: Boolean(props.loginDemoSettings?.show_parent_demo_families ?? false),
    show_buyer_demo_tickets: Boolean(props.loginDemoSettings?.show_buyer_demo_tickets ?? false),
    demo_password_hint: props.loginDemoSettings?.demo_password_hint ?? 'password',
});

const demoUserSearch = ref('');

const demoEligibleUsersByRole = computed(() => {
    const q = demoUserSearch.value.trim().toLowerCase();
    const groups: Array<{
        role: string;
        title: string;
        badgeClass: string;
        totalCount: number;
        users: NonNullable<Props['users']>;
    }> = [
        {
            role: 'buyer_parent',
            title: 'Wali Murid SAANS',
            badgeClass: 'bg-emerald-500/15 text-emerald-700 dark:text-emerald-300',
            totalCount: 0,
            users: [],
        },
        {
            role: 'buyer_public',
            title: 'Pengunjung Umum',
            badgeClass: 'bg-slate-500/15 text-slate-700 dark:text-slate-300',
            totalCount: 0,
            users: [],
        },
        { role: 'tenant', title: 'Tenant F&B / Booth', badgeClass: 'bg-amber-500/15 text-amber-700', totalCount: 0, users: [] },
        { role: 'runner', title: 'Runner / Kurir Bazar', badgeClass: 'bg-sky-500/15 text-sky-700', totalCount: 0, users: [] },
        { role: 'gate_officer', title: 'Petugas Gate / Resepsionis', badgeClass: 'bg-rose-500/15 text-rose-700', totalCount: 0, users: [] },
        { role: 'hub_officer', title: 'Petugas Hub Bazar Utama', badgeClass: 'bg-teal-500/15 text-teal-700', totalCount: 0, users: [] },
        { role: 'admin', title: 'Admin Panitia (Non-SuperAdmin)', badgeClass: 'bg-violet-500/15 text-violet-700', totalCount: 0, users: [] },
    ];
    for (const u of props.users ?? []) {
        if (u.role === 'super_admin' || !u.is_active) continue;
        const groupKey = u.role === 'buyer' ? (isParentAccount(u) ? 'buyer_parent' : 'buyer_public') : u.role;
        const g = groups.find((item) => item.role === groupKey);
        if (!g) continue;
        g.totalCount++;
        if (
            !q ||
            u.name.toLowerCase().includes(q) ||
            u.email.toLowerCase().includes(q) ||
            (u.phone || '').toLowerCase().includes(q) ||
            (u.linked_family_label || '').toLowerCase().includes(q)
        ) {
            g.users.push(u);
        }
    }
    return groups.filter((g) => (q ? g.users.length > 0 : g.totalCount > 0));
});

function toggleDemoUser(userId: number) {
    const idx = loginDemoForm.demo_user_ids.indexOf(userId);
    if (idx >= 0) {
        loginDemoForm.demo_user_ids.splice(idx, 1);
    } else {
        loginDemoForm.demo_user_ids.push(userId);
    }
}

function selectAllDemoUsers() {
    loginDemoForm.demo_user_ids = (props.users ?? []).filter((u) => u.role !== 'super_admin' && u.is_active).map((u) => u.id);
}

function clearAllDemoUsers() {
    loginDemoForm.demo_user_ids = [];
}

function saveLoginDemoSettings() {
    loginDemoForm.post('/admin/login-demo-settings', {
        preserveScroll: true,
        preserveState: true,
    });
}

function updateSponsorStatus(id: number, status: string) {
    router.post(`/admin/sponsors/inquiries/${id}/status`, { status }, { preserveScroll: true });
}

// Media Upload Helper
const uploadingField = ref<string | null>(null);
async function uploadMediaFile(
    event: Event,
    folder: 'cms' | 'sponsors' | 'menus' | 'coverages' | 'tenants',
    key: string,
    onUrl: (url: string) => void,
) {
    const target = event.target as HTMLInputElement;
    const file = target.files?.[0];
    if (!file) return;
    uploadingField.value = key;
    try {
        const fd = new FormData();
        fd.append('file', file);
        fd.append('folder', folder);
        const res = await axios.post<{ url: string }>('/admin/cms/upload', fd, {
            headers: { 'Content-Type': 'multipart/form-data' },
        });
        onUrl(res.data.url);
    } finally {
        uploadingField.value = null;
        target.value = '';
    }
}

// CMS Form (promo_cards dikelola terpisah di tab info-pages agar tidak saling menimpa)
const cmsForm = useForm({
    organizer_name: props.cms.organizer_name,
    open_gate_label: props.cms.open_gate_label,
    event_date_label: props.cms.event_date_label,
    parent_dialog_title: props.cms.parent_dialog_title,
    parent_dialog_body: props.cms.parent_dialog_body,
    parent_dialog_button: props.cms.parent_dialog_button,
    rundown_items: props.cms.rundown_items.map((r) => ({ ...r, is_active: r.is_active !== false })),
    venue_guides: props.cms.venue_guides.map((g) => ({ ...g, is_active: g.is_active !== false })),
    tier_notes: { ...props.cms.tier_notes },
    bazar_eyebrow: props.cms.bazar_eyebrow,
    bazar_heading: props.cms.bazar_heading,
    bazar_subheading: props.cms.bazar_subheading,
    bazar_zones: props.cms.bazar_zones.map((z) => ({ ...z })),
    eticket_headline: props.cms.eticket_headline,
    eticket_subheadline: props.cms.eticket_subheadline,
    infobooth_headline: props.cms.infobooth_headline,
    infobooth_subheadline: props.cms.infobooth_subheadline,
    liputan_eyebrow: props.cms.liputan_eyebrow,
    liputan_headline: props.cms.liputan_headline,
    liputan_subheadline: props.cms.liputan_subheadline,
    livestream_enabled: props.cms.livestream_enabled !== false,
    livestream_title: props.cms.livestream_title,
    livestream_status: props.cms.livestream_status,
    livestream_url: props.cms.livestream_url,
    livestream_is_live: Boolean(props.cms.livestream_is_live),
    social_links_enabled: props.cms.social_links_enabled !== false,
    social_links: (props.cms.social_links || []).map((s) => ({ ...s, is_active: s.is_active !== false })),
    sponsor_hero_eyebrow: props.cms.sponsor_hero_eyebrow,
    sponsor_hero_title: props.cms.sponsor_hero_title,
    sponsor_hero_desc: props.cms.sponsor_hero_desc,
    sponsor_impacts: props.cms.sponsor_impacts.map((s) => ({ ...s })),
});

function addRundownItem() {
    cmsForm.rundown_items.push({ time: '10.00 WIB', title: 'Sesi Baru', desc: 'Deskripsi acara', is_active: true });
}
function removeRundownItem(idx: number) {
    cmsForm.rundown_items.splice(idx, 1);
}
function addBazarZone() {
    cmsForm.bazar_zones.push({ code: 'Zona Baru', title: 'Aneka Kuliner', booths: 'E-01 s/d E-04', dotClass: 'bg-[#007B69]' });
}
function removeBazarZone(idx: number) {
    cmsForm.bazar_zones.splice(idx, 1);
}
function addSocialLink() {
    cmsForm.social_links.push({ platform: 'Instagram', label: '@akunbaru', url: 'https://instagram.com/', is_active: true });
}
function removeSocialLink(idx: number) {
    cmsForm.social_links.splice(idx, 1);
}
function saveCms() {
    cmsForm.post('/admin/cms', {
        preserveScroll: true,
        onSuccess: () => markSaved('cms'),
    });
}

// Public Menu & Content Visibility Manager
const visibilityForm = useForm({
    disabled_behavior: (props.cms.public_visibility?.disabled_behavior || 'redirect_home') as 'redirect_home' | 'coming_soon',
    ticket_price_mask: (props.cms.public_visibility?.ticket_price_mask || 'auto') as 'auto' | 'always' | 'off',
    pages: {
        eticket: props.cms.public_visibility?.pages?.eticket ?? true,
        bazar: props.cms.public_visibility?.pages?.bazar ?? true,
        info_booth: props.cms.public_visibility?.pages?.info_booth ?? true,
        informasi: props.cms.public_visibility?.pages?.informasi ?? true,
        sponsor: props.cms.public_visibility?.pages?.sponsor ?? true,
        liputan: props.cms.public_visibility?.pages?.liputan ?? true,
        parent_portal: props.cms.public_visibility?.pages?.parent_portal ?? true,
    },
    home_sections: {
        countdown: props.cms.public_visibility?.home_sections?.countdown ?? true,
        ticket_lookup: props.cms.public_visibility?.home_sections?.ticket_lookup ?? true,
        parent_banner: props.cms.public_visibility?.home_sections?.parent_banner ?? true,
        info_cards: props.cms.public_visibility?.home_sections?.info_cards ?? true,
        rundown: props.cms.public_visibility?.home_sections?.rundown ?? true,
        tiers: props.cms.public_visibility?.home_sections?.tiers ?? true,
        venue_guides: props.cms.public_visibility?.home_sections?.venue_guides ?? true,
        bazar_showcase: props.cms.public_visibility?.home_sections?.bazar_showcase ?? true,
        sponsors: props.cms.public_visibility?.home_sections?.sponsors ?? true,
    },
});

const publicPageOptions = [
    {
        key: 'eticket',
        label: 'Menu & Halaman e-Ticket',
        path: '/e-ticket',
        desc: 'Navbar, bottom bar mobile, quick action dock beranda, & checkout tiket umum.',
    },
    { key: 'bazar', label: 'Menu & Halaman Bazar F&B', path: '/bazar', desc: 'Navbar, bottom bar mobile, layanan cepat, & katalog order kuliner.' },
    {
        key: 'info_booth',
        label: 'Menu Info Booth & Daftar Tenant',
        path: '/info-booth',
        desc: 'Navbar, bottom bar Booth, & formulir pendaftaran tenant bazar.',
    },
    {
        key: 'informasi',
        label: 'Halaman Info Acara & Venue',
        path: '/informasi',
        desc: 'Kartu informasi beranda & seluruh halaman detail /informasi/{slug}.',
    },
    { key: 'sponsor', label: 'Menu & Halaman Sponsor', path: '/sponsor', desc: 'Navbar, drawer mobile, layanan cepat, & pengajuan sponsor.' },
    { key: 'liputan', label: 'Menu & Halaman Liputan & Live', path: '/liputan', desc: 'Navbar, drawer mobile, galeri foto/video, & live streaming.' },
    {
        key: 'parent_portal',
        label: 'Portal Wali Murid & Kursi VVIP',
        path: '/parent/dashboard',
        desc: 'Akses klaim 2 tiket Festival gratis & pemesanan kursi VVIP setelah login.',
    },
] as const;

const homeSectionOptions = [
    { key: 'countdown', label: 'Hitung Mundur Acara (Countdown)', desc: 'Kotak / kapsul countdown menuju tanggal mulai acara di hero beranda.' },
    { key: 'ticket_lookup', label: 'Kotak Pencarian e-Ticket', desc: 'Input cari e-Ticket berdasarkan kode GLK atau No. HP di hero beranda.' },
    { key: 'parent_banner', label: 'Banner / Strip Wali Murid SAANS', desc: 'Dialog melayang desktop & strip klaim Wali Murid di beranda mobile.' },
    { key: 'info_cards', label: '3 Kartu Gambar Informasi Acara', desc: 'Kartu visual Pentas Seni, Zona VIP, dan Bazar Kuliner di bawah hero.' },
    { key: 'rundown', label: 'Timeline Rangkaian Acara (Rundown)', desc: 'Daftar jadwal sesi acara dari open gate sampai penutupan.' },
    { key: 'tiers', label: 'Daftar Kelas & Harga Kursi', desc: 'Ringkasan kelas Festival, VIP 2, VIP 1, dan Kursi VVIP di beranda.' },
    { key: 'venue_guides', label: 'Panduan Venue & Hari-H (3 Kolom)', desc: 'Informasi lokasi parkir, waktu open gate, & panduan check-in QR.' },
    {
        key: 'bazar_showcase',
        label: 'Showcase Menu & Tenant Bazar F&B',
        desc: 'Pratinjau tenant dan menu populer bazar F&B di bagian bawah beranda.',
    },
    { key: 'sponsors', label: 'Bagian Logo Sponsor & Mitra', desc: 'Logo sponsor utama dan collaboration partners di beranda.' },
] as const;

function setAllVisibility(group: 'pages' | 'home_sections', value: boolean) {
    const target = visibilityForm[group] as Record<string, boolean>;
    Object.keys(target).forEach((k) => {
        target[k] = value;
    });
}

function saveVisibility() {
    visibilityForm.post('/admin/visibility', {
        preserveScroll: true,
        onSuccess: () => markSaved('visibility'),
    });
}

watch(
    () => props.cms.public_visibility?.ticket_price_mask,
    (nextMask) => {
        if (nextMask && visibilityForm.ticket_price_mask !== nextMask) {
            visibilityForm.ticket_price_mask = nextMask;
        }
    },
);

// Notification Sounds & Custom Audio Manager
function cloneNotificationSounds(raw?: NotificationSoundsSettings): NotificationSoundsSettings {
    const base = defaultNotificationSounds();
    if (!raw) return base;
    const channels = { ...base.channels };
    (Object.keys(base.channels) as NotificationChannelKey[]).forEach((k) => {
        if (raw.channels?.[k]) {
            channels[k] = { ...base.channels[k], ...raw.channels[k] };
        }
    });
    return {
        vibrate_pattern: raw.vibrate_pattern || base.vibrate_pattern,
        library: Array.isArray(raw.library) ? raw.library.map((item) => ({ ...item })) : [],
        channels,
    };
}

const initialSounds = cloneNotificationSounds(props.cms.notification_sounds);
const notificationSoundsForm = useForm<NotificationSoundsSettings>({
    vibrate_pattern: initialSounds.vibrate_pattern,
    library: initialSounds.library,
    channels: initialSounds.channels,
});

const uploadingAudioKey = ref<string | null>(null);
const audioUploadError = ref<string | null>(null);

async function uploadNotificationAudio(event: Event, assignChannel?: NotificationChannelKey) {
    const target = event.target as HTMLInputElement;
    const file = target.files?.[0];
    if (!file) return;

    audioUploadError.value = null;
    uploadingAudioKey.value = assignChannel ?? 'library';
    try {
        const fd = new FormData();
        fd.append('file', file);
        const res = await axios.post<NotificationAudioLibraryItem>('/admin/notification-sounds/upload', fd, {
            headers: { 'Content-Type': 'multipart/form-data' },
        });
        const uploaded = res.data;
        if (!notificationSoundsForm.library.some((item) => item.url === uploaded.url)) {
            notificationSoundsForm.library.unshift(uploaded);
        }
        if (assignChannel) {
            notificationSoundsForm.channels[assignChannel].source = 'custom';
            notificationSoundsForm.channels[assignChannel].custom_url = uploaded.url;
            notificationSoundsForm.channels[assignChannel].custom_name = uploaded.name;
            notificationSoundsForm.channels[assignChannel].enabled = true;
            previewCustomAudio(uploaded.url, notificationSoundsForm.channels[assignChannel].volume);
        } else {
            previewCustomAudio(uploaded.url, 0.85);
        }
    } catch (err: unknown) {
        const axiosErr = err as { response?: { data?: { message?: string } } };
        audioUploadError.value = axiosErr.response?.data?.message || 'Gagal mengunggah audio. Pastikan format MP3/WAV/OGG/M4A maksimal 5 MB.';
    } finally {
        uploadingAudioKey.value = null;
        target.value = '';
    }
}

function selectChannelCustomAudio(channelKey: NotificationChannelKey, url: string) {
    const found = notificationSoundsForm.library.find((item) => item.url === url);
    notificationSoundsForm.channels[channelKey].custom_url = url || null;
    notificationSoundsForm.channels[channelKey].custom_name = found?.name ?? null;
    if (url) {
        notificationSoundsForm.channels[channelKey].source = 'custom';
    }
}

function removeLibraryAudio(url: string) {
    notificationSoundsForm.library = notificationSoundsForm.library.filter((item) => item.url !== url);
    (Object.keys(notificationSoundsForm.channels) as NotificationChannelKey[]).forEach((key) => {
        const ch = notificationSoundsForm.channels[key];
        if (ch.custom_url === url) {
            ch.custom_url = null;
            ch.custom_name = null;
            ch.source = 'preset';
        }
    });
}

function countAudioUsage(url: string): number {
    return (Object.keys(notificationSoundsForm.channels) as NotificationChannelKey[]).filter(
        (k) => notificationSoundsForm.channels[k].source === 'custom' && notificationSoundsForm.channels[k].custom_url === url,
    ).length;
}

function resetNotificationSoundsToDefault() {
    const defaults = defaultNotificationSounds();
    notificationSoundsForm.vibrate_pattern = defaults.vibrate_pattern;
    (Object.keys(defaults.channels) as NotificationChannelKey[]).forEach((key) => {
        notificationSoundsForm.channels[key] = { ...defaults.channels[key] };
    });
}

function saveNotificationSounds() {
    notificationSoundsForm.post('/admin/notification-sounds', {
        preserveScroll: true,
        onSuccess: () => markSaved('notification-sounds'),
    });
}

// Info Acara & Venue Pages Manager
type EditableInfoPage = {
    slug: string;
    badge: string;
    title: string;
    subtitle: string;
    detail: string;
    highlights: string[];
    widget: 'rundown' | 'tiers' | 'bazar_zones' | 'venue_guides' | 'none';
    cta_label: string;
    cta_href: string;
    secondary_cta_label: string;
    secondary_cta_href: string;
    image: string;
    is_active: boolean;
    show_on_home: boolean;
};

function mapInfoPagesFromProps(list: Props['cms']['promo_cards']): EditableInfoPage[] {
    return (list || []).map((c, idx) => ({
        slug: c.slug || `informasi-${idx + 1}`,
        badge: c.badge || 'Informasi Acara',
        title: c.title || '',
        subtitle: c.subtitle || '',
        detail: c.detail || '',
        highlights: Array.isArray(c.highlights) ? [...c.highlights] : [],
        widget: c.widget || 'venue_guides',
        cta_label: c.cta_label || '',
        cta_href: c.cta_href || '/e-ticket',
        secondary_cta_label: c.secondary_cta_label || '',
        secondary_cta_href: c.secondary_cta_href || '',
        image: c.image || '/images/galaksi/promo-festival.jpg',
        is_active: c.is_active !== false,
        show_on_home: c.show_on_home !== false,
    }));
}

const infoPagesForm = useForm<{ items: EditableInfoPage[] }>({
    items: mapInfoPagesFromProps(props.cms.promo_cards),
});
const selectedInfoPageIdx = ref(0);
const newHighlightText = ref('');

watch(
    () => props.cms.promo_cards,
    (next) => {
        infoPagesForm.items = mapInfoPagesFromProps(next);
        if (selectedInfoPageIdx.value >= infoPagesForm.items.length) {
            selectedInfoPageIdx.value = Math.max(0, infoPagesForm.items.length - 1);
        }
    },
    { deep: true },
);

const activeInfoPage = computed(() => infoPagesForm.items[selectedInfoPageIdx.value] || null);

function slugifyInfoTitle(input: string): string {
    return input
        .toLowerCase()
        .replace(/[^a-z0-9\s-]/g, '')
        .trim()
        .replace(/\s+/g, '-')
        .replace(/-+/g, '-');
}

function addInfoPage() {
    if (infoPagesForm.items.length >= 8) return;
    const idx = infoPagesForm.items.length + 1;
    infoPagesForm.items.push({
        slug: `informasi-baru-${idx}`,
        badge: 'Informasi Acara',
        title: `Informasi Baru #${idx}`,
        subtitle: 'Ringkasan singkat informasi acara atau venue.',
        detail: 'Tuliskan informasi lengkap mengenai jadwal, venue, ketentuan peserta, atau panduan pengunjung di sini.',
        highlights: ['Lokasi: Graha Cakrawala UM'],
        widget: 'venue_guides',
        cta_label: 'Buka e-Ticket',
        cta_href: '/e-ticket',
        secondary_cta_label: 'Beranda GALAKSI',
        secondary_cta_href: '/',
        image: '/images/galaksi/promo-festival.jpg?v=2',
        is_active: true,
        show_on_home: true,
    });
    selectedInfoPageIdx.value = infoPagesForm.items.length - 1;
}

function removeInfoPage(idx: number) {
    if (infoPagesForm.items.length <= 1) return;
    const title = infoPagesForm.items[idx]?.title || 'halaman ini';
    if (!window.confirm(`Hapus halaman informasi "${title}"? Jangan lupa klik Simpan Semua setelahnya.`)) return;
    infoPagesForm.items.splice(idx, 1);
    if (selectedInfoPageIdx.value >= infoPagesForm.items.length) {
        selectedInfoPageIdx.value = Math.max(0, infoPagesForm.items.length - 1);
    }
}

function moveInfoPage(idx: number, dir: -1 | 1) {
    const target = idx + dir;
    if (target < 0 || target >= infoPagesForm.items.length) return;
    const [moved] = infoPagesForm.items.splice(idx, 1);
    infoPagesForm.items.splice(target, 0, moved);
    selectedInfoPageIdx.value = target;
}

function addHighlightToActive() {
    const pageItem = activeInfoPage.value;
    const val = newHighlightText.value.trim();
    if (!pageItem || !val) return;
    pageItem.highlights.push(val);
    newHighlightText.value = '';
}

function removeHighlightFromActive(hIdx: number) {
    const pageItem = activeInfoPage.value;
    if (!pageItem) return;
    pageItem.highlights.splice(hIdx, 1);
}

function saveInfoPages() {
    infoPagesForm.post('/admin/info-pages', {
        preserveScroll: true,
        onSuccess: () => markSaved('info-pages'),
    });
}

// Sponsor Manager
const sponsorForm = useForm({
    name: '',
    tier_type: 'partner' as 'main' | 'partner',
    role_label: 'Collaboration Partner',
    image_path: '',
    website_url: '',
    sort_order: props.sponsors.length + 1,
});
const sponsorEdits = reactive(props.sponsors.map((s) => ({ ...s })));
watch(
    () => props.sponsors,
    (next) => {
        sponsorEdits.splice(0, sponsorEdits.length, ...next.map((s) => ({ ...s })));
    },
    { deep: true },
);
function createSponsor() {
    sponsorForm.post('/admin/sponsors', {
        preserveScroll: true,
        onSuccess: () => sponsorForm.reset('name', 'image_path', 'website_url'),
    });
}
function saveSponsorRow(s: (typeof sponsorEdits)[number]) {
    postRowSave(`sponsor-${s.id}`, `/admin/sponsors/${s.id}/update`, s);
}
function deleteSponsorRow(id: number, name: string) {
    if (!window.confirm(`Hapus logo sponsor "${name}"?`)) return;
    router.post(`/admin/sponsors/${id}/delete`, {}, { preserveScroll: true });
}

// Coverages / Liputan Manager
const coverageForm = useForm({
    title: '',
    media_type: 'photo' as 'photo' | 'video' | 'article',
    category: 'Pentas Seni',
    media_url: '',
    thumbnail_url: '',
    summary: '',
    published_label: 'Dokumentasi',
    is_featured: false,
    sort_order: (props.coverages?.length || 0) + 1,
});
const coverageEdits = reactive((props.coverages || []).map((c) => ({ ...c })));
watch(
    () => props.coverages,
    (next) => {
        coverageEdits.splice(0, coverageEdits.length, ...(next || []).map((c) => ({ ...c })));
    },
    { deep: true },
);
function createCoverage() {
    coverageForm.post('/admin/coverages', {
        preserveScroll: true,
        onSuccess: () => coverageForm.reset('title', 'media_url', 'thumbnail_url', 'summary', 'is_featured'),
    });
}
function saveCoverageRow(c: (typeof coverageEdits)[number]) {
    postRowSave(`coverage-${c.id}`, `/admin/coverages/${c.id}/update`, c);
}
function deleteCoverageRow(id: number, title: string) {
    if (!window.confirm(`Hapus item liputan "${title}"?`)) return;
    router.post(`/admin/coverages/${id}/delete`, {}, { preserveScroll: true });
}

// .env & Integrations Forms (Per-section independent forms)
const WINPAY_SANDBOX_URL = 'https://sandbox-snap.winpay.id';
const WINPAY_PRODUCTION_URL = 'https://snap.winpay.id';
const WINPAY_SANDBOX_PUBLIC_KEY =
    'MIGeMA0GCSqGSIb3DQEBAQUAA4GMADCBiAKBgHGK10J1oBbCD75Wy8P5rL8zzCz9lpHZ7OIHVaO4vlX0tjpKD887ldaTLl4Vdhc6I88OHscV/ijQ7OQ07IpWLAoSm7VKpuiUDt9xUx9dCHAIrH6DDNOI95z2b6jxwh81ZTC+LCDsEb5b797dmxa7Kv8kABjoNt8JR33E9p3d7uzrAgMBAAE=';

const syncEnvFile = ref(true);

const appEnvForm = useForm({
    app_name: String(props.envSettings?.app_name ?? 'GALAKSI'),
    app_url: String(props.envSettings?.app_url ?? 'https://galaksi.test'),
    app_locale: String(props.envSettings?.app_locale ?? 'id'),
    app_debug: props.envSettings?.app_debug === true || props.envSettings?.app_debug === 'true',
    sync_env_file: true,
});

const winpayEnvForm = useForm({
    payment_driver: String(props.envSettings?.payment_driver ?? 'manual_sim'),
    winpay_env: String(props.envSettings?.winpay_env ?? 'sandbox'),
    winpay_base_url: String(props.envSettings?.winpay_base_url ?? WINPAY_SANDBOX_URL),
    winpay_merchant_id: String(props.envSettings?.winpay_merchant_id ?? ''),
    winpay_partner_id: String(props.envSettings?.winpay_partner_id ?? ''),
    winpay_channel_id: String(props.envSettings?.winpay_channel_id ?? 'WEB'),
    winpay_terminal_id: String(props.envSettings?.winpay_terminal_id ?? ''),
    winpay_sub_merchant_id: String(props.envSettings?.winpay_sub_merchant_id ?? ''),
    winpay_secret_key: '',
    winpay_private_key: '',
    winpay_private_key_path: String(props.envSettings?.winpay_private_key_path ?? ''),
    winpay_public_key: String(props.envSettings?.winpay_public_key ?? ''),
    winpay_sandbox_base_url: String(props.envSettings?.winpay_sandbox_base_url ?? WINPAY_SANDBOX_URL),
    winpay_sandbox_merchant_id: String(props.envSettings?.winpay_sandbox_merchant_id ?? ''),
    winpay_sandbox_partner_id: String(props.envSettings?.winpay_sandbox_partner_id ?? ''),
    winpay_sandbox_private_key: '',
    winpay_sandbox_public_key: String(props.envSettings?.winpay_sandbox_public_key ?? ''),
    winpay_production_base_url: String(props.envSettings?.winpay_production_base_url ?? WINPAY_PRODUCTION_URL),
    winpay_production_merchant_id: String(props.envSettings?.winpay_production_merchant_id ?? ''),
    winpay_production_partner_id: String(props.envSettings?.winpay_production_partner_id ?? ''),
    winpay_production_private_key: '',
    winpay_production_public_key: String(props.envSettings?.winpay_production_public_key ?? ''),
    qris_fee_percent: Number(props.event.qris_fee_percent ?? 0.7),
    sync_env_file: true,
});

const waEnvForm = useForm({
    whatsapp_driver: String(props.envSettings?.whatsapp_driver ?? 'log'),
    fonnte_token: '',
    fonnte_endpoint: String(props.envSettings?.fonnte_endpoint ?? 'https://api.fonnte.com/send'),
    sync_env_file: true,
});

const realtimeEnvForm = useForm({
    broadcast_connection: String(props.envSettings?.broadcast_connection ?? 'reverb'),
    reverb_app_id: String(props.envSettings?.reverb_app_id ?? ''),
    reverb_app_key: String(props.envSettings?.reverb_app_key ?? ''),
    reverb_app_secret: '',
    reverb_host: String(props.envSettings?.reverb_host ?? 'localhost'),
    reverb_port: Number(props.envSettings?.reverb_port ?? 8080),
    reverb_scheme: String(props.envSettings?.reverb_scheme ?? 'http'),
    vapid_subject: String(props.envSettings?.vapid_subject ?? 'mailto:panitia@galaksi.saans.sch.id'),
    vapid_public_key: String(props.envSettings?.vapid_public_key ?? ''),
    vapid_private_key: '',
    sync_env_file: true,
});

const generatedMerchantPublicKey = ref('');
const generatingRsa = ref(false);
const copiedCallback = ref(false);
const testingWinpay = ref(false);
const switchingPaymentMode = ref(false);
const paymentModeSwitchError = ref('');

const activePaymentMode = computed<'manual_sim' | 'winpay_sandbox' | 'winpay_production'>(() => {
    if (props.paymentMode?.active_mode) return props.paymentMode.active_mode;
    if (winpayEnvForm.payment_driver === 'winpay') {
        return winpayEnvForm.winpay_env === 'production' ? 'winpay_production' : 'winpay_sandbox';
    }
    return 'manual_sim';
});

function switchActivePaymentMode(mode: 'manual_sim' | 'winpay_sandbox' | 'winpay_production') {
    if (switchingPaymentMode.value || activePaymentMode.value === mode) return;
    if (
        mode === 'winpay_production' &&
        !window.confirm('Aktifkan mode WINPAY PRODUCTION (QRIS uang asli)? Pastikan sudah uji di Sandbox dan Callback URL terdaftar di WINPAY.')
    ) {
        return;
    }

    paymentModeSwitchError.value = '';
    switchingPaymentMode.value = true;
    router.post(
        '/admin/env-settings/payment-mode',
        { mode, sync_env_file: syncEnvFile.value },
        {
            preserveScroll: true,
            onSuccess: () => {
                if (mode === 'manual_sim') {
                    winpayEnvForm.payment_driver = 'manual_sim';
                } else {
                    winpayEnvForm.payment_driver = 'winpay';
                    setWinpayEnv(mode === 'winpay_production' ? 'production' : 'sandbox');
                }
            },
            onError: (errs) => {
                paymentModeSwitchError.value = errs.payment_mode || errs.mode || 'Gagal mengganti mode pembayaran.';
            },
            onFinish: () => {
                switchingPaymentMode.value = false;
            },
        },
    );
}

const isWinpayProduction = computed(() => winpayEnvForm.winpay_env === 'production');

const activeWinpayBaseUrl = computed({
    get: () => (isWinpayProduction.value ? winpayEnvForm.winpay_production_base_url : winpayEnvForm.winpay_sandbox_base_url),
    set: (val: string) => {
        if (isWinpayProduction.value) {
            winpayEnvForm.winpay_production_base_url = val;
        } else {
            winpayEnvForm.winpay_sandbox_base_url = val;
        }
        winpayEnvForm.winpay_base_url = val;
    },
});

const activeWinpayMerchantId = computed({
    get: () => (isWinpayProduction.value ? winpayEnvForm.winpay_production_merchant_id : winpayEnvForm.winpay_sandbox_merchant_id),
    set: (val: string) => {
        if (isWinpayProduction.value) {
            winpayEnvForm.winpay_production_merchant_id = val;
        } else {
            winpayEnvForm.winpay_sandbox_merchant_id = val;
        }
        winpayEnvForm.winpay_merchant_id = val;
    },
});

const activeWinpayPartnerId = computed({
    get: () => (isWinpayProduction.value ? winpayEnvForm.winpay_production_partner_id : winpayEnvForm.winpay_sandbox_partner_id),
    set: (val: string) => {
        if (isWinpayProduction.value) {
            winpayEnvForm.winpay_production_partner_id = val;
        } else {
            winpayEnvForm.winpay_sandbox_partner_id = val;
        }
        winpayEnvForm.winpay_partner_id = val;
    },
});

const activeWinpayPrivateKey = computed({
    get: () => (isWinpayProduction.value ? winpayEnvForm.winpay_production_private_key : winpayEnvForm.winpay_sandbox_private_key),
    set: (val: string) => {
        if (isWinpayProduction.value) {
            winpayEnvForm.winpay_production_private_key = val;
        } else {
            winpayEnvForm.winpay_sandbox_private_key = val;
        }
        winpayEnvForm.winpay_private_key = val;
    },
});

const activeWinpayPublicKey = computed({
    get: () => (isWinpayProduction.value ? winpayEnvForm.winpay_production_public_key : winpayEnvForm.winpay_sandbox_public_key),
    set: (val: string) => {
        if (isWinpayProduction.value) {
            winpayEnvForm.winpay_production_public_key = val;
        } else {
            winpayEnvForm.winpay_sandbox_public_key = val;
        }
        winpayEnvForm.winpay_public_key = val;
    },
});

const activeWinpayPrivateKeyConfigured = computed(() =>
    Boolean(
        isWinpayProduction.value
            ? props.envSettings?.winpay_production_private_key_configured
            : props.envSettings?.winpay_sandbox_private_key_configured,
    ),
);

function setWinpayEnv(mode: 'sandbox' | 'production') {
    winpayEnvForm.winpay_env = mode;
    if (mode === 'production') {
        if (!winpayEnvForm.winpay_production_base_url) {
            winpayEnvForm.winpay_production_base_url = WINPAY_PRODUCTION_URL;
        }
        winpayEnvForm.winpay_base_url = winpayEnvForm.winpay_production_base_url || WINPAY_PRODUCTION_URL;
        winpayEnvForm.winpay_merchant_id = winpayEnvForm.winpay_production_merchant_id;
        winpayEnvForm.winpay_partner_id = winpayEnvForm.winpay_production_partner_id;
        winpayEnvForm.winpay_public_key = winpayEnvForm.winpay_production_public_key;
    } else {
        if (!winpayEnvForm.winpay_sandbox_base_url) {
            winpayEnvForm.winpay_sandbox_base_url = WINPAY_SANDBOX_URL;
        }
        winpayEnvForm.winpay_base_url = winpayEnvForm.winpay_sandbox_base_url || WINPAY_SANDBOX_URL;
        winpayEnvForm.winpay_merchant_id = winpayEnvForm.winpay_sandbox_merchant_id;
        winpayEnvForm.winpay_partner_id = winpayEnvForm.winpay_sandbox_partner_id;
        winpayEnvForm.winpay_public_key = winpayEnvForm.winpay_sandbox_public_key;
    }
}

function arrayBufferToPem(buffer: ArrayBuffer, label: 'PUBLIC KEY' | 'PRIVATE KEY'): string {
    const bytes = new Uint8Array(buffer);
    let binary = '';
    for (let i = 0; i < bytes.byteLength; i++) {
        binary += String.fromCharCode(bytes[i]);
    }
    const base64 = window.btoa(binary);
    const wrapped = base64.match(/.{1,64}/g)?.join('\n') || base64;
    return `-----BEGIN ${label}-----\n${wrapped}\n-----END ${label}-----`;
}

async function generateMerchantRsaKeys() {
    if (!window.crypto?.subtle) {
        window.alert('Browser Anda tidak mendukung WebCrypto API. Gunakan OpenSSL atau cryptotools.net/rsagen.');
        return;
    }
    generatingRsa.value = true;
    try {
        const pair = await window.crypto.subtle.generateKey(
            {
                name: 'RSASSA-PKCS1-v1_5',
                modulusLength: 2048,
                publicExponent: new Uint8Array([1, 0, 1]),
                hash: 'SHA-256',
            },
            true,
            ['sign', 'verify'],
        );
        const [privDer, pubDer] = await Promise.all([
            window.crypto.subtle.exportKey('pkcs8', pair.privateKey),
            window.crypto.subtle.exportKey('spki', pair.publicKey),
        ]);
        activeWinpayPrivateKey.value = arrayBufferToPem(privDer, 'PRIVATE KEY');
        generatedMerchantPublicKey.value = arrayBufferToPem(pubDer, 'PUBLIC KEY');
    } finally {
        generatingRsa.value = false;
    }
}

function copyText(text: string) {
    navigator.clipboard?.writeText(text);
    copiedCallback.value = true;
    setTimeout(() => {
        copiedCallback.value = false;
    }, 1600);
}

function saveAppEnv() {
    appEnvForm.sync_env_file = syncEnvFile.value;
    appEnvForm.post('/admin/env-settings', { preserveScroll: true });
}

function saveWinpayEnv() {
    winpayEnvForm.sync_env_file = syncEnvFile.value;
    winpayEnvForm.winpay_base_url = activeWinpayBaseUrl.value;
    winpayEnvForm.winpay_merchant_id = activeWinpayMerchantId.value;
    winpayEnvForm.winpay_partner_id = activeWinpayPartnerId.value;
    winpayEnvForm.winpay_public_key = activeWinpayPublicKey.value;
    winpayEnvForm.post('/admin/env-settings', {
        preserveScroll: true,
        onSuccess: () => {
            eventForm.qris_fee_percent = winpayEnvForm.qris_fee_percent;
            winpayEnvForm.reset('winpay_secret_key', 'winpay_private_key', 'winpay_sandbox_private_key', 'winpay_production_private_key');
        },
    });
}

const paymentChannelForm = useForm({
    ticketing_mode: (props.paymentChannelSettings?.ticketing_mode ?? 'qris_only') as 'qris_only' | 'va_only' | 'both',
    vvip_ticketing_mode: (props.paymentChannelSettings?.vvip_ticketing_mode ?? 'qris_only') as 'qris_only' | 'va_only' | 'both',
    bazar_mode: (props.paymentChannelSettings?.bazar_mode ?? 'qris_only') as 'qris_only' | 'va_only' | 'both',
    enabled_va_channels: [...(props.paymentChannelSettings?.enabled_va_channels ?? ['BRI', 'BNI', 'MANDIRI', 'BCA', 'BSI', 'PERMATA'])],
    va_fee_amount: Number(props.paymentChannelSettings?.va_fee_amount ?? 4500),
    va_fee_charged_to_buyer: Boolean(props.paymentChannelSettings?.va_fee_charged_to_buyer ?? true),
});

watch(
    () => props.paymentChannelSettings,
    (next) => {
        if (!next) return;
        paymentChannelForm.ticketing_mode = next.ticketing_mode;
        paymentChannelForm.vvip_ticketing_mode = next.vvip_ticketing_mode ?? next.ticketing_mode;
        paymentChannelForm.bazar_mode = next.bazar_mode;
        paymentChannelForm.enabled_va_channels = [...(next.enabled_va_channels || [])];
        paymentChannelForm.va_fee_amount = Number(next.va_fee_amount ?? 4500);
        paymentChannelForm.va_fee_charged_to_buyer = Boolean(next.va_fee_charged_to_buyer ?? true);
    },
);

function toggleVaChannel(code: string) {
    const idx = paymentChannelForm.enabled_va_channels.indexOf(code);
    if (idx >= 0) {
        paymentChannelForm.enabled_va_channels.splice(idx, 1);
    } else {
        paymentChannelForm.enabled_va_channels.push(code);
    }
}

function selectDefaultVaChannels() {
    paymentChannelForm.enabled_va_channels = ['BRI', 'BNI', 'MANDIRI', 'BCA', 'BSI', 'PERMATA'];
}

function selectAllVaChannels() {
    paymentChannelForm.enabled_va_channels = (props.paymentChannelSettings?.available_va_channels || []).map((c) => c.code);
}

function clearVaChannels() {
    paymentChannelForm.enabled_va_channels = [];
}

function savePaymentChannelSettings() {
    paymentChannelForm.post('/admin/env-settings/payment-channels', {
        preserveScroll: true,
        onSuccess: () => markSaved('payment-channels'),
    });
}

function testWinpayConfig() {
    testingWinpay.value = true;
    router.post(
        '/admin/env-settings/test-winpay',
        {},
        {
            preserveScroll: true,
            onFinish: () => {
                testingWinpay.value = false;
            },
        },
    );
}

function saveWaEnv() {
    waEnvForm.sync_env_file = syncEnvFile.value;
    waEnvForm.post('/admin/env-settings', {
        preserveScroll: true,
        onSuccess: () => waEnvForm.reset('fonnte_token'),
    });
}

function saveRealtimeEnv() {
    realtimeEnvForm.sync_env_file = syncEnvFile.value;
    realtimeEnvForm.post('/admin/env-settings', {
        preserveScroll: true,
        onSuccess: () => realtimeEnvForm.reset('reverb_app_secret', 'vapid_private_key'),
    });
}
const waTestForm = useForm({
    phone: '',
    message: 'Tes notifikasi WhatsApp dari Panel Admin GALAKSI 2027.',
});
function sendWaTest() {
    waTestForm.post('/admin/env-settings/test-wa', { preserveScroll: true });
}

// Isolated Payment Testing & Reimburse Lab
const currentAdminName = computed(() => (page.props as { auth?: { user?: { name?: string } } }).auth?.user?.name || 'Admin');
const paymentTestForm = useForm({
    amount: 1000,
    tester_name: (page.props as { auth?: { user?: { name?: string } } }).auth?.user?.name || 'Admin',
    notes: 'Uji Pembayaran WINPAY & Callback',
    expiry_minutes: 15,
    payment_method: 'qris' as 'qris' | 'va',
    payment_channel: props.paymentChannelSettings?.enabled_va_channels?.[0] ?? 'BRI',
});
const copiedTestVaNumber = ref(false);
function copyTestVaNumber(vaNo?: string | null) {
    if (!vaNo || typeof navigator === 'undefined') return;
    navigator.clipboard.writeText(vaNo);
    copiedTestVaNumber.value = true;
    window.setTimeout(() => {
        copiedTestVaNumber.value = false;
    }, 1800);
}
const nowTick = ref(Date.now());
let paymentTestTickTimer: number | null = null;
onMounted(() => {
    paymentTestTickTimer = window.setInterval(() => {
        nowTick.value = Date.now();
    }, 1000);
});
onBeforeUnmount(() => {
    if (paymentTestTickTimer) {
        window.clearInterval(paymentTestTickTimer);
    }
});

function isPaymentTestExpired(pt: { status: string; expires_at?: string | null } | null | undefined): boolean {
    if (!pt) return false;
    if (pt.status === 'expired') return true;
    if (pt.status !== 'pending' || !pt.expires_at) return false;
    return new Date(pt.expires_at).getTime() <= nowTick.value;
}

function formatPaymentTestCountdown(expiresAt?: string | null): string {
    if (!expiresAt) return '--:--';
    const diff = Math.max(0, new Date(expiresAt).getTime() - nowTick.value);
    const totalSecs = Math.floor(diff / 1000);
    const hours = Math.floor(totalSecs / 3600);
    const mins = Math.floor((totalSecs % 3600) / 60);
    const secs = totalSecs % 60;
    if (hours > 0) {
        return `${String(hours).padStart(2, '0')}:${String(mins).padStart(2, '0')}:${String(secs).padStart(2, '0')}`;
    }
    return `${String(mins).padStart(2, '0')}:${String(secs).padStart(2, '0')}`;
}
const selectedPaymentTestId = ref<number | null>(null);
const activePaymentTest = computed(() => {
    const list = props.paymentTests || [];
    if (selectedPaymentTestId.value !== null) {
        return list.find((t) => t.id === selectedPaymentTestId.value) ?? list[0] ?? null;
    }
    return list.find((t) => t.status === 'pending') ?? list[0] ?? null;
});
const paymentTestBusyId = ref<number | null>(null);
const paymentTestQrImgFailed = ref(false);
const paymentTestQrImgTriedProxy = ref(false);
watch(
    () => activePaymentTest.value?.id,
    () => {
        paymentTestQrImgFailed.value = false;
        paymentTestQrImgTriedProxy.value = false;
    },
);
function handlePaymentTestQrImgError() {
    if (!paymentTestQrImgTriedProxy.value && activePaymentTest.value?.payment_url) {
        paymentTestQrImgTriedProxy.value = true;
        return;
    }
    paymentTestQrImgFailed.value = true;
}
const paymentTestError = computed(() => {
    const errs = paymentTestForm.errors as Record<string, string | undefined>;
    return errs.payment_test || errs.amount || '';
});
const copiedReimburseSummary = ref(false);

function createPaymentTest() {
    paymentTestForm.post('/admin/payment-tests', {
        preserveScroll: true,
        onSuccess: () => {
            selectedPaymentTestId.value = null;
            markSaved('payment-test');
        },
    });
}

function checkPaymentTestStatus(id: number) {
    paymentTestBusyId.value = id;
    router.post(
        `/admin/payment-tests/${id}/check-status`,
        {},
        {
            preserveScroll: true,
            onFinish: () => {
                paymentTestBusyId.value = null;
            },
        },
    );
}

function simulatePaymentTestPaid(id: number) {
    paymentTestBusyId.value = id;
    router.post(
        `/admin/payment-tests/${id}/simulate-paid`,
        {},
        {
            preserveScroll: true,
            onFinish: () => {
                paymentTestBusyId.value = null;
            },
        },
    );
}

function togglePaymentTestReimburse(id: number, currentlyReimbursed: boolean) {
    const note = currentlyReimbursed ? '' : window.prompt('Catatan reimburse (opsional, mis. Transfer BCA Bendahara):', 'Sudah diganti bendahara');
    if (!currentlyReimbursed && note === null) {
        return;
    }
    paymentTestBusyId.value = id;
    router.post(
        `/admin/payment-tests/${id}/reimburse`,
        { reimbursed_note: note || '' },
        {
            preserveScroll: true,
            onFinish: () => {
                paymentTestBusyId.value = null;
            },
        },
    );
}

function cancelPaymentTest(id: number, code: string, isWinpay: boolean, isVa = false) {
    const confirmMsg = isWinpay
        ? isVa
            ? `Batalkan Virtual Account ${code} di WINPAY sekarang? Sistem akan mengirim request ke DELETE /v1.0/transfer-va/delete-va sehingga VA tidak lagi bisa dibayar.`
            : `Batalkan QRIS ${code} di WINPAY sekarang? Sistem akan mengirim request ke POST /v1.0/qr/qr-mpm-cancel sehingga QR tidak lagi bisa dibayar.`
        : `Batalkan transaksi uji bayar ${code}?`;
    if (!window.confirm(confirmMsg)) {
        return;
    }
    paymentTestBusyId.value = id;
    router.post(
        `/admin/payment-tests/${id}/cancel`,
        {},
        {
            preserveScroll: true,
            onFinish: () => {
                paymentTestBusyId.value = null;
            },
        },
    );
}

function deletePaymentTest(id: number, code: string, isWinpayPending = false, isVa = false) {
    const confirmMsg = isWinpayPending
        ? isVa
            ? `Hapus catatan uji bayar ${code}?\n\nKarena status masih Pending di WINPAY, sistem juga akan mengirim request pembatalan VA (/v1.0/transfer-va/delete-va) ke WINPAY sebelum menghapus data lokal.`
            : `Hapus catatan uji bayar ${code}?\n\nKarena status masih Pending di WINPAY, sistem juga akan mengirim request pembatalan QRIS (/v1.0/qr/qr-mpm-cancel) ke WINPAY sebelum menghapus data lokal.`
        : `Hapus catatan uji bayar ${code}?`;
    if (!window.confirm(confirmMsg)) {
        return;
    }
    paymentTestBusyId.value = id;
    router.post(
        `/admin/payment-tests/${id}/delete`,
        {},
        {
            preserveScroll: true,
            onFinish: () => {
                paymentTestBusyId.value = null;
            },
        },
    );
}

function copyReimburseSummary() {
    const list = (props.paymentTests || []).filter((t) => t.status === 'paid' && !t.reimbursed_at);
    const lines = [
        `*REKAP REIMBURSE UJI BAYAR QRIS — ${props.event.name}*`,
        `Tanggal Rekap: ${new Date().toLocaleDateString('id-ID', { dateStyle: 'long' })}`,
        '',
        ...list.map(
            (t, idx) =>
                `${idx + 1}. ${t.test_code} | ${t.tester_name} | ${formatRupiah(t.amount)} | ${t.paid_at || t.created_at || '-'}${t.notes ? ` (${t.notes})` : ''}`,
        ),
        '',
        `*Total Belum Direimburse:* ${formatRupiah(props.paymentTestSummary?.unreimbursed_total || 0)} (${list.length} transaksi)`,
    ];
    navigator.clipboard?.writeText(lines.join('\n'));
    copiedReimburseSummary.value = true;
    setTimeout(() => {
        copiedReimburseSummary.value = false;
    }, 2000);
}

// Granular Selective Data Reset (Super Admin only)
const dataResetForm = useForm({
    targets: [] as string[],
    family_units: [] as Array<'PAUD' | 'SD' | 'SMP'>,
    confirm_text: '',
});

const resetTargetLabels: Record<string, string> = {
    tickets_all: 'Seluruh Order, E-Ticket, Pembayaran Tiket & Log Check-in',
    ticket_pending: 'Order & Upgrade Pending/Kedaluwarsa Saja',
    ticket_upgrades: 'Riwayat & Tagihan Upgrade Tiket',
    vvip_seats: 'Status Kunci & Kepemilikan Kursi VVIP',
    ticket_checkins: 'Status Check-in Gate & Log Scan',
    family_links: 'Lepas Tautan Akun User ke KK Wali Murid',
    family_claimed_quota: 'Reset Kuota Klaim Tiket Gratis Wali Murid (jadi 0)',
    family_records: 'Hapus Daftar Siswa & Data KK Wali Murid',
    food_orders: 'Transaksi Bazar F&B, Batch Bayar & Komisi Runner',
    bazar_vouchers_reset: 'Pulihkan Voucher Bazar Terpakai Menjadi Aktif',
    bazar_vouchers_delete: 'Hapus Seluruh Voucher Bazar VVIP',
    menu_stock_restore: 'Pulihkan Ketersediaan & Reservasi Stok Menu Bazar',
    tenants_and_menus: 'Hapus Data Tenant, Menu & Order F&B Terkait',
    runners: 'Hapus Data Kurir / Runner Bazar',
    buyer_accounts: 'Hapus Akun Pembeli / Wali Murid (role: buyer)',
    operator_accounts: 'Hapus Akun Petugas Lapangan (Gate/Hub/Tenant/Runner)',
    sponsor_inquiries: 'Hapus Pengajuan / Inquiry Sponsor Masuk',
    sponsors: 'Hapus Daftar Logo Sponsor Resmi',
    coverages: 'Hapus Konten Liputan (Foto/Video/Artikel)',
    notification_logs: 'Hapus Riwayat Log Notifikasi WhatsApp/Email',
    payment_tests_pending: 'Hapus Uji Bayar QRIS Belum Lunas (Pending/Expired/Batal)',
    payment_tests_all: 'Hapus SELURUH Daftar Uji Pembayaran & Reimburse',
};

function hasResetTarget(key: string): boolean {
    return dataResetForm.targets.includes(key);
}

function toggleResetTarget(key: string) {
    const idx = dataResetForm.targets.indexOf(key);
    if (idx >= 0) {
        dataResetForm.targets.splice(idx, 1);
        return;
    }

    // Mutually-exclusive helpers so intent stays crystal clear
    if (key === 'tickets_all') {
        dataResetForm.targets = dataResetForm.targets.filter(
            (t) => !['ticket_pending', 'ticket_upgrades', 'vvip_seats', 'ticket_checkins'].includes(t),
        );
    } else if (['ticket_pending', 'ticket_upgrades', 'vvip_seats', 'ticket_checkins'].includes(key)) {
        dataResetForm.targets = dataResetForm.targets.filter((t) => t !== 'tickets_all');
    }

    if (key === 'bazar_vouchers_delete') {
        dataResetForm.targets = dataResetForm.targets.filter((t) => t !== 'bazar_vouchers_reset');
    } else if (key === 'bazar_vouchers_reset') {
        dataResetForm.targets = dataResetForm.targets.filter((t) => t !== 'bazar_vouchers_delete');
    }

    if (key === 'tenants_and_menus') {
        dataResetForm.targets = dataResetForm.targets.filter((t) => !['food_orders', 'menu_stock_restore'].includes(t));
    } else if (['food_orders', 'menu_stock_restore'].includes(key)) {
        dataResetForm.targets = dataResetForm.targets.filter((t) => t !== 'tenants_and_menus');
    }

    if (key === 'payment_tests_all') {
        dataResetForm.targets = dataResetForm.targets.filter((t) => t !== 'payment_tests_pending');
    } else if (key === 'payment_tests_pending') {
        dataResetForm.targets = dataResetForm.targets.filter((t) => t !== 'payment_tests_all');
    }

    dataResetForm.targets.push(key);
}

function toggleResetFamilyUnit(unit: 'PAUD' | 'SD' | 'SMP') {
    const idx = dataResetForm.family_units.indexOf(unit);
    if (idx >= 0) {
        dataResetForm.family_units.splice(idx, 1);
    } else {
        dataResetForm.family_units.push(unit);
    }
}

function clearResetSelection() {
    dataResetForm.reset('targets', 'family_units', 'confirm_text');
}

function submitSelectiveDataReset() {
    if (dataResetForm.targets.length === 0 || dataResetForm.confirm_text !== 'RESET') {
        return;
    }
    const unitInfo =
        dataResetForm.family_units.length > 0 && dataResetForm.targets.some((t) => t.startsWith('family_'))
            ? `\nUnit Wali Murid dipilih: ${dataResetForm.family_units.join(', ')}`
            : '';
    const listText = dataResetForm.targets.map((t) => `- ${resetTargetLabels[t] || t}`).join('\n');
    if (
        !window.confirm(
            `Yakin ingin menjalankan reset untuk ${dataResetForm.targets.length} item berikut?${unitInfo}\n\n${listText}\n\nTindakan ini tidak dapat dibatalkan.`,
        )
    ) {
        return;
    }

    dataResetForm.post('/admin/data-reset', {
        preserveScroll: true,
        onSuccess: () => {
            dataResetForm.reset('targets', 'confirm_text');
        },
    });
}

// Multi-Edition Event Management
const defaultNextYear = (props.event.edition_year || 2027) + 2;
const editionForm = useForm({
    edition_year: defaultNextYear,
    edition_label: `Edisi ${defaultNextYear}`,
    name: `GALAKSI ${defaultNextYear}`,
    tagline: props.event.tagline || 'Gelaran Aktualisasi Talenta, Seni, dan Prestasi',
    venue_name: props.event.venue_name || 'Graha Cakrawala, Universitas Negeri Malang',
    venue_address: props.event.venue_address || '',
    start_at: `${defaultNextYear}-01-16T07:00`,
    end_at: `${defaultNextYear}-01-16T17:00`,
    copy_tiers_and_rules: true,
    copy_hubs_and_tenants: true,
    copy_cms_and_sponsors: true,
    activate_now: false,
});
function createEdition() {
    editionForm.post('/admin/editions', {
        preserveScroll: true,
    });
}
type EditionItem = NonNullable<Props['editions']>[number];
const editingEdition = ref<EditionItem | null>(null);
const editEditionForm = useForm({
    edition_year: 2027,
    edition_label: '',
    name: '',
    tagline: '',
    venue_name: '',
    venue_address: '',
    start_at: '',
    end_at: '',
});
function openEditEditionModal(ed: EditionItem) {
    editEditionForm.clearErrors();
    editEditionForm.edition_year = ed.edition_year;
    editEditionForm.edition_label = ed.edition_label || `Edisi ${ed.edition_year}`;
    editEditionForm.name = ed.name || '';
    editEditionForm.tagline = ed.tagline || '';
    editEditionForm.venue_name = ed.venue_name || '';
    editEditionForm.venue_address = ed.venue_address || '';
    editEditionForm.start_at = ed.start_at_input || '';
    editEditionForm.end_at = ed.end_at_input || '';
    editingEdition.value = ed;
}
function saveEditedEdition() {
    if (!editingEdition.value) return;
    editEditionForm.post(`/admin/editions/${editingEdition.value.id}/update`, {
        preserveScroll: true,
        onSuccess: () => {
            editingEdition.value = null;
        },
    });
}
function deleteEdition(ed: EditionItem) {
    if (ed.is_active) {
        window.alert('Edisi yang sedang aktif tidak dapat dihapus. Aktifkan edisi lain terlebih dahulu.');
        return;
    }
    const hasData = ed.families_count > 0 || ed.tickets_count > 0 || ed.food_orders_count > 0;
    const warning = hasData
        ? `\n\nPERHATIAN — Edisi ini memiliki arsip data:\n• Data KK: ${ed.families_count}\n• Tiket: ${ed.tickets_count}\n• Pesanan Bazar: ${ed.food_orders_count}\nSemua data di edisi ini akan ikut terhapus permanen.`
        : '\n\nSemua template tier, kursi, tenant, & pengaturan CMS di edisi ini akan dihapus permanen.';
    if (!window.confirm(`Hapus edisi "${ed.name}" (${ed.edition_label}) secara permanen?${warning}`)) {
        return;
    }
    router.post(`/admin/editions/${ed.id}/delete`, {}, { preserveScroll: true });
}
function activateEdition(ed: EditionItem) {
    if (
        !window.confirm(
            `Aktifkan edisi "${ed.name}" (${ed.edition_label}) sebagai edisi utama saat ini?\n\nData siswa, tiket, bazar, & pengaturan tahun lain tetap tersimpan rapi di arsip.`,
        )
    ) {
        return;
    }
    router.post(`/admin/editions/${ed.id}/activate`, {}, { preserveScroll: true });
}
const { roleTheme } = useRoleTheme();
</script>

<template>
    <Head :title="`${activeSectionLabel} — Admin Panel GALAKSI`" />

    <AppLayout
        :breadcrumbs="[
            { title: 'Admin Panel', href: '/admin' },
            { title: activeSectionLabel, href: `/admin?tab=${activeSection}` },
        ]"
    >
        <div class="w-full space-y-4 p-3.5 sm:space-y-5 sm:p-6">
            <!-- Mobile Android Admin Section Hero Banner (< md) -->
            <div :class="['rounded-3xl bg-gradient-to-br p-4 text-white shadow-md md:hidden', roleTheme.heroGradient]">
                <div class="flex items-start justify-between gap-2.5">
                    <div class="min-w-0">
                        <div class="flex flex-wrap items-center gap-2">
                            <span :class="['text-[10px] font-extrabold uppercase tracking-[0.16em]', roleTheme.heroAccentTextClass]">
                                {{ roleTheme.badgeLabel }} · GALAKSI {{ props.event.edition_year || 2027 }}
                            </span>
                        </div>
                        <h1 class="mt-0.5 truncate text-lg font-black tracking-tight">
                            {{ activeSectionLabel }}
                        </h1>
                        <p v-if="activeSectionDesc" :class="['mt-0.5 line-clamp-2 text-[11px] leading-relaxed', roleTheme.heroSubtextClass]">
                            {{ activeSectionDesc }}
                        </p>
                    </div>
                    <button
                        type="button"
                        @click="refreshAdminSection"
                        :disabled="isRefreshingSection"
                        aria-label="Muat ulang data admin"
                        class="flex h-9 w-9 shrink-0 cursor-pointer items-center justify-center rounded-2xl bg-white/15 text-white transition active:scale-90 disabled:opacity-50"
                    >
                        <RefreshCw :class="['h-4 w-4', isRefreshingSection ? 'animate-spin' : '']" />
                    </button>
                </div>

                <div
                    v-if="['info-pages', 'coverages', 'bazar', 'sponsors', 'eticket', 'ticket-sales', 'editions'].includes(activeSection)"
                    class="mt-3 flex flex-wrap items-center gap-2"
                >
                    <template v-if="activeSection === 'editions'">
                        <span
                            class="inline-flex items-center gap-1 rounded-full bg-emerald-500/25 px-3 py-1 text-[10px] font-black text-emerald-50 ring-1 ring-emerald-300/40"
                        >
                            <Check class="h-3 w-3" /> AKTIF DI PUBLIK
                        </span>
                        <span class="text-[11px] font-semibold text-emerald-100/90">
                            {{ props.event.name }} · Kode <code class="font-mono font-bold text-[#F2C24E]">{{ props.event.code }}</code>
                        </span>
                    </template>
                    <Link
                        v-else-if="activeSection === 'info-pages'"
                        href="/informasi"
                        class="inline-flex items-center rounded-full bg-white/15 px-3.5 py-1.5 text-[11px] font-extrabold text-[#F2C24E] ring-1 ring-white/20 active:scale-95"
                    >
                        Lihat Halaman /informasi →
                    </Link>
                    <Link
                        v-else-if="activeSection === 'coverages'"
                        href="/liputan"
                        class="inline-flex items-center rounded-full bg-white/15 px-3.5 py-1.5 text-[11px] font-extrabold text-[#F2C24E] ring-1 ring-white/20 active:scale-95"
                    >
                        Lihat Halaman /liputan →
                    </Link>
                    <Link
                        v-else-if="activeSection === 'bazar'"
                        href="/info-booth"
                        class="inline-flex items-center rounded-full bg-white/15 px-3.5 py-1.5 text-[11px] font-extrabold text-[#F2C24E] ring-1 ring-white/20 active:scale-95"
                    >
                        Lihat Denah Info Booth →
                    </Link>
                    <Link
                        v-else-if="activeSection === 'sponsors'"
                        href="/sponsor"
                        class="inline-flex items-center rounded-full bg-white/15 px-3.5 py-1.5 text-[11px] font-extrabold text-[#F2C24E] ring-1 ring-white/20 active:scale-95"
                    >
                        Lihat Halaman /sponsor →
                    </Link>
                    <Link
                        v-else-if="activeSection === 'eticket' || activeSection === 'ticket-sales'"
                        href="/e-ticket"
                        class="inline-flex items-center rounded-full bg-white/15 px-3.5 py-1.5 text-[11px] font-extrabold text-[#F2C24E] ring-1 ring-white/20 active:scale-95"
                    >
                        Lihat Halaman /e-ticket →
                    </Link>
                </div>
            </div>

            <!-- Desktop Section Header Banner (>= md) -->
            <div
                :class="[
                    'shadow-2xs hidden flex-wrap items-center justify-between gap-3 rounded-2xl border border-slate-200/80 bg-card px-5 py-4 dark:border-border md:flex',
                    roleTheme.desktopBorderAccentClass,
                ]"
            >
                <div>
                    <div class="flex items-center gap-2">
                        <span :class="['text-[10px] font-extrabold uppercase tracking-[0.16em]', roleTheme.desktopEyebrowClass]">
                            {{ roleTheme.badgeLabel }} · GALAKSI {{ props.event.edition_year || 2027 }}
                        </span>
                    </div>
                    <h1 class="mt-0.5 text-lg font-black tracking-tight text-foreground sm:text-xl">
                        {{ activeSectionLabel }}
                    </h1>
                    <p v-if="activeSectionDesc" class="mt-0.5 text-xs text-muted-foreground">
                        {{ activeSectionDesc }}
                    </p>
                    <div v-if="activeSection === 'editions'" class="mt-2 flex flex-wrap items-center gap-1.5 text-xs text-muted-foreground">
                        <span class="font-bold text-foreground">{{ props.event.name }}</span>
                        <span>·</span>
                        <span
                            >Kode <code class="font-mono font-bold text-foreground">{{ props.event.code }}</code></span
                        >
                        <template v-if="props.event.venue_name">
                            <span>·</span>
                            <span>{{ props.event.venue_name }}</span>
                        </template>
                    </div>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    <span
                        v-if="activeSection === 'editions'"
                        class="inline-flex items-center gap-1.5 rounded-full bg-emerald-600 px-3.5 py-1.5 text-[11px] font-black text-white shadow-sm"
                    >
                        <Check class="h-3.5 w-3.5" /> AKTIF DI PUBLIK
                    </span>
                    <button
                        type="button"
                        @click="refreshAdminSection"
                        :disabled="isRefreshingSection"
                        class="inline-flex cursor-pointer items-center gap-1.5 rounded-full border bg-background px-3.5 py-1.5 text-[11px] font-bold text-foreground transition hover:border-primary hover:text-primary disabled:opacity-50"
                    >
                        <RefreshCw :class="['h-3 w-3', isRefreshingSection ? 'animate-spin' : '']" />
                        <span>Muat Ulang</span>
                    </button>
                    <Link
                        v-if="activeSection === 'info-pages'"
                        href="/informasi"
                        class="rounded-full bg-secondary px-3.5 py-1.5 text-[11px] font-bold text-secondary-foreground hover:bg-primary hover:text-primary-foreground"
                    >
                        Lihat Halaman /informasi →
                    </Link>
                    <Link
                        v-else-if="activeSection === 'coverages'"
                        href="/liputan"
                        class="rounded-full bg-secondary px-3.5 py-1.5 text-[11px] font-bold text-secondary-foreground hover:bg-primary hover:text-primary-foreground"
                    >
                        Lihat Halaman /liputan →
                    </Link>
                    <Link
                        v-else-if="activeSection === 'bazar'"
                        href="/info-booth"
                        class="rounded-full bg-secondary px-3.5 py-1.5 text-[11px] font-bold text-secondary-foreground hover:bg-primary hover:text-primary-foreground"
                    >
                        Lihat Denah Info Booth →
                    </Link>
                    <Link
                        v-else-if="activeSection === 'sponsors'"
                        href="/sponsor"
                        class="rounded-full bg-secondary px-3.5 py-1.5 text-[11px] font-bold text-secondary-foreground hover:bg-primary hover:text-primary-foreground"
                    >
                        Lihat Halaman /sponsor →
                    </Link>
                    <Link
                        v-else-if="activeSection === 'eticket' || activeSection === 'ticket-sales'"
                        href="/e-ticket"
                        class="rounded-full bg-secondary px-3.5 py-1.5 text-[11px] font-bold text-secondary-foreground hover:bg-primary hover:text-primary-foreground"
                    >
                        Lihat Halaman /e-ticket →
                    </Link>
                </div>
            </div>

            <!-- Mobile Horizontal Quick-Switch Strip -->
            <div class="no-scrollbar -mx-3.5 flex gap-1.5 overflow-x-auto px-3.5 pb-0.5 md:hidden">
                <Link
                    v-for="sec in mobileAdminSections"
                    :key="sec.id"
                    :href="sec.href"
                    :class="[
                        'shrink-0 rounded-full px-3.5 py-1.5 text-[11px] font-extrabold transition active:scale-95',
                        activeSection === sec.id
                            ? 'shadow-xs bg-primary text-primary-foreground'
                            : 'border border-slate-200/80 bg-card text-muted-foreground dark:border-border',
                    ]"
                >
                    {{ sec.label }}
                </Link>
            </div>

            <!-- SECTION 1: OVERVIEW & LIVE ORDER BOARD -->
            <div v-if="activeSection === 'overview'" class="space-y-5">
                <div class="grid grid-cols-2 gap-3 lg:grid-cols-6">
                    <div class="shadow-xs rounded-2xl border bg-card p-4">
                        <div class="flex items-center gap-1.5 text-[11px] font-semibold text-muted-foreground">
                            <Ticket class="h-3.5 w-3.5" /> Tiket Terisi
                        </div>
                        <div class="mt-1 text-xl font-black">{{ stats.tickets_sold }}</div>
                        <div class="text-[10px] text-muted-foreground">Check-in: {{ stats.tickets_checked_in }}</div>
                    </div>
                    <div class="shadow-xs rounded-2xl border bg-card p-4">
                        <div class="flex items-center gap-1.5 text-[11px] font-semibold text-muted-foreground">
                            <Crown class="h-3.5 w-3.5 text-amber-500" /> Pemasukan VVIP
                        </div>
                        <div class="mt-1 text-base font-black text-amber-600 dark:text-amber-300">{{ formatRupiah(stats.vvip_donation_total) }}</div>
                    </div>
                    <div class="shadow-xs rounded-2xl border bg-card p-4">
                        <div class="text-[11px] font-semibold text-muted-foreground">Total Tiket + Upgrade</div>
                        <div class="mt-1 text-base font-black text-primary">{{ formatRupiah(stats.ticket_revenue) }}</div>
                    </div>
                    <div class="shadow-xs rounded-2xl border bg-card p-4">
                        <div class="flex items-center gap-1.5 text-[11px] font-semibold text-muted-foreground">
                            <UtensilsCrossed class="h-3.5 w-3.5" /> Order F&amp;B Aktif
                        </div>
                        <div class="mt-1 text-xl font-black text-cyan-600 dark:text-cyan-400">{{ stats.fb_orders_active }}</div>
                    </div>
                    <div class="shadow-xs rounded-2xl border bg-card p-4">
                        <div class="text-[11px] font-semibold text-muted-foreground">Omzet Kotor F&amp;B</div>
                        <div class="mt-1 text-base font-black">{{ formatRupiah(stats.fb_gross) }}</div>
                    </div>
                    <div class="shadow-xs rounded-2xl border bg-card p-4">
                        <div class="text-[11px] font-semibold text-muted-foreground">Komisi Panitia ({{ event.fb_commission_percent }}%)</div>
                        <div class="mt-1 text-base font-black text-emerald-600 dark:text-emerald-400">{{ formatRupiah(stats.fb_commission) }}</div>
                    </div>
                </div>

                <div class="shadow-2xs rounded-3xl border border-slate-200/80 bg-card p-4 dark:border-border sm:rounded-2xl sm:p-5">
                    <div class="mb-3 flex flex-col gap-1 sm:flex-row sm:items-center sm:justify-between">
                        <h2 class="text-sm font-black">Monitor Live Order Bazar F&amp;B</h2>
                        <span class="text-[11px] text-muted-foreground">Tanda peringatan muncul jika order menunggu &gt; 5 menit</span>
                    </div>

                    <!-- Mobile Cards (< md) -->
                    <div class="space-y-2.5 md:hidden">
                        <div
                            v-for="o in liveFoodOrders"
                            :key="`mob-${o.id}`"
                            class="space-y-2 rounded-2xl border border-slate-200/80 bg-muted/20 p-3.5 text-xs dark:border-border"
                        >
                            <div class="flex items-start justify-between gap-2">
                                <div>
                                    <div class="font-mono font-extrabold text-foreground">{{ o.order_number }}</div>
                                    <div class="text-[10px] text-muted-foreground">{{ o.paid_at }} • {{ o.items_count }} item</div>
                                </div>
                                <span
                                    :class="[
                                        'inline-flex shrink-0 items-center gap-1 rounded-full px-2.5 py-0.5 text-[10px] font-bold',
                                        o.is_delayed ? 'bg-rose-500/20 text-rose-500' : 'bg-primary/10 text-primary',
                                    ]"
                                >
                                    <AlertTriangle v-if="o.is_delayed" class="h-3 w-3" />
                                    {{ o.status_label }}
                                </span>
                            </div>
                            <div class="grid grid-cols-2 gap-1.5 border-t pt-2 text-[11px]">
                                <div>
                                    <span class="block text-[10px] text-muted-foreground">Tenant &amp; Hub</span>
                                    <span class="font-bold">{{ o.tenant_name }}</span> → {{ o.hub_name }}
                                </div>
                                <div class="text-right">
                                    <span class="block text-[10px] text-muted-foreground">Nominal</span>
                                    <span class="font-black text-primary">{{ formatRupiah(o.subtotal_amount) }}</span>
                                </div>
                                <div>
                                    <span class="text-muted-foreground">Pemesan:</span> <span class="font-semibold">{{ o.buyer_name }}</span>
                                </div>
                                <div class="text-right">
                                    <span class="text-muted-foreground">Runner:</span> <span class="font-semibold">{{ o.runner_name || '-' }}</span>
                                </div>
                            </div>
                        </div>
                        <div v-if="liveFoodOrders.length === 0" class="py-6 text-center text-xs text-muted-foreground">
                            Belum ada transaksi F&amp;B masuk.
                        </div>
                    </div>

                    <!-- Desktop Table (>= md) -->
                    <div class="table-scrollbar hidden max-h-[62vh] overflow-auto rounded-xl border border-slate-200/80 dark:border-border md:block">
                        <table class="w-full text-left text-xs">
                            <thead class="sticky top-0 z-10 border-b bg-slate-50 dark:bg-slate-900">
                                <tr class="text-[11px] uppercase text-muted-foreground">
                                    <th class="w-12 py-2.5 pl-3 pr-2">No</th>
                                    <th class="py-2.5 pr-3">Order</th>
                                    <th class="py-2.5 pr-3">Tenant</th>
                                    <th class="py-2.5 pr-3">Hub Tujuan</th>
                                    <th class="py-2.5 pr-3">Pemesan</th>
                                    <th class="py-2.5 pr-3">Runner</th>
                                    <th class="py-2.5 pr-3">Nominal</th>
                                    <th class="py-2.5 pr-3">Status</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y">
                                <tr v-for="(o, idx) in liveFoodOrders" :key="o.id" class="hover:bg-muted/25">
                                    <td class="py-2.5 pl-3 pr-2 font-mono text-[11px] tabular-nums text-muted-foreground">{{ idx + 1 }}</td>
                                    <td class="py-2.5 pr-3 font-mono font-bold">
                                        {{ o.order_number }}
                                        <span class="block text-[10px] font-normal text-muted-foreground"
                                            >{{ o.paid_at }} • {{ o.items_count }} item</span
                                        >
                                    </td>
                                    <td class="py-2.5 pr-3 font-semibold">{{ o.tenant_name }}</td>
                                    <td class="py-2.5 pr-3">{{ o.hub_name }}</td>
                                    <td class="py-2.5 pr-3">{{ o.buyer_name }}</td>
                                    <td class="py-2.5 pr-3">{{ o.runner_name || '-' }}</td>
                                    <td class="py-2.5 pr-3 font-bold">{{ formatRupiah(o.subtotal_amount) }}</td>
                                    <td class="py-2.5">
                                        <span
                                            :class="[
                                                'inline-flex items-center gap-1 rounded-full px-2.5 py-0.5 text-[10px] font-bold',
                                                o.is_delayed ? 'bg-rose-500/20 text-rose-500' : 'bg-primary/10 text-primary',
                                            ]"
                                        >
                                            <AlertTriangle v-if="o.is_delayed" class="h-3 w-3" />
                                            {{ o.status_label }}
                                        </span>
                                    </td>
                                </tr>
                                <tr v-if="liveFoodOrders.length === 0">
                                    <td colspan="8" class="py-6 text-center text-muted-foreground">Belum ada transaksi F&amp;B masuk.</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <!-- SECTION 1B: SISA KURSI PER KELAS & TRANSAKSI TIKET -->
            <div v-else-if="activeSection === 'ticket-sales'" class="space-y-6">
                <!-- Sisa Kursi per Kelas Tiket -->
                <div class="shadow-xs space-y-3 rounded-2xl border bg-card p-5">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div>
                            <h2 class="text-sm font-black">Sisa Kursi &amp; Ketersediaan Masing-Masing Kelas Tiket</h2>
                            <p class="text-[11px] text-muted-foreground">
                                Total kuota, terjual lunas, di-hold checkout, check-in gate, dan sisa kursi siap beli.
                            </p>
                        </div>
                        <div class="flex flex-wrap items-center gap-2">
                            <button
                                type="button"
                                @click="openManualTicketModal()"
                                class="inline-flex cursor-pointer items-center gap-1.5 rounded-xl bg-primary px-3.5 py-2 text-xs font-black text-primary-foreground shadow-sm transition hover:bg-primary/90 active:scale-95"
                            >
                                <Plus class="h-3.5 w-3.5" />
                                <span>Input Tiket Manual</span>
                            </button>
                            <span class="rounded-full bg-primary/10 px-3 py-1.5 text-xs font-bold text-primary">
                                Total Pemasukan Tiket + Upgrade: {{ formatRupiah(stats.ticket_revenue) }}
                            </span>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4">
                        <div v-for="t in tiers" :key="t.id" class="space-y-2 rounded-xl border bg-muted/20 p-4">
                            <div class="flex items-center justify-between">
                                <span class="text-xs font-black">{{ t.name }}</span>
                                <span class="rounded-full bg-background px-2 py-0.5 font-mono text-[10px] font-bold text-muted-foreground">{{
                                    t.code
                                }}</span>
                            </div>
                            <div class="flex items-baseline justify-between">
                                <div>
                                    <div class="text-[10px] font-semibold uppercase text-muted-foreground">Sisa Kursi</div>
                                    <div class="text-2xl font-black text-primary">{{ t.available_quota }}</div>
                                </div>
                                <div class="text-right text-[11px] text-muted-foreground">
                                    <div>
                                        Kuota: <strong class="text-foreground">{{ t.quota }}</strong>
                                    </div>
                                    <div>
                                        Terjual: <strong class="text-emerald-600">{{ t.sold_count }}</strong> · Hold:
                                        <strong class="text-amber-600">{{ t.reserved_count }}</strong>
                                    </div>
                                    <div>
                                        Check-in: <strong class="text-foreground">{{ t.checked_in_count }}</strong>
                                    </div>
                                </div>
                            </div>
                            <div class="h-1.5 w-full overflow-hidden rounded-full bg-muted">
                                <div
                                    class="h-full rounded-full bg-primary transition-all"
                                    :style="{
                                        width: `${Math.min(100, t.quota > 0 ? Math.round(((t.sold_count + t.reserved_count) / t.quota) * 100) : 0)}%`,
                                    }"
                                />
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Transaksi Tiket, Daftar e-Ticket, Upgrade & Denah VVIP -->
                <div class="shadow-2xs space-y-4 rounded-3xl border border-slate-200/80 bg-card p-4 dark:border-border sm:rounded-2xl sm:p-5">
                    <div class="flex flex-col justify-between gap-3 lg:flex-row lg:items-center">
                        <div class="grid grid-cols-2 gap-1.5 sm:flex sm:flex-wrap">
                            <button
                                v-for="sub in [
                                    { id: 'orders', label: `Order (${activeOrdersTabLabel})` },
                                    { id: 'tickets', label: `e-Ticket (${activeTicketsTabLabel})` },
                                    { id: 'upgrades', label: `Upgrade (${ticketUpgrades.length})` },
                                    { id: 'vvip', label: `Kursi VVIP (${vvipSeatStats.available}/${vvipSeats.length})` },
                                ] as const"
                                :key="sub.id"
                                type="button"
                                @click="ticketSalesTab = sub.id"
                                :class="[
                                    'cursor-pointer rounded-xl px-3 py-2 text-[11px] font-extrabold transition sm:px-3.5 sm:text-xs',
                                    ticketSalesTab === sub.id
                                        ? 'bg-primary text-primary-foreground'
                                        : 'bg-muted text-muted-foreground hover:text-foreground',
                                ]"
                            >
                                {{ sub.label }}
                            </button>
                        </div>

                        <div v-if="ticketSalesTab !== 'vvip'" class="flex w-full flex-col gap-2 sm:w-auto sm:flex-row sm:items-center">
                            <div v-if="ticketSalesTab === 'orders'" class="w-full sm:w-48">
                                <FloatingSelect
                                    v-model="ticketStatusFilter"
                                    compact
                                    theme="admin"
                                    :options="[
                                        { value: 'paid', label: 'Aktif / Lunas (Paid)' },
                                        { value: 'manual', label: 'Input Manual Admin' },
                                        { value: 'pending_payment', label: 'Menunggu Bayar' },
                                        { value: 'expired', label: 'Kedaluwarsa' },
                                        { value: 'cancelled', label: 'Dibatalkan (Cancelled)' },
                                        { value: 'all', label: 'Semua Status' },
                                    ]"
                                />
                            </div>
                            <div v-else-if="ticketSalesTab === 'tickets'" class="w-full sm:w-52">
                                <FloatingSelect
                                    v-model="issuedTicketStatusFilter"
                                    compact
                                    theme="admin"
                                    :options="[
                                        { value: 'active_only', label: 'Tiket Aktif & Check-in' },
                                        { value: 'active', label: 'Aktif (Belum Check-in)' },
                                        { value: 'checked_in', label: 'Sudah Check-in' },
                                        { value: 'manual', label: 'Input Manual Admin' },
                                        { value: 'pending_payment', label: 'Menunggu Bayar' },
                                        { value: 'cancelled', label: 'Dibatalkan (Cancelled)' },
                                        { value: 'all', label: 'Semua Status' },
                                    ]"
                                />
                            </div>
                            <div class="relative w-full sm:w-64">
                                <Search class="pointer-events-none absolute left-3 top-2.5 h-3.5 w-3.5 text-muted-foreground" />
                                <input
                                    v-model="ticketSearch"
                                    type="text"
                                    placeholder="Cari order / kode GLK / nama / HP..."
                                    class="h-9 w-full rounded-xl border bg-background pl-8 pr-3 text-xs"
                                />
                            </div>
                        </div>
                    </div>

                    <!-- Sub 1: Transaksi Order Tiket -->
                    <template v-if="ticketSalesTab === 'orders'">
                        <div class="space-y-2.5 md:hidden">
                            <div
                                v-for="o in filteredTicketOrders"
                                :key="`mob-ord-${o.id}`"
                                class="space-y-2 rounded-2xl border border-slate-200/80 bg-muted/20 p-3.5 text-xs dark:border-border"
                            >
                                <div class="flex items-start justify-between gap-2">
                                    <div>
                                        <div class="flex items-center gap-1.5">
                                            <span class="font-mono font-bold">{{ o.order_number }}</span>
                                            <span
                                                v-if="o.channel === 'manual'"
                                                class="rounded bg-indigo-500/15 px-1.5 py-0.5 text-[9px] font-extrabold text-indigo-700 dark:text-indigo-300"
                                            >
                                                Manual
                                            </span>
                                        </div>
                                        <div class="text-[10px] text-muted-foreground">{{ o.created_at }} · {{ channelLabel(o.channel) }}</div>
                                    </div>
                                    <span
                                        :class="[
                                            'shrink-0 rounded-full px-2.5 py-0.5 text-[10px] font-bold uppercase',
                                            o.status === 'paid'
                                                ? 'bg-emerald-500/15 text-emerald-700'
                                                : o.status === 'pending_payment'
                                                  ? 'bg-amber-500/15 text-amber-700'
                                                  : 'bg-muted text-muted-foreground',
                                        ]"
                                    >
                                        {{ o.status === 'paid' ? 'Lunas' : o.status === 'pending_payment' ? 'Pending' : o.status }}
                                    </span>
                                </div>
                                <div class="border-t pt-2">
                                    <div class="font-bold">{{ o.buyer_name }} · {{ o.buyer_phone }}</div>
                                    <div v-if="o.kk_number" class="font-mono text-[10px] text-amber-600">KK: {{ o.kk_number }}</div>
                                    <div class="mt-1 text-[11px] font-semibold">{{ o.tier_summary }}</div>
                                    <div v-if="o.seat_codes.length > 0" class="text-[10px] font-bold text-amber-600">
                                        Kursi: {{ o.seat_codes.join(', ') }}
                                    </div>
                                    <div v-if="o.tickets && o.tickets.length > 0" class="mt-1.5 flex flex-wrap gap-1.5">
                                        <span
                                            v-for="tk in o.tickets"
                                            :key="`mob-otk-${tk.id}`"
                                            class="inline-flex items-center gap-1 rounded-lg border bg-background px-2 py-0.5 text-[10px]"
                                        >
                                            <span class="font-mono font-bold text-primary">{{ tk.ticket_code }}</span>
                                            <span
                                                :class="[
                                                    'py-0.2 rounded px-1 font-bold uppercase',
                                                    tk.status === 'checked_in'
                                                        ? 'bg-emerald-500/15 text-emerald-700'
                                                        : tk.status === 'active'
                                                          ? 'bg-sky-500/15 text-sky-700'
                                                          : tk.status === 'cancelled'
                                                            ? 'bg-rose-500/10 text-rose-600'
                                                            : 'bg-amber-500/15 text-amber-700',
                                                ]"
                                            >
                                                {{
                                                    tk.status === 'checked_in'
                                                        ? 'Check-in'
                                                        : tk.status === 'active'
                                                          ? 'Aktif'
                                                          : tk.status === 'cancelled'
                                                            ? 'Batal'
                                                            : 'Pending'
                                                }}
                                            </span>
                                        </span>
                                    </div>
                                </div>
                                <div class="flex flex-wrap items-center justify-between gap-2 border-t pt-2 text-[11px]">
                                    <div class="flex items-center gap-2">
                                        <a
                                            v-if="o.payment_code"
                                            :href="`/payments/${o.payment_code}`"
                                            target="_blank"
                                            class="font-mono font-bold text-primary hover:underline"
                                        >
                                            {{ o.payment_code }} ↗
                                        </a>
                                        <a
                                            v-else-if="o.portal_token"
                                            :href="`/my/${o.portal_token}`"
                                            target="_blank"
                                            class="inline-flex items-center gap-1 font-bold text-primary hover:underline"
                                        >
                                            <span>e-Ticket</span>
                                            <ExternalLink class="h-3 w-3" />
                                        </a>
                                        <span v-else class="text-muted-foreground">Tanpa Gateway</span>
                                    </div>
                                    <div class="flex items-center gap-2">
                                        <span class="text-xs font-black text-primary">
                                            {{ o.total_amount === 0 ? 'Gratis' : formatRupiah(o.total_amount) }}
                                        </span>
                                        <button
                                            type="button"
                                            @click="openEditTicketOrder(o)"
                                            class="inline-flex cursor-pointer items-center gap-1 rounded-lg border px-2 py-1 text-[10px] font-bold hover:bg-muted"
                                        >
                                            <Pencil class="h-3 w-3" />
                                            <span>Edit</span>
                                        </button>
                                        <button
                                            v-if="o.channel === 'manual' || o.status !== 'paid'"
                                            type="button"
                                            :disabled="deletingTicketOrderId === o.id"
                                            @click="confirmDeleteTicketOrder(o)"
                                            class="inline-flex cursor-pointer items-center gap-1 rounded-lg border border-rose-500/30 px-2 py-1 text-[10px] font-bold text-rose-600 hover:bg-rose-500/10 disabled:opacity-50"
                                        >
                                            <Trash2 class="h-3 w-3" />
                                        </button>
                                    </div>
                                </div>
                            </div>
                            <div v-if="filteredTicketOrders.length === 0" class="py-6 text-center text-xs text-muted-foreground">
                                Belum ada transaksi pembelian/klaim tiket.
                            </div>
                        </div>

                        <div
                            class="table-scrollbar hidden max-h-[62vh] overflow-auto rounded-xl border border-slate-200/80 dark:border-border md:block"
                        >
                            <table class="w-full text-left text-xs">
                                <thead class="sticky top-0 z-10 border-b bg-slate-50 dark:bg-slate-900">
                                    <tr class="text-[11px] uppercase text-muted-foreground">
                                        <th class="w-12 py-2.5 pl-3 pr-2">No</th>
                                        <th class="py-2.5 pr-3">Order &amp; Waktu</th>
                                        <th class="py-2.5 pr-3">Pembeli</th>
                                        <th class="py-2.5 pr-3">Jalur</th>
                                        <th class="py-2.5 pr-3">Kode Tiket &amp; Check-in</th>
                                        <th class="py-2.5 pr-3">Kelas &amp; Kursi</th>
                                        <th class="py-2.5 pr-3">Nominal</th>
                                        <th class="py-2.5 pr-3">Pembayaran</th>
                                        <th class="py-2.5 pr-3">Status</th>
                                        <th class="py-2.5 pr-3 text-right">Aksi</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y">
                                    <tr v-for="(o, idx) in filteredTicketOrders" :key="o.id" class="hover:bg-muted/25">
                                        <td class="py-2.5 pl-3 pr-2 font-mono text-[11px] tabular-nums text-muted-foreground">{{ idx + 1 }}</td>
                                        <td class="py-2.5 pr-3">
                                            <div class="flex items-center gap-1.5">
                                                <span class="font-mono font-bold">{{ o.order_number }}</span>
                                                <span
                                                    v-if="o.channel === 'manual'"
                                                    class="rounded bg-indigo-500/15 px-1.5 py-0.5 text-[9px] font-extrabold text-indigo-700 dark:text-indigo-300"
                                                >
                                                    Manual
                                                </span>
                                            </div>
                                            <div class="text-[10px] text-muted-foreground">{{ o.created_at }}</div>
                                        </td>
                                        <td class="py-2.5 pr-3">
                                            <div class="font-bold">{{ o.buyer_name }}</div>
                                            <div class="text-[11px] text-muted-foreground">{{ o.buyer_phone }}</div>
                                            <div v-if="o.kk_number" class="font-mono text-[10px] text-amber-600">KK: {{ o.kk_number }}</div>
                                        </td>
                                        <td class="py-2.5 pr-3 text-[11px] font-semibold">{{ channelLabel(o.channel) }}</td>
                                        <td class="py-2.5 pr-3">
                                            <div v-if="o.tickets && o.tickets.length > 0" class="space-y-1">
                                                <div v-for="tk in o.tickets" :key="`ord-tk-${tk.id}`" class="flex flex-wrap items-center gap-1.5">
                                                    <span class="font-mono text-[11px] font-bold text-primary">{{ tk.ticket_code }}</span>
                                                    <span
                                                        :class="[
                                                            'rounded-full px-2 py-0.5 text-[9.5px] font-bold uppercase',
                                                            tk.status === 'checked_in'
                                                                ? 'bg-emerald-500/15 text-emerald-700'
                                                                : tk.status === 'active'
                                                                  ? 'bg-sky-500/15 text-sky-700'
                                                                  : tk.status === 'cancelled'
                                                                    ? 'bg-rose-500/10 text-rose-600'
                                                                    : 'bg-amber-500/15 text-amber-700',
                                                        ]"
                                                    >
                                                        {{
                                                            tk.status === 'checked_in'
                                                                ? `Check-in (${tk.checked_in_at})`
                                                                : tk.status === 'active'
                                                                  ? 'Belum Check-in'
                                                                  : tk.status === 'cancelled'
                                                                    ? 'Batal'
                                                                    : 'Pending'
                                                        }}
                                                    </span>
                                                </div>
                                            </div>
                                            <span v-else class="text-[11px] text-muted-foreground">-</span>
                                        </td>
                                        <td class="py-2.5 pr-3">
                                            <div class="font-semibold">{{ o.tier_summary }}</div>
                                            <div v-if="o.seat_codes.length > 0" class="text-[10px] font-bold text-amber-600">
                                                Kursi: {{ o.seat_codes.join(', ') }}
                                            </div>
                                        </td>
                                        <td class="py-2.5 pr-3 font-black text-primary">
                                            {{ o.total_amount === 0 ? 'Gratis' : formatRupiah(o.total_amount) }}
                                        </td>
                                        <td class="py-2.5 pr-3">
                                            <a
                                                v-if="o.payment_code"
                                                :href="`/payments/${o.payment_code}`"
                                                target="_blank"
                                                class="font-mono text-[11px] font-bold text-primary hover:underline"
                                            >
                                                {{ o.payment_code }}
                                            </a>
                                            <a
                                                v-else-if="o.portal_token"
                                                :href="`/my/${o.portal_token}`"
                                                target="_blank"
                                                class="inline-flex items-center gap-1 text-[11px] font-bold text-primary hover:underline"
                                            >
                                                <span>e-Ticket</span>
                                                <ExternalLink class="h-3 w-3" />
                                            </a>
                                            <span v-else class="text-[11px] text-muted-foreground">-</span>
                                            <div v-if="o.paid_at" class="text-[10px] text-muted-foreground">Lunas {{ o.paid_at }}</div>
                                        </td>
                                        <td class="py-2.5 pr-3">
                                            <span
                                                :class="[
                                                    'rounded-full px-2.5 py-0.5 text-[10px] font-bold uppercase',
                                                    o.status === 'paid'
                                                        ? 'bg-emerald-500/15 text-emerald-700'
                                                        : o.status === 'pending_payment'
                                                          ? 'bg-amber-500/15 text-amber-700'
                                                          : 'bg-muted text-muted-foreground',
                                                ]"
                                            >
                                                {{ o.status === 'paid' ? 'Lunas' : o.status === 'pending_payment' ? 'Pending' : o.status }}
                                            </span>
                                        </td>
                                        <td class="py-2.5 pr-3 text-right">
                                            <div class="inline-flex items-center justify-end gap-1.5">
                                                <button
                                                    type="button"
                                                    @click="openEditTicketOrder(o)"
                                                    title="Edit Order & Data Pemegang"
                                                    class="inline-flex cursor-pointer items-center gap-1 rounded-lg border px-2 py-1 text-[11px] font-bold hover:bg-muted"
                                                >
                                                    <Pencil class="h-3 w-3" />
                                                    <span>Edit</span>
                                                </button>
                                                <button
                                                    v-if="o.channel === 'manual' || o.status !== 'paid'"
                                                    type="button"
                                                    :disabled="deletingTicketOrderId === o.id"
                                                    @click="confirmDeleteTicketOrder(o)"
                                                    title="Hapus Order & Kembalikan Kuota"
                                                    class="inline-flex cursor-pointer items-center gap-1 rounded-lg border border-rose-500/30 px-2 py-1 text-[11px] font-bold text-rose-600 hover:bg-rose-500/10 disabled:opacity-50"
                                                >
                                                    <Trash2 class="h-3 w-3" />
                                                </button>
                                            </div>
                                        </td>
                                    </tr>
                                    <tr v-if="filteredTicketOrders.length === 0">
                                        <td colspan="10" class="py-8 text-center text-muted-foreground">
                                            Belum ada transaksi pembelian/klaim tiket.
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </template>

                    <!-- Sub 2: Daftar e-Ticket Terbit -->
                    <template v-else-if="ticketSalesTab === 'tickets'">
                        <div class="space-y-2.5 md:hidden">
                            <div
                                v-for="tk in filteredIssuedTickets"
                                :key="`mob-tk-${tk.id}`"
                                class="space-y-2 rounded-2xl border border-slate-200/80 bg-muted/20 p-3.5 text-xs dark:border-border"
                            >
                                <div class="flex items-start justify-between gap-2">
                                    <div>
                                        <div class="font-mono font-bold text-primary">{{ tk.ticket_code }}</div>
                                        <div class="text-[10px] text-muted-foreground">{{ tk.created_at }}</div>
                                    </div>
                                    <span
                                        :class="[
                                            'shrink-0 rounded-full px-2.5 py-0.5 text-[10px] font-bold uppercase',
                                            tk.status === 'checked_in'
                                                ? 'bg-emerald-500/15 text-emerald-700'
                                                : tk.status === 'active'
                                                  ? 'bg-sky-500/15 text-sky-700'
                                                  : tk.status === 'cancelled'
                                                    ? 'bg-rose-500/10 text-rose-600'
                                                    : 'bg-amber-500/15 text-amber-700',
                                        ]"
                                    >
                                        {{
                                            tk.status === 'checked_in'
                                                ? `Check-in (${tk.checked_in_at})`
                                                : tk.status === 'active'
                                                  ? 'Aktif (Belum Check-in)'
                                                  : tk.status === 'cancelled'
                                                    ? 'Cancelled'
                                                    : tk.status
                                        }}
                                    </span>
                                </div>
                                <div class="border-t pt-2">
                                    <div class="font-bold">{{ tk.holder_name }}</div>
                                    <div class="text-[11px] text-muted-foreground">{{ tk.holder_phone || '-' }}</div>
                                </div>
                                <div class="flex flex-wrap items-center justify-between gap-2 border-t pt-2 text-[11px]">
                                    <div>
                                        <span class="font-bold">{{ tk.tier_name }}</span>
                                        <span v-if="tk.seat_code" class="ml-1.5 font-mono font-bold text-amber-600">({{ tk.seat_code }})</span>
                                    </div>
                                    <div class="flex items-center gap-1.5">
                                        <span class="font-black">{{
                                            tk.total_paid_amount === 0 ? 'Gratis' : formatRupiah(tk.total_paid_amount)
                                        }}</span>
                                        <a
                                            v-if="tk.portal_token"
                                            :href="`/my/${tk.portal_token}`"
                                            target="_blank"
                                            class="inline-flex items-center gap-0.5 rounded-lg border px-2 py-1 text-[10px] font-bold text-primary hover:bg-muted"
                                        >
                                            <ExternalLink class="h-3 w-3" />
                                        </a>
                                        <button
                                            v-if="tk.status !== 'cancelled'"
                                            type="button"
                                            @click="openEditTicket(tk)"
                                            class="inline-flex cursor-pointer items-center gap-1 rounded-lg border px-2 py-1 text-[10px] font-bold hover:bg-muted"
                                        >
                                            <Pencil class="h-3 w-3" />
                                            <span>Edit</span>
                                        </button>
                                        <button
                                            v-if="(tk.order_channel === 'manual' || tk.order_status !== 'paid') && tk.status !== 'checked_in'"
                                            type="button"
                                            :disabled="deletingTicketId === tk.id"
                                            @click="confirmDeleteTicket(tk)"
                                            class="inline-flex cursor-pointer items-center gap-1 rounded-lg border border-rose-500/30 px-2 py-1 text-[10px] font-bold text-rose-600 hover:bg-rose-500/10 disabled:opacity-50"
                                        >
                                            <Trash2 class="h-3 w-3" />
                                        </button>
                                    </div>
                                </div>
                            </div>
                            <div v-if="filteredIssuedTickets.length === 0" class="py-6 text-center text-xs text-muted-foreground">
                                Belum ada e-Ticket yang diterbitkan.
                            </div>
                        </div>

                        <div
                            class="table-scrollbar hidden max-h-[62vh] overflow-auto rounded-xl border border-slate-200/80 dark:border-border md:block"
                        >
                            <table class="w-full text-left text-xs">
                                <thead class="sticky top-0 z-10 border-b bg-slate-50 dark:bg-slate-900">
                                    <tr class="text-[11px] uppercase text-muted-foreground">
                                        <th class="w-12 py-2.5 pl-3 pr-2">No</th>
                                        <th class="py-2.5 pr-3">Kode e-Ticket</th>
                                        <th class="py-2.5 pr-3">Pemegang</th>
                                        <th class="py-2.5 pr-3">Kelas Aktif</th>
                                        <th class="py-2.5 pr-3">Kursi</th>
                                        <th class="py-2.5 pr-3">Nilai Total</th>
                                        <th class="py-2.5 pr-3">Status Check-in</th>
                                        <th class="py-2.5 pr-3 text-right">Aksi</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y">
                                    <tr v-for="(tk, idx) in filteredIssuedTickets" :key="tk.id" class="hover:bg-muted/25">
                                        <td class="py-2.5 pl-3 pr-2 font-mono text-[11px] tabular-nums text-muted-foreground">{{ idx + 1 }}</td>
                                        <td class="py-2.5 pr-3">
                                            <div class="flex items-center gap-1.5">
                                                <span class="font-mono font-bold text-primary">{{ tk.ticket_code }}</span>
                                                <span
                                                    v-if="tk.channel === 'manual'"
                                                    class="rounded bg-indigo-500/15 px-1.5 py-0.5 text-[9px] font-extrabold text-indigo-700 dark:text-indigo-300"
                                                >
                                                    Manual
                                                </span>
                                            </div>
                                            <div class="text-[10px] text-muted-foreground">{{ tk.created_at }}</div>
                                        </td>
                                        <td class="py-2.5 pr-3">
                                            <div class="font-bold">{{ tk.holder_name }}</div>
                                            <div class="text-[11px] text-muted-foreground">{{ tk.holder_phone || '-' }}</div>
                                        </td>
                                        <td class="py-2.5 pr-3">
                                            <div class="font-bold">{{ tk.tier_name }}</div>
                                            <div
                                                v-if="tk.initial_tier_name && tk.initial_tier_name !== tk.tier_name"
                                                class="text-[10px] text-amber-600"
                                            >
                                                Awal: {{ tk.initial_tier_name }} (Upgrade)
                                            </div>
                                        </td>
                                        <td class="py-2.5 pr-3 font-mono font-bold text-amber-600">{{ tk.seat_code || '-' }}</td>
                                        <td class="py-2.5 pr-3 font-bold">
                                            {{ tk.total_paid_amount === 0 ? 'Gratis' : formatRupiah(tk.total_paid_amount) }}
                                        </td>
                                        <td class="py-2.5 pr-3">
                                            <span
                                                :class="[
                                                    'rounded-full px-2.5 py-0.5 text-[10px] font-bold uppercase',
                                                    tk.status === 'checked_in'
                                                        ? 'bg-emerald-500/15 text-emerald-700'
                                                        : tk.status === 'active'
                                                          ? 'bg-sky-500/15 text-sky-700'
                                                          : tk.status === 'cancelled'
                                                            ? 'bg-rose-500/10 text-rose-600'
                                                            : 'bg-amber-500/15 text-amber-700',
                                                ]"
                                            >
                                                {{
                                                    tk.status === 'checked_in'
                                                        ? `Check-in (${tk.checked_in_at})`
                                                        : tk.status === 'active'
                                                          ? 'Aktif (Belum Check-in)'
                                                          : tk.status === 'cancelled'
                                                            ? 'Cancelled'
                                                            : tk.status
                                                }}
                                            </span>
                                        </td>
                                        <td class="py-2.5 pr-3 text-right">
                                            <div class="inline-flex items-center justify-end gap-1.5">
                                                <a
                                                    v-if="tk.portal_token"
                                                    :href="`/my/${tk.portal_token}`"
                                                    target="_blank"
                                                    title="Buka Portal e-Ticket Pembeli"
                                                    class="inline-flex items-center gap-1 rounded-lg border px-2 py-1 text-[11px] font-bold text-primary hover:bg-muted"
                                                >
                                                    <ExternalLink class="h-3 w-3" />
                                                </a>
                                                <button
                                                    v-if="tk.status !== 'cancelled'"
                                                    type="button"
                                                    @click="openEditTicket(tk)"
                                                    title="Edit Nama, Kelas, atau Kursi e-Ticket"
                                                    class="inline-flex cursor-pointer items-center gap-1 rounded-lg border px-2 py-1 text-[11px] font-bold hover:bg-muted"
                                                >
                                                    <Pencil class="h-3 w-3" />
                                                    <span>Edit</span>
                                                </button>
                                                <button
                                                    v-if="(tk.order_channel === 'manual' || tk.order_status !== 'paid') && tk.status !== 'checked_in'"
                                                    type="button"
                                                    :disabled="deletingTicketId === tk.id"
                                                    @click="confirmDeleteTicket(tk)"
                                                    title="Hapus e-Ticket & Kembalikan Kursi"
                                                    class="inline-flex cursor-pointer items-center gap-1 rounded-lg border border-rose-500/30 px-2 py-1 text-[11px] font-bold text-rose-600 hover:bg-rose-500/10 disabled:opacity-50"
                                                >
                                                    <Trash2 class="h-3 w-3" />
                                                </button>
                                            </div>
                                        </td>
                                    </tr>
                                    <tr v-if="filteredIssuedTickets.length === 0">
                                        <td colspan="8" class="py-8 text-center text-muted-foreground">Belum ada e-Ticket yang diterbitkan.</td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </template>

                    <!-- Sub 3: Riwayat Upgrade Kelas -->
                    <template v-else-if="ticketSalesTab === 'upgrades'">
                        <div class="space-y-2.5 md:hidden">
                            <div
                                v-for="u in filteredTicketUpgrades"
                                :key="`mob-upg-${u.id}`"
                                class="space-y-2 rounded-2xl border border-slate-200/80 bg-muted/20 p-3.5 text-xs dark:border-border"
                            >
                                <div class="flex items-start justify-between gap-2">
                                    <div>
                                        <div class="font-mono font-bold">{{ u.upgrade_number }}</div>
                                        <div class="font-mono text-[11px] font-bold text-primary">{{ u.ticket_code }} · {{ u.holder_name }}</div>
                                    </div>
                                    <span
                                        :class="[
                                            'shrink-0 rounded-full px-2.5 py-0.5 text-[10px] font-bold uppercase',
                                            u.status === 'paid' ? 'bg-emerald-500/15 text-emerald-700' : 'bg-amber-500/15 text-amber-700',
                                        ]"
                                    >
                                        {{ u.status === 'paid' ? 'Lunas' : u.status }}
                                    </span>
                                </div>
                                <div class="flex items-center justify-between border-t pt-2 text-[11px]">
                                    <span class="font-semibold">{{ u.from_tier }} → {{ u.to_tier }}</span>
                                    <span class="font-black text-primary">{{ formatRupiah(u.total_amount) }}</span>
                                </div>
                                <div class="text-[10px] text-muted-foreground">
                                    {{ u.fulfilled_at ? `Gelang ditukar (${u.fulfilled_at})` : 'Belum tukar gelang' }}
                                </div>
                            </div>
                            <div v-if="filteredTicketUpgrades.length === 0" class="py-6 text-center text-xs text-muted-foreground">
                                Belum ada transaksi upgrade kelas.
                            </div>
                        </div>

                        <div
                            class="table-scrollbar hidden max-h-[62vh] overflow-auto rounded-xl border border-slate-200/80 dark:border-border md:block"
                        >
                            <table class="w-full text-left text-xs">
                                <thead class="sticky top-0 z-10 border-b bg-slate-50 dark:bg-slate-900">
                                    <tr class="text-[11px] uppercase text-muted-foreground">
                                        <th class="w-12 py-2.5 pl-3 pr-2">No</th>
                                        <th class="py-2.5 pr-3">No. Upgrade</th>
                                        <th class="py-2.5 pr-3">Tiket &amp; Pemegang</th>
                                        <th class="py-2.5 pr-3">Perubahan Kelas</th>
                                        <th class="py-2.5 pr-3">Tambahan Biaya</th>
                                        <th class="py-2.5 pr-3">Status</th>
                                        <th class="py-2.5 pr-3">Tukar Gelang</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y">
                                    <tr v-for="(u, idx) in filteredTicketUpgrades" :key="u.id" class="hover:bg-muted/25">
                                        <td class="py-2.5 pl-3 pr-2 font-mono text-[11px] tabular-nums text-muted-foreground">{{ idx + 1 }}</td>
                                        <td class="py-2.5 pr-3 font-mono font-bold">{{ u.upgrade_number }}</td>
                                        <td class="py-2.5 pr-3">
                                            <div class="font-mono font-bold text-primary">{{ u.ticket_code }}</div>
                                            <div class="text-[11px] text-muted-foreground">{{ u.holder_name }}</div>
                                        </td>
                                        <td class="py-2.5 pr-3 font-semibold">{{ u.from_tier }} → {{ u.to_tier }}</td>
                                        <td class="py-2.5 pr-3 font-bold">{{ formatRupiah(u.total_amount) }}</td>
                                        <td class="py-2.5 pr-3">
                                            <span
                                                :class="[
                                                    'rounded-full px-2.5 py-0.5 text-[10px] font-bold uppercase',
                                                    u.status === 'paid' ? 'bg-emerald-500/15 text-emerald-700' : 'bg-amber-500/15 text-amber-700',
                                                ]"
                                            >
                                                {{ u.status === 'paid' ? `Lunas (${u.paid_at})` : u.status }}
                                            </span>
                                        </td>
                                        <td class="py-2.5 text-[11px] text-muted-foreground">
                                            {{ u.fulfilled_at ? `Sudah ditukar (${u.fulfilled_at})` : 'Belum tukar gelang' }}
                                        </td>
                                    </tr>
                                    <tr v-if="filteredTicketUpgrades.length === 0">
                                        <td colspan="7" class="py-8 text-center text-muted-foreground">Belum ada transaksi upgrade kelas.</td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </template>

                    <!-- Sub 4: Status Semua Kursi VVIP Auditorium -->
                    <div v-else class="space-y-3">
                        <div class="grid grid-cols-2 gap-1.5 text-[11px] font-extrabold sm:flex sm:flex-wrap sm:items-center sm:gap-2">
                            <button
                                type="button"
                                @click="vvipSeatStatusFilter = 'ALL'"
                                :class="[
                                    'cursor-pointer rounded-xl px-3 py-1.5 text-left transition sm:rounded-full',
                                    vvipSeatStatusFilter === 'ALL' ? 'bg-primary text-primary-foreground' : 'bg-muted text-muted-foreground',
                                ]"
                            >
                                Semua ({{ vvipSeats.length }})
                            </button>
                            <button
                                type="button"
                                @click="vvipSeatStatusFilter = 'AVAILABLE'"
                                :class="[
                                    'inline-flex cursor-pointer items-center gap-1.5 rounded-xl px-3 py-1.5 transition sm:rounded-full',
                                    vvipSeatStatusFilter === 'AVAILABLE' ? 'bg-emerald-600 text-white' : 'bg-emerald-500/10 text-emerald-700',
                                ]"
                            >
                                <span class="h-2.5 w-2.5 rounded-full bg-emerald-400" />
                                <span>Tersedia ({{ vvipSeatStats.available }})</span>
                            </button>
                            <button
                                type="button"
                                @click="vvipSeatStatusFilter = 'HELD'"
                                :class="[
                                    'inline-flex cursor-pointer items-center gap-1.5 rounded-xl px-3 py-1.5 transition sm:rounded-full',
                                    vvipSeatStatusFilter === 'HELD' ? 'bg-amber-500 text-slate-950' : 'bg-amber-500/15 text-amber-700',
                                ]"
                            >
                                <span class="h-2.5 w-2.5 rounded-full bg-amber-400" />
                                <span>Hold ({{ vvipSeatStats.held }})</span>
                            </button>
                            <button
                                type="button"
                                @click="vvipSeatStatusFilter = 'SOLD'"
                                :class="[
                                    'inline-flex cursor-pointer items-center gap-1.5 rounded-xl px-3 py-1.5 transition sm:rounded-full',
                                    vvipSeatStatusFilter === 'SOLD' ? 'bg-rose-600 text-white' : 'bg-rose-500/15 text-rose-700',
                                ]"
                            >
                                <span class="h-2.5 w-2.5 rounded-full bg-rose-400" />
                                <span>Terjual ({{ vvipSeatStats.sold }})</span>
                            </button>
                        </div>
                        <div
                            v-if="groupedVvipSeatsByRow.length === 0"
                            class="rounded-xl border border-dashed p-6 text-center text-xs text-muted-foreground"
                        >
                            Tidak ada kursi VVIP yang sesuai dengan filter status saat ini.
                        </div>
                        <div v-else class="space-y-3">
                            <div v-for="group in groupedVvipSeatsByRow" :key="group.rowLabel" class="rounded-xl border bg-muted/15 p-3">
                                <div class="mb-2 flex items-center justify-between text-[11px] font-extrabold text-muted-foreground">
                                    <span>BARIS {{ group.rowLabel }} ({{ group.seats.length }} kursi)</span>
                                    <span class="text-[10px] font-semibold">
                                        {{
                                            group.rowLabel === groupedVvipSeatsByRow[0]?.rowLabel
                                                ? 'Terdepan · Paling Lebar'
                                                : group.rowLabel === groupedVvipSeatsByRow[groupedVvipSeatsByRow.length - 1]?.rowLabel
                                                  ? 'Ujung Belakang'
                                                  : 'Zona Tengah VVIP'
                                        }}
                                    </span>
                                </div>
                                <div class="flex flex-wrap gap-1.5">
                                    <div
                                        v-for="seat in group.seats"
                                        :key="seat.id"
                                        :title="seat.holder_name ? `${seat.seat_code}: ${seat.holder_name} (${seat.ticket_code})` : seat.seat_code"
                                        :class="[
                                            'min-w-[58px] rounded-lg border px-2 py-1 text-center text-[10px] font-bold',
                                            seat.status === 'AVAILABLE'
                                                ? 'border-emerald-500/40 bg-emerald-500/10 text-emerald-700'
                                                : seat.status === 'HELD'
                                                  ? 'border-amber-500/50 bg-amber-500/15 text-amber-700'
                                                  : 'border-rose-500/40 bg-rose-500/15 text-rose-700',
                                        ]"
                                    >
                                        <div>{{ seat.seat_code }}</div>
                                        <div class="truncate text-[8.5px] font-normal opacity-80">{{ seat.ticket_code || seat.status }}</div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Penempatan Kursi Terbaik Oleh Panitia -->
                        <div class="mt-4 rounded-2xl border bg-muted/20 p-4">
                            <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                                <div>
                                    <h3 class="text-xs font-black">Penempatan Kursi Tiket VVIP (Diatur Panitia)</h3>
                                    <p class="text-[11px] text-muted-foreground">
                                        Pembeli paket VVIP tidak memilih kursi sendiri — tetapkan nomor kursi terbaik di sini.
                                    </p>
                                </div>
                                <span class="rounded-full bg-amber-500/15 px-2.5 py-0.5 text-[11px] font-extrabold text-amber-700">
                                    {{ vvipIssuedTickets.length }} tiket VVIP
                                </span>
                            </div>

                            <div
                                v-if="vvipIssuedTickets.length === 0"
                                class="rounded-xl border border-dashed bg-background p-4 text-center text-xs text-muted-foreground"
                            >
                                Belum ada pesanan tiket VVIP yang masuk.
                            </div>

                            <div v-else class="overflow-x-auto">
                                <table class="w-full text-left text-xs">
                                    <thead>
                                        <tr class="border-b text-[10px] font-bold uppercase text-muted-foreground">
                                            <th class="py-2 pr-3">No.</th>
                                            <th class="py-2 pr-3">Kode Tiket</th>
                                            <th class="py-2 pr-3">Pemegang / Pemesan</th>
                                            <th class="py-2 pr-3">Status</th>
                                            <th class="py-2 pr-3">Kursi Saat Ini</th>
                                            <th class="py-2 text-right">Atur Kursi Panitia</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <tr v-for="(vt, idx) in vvipIssuedTickets" :key="vt.id" class="border-b border-border/50 last:border-b-0">
                                            <td class="py-2 pr-3 text-muted-foreground">{{ idx + 1 }}</td>
                                            <td class="py-2 pr-3 font-mono font-bold">{{ vt.ticket_code }}</td>
                                            <td class="py-2 pr-3 font-semibold">{{ vt.holder_name }}</td>
                                            <td class="py-2 pr-3 text-[10px] font-bold uppercase text-muted-foreground">{{ vt.status }}</td>
                                            <td class="py-2 pr-3">
                                                <span
                                                    v-if="vt.seat_code"
                                                    class="rounded-full bg-emerald-500/15 px-2.5 py-0.5 font-mono text-[11px] font-black text-emerald-700"
                                                >
                                                    {{ vt.seat_code }}
                                                </span>
                                                <span v-else class="rounded-full bg-amber-500/15 px-2.5 py-0.5 text-[11px] font-bold text-amber-700">
                                                    Belum Ditentukan
                                                </span>
                                            </td>
                                            <td class="py-2 text-right">
                                                <select
                                                    :disabled="assigningTicketId === vt.id"
                                                    :value="props.vvipSeats.find((s) => s.seat_code === vt.seat_code)?.id || ''"
                                                    @change="assignTicketVvipSeat(vt.id, ($event.target as HTMLSelectElement).value)"
                                                    class="rounded-lg border bg-background px-2.5 py-1.5 text-xs font-bold outline-none focus:border-primary disabled:opacity-50"
                                                >
                                                    <option value="">
                                                        {{ vt.seat_code ? 'Lepas Kursi (Kosongkan)' : '-- Pilih Kursi VVIP --' }}
                                                    </option>
                                                    <option
                                                        v-if="vt.seat_code"
                                                        :value="props.vvipSeats.find((s) => s.seat_code === vt.seat_code)?.id"
                                                    >
                                                        {{ vt.seat_code }} (Saat Ini)
                                                    </option>
                                                    <option v-for="av in availableVvipSeatsForAssign" :key="av.id" :value="av.id">
                                                        {{ av.seat_code }}
                                                    </option>
                                                </select>
                                            </td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- SECTION 2: E-TICKET (KELAS, HARGA, KUOTA, UPGRADE & KONTEN /e-ticket) -->
            <div v-else-if="activeSection === 'eticket'" class="space-y-6">
                <!-- Ringkasan Sisa Kursi Cepat -->
                <div class="grid grid-cols-2 gap-3 lg:grid-cols-4">
                    <div v-for="t in tiers" :key="t.id" class="shadow-xs rounded-2xl border bg-card p-4">
                        <div class="flex items-center justify-between text-xs font-bold">
                            <span>{{ t.name }}</span>
                            <span class="font-mono text-[10px] text-muted-foreground">{{ t.code }}</span>
                        </div>
                        <div class="mt-1 flex items-baseline justify-between">
                            <span class="text-xl font-black text-primary">Sisa {{ t.available_quota }}</span>
                            <span class="text-[11px] text-muted-foreground">Terjual {{ t.sold_count }} / {{ t.quota }}</span>
                        </div>
                    </div>
                </div>
                <form @submit.prevent="saveEvent" class="shadow-xs space-y-4 rounded-2xl border bg-card p-5">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <h2 class="text-sm font-black">Status Penjualan Tiket &amp; Batas Waktu Bayar</h2>
                        <button
                            type="submit"
                            :disabled="eventForm.processing"
                            class="inline-flex cursor-pointer items-center justify-center gap-1.5 rounded-xl bg-primary px-4 py-2 text-xs font-black text-primary-foreground transition-all duration-150 active:scale-95 disabled:opacity-60"
                        >
                            <Loader2 v-if="eventForm.processing" class="h-3.5 w-3.5 animate-spin" />
                            <Check v-else-if="savedKey === 'event'" class="h-3.5 w-3.5" />
                            <Save v-else class="h-3.5 w-3.5" />
                            <span>{{ eventForm.processing ? 'Menyimpan...' : savedKey === 'event' ? 'Tersimpan' : 'Simpan Status Tiket' }}</span>
                        </button>
                    </div>
                    <div class="grid grid-cols-1 gap-4 md:grid-cols-3">
                        <div class="rounded-xl border bg-muted/20 px-4 py-3">
                            <label class="flex cursor-pointer items-center gap-2 text-xs font-bold">
                                <input v-model="eventForm.ticket_sales_open" type="checkbox" class="rounded" /> Aktifkan Pembelian &amp; Upgrade Tiket
                            </label>
                            <p class="mt-1 text-[10px] text-muted-foreground">
                                Klaim 2 tiket Festival gratis &amp; pemesanan Kursi VVIP Wali Murid tetap dapat dilakukan kapan saja tanpa periode.
                            </p>
                        </div>
                        <div>
                            <label class="mb-1 block text-xs font-bold">Batas Bayar QRIS (Menit)</label>
                            <input
                                v-model.number="eventForm.payment_expiry_minutes"
                                type="number"
                                min="5"
                                max="120"
                                class="w-full rounded-xl border bg-background px-3 py-2 text-xs font-bold"
                            />
                            <p class="mt-1 text-[10px] text-muted-foreground">
                                Standar bawaan WINPAY: 15 menit (berlaku untuk Tiket, Upgrade, VVIP, &amp; Bazar · 5–120 mnt).
                            </p>
                        </div>
                        <div class="flex items-center gap-2 rounded-xl border bg-muted/30 px-4 py-2.5 text-xs font-bold">
                            <Crown class="h-4 w-4 text-amber-500" />
                            <span
                                >Seat Map VVIP: Tersedia {{ vvipSeatStats.available }} · Hold {{ vvipSeatStats.held }} · Terjual
                                {{ vvipSeatStats.sold }}</span
                            >
                        </div>
                    </div>

                    <!-- Jadwal Periode Pembelian & Upgrade Terpisah (Wali Murid vs Umum) -->
                    <div class="grid grid-cols-1 gap-4 border-t pt-4 lg:grid-cols-2">
                        <div class="space-y-3 rounded-xl border border-emerald-500/25 bg-emerald-500/[0.04] p-4">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <div>
                                    <div class="text-xs font-black text-emerald-900 dark:text-emerald-200">
                                        Periode Pembelian &amp; Upgrade — Wali Murid SAANS
                                    </div>
                                    <p class="text-[10.5px] text-muted-foreground">
                                        Berlaku untuk pembelian tiket berbayar &amp; upgrade ke VIP 1 / VIP 2 oleh Wali Murid (WIB).
                                    </p>
                                </div>
                                <span
                                    v-if="props.event.parent_purchase_status"
                                    :class="[
                                        'rounded-full px-2.5 py-0.5 text-[10px] font-extrabold',
                                        props.event.parent_purchase_status.is_open
                                            ? 'bg-emerald-500/15 text-emerald-700 dark:text-emerald-300'
                                            : 'bg-amber-500/15 text-amber-800 dark:text-amber-300',
                                    ]"
                                >
                                    {{
                                        props.event.parent_purchase_status.is_open
                                            ? 'Dibuka'
                                            : props.event.parent_purchase_status.reason === 'upcoming'
                                              ? 'Terjadwal'
                                              : 'Ditutup'
                                    }}
                                </span>
                            </div>
                            <div class="grid grid-cols-1 gap-2.5 sm:grid-cols-2">
                                <div>
                                    <label class="mb-1 block text-[11px] font-bold">Mulai Dibuka (WIB)</label>
                                    <input
                                        v-model="eventForm.parent_ticket_sales_start_at"
                                        type="datetime-local"
                                        class="w-full rounded-xl border bg-background px-2.5 py-2 text-xs font-semibold"
                                    />
                                </div>
                                <div>
                                    <label class="mb-1 block text-[11px] font-bold">Batas Ditutup (WIB)</label>
                                    <input
                                        v-model="eventForm.parent_ticket_sales_end_at"
                                        type="datetime-local"
                                        class="w-full rounded-xl border bg-background px-2.5 py-2 text-xs font-semibold"
                                    />
                                    <p v-if="eventForm.errors.parent_ticket_sales_end_at" class="mt-1 text-[10.5px] font-semibold text-rose-600">
                                        {{ eventForm.errors.parent_ticket_sales_end_at }}
                                    </p>
                                </div>
                            </div>
                            <div class="flex items-center justify-between gap-2 text-[10.5px] text-muted-foreground">
                                <span>Kosongkan tanggal agar langsung mengikuti status aktif tanpa batas waktu.</span>
                                <button
                                    v-if="eventForm.parent_ticket_sales_start_at || eventForm.parent_ticket_sales_end_at"
                                    type="button"
                                    @click="
                                        eventForm.parent_ticket_sales_start_at = '';
                                        eventForm.parent_ticket_sales_end_at = '';
                                    "
                                    class="shrink-0 cursor-pointer font-bold text-primary hover:underline"
                                >
                                    Reset Jadwal
                                </button>
                            </div>
                        </div>

                        <div class="space-y-3 rounded-xl border border-sky-500/25 bg-sky-500/[0.04] p-4">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <div>
                                    <div class="text-xs font-black text-sky-900 dark:text-sky-200">
                                        Periode Pembelian &amp; Upgrade — Pengunjung Umum
                                    </div>
                                    <p class="text-[10.5px] text-muted-foreground">
                                        Berlaku untuk pembelian tiket umum (Festival/VIP 2/VIP 1) &amp; upgrade akun umum (WIB).
                                    </p>
                                </div>
                                <span
                                    v-if="props.event.public_purchase_status"
                                    :class="[
                                        'rounded-full px-2.5 py-0.5 text-[10px] font-extrabold',
                                        props.event.public_purchase_status.is_open
                                            ? 'bg-emerald-500/15 text-emerald-700 dark:text-emerald-300'
                                            : 'bg-amber-500/15 text-amber-800 dark:text-amber-300',
                                    ]"
                                >
                                    {{
                                        props.event.public_purchase_status.is_open
                                            ? 'Dibuka'
                                            : props.event.public_purchase_status.reason === 'upcoming'
                                              ? 'Terjadwal'
                                              : 'Ditutup'
                                    }}
                                </span>
                            </div>
                            <div class="grid grid-cols-1 gap-2.5 sm:grid-cols-2">
                                <div>
                                    <label class="mb-1 block text-[11px] font-bold">Mulai Dibuka (WIB)</label>
                                    <input
                                        v-model="eventForm.public_ticket_sales_start_at"
                                        type="datetime-local"
                                        class="w-full rounded-xl border bg-background px-2.5 py-2 text-xs font-semibold"
                                    />
                                </div>
                                <div>
                                    <label class="mb-1 block text-[11px] font-bold">Batas Ditutup (WIB)</label>
                                    <input
                                        v-model="eventForm.public_ticket_sales_end_at"
                                        type="datetime-local"
                                        class="w-full rounded-xl border bg-background px-2.5 py-2 text-xs font-semibold"
                                    />
                                    <p v-if="eventForm.errors.public_ticket_sales_end_at" class="mt-1 text-[10.5px] font-semibold text-rose-600">
                                        {{ eventForm.errors.public_ticket_sales_end_at }}
                                    </p>
                                </div>
                            </div>
                            <div class="flex items-center justify-between gap-2 text-[10.5px] text-muted-foreground">
                                <span>Kosongkan tanggal agar langsung mengikuti status aktif tanpa batas waktu.</span>
                                <button
                                    v-if="eventForm.public_ticket_sales_start_at || eventForm.public_ticket_sales_end_at"
                                    type="button"
                                    @click="
                                        eventForm.public_ticket_sales_start_at = '';
                                        eventForm.public_ticket_sales_end_at = '';
                                    "
                                    class="shrink-0 cursor-pointer font-bold text-primary hover:underline"
                                >
                                    Reset Jadwal
                                </button>
                            </div>
                        </div>
                    </div>

                    <!-- Pengaturan Popup Flyer Jadwal & VVIP via WhatsApp Panitia -->
                    <div class="space-y-3 rounded-xl border border-amber-500/30 bg-amber-500/[0.04] p-4">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <div>
                                <div class="text-xs font-black text-amber-900 dark:text-amber-200">
                                    Popup Flyer Jadwal Pembelian &amp; Pemesanan VVIP via Panitia
                                </div>
                                <p class="text-[10.5px] text-muted-foreground">
                                    Tampil otomatis di halaman publik &amp; portal pengunjung saat salah satu periode jadwal masih berstatus
                                    <strong>Terjadwal</strong> (tanpa menampilkan harga).
                                </p>
                            </div>
                            <div class="flex flex-wrap items-center gap-2">
                                <button
                                    type="button"
                                    @click="showFlyerPreview = true"
                                    class="inline-flex cursor-pointer items-center gap-1.5 rounded-full border border-amber-500/40 bg-background px-3 py-1.5 text-[11px] font-extrabold text-amber-800 transition hover:bg-amber-500/10 dark:text-amber-200"
                                >
                                    <Eye class="h-3.5 w-3.5" />
                                    <span>Pratinjau Flyer</span>
                                </button>
                                <label
                                    class="flex cursor-pointer items-center gap-2 rounded-full border bg-background px-3 py-1.5 text-[11px] font-bold"
                                >
                                    <input v-model="eventForm.flyer_enabled" type="checkbox" class="rounded" />
                                    <span>Aktifkan Popup Flyer Otomatis</span>
                                </label>
                            </div>
                        </div>

                        <div
                            v-if="!eventForm.ticket_sales_open || !props.event.ticket_sales_open"
                            class="flex items-start gap-2 rounded-xl border border-amber-500/35 bg-amber-500/10 px-3 py-2 text-[11px] font-semibold text-amber-900 dark:text-amber-200"
                        >
                            <AlertTriangle class="mt-0.5 h-3.5 w-3.5 shrink-0 text-amber-600" />
                            <span>
                                Agar popup flyer otomatis tampil ke pengunjung (status <strong>Terjadwal</strong>), centang terlebih dahulu
                                <strong>Aktifkan Pembelian &amp; Upgrade Tiket</strong> di atas lalu klik <strong>Simpan Status Tiket</strong>.
                            </span>
                        </div>

                        <div class="grid grid-cols-1 gap-3 md:grid-cols-2">
                            <div>
                                <label class="mb-1 block text-[11px] font-bold">Nomor WhatsApp Panitia (Khusus VVIP)</label>
                                <input
                                    v-model="eventForm.flyer_vvip_whatsapp"
                                    type="text"
                                    placeholder="Contoh: 081234567890"
                                    class="w-full rounded-xl border bg-background px-3 py-2 text-xs font-semibold"
                                />
                                <p class="mt-1 text-[10px] text-muted-foreground">
                                    Menjadi tombol <strong>Hubungi Panitia via WhatsApp</strong> di dalam flyer untuk pemesanan VVIP sebelum jadwal
                                    dibuka.
                                </p>
                            </div>
                            <div>
                                <label class="mb-1 block text-[11px] font-bold">Nama Kontak / Label Panitia</label>
                                <input
                                    v-model="eventForm.flyer_vvip_contact_name"
                                    type="text"
                                    placeholder="Panitia Ticketing & VVIP"
                                    class="w-full rounded-xl border bg-background px-3 py-2 text-xs font-semibold"
                                />
                            </div>
                        </div>

                        <div>
                            <label class="mb-1 block text-[11px] font-bold">Pesan / Catatan VVIP pada Flyer</label>
                            <textarea
                                v-model="eventForm.flyer_vvip_note"
                                rows="2"
                                class="w-full rounded-xl border bg-background px-3 py-2 text-xs font-medium"
                                placeholder="Khusus tiket VVIP dapat dipesan kapan saja meskipun periode pembelian reguler belum dibuka dengan menghubungi panitia."
                            />
                        </div>
                    </div>
                </form>

                <!-- Ticket Tiers -->
                <div class="shadow-xs space-y-4 rounded-2xl border bg-card p-5">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <h2 class="text-sm font-black">Pengaturan Kelas Tiket, Harga KK/Publik &amp; Kuota</h2>
                    </div>

                    <TicketPriceMaskToggleCard :active-payment-mode="activePaymentMode" compact />

                    <div class="space-y-3">
                        <div v-for="t in tierEdits" :key="t.id" class="space-y-3 rounded-xl border p-3.5">
                            <div class="grid grid-cols-2 items-end gap-3 md:grid-cols-8">
                                <div class="col-span-2 md:col-span-1">
                                    <div class="text-[10px] font-bold uppercase text-muted-foreground">Tier {{ t.code }}</div>
                                    <input
                                        v-model="t.name"
                                        type="text"
                                        class="mt-1 w-full rounded-lg border bg-background px-2.5 py-1.5 text-xs font-bold"
                                    />
                                </div>
                                <template v-if="t.pricing_type === 'fixed'">
                                    <div>
                                        <label class="text-[10px] font-bold text-muted-foreground">Harga Dasar</label>
                                        <input
                                            v-model.number="t.price"
                                            type="number"
                                            class="mt-1 w-full rounded-lg border bg-background px-2 py-1.5 text-xs font-bold"
                                        />
                                    </div>
                                    <div>
                                        <label class="text-[10px] font-bold text-amber-600 dark:text-amber-300">Harga Upgrade KK</label>
                                        <input
                                            v-model.number="t.kk_upgrade_price"
                                            type="number"
                                            class="mt-1 w-full rounded-lg border bg-background px-2 py-1.5 text-xs font-bold"
                                        />
                                    </div>
                                    <div>
                                        <label class="text-[10px] font-bold text-cyan-600 dark:text-cyan-300">Harga Umum</label>
                                        <input
                                            v-model.number="t.public_price"
                                            type="number"
                                            class="mt-1 w-full rounded-lg border bg-background px-2 py-1.5 text-xs font-bold"
                                        />
                                    </div>
                                </template>
                                <div v-else class="col-span-2 md:col-span-3">
                                    <label class="text-[10px] font-bold text-amber-500">Nominal Min. VVIP (2 Kursi Seat Map)</label>
                                    <input
                                        v-model.number="t.min_price"
                                        type="number"
                                        class="mt-1 w-full rounded-lg border bg-background px-2.5 py-1.5 text-xs font-bold"
                                    />
                                </div>
                                <div>
                                    <label class="text-[10px] font-bold text-muted-foreground">Kuota (Terisi: {{ t.sold_count }})</label>
                                    <input
                                        v-model.number="t.quota"
                                        type="number"
                                        class="mt-1 w-full rounded-lg border bg-background px-2.5 py-1.5 text-xs font-bold"
                                    />
                                </div>
                                <div>
                                    <label class="mb-1 block text-[10px] font-bold text-muted-foreground">Hub Rekomendasi</label>
                                    <FloatingSelect
                                        v-model="t.default_hub_id"
                                        compact
                                        theme="admin"
                                        placeholder="Pilih Hub"
                                        :options="hubs.map((h) => ({ value: h.id, label: h.name }))"
                                    />
                                </div>
                                <div
                                    class="col-span-2 flex flex-wrap gap-3 text-[11px] font-semibold md:col-span-1 md:flex-col md:gap-1 md:text-[10px]"
                                >
                                    <label class="flex items-center gap-1.5"
                                        ><input v-model="t.is_public_purchasable" type="checkbox" /> Dijual ke Umum</label
                                    >
                                    <label class="flex items-center gap-1.5"
                                        ><input v-model="t.allow_checkin_upgrade" type="checkbox" /> Upgrade pasca check-in</label
                                    >
                                    <label class="flex items-center gap-1.5"><input v-model="t.is_active" type="checkbox" /> Aktif</label>
                                </div>
                                <button
                                    type="button"
                                    @click="saveTier(t)"
                                    :disabled="savingKey === `tier-${t.id}`"
                                    :class="[
                                        'col-span-2 inline-flex cursor-pointer items-center justify-center gap-1.5 rounded-xl px-3 py-2.5 text-xs font-black transition-all duration-150 active:scale-95 disabled:opacity-60 md:col-span-1 md:py-2',
                                        savedKey === `tier-${t.id}` ? 'bg-emerald-600 text-white' : 'bg-primary text-primary-foreground',
                                    ]"
                                >
                                    <Loader2 v-if="savingKey === `tier-${t.id}`" class="h-3.5 w-3.5 animate-spin" />
                                    <Check v-else-if="savedKey === `tier-${t.id}`" class="h-3.5 w-3.5" />
                                    <span>{{
                                        savingKey === `tier-${t.id}` ? 'Menyimpan...' : savedKey === `tier-${t.id}` ? 'Tersimpan' : 'Simpan'
                                    }}</span>
                                </button>
                            </div>

                            <!-- Ketentuan & Fasilitas (Gelang Akses, Nama Gate, Open Gate, Jenis Tiket, Zona, dan Poin Benefits) -->
                            <div class="grid grid-cols-1 gap-3 border-t border-dashed pt-3 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-6">
                                <div>
                                    <label class="mb-1 block text-[10px] font-bold text-muted-foreground">Warna Gelang</label>
                                    <FloatingSelect
                                        :model-value="t.wristband_color"
                                        @update:model-value="onTierWristbandColorChange(t, $event)"
                                        compact
                                        theme="admin"
                                        :options="WRISTBAND_COLOR_OPTIONS"
                                    />
                                </div>
                                <div>
                                    <label class="text-[10px] font-bold text-muted-foreground">Label Gelang Akses</label>
                                    <input
                                        v-model="t.wristband_label"
                                        type="text"
                                        placeholder="Mis. Gelang Hijau Zamrud"
                                        class="mt-1 w-full rounded-lg border bg-background px-2.5 py-1.5 text-xs font-semibold"
                                    />
                                </div>
                                <div>
                                    <label class="text-[10px] font-bold text-muted-foreground">Nama Gate Masuk</label>
                                    <input
                                        v-model="t.gate_label"
                                        type="text"
                                        :placeholder="DEFAULT_GATE_LABELS[t.code] || 'Gate Utama Timur'"
                                        class="mt-1 w-full rounded-lg border bg-background px-2.5 py-1.5 text-xs font-semibold"
                                    />
                                </div>
                                <div>
                                    <label class="text-[10px] font-bold text-muted-foreground">Jam Open Gate (Opsional)</label>
                                    <input
                                        v-model="t.open_gate_label"
                                        type="text"
                                        :placeholder="cmsForm.open_gate_label || '07.30 WIB'"
                                        class="mt-1 w-full rounded-lg border bg-background px-2.5 py-1.5 text-xs font-semibold"
                                    />
                                </div>
                                <div>
                                    <label class="text-[10px] font-bold text-muted-foreground">Jenis Tiket</label>
                                    <input
                                        v-model="t.ticket_type_label"
                                        type="text"
                                        placeholder="Per Kursi / Paket 2 Kursi"
                                        class="mt-1 w-full rounded-lg border bg-background px-2.5 py-1.5 text-xs font-semibold"
                                    />
                                </div>
                                <div>
                                    <label class="text-[10px] font-bold text-muted-foreground">Zona Kursi / Area</label>
                                    <input
                                        v-model="t.zone_label"
                                        type="text"
                                        placeholder="Mis. Zona Utama Festival"
                                        class="mt-1 w-full rounded-lg border bg-background px-2.5 py-1.5 text-xs font-semibold"
                                    />
                                </div>
                            </div>

                            <div class="border-t border-dashed pt-3">
                                <div class="flex items-center justify-between gap-2">
                                    <label class="text-[10px] font-bold text-muted-foreground">
                                        Poin Ketentuan &amp; Fasilitas ({{ t.benefits.length }})
                                    </label>
                                    <button
                                        type="button"
                                        @click="addTierBenefit(t)"
                                        :disabled="t.benefits.length >= 12"
                                        class="inline-flex cursor-pointer items-center gap-1 rounded-md border bg-background px-2 py-0.5 text-[10px] font-bold hover:bg-muted disabled:opacity-45"
                                    >
                                        <Plus class="h-3 w-3" /> Tambah Poin
                                    </button>
                                </div>
                                <div class="mt-1.5 grid grid-cols-1 gap-1.5 md:grid-cols-2">
                                    <div v-for="(_b, bIdx) in t.benefits" :key="`tier-${t.id}-b-${bIdx}`" class="flex items-center gap-1.5">
                                        <input
                                            v-model="t.benefits[bIdx]"
                                            type="text"
                                            placeholder="Tulis fasilitas / ketentuan tiket..."
                                            class="w-full rounded-lg border bg-background px-2.5 py-1.5 text-xs"
                                        />
                                        <button
                                            type="button"
                                            @click="removeTierBenefit(t, bIdx)"
                                            title="Hapus poin"
                                            class="shrink-0 cursor-pointer rounded-lg border border-rose-500/30 bg-rose-500/10 p-1.5 text-rose-600 hover:bg-rose-500/20 dark:text-rose-300"
                                        >
                                            <Trash2 class="h-3 w-3" />
                                        </button>
                                    </div>
                                    <div
                                        v-if="t.benefits.length === 0"
                                        class="rounded-lg border border-dashed px-2.5 py-1.5 text-[11px] text-muted-foreground md:col-span-2"
                                    >
                                        Belum ada poin tambahan. Klik "+ Tambah Poin" jika ingin menambah.
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Upgrade Rules -->
                <div class="shadow-xs rounded-2xl border bg-card p-5">
                    <h2 class="mb-3 text-sm font-black">Aturan Biaya Upgrade Kelas (Selisih Harga / Fee / Flat)</h2>
                    <div class="space-y-2.5">
                        <div v-for="r in ruleEdits" :key="r.id" class="grid grid-cols-2 items-center gap-3 rounded-xl border p-3 md:grid-cols-6">
                            <div class="col-span-2 text-xs font-extrabold md:col-span-1">{{ r.from_name }} → {{ r.to_name }}</div>
                            <div class="col-span-2 md:col-span-1">
                                <FloatingSelect
                                    v-model="r.calculation_mode"
                                    compact
                                    theme="admin"
                                    :options="[
                                        { value: 'diff_plus_fee', label: 'Selisih Harga + Fee' },
                                        { value: 'fixed_amount', label: 'Tarif Upgrade Flat' },
                                    ]"
                                />
                            </div>
                            <div>
                                <label class="text-[10px] text-muted-foreground">Biaya Tambahan (upgrade_fee)</label>
                                <input
                                    v-model.number="r.upgrade_fee"
                                    type="number"
                                    class="w-full rounded-lg border bg-background px-2.5 py-1.5 text-xs font-bold md:py-1"
                                />
                            </div>
                            <div>
                                <label class="text-[10px] text-muted-foreground">Nominal Flat (Jika Mode Flat)</label>
                                <input
                                    v-model.number="r.fixed_upgrade_price"
                                    type="number"
                                    class="w-full rounded-lg border bg-background px-2.5 py-1.5 text-xs font-bold md:py-1"
                                />
                            </div>
                            <label class="col-span-2 flex items-center gap-1.5 text-xs font-semibold md:col-span-1">
                                <input v-model="r.is_active" type="checkbox" /> Aktif
                            </label>
                            <button
                                type="button"
                                @click="saveRule(r)"
                                :disabled="savingKey === `rule-${r.id}`"
                                :class="[
                                    'col-span-2 inline-flex cursor-pointer items-center justify-center gap-1.5 rounded-xl px-3 py-2.5 text-xs font-black transition-all duration-150 active:scale-95 disabled:opacity-60 md:col-span-1 md:py-2',
                                    savedKey === `rule-${r.id}` ? 'bg-emerald-600 text-white' : 'bg-primary text-primary-foreground',
                                ]"
                            >
                                <Loader2 v-if="savingKey === `rule-${r.id}`" class="h-3.5 w-3.5 animate-spin" />
                                <Check v-else-if="savedKey === `rule-${r.id}`" class="h-3.5 w-3.5" />
                                <span>{{
                                    savingKey === `rule-${r.id}` ? 'Menyimpan...' : savedKey === `rule-${r.id}` ? 'Tersimpan' : 'Simpan Rule'
                                }}</span>
                            </button>
                        </div>
                    </div>
                </div>

                <!-- Konten Halaman & Catatan Kursi /e-ticket -->
                <div class="shadow-xs space-y-4 rounded-2xl border bg-card p-5">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <h2 class="text-sm font-black">Konten Halaman e-Ticket (`/e-ticket`) &amp; Catatan Posisi Kursi</h2>
                        <button
                            type="button"
                            @click="saveCms"
                            :disabled="cmsForm.processing"
                            class="inline-flex cursor-pointer items-center justify-center gap-1.5 rounded-xl bg-emerald-600 px-4 py-2 text-xs font-black text-white transition-all duration-150 active:scale-95 disabled:opacity-60"
                        >
                            <Loader2 v-if="cmsForm.processing" class="h-3.5 w-3.5 animate-spin" />
                            <Check v-else-if="savedKey === 'cms'" class="h-3.5 w-3.5" />
                            <Save v-else class="h-3.5 w-3.5" />
                            <span>{{ cmsForm.processing ? 'Menyimpan...' : savedKey === 'cms' ? 'Tersimpan' : 'Simpan Konten e-Ticket' }}</span>
                        </button>
                    </div>
                    <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
                        <div>
                            <label class="mb-1 block text-xs font-bold">Judul Utama Halaman `/e-ticket`</label>
                            <input
                                v-model="cmsForm.eticket_headline"
                                type="text"
                                class="w-full rounded-xl border bg-background px-3 py-2 text-xs font-bold"
                            />
                        </div>
                        <div>
                            <label class="mb-1 block text-xs font-bold">Subjudul Halaman `/e-ticket`</label>
                            <input
                                v-model="cmsForm.eticket_subheadline"
                                type="text"
                                class="w-full rounded-xl border bg-background px-3 py-2 text-xs"
                            />
                        </div>
                    </div>
                    <div class="grid grid-cols-1 gap-3 md:grid-cols-2">
                        <div v-for="code in ['FESTIVAL', 'VIP2', 'VIP1', 'VVIP']" :key="code">
                            <label class="mb-1 block text-[11px] font-bold text-muted-foreground">Catatan Posisi Kursi {{ code }}</label>
                            <input v-model="cmsForm.tier_notes[code]" type="text" class="w-full rounded-xl border bg-background px-3 py-2 text-xs" />
                        </div>
                    </div>
                </div>
            </div>

            <!-- SECTION 2B: FAMILIES (KK WALI MURID LINTAS PAUD / SD / SMP) -->
            <div v-else-if="activeSection === 'families'" class="space-y-5">
                <!-- Info & Ringkasan 3 Unit -->
                <div class="grid grid-cols-2 gap-2.5 sm:grid-cols-3 lg:grid-cols-6">
                    <div class="shadow-2xs rounded-2xl border bg-card p-3.5">
                        <div class="text-[11px] font-semibold text-muted-foreground">Total Wali Murid</div>
                        <div class="mt-1 text-xl font-black tabular-nums">{{ familyStats.totalKk }}</div>
                    </div>
                    <div class="shadow-2xs rounded-2xl border bg-card p-3.5">
                        <div class="text-[11px] font-semibold text-muted-foreground">Total Siswa</div>
                        <div class="mt-1 text-xl font-black tabular-nums text-primary">{{ familyStats.totalStudents }}</div>
                    </div>
                    <div class="shadow-2xs rounded-2xl border bg-card p-3.5">
                        <div class="text-[11px] font-semibold text-muted-foreground">Unit PAUD</div>
                        <div class="mt-1 text-xl font-black tabular-nums text-emerald-600">{{ familyStats.paud }}</div>
                    </div>
                    <div class="shadow-2xs rounded-2xl border bg-card p-3.5">
                        <div class="text-[11px] font-semibold text-muted-foreground">Unit SD</div>
                        <div class="mt-1 text-xl font-black tabular-nums text-sky-600">{{ familyStats.sd }}</div>
                    </div>
                    <div class="shadow-2xs rounded-2xl border bg-card p-3.5">
                        <div class="text-[11px] font-semibold text-muted-foreground">Unit SMP</div>
                        <div class="mt-1 text-xl font-black tabular-nums text-amber-600">{{ familyStats.smp }}</div>
                    </div>
                    <div class="shadow-2xs rounded-2xl border bg-card p-3.5">
                        <div class="text-[11px] font-semibold text-muted-foreground">Wali &gt; 1 Anak</div>
                        <div class="mt-1 text-xl font-black tabular-nums text-violet-600">{{ familyStats.multiChild }}</div>
                    </div>
                </div>

                <!-- Sub-Tabs Menu Wali Murid -->
                <div class="shadow-2xs flex flex-wrap items-center gap-2 rounded-2xl border border-slate-200/80 bg-card p-2 dark:border-border">
                    <button
                        type="button"
                        @click="familiesTab = 'list'"
                        :class="[
                            'inline-flex cursor-pointer items-center gap-2 rounded-xl px-4 py-2 text-xs font-extrabold transition',
                            familiesTab === 'list'
                                ? 'bg-primary text-primary-foreground shadow-sm'
                                : 'text-muted-foreground hover:bg-muted/60 hover:text-foreground',
                        ]"
                    >
                        <UserCog class="h-3.5 w-3.5" />
                        <span>Daftar Wali Murid</span>
                        <span
                            :class="[
                                'rounded-full px-2 py-0.5 text-[10px] font-black',
                                familiesTab === 'list' ? 'bg-white/20 text-white' : 'bg-muted text-foreground',
                            ]"
                        >
                            {{ families.length }}
                        </span>
                    </button>

                    <button
                        type="button"
                        @click="familiesTab = 'create'"
                        :class="[
                            'inline-flex cursor-pointer items-center gap-2 rounded-xl px-4 py-2 text-xs font-extrabold transition',
                            familiesTab === 'create'
                                ? 'bg-primary text-primary-foreground shadow-sm'
                                : 'text-muted-foreground hover:bg-muted/60 hover:text-foreground',
                        ]"
                    >
                        <Plus class="h-3.5 w-3.5" />
                        <span>{{ editingFamilyKk ? `Edit Data (${editingFamilyKk})` : 'Tambah Data' }}</span>
                    </button>

                    <button
                        type="button"
                        @click="familiesTab = 'import'"
                        :class="[
                            'inline-flex cursor-pointer items-center gap-2 rounded-xl px-4 py-2 text-xs font-extrabold transition',
                            familiesTab === 'import'
                                ? 'bg-emerald-600 text-white shadow-sm'
                                : 'text-muted-foreground hover:bg-muted/60 hover:text-foreground',
                        ]"
                    >
                        <FileSpreadsheet class="h-3.5 w-3.5" />
                        <span>Import CSV / Excel</span>
                    </button>
                </div>

                <!-- Import CSV / Excel XLSX Card -->
                <form
                    v-if="familiesTab === 'import'"
                    @submit.prevent="submitFamilyImport"
                    class="shadow-xs overflow-hidden rounded-2xl border border-emerald-500/30 bg-card"
                >
                    <div class="flex flex-col justify-between gap-3 border-b bg-emerald-500/[0.04] px-5 py-4 sm:flex-row sm:items-center">
                        <div>
                            <h2 class="flex items-center gap-2 text-sm font-black text-foreground">
                                <span
                                    class="flex h-7 w-7 items-center justify-center rounded-lg bg-emerald-500/15 text-emerald-700 dark:text-emerald-300"
                                >
                                    <FileSpreadsheet class="h-4 w-4" />
                                </span>
                                <span>Import Data Wali Murid &amp; Siswa (CSV / Excel XLSX)</span>
                            </h2>
                            <p class="mt-1 text-[11px] leading-relaxed text-muted-foreground">
                                Pengelompokan otomatis berdasarkan <strong>Nomor KK</strong>. Jika 1 wali memiliki &gt;1 anak (di 1 unit yang sama
                                atau lintas PAUD/SD/SMP), gunakan Nomor KK yang sama agar otomatis tergabung dalam 1 akun keluarga.
                            </p>
                        </div>
                        <a
                            href="/admin/families/template"
                            class="shadow-2xs inline-flex h-9 shrink-0 items-center justify-center gap-1.5 rounded-xl border border-emerald-500/35 bg-background px-3.5 text-xs font-extrabold text-emerald-700 transition hover:bg-emerald-500/10 dark:text-emerald-300"
                        >
                            <Download class="h-3.5 w-3.5" />
                            <span>Unduh Template CSV</span>
                        </a>
                    </div>

                    <div class="space-y-4 p-5">
                        <div class="grid grid-cols-1 gap-4 md:grid-cols-12 md:items-start">
                            <div class="md:col-span-6">
                                <label class="mb-1.5 block text-[11px] font-bold text-foreground"> Pilih File (.csv, .txt, atau .xlsx) </label>
                                <label
                                    class="flex h-10 w-full cursor-pointer items-center gap-3 rounded-xl border border-dashed border-emerald-500/45 bg-emerald-500/[0.03] px-3 transition hover:border-emerald-500 hover:bg-emerald-500/[0.07]"
                                >
                                    <span
                                        class="inline-flex shrink-0 items-center gap-1.5 rounded-lg bg-emerald-600/15 px-2.5 py-1 text-[11px] font-extrabold text-emerald-700 dark:text-emerald-300"
                                    >
                                        <Upload class="h-3 w-3" />
                                        <span>Pilih File</span>
                                    </span>
                                    <span class="truncate text-xs font-medium text-foreground">
                                        {{ familyImportForm.file ? familyImportForm.file.name : 'Belum ada file dipilih (.xlsx / .csv)' }}
                                    </span>
                                    <input type="file" accept=".csv,.txt,.xlsx" @change="onFamilyImportFileChange" required class="sr-only" />
                                </label>
                            </div>

                            <div class="md:col-span-4">
                                <label class="mb-1.5 block text-[11px] font-bold text-foreground">Unit Default (Jika Kolom Unit Kosong)</label>
                                <FloatingSelect
                                    v-model="familyImportForm.default_unit"
                                    compact
                                    theme="admin"
                                    :options="[
                                        { value: 'AUTO', label: 'Sesuai Kolom Unit di File' },
                                        { value: 'PAUD', label: 'PAUD (KB / PG / TK / TPA)' },
                                        { value: 'SD', label: 'SD' },
                                        { value: 'SMP', label: 'SMP' },
                                    ]"
                                />
                            </div>

                            <div class="md:col-span-2">
                                <label class="mb-1.5 block text-[11px] font-bold text-foreground">Kuota Tiket</label>
                                <input
                                    v-model.number="familyImportForm.default_max_free_tickets"
                                    type="number"
                                    min="1"
                                    max="10"
                                    class="h-10 w-full rounded-xl border bg-background px-3 text-xs font-bold tabular-nums"
                                />
                            </div>
                        </div>

                        <div class="flex flex-col justify-between gap-3 rounded-xl border bg-muted/25 px-4 py-3 sm:flex-row sm:items-center">
                            <p class="text-[11px] text-muted-foreground">
                                Tips Excel: format kolom <code class="rounded bg-background px-1.5 py-0.5 font-mono text-[10px]">no_kk</code> sebagai
                                <strong>Text</strong> agar 16 digit tidak berubah menjadi angka eksponen.
                            </p>
                            <button
                                type="submit"
                                :disabled="familyImportForm.processing || !familyImportForm.file"
                                class="inline-flex h-10 shrink-0 cursor-pointer items-center justify-center gap-2 rounded-xl bg-emerald-600 px-5 text-xs font-black text-white shadow-sm transition hover:bg-emerald-500 active:scale-95 disabled:cursor-not-allowed disabled:opacity-50"
                            >
                                <Loader2 v-if="familyImportForm.processing" class="h-3.5 w-3.5 animate-spin" />
                                <Upload v-else class="h-3.5 w-3.5" />
                                <span>{{ familyImportForm.processing ? 'Mengimpor Data...' : 'Import Sekarang' }}</span>
                            </button>
                        </div>

                        <p v-if="familyImportForm.errors.file" class="text-xs font-bold text-rose-600">
                            {{ familyImportForm.errors.file }}
                        </p>

                        <div
                            v-if="importSummary"
                            class="rounded-xl border border-emerald-500/30 bg-emerald-500/5 p-3.5 text-xs text-emerald-900 dark:text-emerald-200"
                        >
                            <div class="font-bold">
                                Ringkasan Import: {{ importSummary.imported_rows }} baris diproses · {{ importSummary.families_created }} data baru ·
                                {{ importSummary.families_updated }} data digabung · {{ importSummary.children_added }} siswa baru ditambahkan.
                            </div>
                            <ul v-if="importSummary.warnings.length > 0" class="mt-1 list-disc pl-4 text-[11px] text-amber-700 dark:text-amber-300">
                                <li v-for="(w, i) in importSummary.warnings" :key="i">{{ w }}</li>
                            </ul>
                        </div>
                    </div>
                </form>

                <!-- Tambah / Edit Manual Multi-Anak -->
                <form
                    v-if="familiesTab === 'create'"
                    @submit.prevent="createFamily"
                    class="shadow-xs space-y-3 rounded-2xl border bg-card p-4 sm:p-5"
                >
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <h2 class="flex items-center gap-2 text-sm font-black">
                            <Plus class="h-4 w-4 text-primary" />
                            <span>{{ editingFamilyKk ? `Edit Data Wali Murid (${editingFamilyKk})` : 'Tambah Data Wali Murid' }}</span>
                        </h2>
                        <button
                            v-if="editingFamilyKk"
                            type="button"
                            @click="cancelFamilyEdit"
                            class="cursor-pointer rounded-lg border px-2.5 py-1 text-[11px] font-bold hover:bg-muted"
                        >
                            Batal Edit
                        </button>
                    </div>

                    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4">
                        <div>
                            <label class="mb-1 block text-[11px] font-bold">Nomor KK</label>
                            <input
                                v-model="familyForm.kk_number"
                                type="text"
                                required
                                placeholder="3573011205120001"
                                class="w-full rounded-xl border bg-background px-3 py-2 font-mono text-xs"
                            />
                        </div>
                        <div>
                            <label class="mb-1 block text-[11px] font-bold">Nama Orang Tua / Wali</label>
                            <input
                                v-model="familyForm.parent_name"
                                type="text"
                                required
                                placeholder="Bapak / Ibu ..."
                                class="w-full rounded-xl border bg-background px-3 py-2 text-xs"
                            />
                        </div>
                        <div>
                            <label class="mb-1 block text-[11px] font-bold">No. WA</label>
                            <input
                                v-model="familyForm.phone"
                                type="text"
                                placeholder="0812xxxxxxxx"
                                class="w-full rounded-xl border bg-background px-3 py-2 text-xs"
                            />
                        </div>
                        <div>
                            <label class="mb-1 block text-[11px] font-bold">Kuota Tiket Gratis</label>
                            <input
                                v-model.number="familyForm.max_free_tickets"
                                type="number"
                                min="1"
                                max="10"
                                required
                                class="w-full rounded-xl border bg-background px-3 py-2 text-xs font-bold"
                            />
                        </div>
                    </div>

                    <div class="space-y-2 rounded-2xl border bg-muted/20 p-3">
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-xs font-extrabold">Daftar Siswa / Anak ({{ familyForm.children.length }})</span>
                            <button
                                type="button"
                                @click="addChildRow"
                                class="inline-flex cursor-pointer items-center gap-1 rounded-lg border bg-background px-2.5 py-1 text-[11px] font-bold text-primary hover:bg-muted"
                            >
                                <Plus class="h-3 w-3" /> Tambah Anak
                            </button>
                        </div>

                        <div
                            v-for="(child, cIdx) in familyForm.children"
                            :key="cIdx"
                            class="grid grid-cols-1 gap-2 rounded-xl border border-border/60 bg-background/60 p-2.5 sm:grid-cols-12 sm:items-center sm:border-0 sm:bg-transparent sm:p-0"
                        >
                            <input
                                v-model="child.name"
                                type="text"
                                placeholder="Nama Siswa (Cth: Aisyah Humaira)"
                                class="rounded-xl border bg-background px-3 py-2 text-xs sm:col-span-3"
                            />
                            <input
                                v-model="child.nis"
                                type="text"
                                placeholder="NIS (Opsional)"
                                class="rounded-xl border bg-background px-3 py-2 font-mono text-xs sm:col-span-2"
                            />
                            <input
                                v-model="child.birth_date"
                                type="date"
                                title="Tanggal lahir siswa untuk verifikasi wali murid"
                                class="rounded-xl border bg-background px-2.5 py-2 text-xs sm:col-span-2"
                            />
                            <div class="sm:col-span-2">
                                <FloatingSelect
                                    v-model="child.unit"
                                    compact
                                    theme="admin"
                                    :options="[
                                        { value: 'PAUD', label: 'PAUD' },
                                        { value: 'SD', label: 'SD' },
                                        { value: 'SMP', label: 'SMP' },
                                    ]"
                                />
                            </div>
                            <input
                                v-model="child.class_name"
                                type="text"
                                placeholder="Kelas (Cth: SD 3)"
                                class="rounded-xl border bg-background px-3 py-2 text-xs sm:col-span-2"
                            />
                            <button
                                type="button"
                                @click="removeChildRow(cIdx)"
                                title="Hapus baris anak"
                                class="inline-flex h-8 cursor-pointer items-center justify-center rounded-xl border border-rose-200 px-2.5 text-[11px] font-bold text-rose-600 hover:bg-rose-50 sm:col-span-1"
                            >
                                <Trash2 class="h-3.5 w-3.5" />
                            </button>
                        </div>
                    </div>

                    <div
                        v-if="editingFamilyKk"
                        class="rounded-xl border border-amber-200 bg-amber-50/70 px-3 py-2 text-[11px] font-medium text-amber-800 dark:border-amber-900/50 dark:bg-amber-950/30 dark:text-amber-300"
                    >
                        Jika <strong>Nomor KK</strong> diubah menjadi nomor KK yang sudah terdaftar di edisi ini, sistem akan otomatis menggabungkan
                        daftar siswa &amp; akun tertaut ke data wali murid tujuan tersebut.
                    </div>

                    <div
                        v-if="Object.keys(familyForm.errors).length > 0"
                        class="rounded-xl border border-rose-200 bg-rose-50 px-3 py-2 text-[11px] font-bold text-rose-700"
                    >
                        {{ Object.values(familyForm.errors)[0] }}
                    </div>

                    <div class="flex justify-end">
                        <button
                            type="submit"
                            :disabled="familyForm.processing"
                            class="inline-flex cursor-pointer items-center justify-center gap-1.5 rounded-xl bg-primary px-5 py-2.5 text-xs font-black text-primary-foreground transition-all duration-150 active:scale-95 disabled:opacity-60"
                        >
                            <Loader2 v-if="familyForm.processing" class="h-3.5 w-3.5 animate-spin" />
                            <Save v-else class="h-3.5 w-3.5" />
                            <span>{{ familyForm.processing ? 'Menyimpan...' : editingFamilyKk ? 'Perbarui Data' : '+ Simpan Wali Murid' }}</span>
                        </button>
                    </div>
                </form>

                <!-- Daftar Wali Murid -->
                <div
                    v-if="familiesTab === 'list'"
                    class="shadow-2xs rounded-3xl border border-slate-200/80 bg-card p-4 dark:border-border sm:rounded-2xl sm:p-5"
                >
                    <div class="mb-3 flex flex-col justify-between gap-2.5 lg:flex-row lg:items-center">
                        <div>
                            <h2 class="text-sm font-black">Daftar Wali Murid ({{ filteredFamilies.length }} / {{ families.length }})</h2>
                            <div class="mt-2 flex flex-wrap gap-1.5">
                                <button
                                    v-for="uf in [
                                        { id: 'ALL', label: 'Semua Unit' },
                                        { id: 'PAUD', label: 'PAUD' },
                                        { id: 'SD', label: 'SD' },
                                        { id: 'SMP', label: 'SMP' },
                                        { id: 'MULTI', label: '>1 Anak' },
                                    ]"
                                    :key="uf.id"
                                    type="button"
                                    @click="familyUnitFilter = uf.id as typeof familyUnitFilter"
                                    :class="[
                                        'cursor-pointer rounded-full px-3 py-1 text-[11px] font-bold transition',
                                        familyUnitFilter === uf.id
                                            ? 'bg-primary text-primary-foreground'
                                            : 'border bg-background text-muted-foreground hover:text-foreground',
                                    ]"
                                >
                                    {{ uf.label }}
                                </button>
                            </div>
                        </div>
                        <div class="relative w-full lg:w-72">
                            <Search class="pointer-events-none absolute left-3 top-2.5 h-3.5 w-3.5 text-muted-foreground" />
                            <input
                                v-model="familySearch"
                                type="text"
                                placeholder="Cari No. KK, nama wali, anak, kelas..."
                                class="h-9 w-full rounded-xl border bg-background pl-8 pr-3 text-xs"
                            />
                        </div>
                    </div>

                    <div class="table-scrollbar max-h-[62vh] space-y-2.5 overflow-y-auto pr-1 md:hidden">
                        <div
                            v-for="(fam, idx) in filteredFamilies"
                            :key="`mob-fam-${fam.id}`"
                            class="space-y-2 rounded-2xl border border-slate-200/80 bg-muted/20 p-3.5 text-xs dark:border-border"
                        >
                            <div class="flex items-start justify-between gap-2">
                                <div class="min-w-0">
                                    <div class="flex flex-wrap items-center gap-1.5">
                                        <span class="rounded bg-muted px-1.5 py-0.5 font-mono text-[10px] font-bold text-muted-foreground"
                                            >#{{ idx + 1 }}</span
                                        >
                                        <span class="font-bold">{{ fam.parent_name }}</span>
                                        <span
                                            v-if="!fam.is_active"
                                            class="rounded-full bg-rose-500/15 px-2 py-0.5 text-[9px] font-bold text-rose-700"
                                        >
                                            Nonaktif
                                        </span>
                                    </div>
                                    <div class="mt-0.5 font-mono text-[11px] font-bold text-muted-foreground">
                                        {{ fam.kk_number }}
                                    </div>
                                </div>
                                <span class="shrink-0 rounded-full bg-primary/10 px-2.5 py-0.5 text-[10px] font-extrabold text-primary">
                                    {{ fam.claimed_count }}/{{ fam.max_free_tickets }} tiket
                                </span>
                            </div>

                            <div class="flex flex-wrap gap-1">
                                <span
                                    v-for="(c, cIdx) in fam.children"
                                    :key="cIdx"
                                    class="inline-flex items-center gap-1 rounded-full border bg-background px-2 py-0.5 text-[10px] font-semibold"
                                >
                                    <span class="font-bold text-primary">{{ normalizeChildUnit(c.unit) }}</span>
                                    <span>{{ c.name }}</span>
                                    <span v-if="c.class_name && c.class_name !== '-'" class="text-muted-foreground">({{ c.class_name }})</span>
                                    <span v-if="c.nis" class="font-mono text-[9px] text-emerald-700 dark:text-emerald-300">· NIS {{ c.nis }}</span>
                                    <span v-if="c.birth_date" class="text-[9px] text-muted-foreground">· {{ c.birth_date }}</span>
                                </span>
                                <span v-if="fam.children.length === 0" class="text-[11px] text-muted-foreground">Belum ada data siswa</span>
                            </div>

                            <div class="flex items-center justify-between gap-2 border-t pt-2 text-[11px]">
                                <span class="text-muted-foreground">WA: {{ fam.phone || '-' }}</span>
                                <div class="flex items-center gap-1.5">
                                    <button
                                        type="button"
                                        @click="editFamilyRow(fam)"
                                        class="cursor-pointer rounded-lg border bg-background px-2.5 py-1 text-[10px] font-bold"
                                    >
                                        Edit
                                    </button>
                                    <button
                                        type="button"
                                        @click="toggleFamilyStatus(fam.id)"
                                        class="cursor-pointer rounded-lg border bg-background px-2.5 py-1 text-[10px] font-bold"
                                    >
                                        {{ fam.is_active ? 'Nonaktifkan' : 'Aktifkan' }}
                                    </button>
                                    <button
                                        type="button"
                                        @click="deleteFamilyRow(fam)"
                                        class="cursor-pointer rounded-lg border border-rose-200 px-2 py-1 text-[10px] font-bold text-rose-600"
                                    >
                                        Hapus
                                    </button>
                                </div>
                            </div>
                        </div>
                        <div v-if="filteredFamilies.length === 0" class="py-6 text-center text-xs text-muted-foreground">
                            Data Wali Murid tidak ditemukan.
                        </div>
                    </div>

                    <div class="table-scrollbar hidden max-h-[62vh] overflow-auto rounded-xl border border-slate-200/80 dark:border-border md:block">
                        <table class="w-full text-left text-xs">
                            <thead class="sticky top-0 z-10 border-b bg-slate-50 dark:bg-slate-900">
                                <tr class="text-[11px] uppercase text-muted-foreground">
                                    <th class="w-12 py-2.5 pl-3 pr-2">No</th>
                                    <th class="py-2.5 pr-3">Nomor KK</th>
                                    <th class="py-2.5 pr-3">Nama Wali</th>
                                    <th class="py-2.5 pr-3">WA</th>
                                    <th class="py-2.5 pr-3">Siswa &amp; Unit</th>
                                    <th class="py-2.5 pr-3">Hak Tiket</th>
                                    <th class="py-2.5 pl-2 pr-3 text-right">Aksi</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y">
                                <tr
                                    v-for="(fam, idx) in filteredFamilies"
                                    :key="fam.id"
                                    :class="['hover:bg-muted/25', { 'opacity-60': !fam.is_active }]"
                                >
                                    <td class="py-2.5 pl-3 pr-2 font-mono text-[11px] tabular-nums text-muted-foreground">{{ idx + 1 }}</td>
                                    <td class="py-2.5 pr-3 font-mono font-bold">{{ fam.kk_number }}</td>
                                    <td class="py-2.5 pr-3 font-semibold">
                                        {{ fam.parent_name }}
                                        <span
                                            v-if="!fam.is_active"
                                            class="ml-1 rounded-full bg-rose-500/15 px-2 py-0.5 text-[10px] font-bold text-rose-700"
                                        >
                                            Nonaktif
                                        </span>
                                    </td>
                                    <td class="py-2.5 pr-3">{{ fam.phone || '-' }}</td>
                                    <td class="py-2.5 pr-3">
                                        <div class="flex flex-wrap gap-1">
                                            <span
                                                v-for="(c, cIdx) in fam.children"
                                                :key="cIdx"
                                                class="inline-flex items-center gap-1 rounded-full border bg-muted/40 px-2 py-0.5 text-[10px]"
                                            >
                                                <strong class="text-primary">{{ normalizeChildUnit(c.unit) }}</strong>
                                                <span>{{ c.name }}</span>
                                                <span v-if="c.class_name && c.class_name !== '-'" class="text-muted-foreground">
                                                    ({{ c.class_name }})
                                                </span>
                                                <span v-if="c.nis" class="font-mono text-[9px] text-emerald-700 dark:text-emerald-300">
                                                    · NIS {{ c.nis }}
                                                </span>
                                                <span v-if="c.birth_date" class="text-[9px] text-muted-foreground"> · {{ c.birth_date }} </span>
                                            </span>
                                            <span v-if="fam.children.length === 0" class="text-muted-foreground">-</span>
                                        </div>
                                    </td>
                                    <td class="whitespace-nowrap py-2.5 pr-3 font-bold">
                                        {{ fam.claimed_count }} / {{ fam.max_free_tickets }} terpakai
                                    </td>
                                    <td class="whitespace-nowrap py-2.5 pl-2 pr-3 text-right">
                                        <div class="inline-flex items-center gap-1.5">
                                            <button
                                                type="button"
                                                @click="editFamilyRow(fam)"
                                                class="cursor-pointer rounded-lg border px-2.5 py-1 text-[11px] font-bold hover:bg-muted"
                                            >
                                                Edit
                                            </button>
                                            <button
                                                type="button"
                                                @click="toggleFamilyStatus(fam.id)"
                                                class="cursor-pointer rounded-lg border px-2.5 py-1 text-[11px] font-bold hover:bg-muted"
                                            >
                                                {{ fam.is_active ? 'Nonaktifkan' : 'Aktifkan' }}
                                            </button>
                                            <button
                                                type="button"
                                                @click="deleteFamilyRow(fam)"
                                                class="cursor-pointer rounded-lg border border-rose-200 px-2 py-1 text-[11px] font-bold text-rose-600 hover:bg-rose-50"
                                            >
                                                Hapus
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                                <tr v-if="filteredFamilies.length === 0">
                                    <td colspan="7" class="py-6 text-center text-muted-foreground">Data Wali Murid tidak ditemukan.</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <!-- SECTION 3: INFO BOOTH & BAZAR (TENANT, MENU, & KONTEN /info-booth) -->
            <div v-else-if="activeSection === 'bazar'" class="space-y-6">
                <!-- Pendaftaran Tenant Publik (Menunggu Verifikasi / ACC) -->
                <div
                    v-if="pendingTenants.length > 0"
                    class="shadow-xs space-y-3 rounded-2xl border border-amber-500/40 bg-amber-500/[0.06] p-4 sm:p-5"
                >
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div>
                            <div class="flex items-center gap-2">
                                <span class="rounded-full bg-amber-500 px-2.5 py-0.5 text-[10px] font-black text-slate-950">
                                    {{ pendingTenants.length }} PENDAFTAR BARU
                                </span>
                                <h2 class="text-sm font-black text-foreground">Pendaftaran Tenant dari Halaman Publik (`/info-booth`)</h2>
                            </div>
                            <p class="mt-0.5 text-[11px] text-muted-foreground">
                                Verifikasi pengajuan booth, tentukan/konfirmasi nomor booth final, lalu aktifkan agar akun kasir Tenant bisa login
                                &amp; mengelola menu.
                            </p>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 gap-3 lg:grid-cols-2">
                        <div
                            v-for="pt in pendingTenants"
                            :key="`pending-${pt.id}`"
                            class="space-y-3 rounded-2xl border border-amber-500/30 bg-card p-4"
                        >
                            <div class="flex items-start justify-between gap-3">
                                <div class="min-w-0">
                                    <div class="flex flex-wrap items-center gap-1.5">
                                        <span class="truncate text-sm font-black text-foreground">{{ pt.name }}</span>
                                        <span class="rounded-full bg-muted px-2 py-0.5 text-[10px] font-bold text-muted-foreground">
                                            {{ pt.category || 'Kuliner' }}
                                        </span>
                                    </div>
                                    <div class="mt-0.5 text-[11px] text-muted-foreground">
                                        Pilihan Booth Pendaftar: <strong>{{ pt.booth_number || 'Menunggu Penempatan' }}</strong>
                                    </div>
                                    <div class="mt-1 space-y-0.5 text-[11px] text-muted-foreground">
                                        <div>
                                            PIC: <strong class="text-foreground">{{ pt.operator_name || '-' }}</strong> ·
                                            <span class="font-mono">{{ pt.operator_phone || '-' }}</span>
                                        </div>
                                        <div class="truncate">
                                            Login Kasir: <span class="font-mono">{{ pt.operator_email || '-' }}</span>
                                            <span v-if="pt.created_at"> · {{ pt.created_at }}</span>
                                        </div>
                                    </div>
                                    <p v-if="pt.description" class="mt-1.5 rounded-lg bg-muted/40 px-2.5 py-1.5 text-[11px] text-muted-foreground">
                                        {{ pt.description }}
                                    </p>
                                </div>
                            </div>

                            <div class="flex flex-col gap-2 border-t pt-3 sm:flex-row sm:items-center">
                                <div class="min-w-0 flex-1">
                                    <FloatingSelect
                                        :model-value="getApproveBoothValue(pt)"
                                        @update:model-value="(val) => (approveBoothOverrides[pt.id] = String(val))"
                                        compact
                                        theme="admin"
                                        placeholder="Pilih Nomor Booth Final"
                                        :options="[
                                            ...(extractBoothCode(pt.booth_number)
                                                ? [
                                                      {
                                                          value: extractBoothCode(pt.booth_number),
                                                          label: `${extractBoothCode(pt.booth_number)} (Pilihan Pendaftar)`,
                                                      },
                                                  ]
                                                : []),
                                            ...(props.availableBooths || []).map((b) => ({
                                                value: `Booth ${b.code}`,
                                                label: `Booth ${b.code} — ${b.zone}`,
                                            })),
                                        ]"
                                    />
                                </div>
                                <div class="flex shrink-0 items-center gap-1.5">
                                    <button
                                        type="button"
                                        @click="approveTenant(pt)"
                                        class="inline-flex cursor-pointer items-center gap-1.5 rounded-xl bg-emerald-600 px-3.5 py-2 text-xs font-black text-white shadow-sm transition hover:bg-emerald-500 active:scale-95"
                                    >
                                        <Check class="h-3.5 w-3.5" />
                                        <span>Setujui &amp; Aktifkan</span>
                                    </button>
                                    <button
                                        type="button"
                                        @click="rejectPendingTenant(pt)"
                                        class="inline-flex cursor-pointer items-center gap-1 rounded-xl border border-rose-300 bg-background px-3 py-2 text-xs font-bold text-rose-600 transition hover:bg-rose-50"
                                    >
                                        <Trash2 class="h-3.5 w-3.5" />
                                        <span>Tolak</span>
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Tambah Tenant Manual oleh Admin -->
                <form @submit.prevent="createTenant" class="shadow-xs space-y-3 rounded-2xl border bg-card p-5">
                    <h2 class="flex items-center gap-2 text-sm font-black">
                        <Plus class="h-4 w-4 text-primary" /> Daftarkan Tenant Bazar F&amp;B Baru
                    </h2>
                    <div class="grid grid-cols-1 gap-3 md:grid-cols-6">
                        <input
                            v-model="tenantForm.name"
                            type="text"
                            required
                            placeholder="Nama Tenant / Usaha"
                            class="rounded-xl border bg-background px-3 py-2 text-xs font-bold"
                        />
                        <input
                            v-model="tenantForm.booth_number"
                            type="text"
                            required
                            placeholder="No. Booth (Cth: Booth C-02)"
                            class="rounded-xl border bg-background px-3 py-2 text-xs"
                        />
                        <input
                            v-model="tenantForm.category"
                            type="text"
                            placeholder="Kategori"
                            class="rounded-xl border bg-background px-3 py-2 text-xs"
                        />
                        <input
                            v-model="tenantForm.operator_name"
                            type="text"
                            required
                            placeholder="Nama Kasir"
                            class="rounded-xl border bg-background px-3 py-2 text-xs"
                        />
                        <input
                            v-model="tenantForm.operator_email"
                            type="email"
                            required
                            placeholder="Email Login Kasir"
                            class="rounded-xl border bg-background px-3 py-2 text-xs"
                        />
                        <button
                            type="submit"
                            :disabled="tenantForm.processing"
                            class="cursor-pointer rounded-xl bg-primary px-4 py-2 text-xs font-black text-primary-foreground"
                        >
                            + Tambah Tenant
                        </button>
                    </div>
                    <div class="flex flex-wrap items-center gap-2">
                        <input
                            v-model="tenantForm.logo_path"
                            type="text"
                            placeholder="URL Logo / Foto Usaha (opsional)"
                            class="min-w-[220px] flex-1 rounded-xl border bg-background px-3 py-2 text-xs"
                        />
                        <label
                            class="inline-flex cursor-pointer items-center gap-1.5 rounded-xl border bg-background px-3 py-2 text-xs font-bold hover:bg-muted"
                        >
                            <Upload class="h-3.5 w-3.5 text-primary" />
                            <span>{{ uploadingField === 'new-tenant-logo' ? 'Upload...' : 'Upload Logo Usaha' }}</span>
                            <input
                                type="file"
                                accept="image/*"
                                class="hidden"
                                @change="
                                    uploadMediaFile($event, 'tenants', 'new-tenant-logo', (url) => {
                                        tenantForm.logo_path = url;
                                    })
                                "
                            />
                        </label>
                    </div>
                </form>

                <!-- Daftar Tenant Aktif & Pengelolaan Booth / Menu / Stok -->
                <div class="grid grid-cols-1 gap-4 lg:grid-cols-2">
                    <div v-for="t in activeTenants" :key="t.id" class="shadow-xs space-y-3 rounded-2xl border bg-card p-4 sm:p-5">
                        <div class="flex flex-wrap items-start justify-between gap-2.5">
                            <div class="flex min-w-0 items-center gap-3">
                                <img
                                    v-if="t.logo_path"
                                    :src="t.logo_path"
                                    :alt="t.name"
                                    class="h-11 w-11 shrink-0 rounded-xl border bg-muted object-cover"
                                />
                                <span
                                    v-else
                                    class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl border bg-muted/40 text-muted-foreground"
                                >
                                    <UtensilsCrossed class="h-4 w-4" />
                                </span>
                                <div class="min-w-0">
                                    <h3 class="truncate text-sm font-black">{{ t.name }} ({{ t.booth_number }})</h3>
                                    <div class="truncate text-[11px] text-muted-foreground">
                                        Login Kasir: {{ t.operator_email || '-' }} · {{ t.category || 'Kuliner' }}
                                    </div>
                                </div>
                            </div>
                            <div class="flex shrink-0 flex-wrap items-center gap-1.5">
                                <button
                                    type="button"
                                    @click="toggleTenantOpen(t.id)"
                                    :class="[
                                        'inline-flex cursor-pointer items-center gap-1 rounded-full px-3 py-1 text-[10px] font-black transition active:scale-95',
                                        t.is_open
                                            ? 'bg-emerald-500/15 text-emerald-700 hover:bg-emerald-500/25 dark:text-emerald-300'
                                            : 'bg-rose-500/15 text-rose-600 hover:bg-rose-500/25',
                                    ]"
                                    title="Klik untuk Buka / Tutup Booth di Bazar Publik"
                                >
                                    <Power class="h-3 w-3" />
                                    <span>{{ t.is_open ? 'Booth BUKA' : 'Booth TUTUP' }}</span>
                                </button>
                            </div>
                        </div>

                        <!-- Profil Booth (Logo, Nama, No. Booth, Kategori) -->
                        <div class="grid grid-cols-1 gap-2 rounded-xl border bg-muted/20 p-2.5 text-xs sm:grid-cols-12">
                            <input
                                v-model="t.name"
                                type="text"
                                placeholder="Nama Usaha"
                                class="rounded-lg border bg-background px-2.5 py-1.5 text-xs font-bold sm:col-span-4"
                            />
                            <input
                                v-model="t.booth_number"
                                type="text"
                                placeholder="No. Booth"
                                class="rounded-lg border bg-background px-2.5 py-1.5 text-xs sm:col-span-3"
                            />
                            <input
                                v-model="t.category"
                                type="text"
                                placeholder="Kategori"
                                class="rounded-lg border bg-background px-2.5 py-1.5 text-xs sm:col-span-5"
                            />
                            <div class="flex flex-wrap items-center gap-1.5 sm:col-span-12">
                                <input
                                    v-model="t.logo_path"
                                    type="text"
                                    placeholder="URL Logo / Foto Usaha"
                                    class="min-w-[140px] flex-1 rounded-lg border bg-background px-2.5 py-1 text-[11px]"
                                />
                                <label
                                    class="inline-flex cursor-pointer items-center gap-1 rounded-lg border bg-background px-2.5 py-1 text-[10px] font-bold hover:bg-muted"
                                >
                                    <Upload class="h-3 w-3" />
                                    <span>{{ uploadingField === `tenant-logo-${t.id}` ? '...' : 'Logo' }}</span>
                                    <input
                                        type="file"
                                        accept="image/*"
                                        class="hidden"
                                        @change="
                                            uploadMediaFile($event, 'tenants', `tenant-logo-${t.id}`, (url) => {
                                                t.logo_path = url;
                                            })
                                        "
                                    />
                                </label>
                                <button
                                    type="button"
                                    @click="saveTenantProfile(t)"
                                    :disabled="savingKey === `tenant-${t.id}`"
                                    :class="[
                                        'inline-flex cursor-pointer items-center gap-1 rounded-lg px-2.5 py-1 text-[10px] font-bold transition active:scale-95 disabled:opacity-60',
                                        savedKey === `tenant-${t.id}`
                                            ? 'bg-emerald-600 text-white'
                                            : 'bg-secondary text-secondary-foreground hover:bg-primary hover:text-primary-foreground',
                                    ]"
                                >
                                    <Loader2 v-if="savingKey === `tenant-${t.id}`" class="h-3 w-3 animate-spin" />
                                    <Check v-else-if="savedKey === `tenant-${t.id}`" class="h-3 w-3" />
                                    <span>{{
                                        savingKey === `tenant-${t.id}`
                                            ? 'Menyimpan...'
                                            : savedKey === `tenant-${t.id}`
                                              ? 'Profil Tersimpan'
                                              : 'Simpan Profil'
                                    }}</span>
                                </button>
                            </div>
                        </div>

                        <!-- Daftar Menu & Stok -->
                        <div class="space-y-2 rounded-xl border bg-muted/20 p-3">
                            <div
                                v-for="m in t.menu_items"
                                :key="m.id"
                                class="flex flex-wrap items-center gap-2 border-b pb-2 text-xs last:border-b-0 last:pb-0"
                            >
                                <img
                                    v-if="m.image_path"
                                    :src="m.image_path"
                                    :alt="m.name"
                                    class="h-8 w-8 shrink-0 rounded-lg object-cover ring-1 ring-black/10"
                                />
                                <span
                                    v-else
                                    class="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg border bg-muted/40 text-muted-foreground"
                                >
                                    <UtensilsCrossed class="h-3.5 w-3.5" />
                                </span>
                                <input
                                    v-model="m.name"
                                    type="text"
                                    class="min-w-[120px] flex-1 rounded-lg border bg-background px-2 py-1 text-xs font-bold"
                                />
                                <input
                                    v-model.number="m.price"
                                    type="number"
                                    step="500"
                                    class="w-20 rounded-lg border bg-background px-2 py-1 text-xs font-bold"
                                />
                                <div class="flex items-center gap-1" title="Stok menu (kosongkan jika stok bebas / tidak dibatasi angka)">
                                    <span class="text-[10px] font-bold text-muted-foreground">Stok</span>
                                    <input
                                        :value="m.stock_qty ?? ''"
                                        @input="
                                            m.stock_qty =
                                                ($event.target as HTMLInputElement).value === ''
                                                    ? null
                                                    : Math.max(0, Number(($event.target as HTMLInputElement).value))
                                        "
                                        type="number"
                                        min="0"
                                        placeholder="∞"
                                        class="w-14 rounded-lg border bg-background px-1.5 py-1 text-center text-xs font-bold"
                                    />
                                    <span
                                        v-if="(m.reserved_qty || 0) > 0"
                                        class="rounded bg-amber-500/15 px-1.5 py-0.5 text-[9px] font-bold text-amber-700"
                                        title="Sedang ditahan oleh checkout yang menunggu bayar QRIS"
                                    >
                                        -{{ m.reserved_qty }}
                                    </span>
                                </div>
                                <input
                                    v-model="m.image_path"
                                    type="text"
                                    placeholder="URL foto"
                                    class="min-w-[110px] flex-1 rounded-lg border bg-background px-2 py-1 text-[11px] sm:w-28 sm:flex-none"
                                />
                                <label
                                    class="inline-flex cursor-pointer items-center gap-1 rounded-lg border bg-background px-2 py-1 text-[10px] font-bold hover:bg-muted"
                                >
                                    <Upload class="h-3 w-3" />
                                    <span>{{ uploadingField === `menu-${m.id}` ? '...' : 'Foto' }}</span>
                                    <input
                                        type="file"
                                        accept="image/*"
                                        class="hidden"
                                        @change="
                                            uploadMediaFile($event, 'menus', `menu-${m.id}`, (url) => {
                                                m.image_path = url;
                                            })
                                        "
                                    />
                                </label>
                                <button
                                    type="button"
                                    @click="saveMenuItem(m)"
                                    :disabled="savingKey === `menu-${m.id}`"
                                    :class="[
                                        'inline-flex cursor-pointer items-center gap-1 rounded-lg px-2.5 py-1 text-[10px] font-bold transition-all duration-150 active:scale-95 disabled:opacity-60',
                                        savedKey === `menu-${m.id}` ? 'bg-emerald-600 text-white' : 'bg-primary text-primary-foreground',
                                    ]"
                                >
                                    <Loader2 v-if="savingKey === `menu-${m.id}`" class="h-3 w-3 animate-spin" />
                                    <Check v-else-if="savedKey === `menu-${m.id}`" class="h-3 w-3" />
                                    <span>{{
                                        savingKey === `menu-${m.id}` ? 'Menyimpan...' : savedKey === `menu-${m.id}` ? 'Tersimpan' : 'Simpan'
                                    }}</span>
                                </button>
                                <button
                                    type="button"
                                    @click="toggleMenuItem(m.id)"
                                    :class="[
                                        'cursor-pointer rounded-lg px-2 py-1 text-[10px] font-bold',
                                        m.is_available && (m.stock_qty === null || (m.available_stock ?? m.stock_qty) > 0)
                                            ? 'bg-emerald-500/15 text-emerald-600'
                                            : 'bg-rose-500/15 text-rose-500',
                                    ]"
                                >
                                    {{ m.is_available && (m.stock_qty === null || (m.available_stock ?? m.stock_qty) > 0) ? 'Tersedia' : 'Habis' }}
                                </button>
                            </div>
                            <div v-if="t.menu_items.length === 0" class="py-2 text-center text-[11px] text-muted-foreground">
                                Belum ada menu. Tenant dapat menambahkan langsung lewat Portal Tenant atau tambahkan di bawah.
                            </div>
                        </div>

                        <!-- Quick Add Menu -->
                        <form @submit.prevent="createMenuItem(t.id)" class="flex flex-wrap items-center gap-2">
                            <input
                                v-model="ensureMenuForm(t.id).name"
                                type="text"
                                required
                                placeholder="Nama menu baru"
                                class="min-w-[130px] flex-1 rounded-xl border bg-background px-3 py-1.5 text-xs"
                            />
                            <input
                                v-model.number="ensureMenuForm(t.id).price"
                                type="number"
                                min="500"
                                step="500"
                                required
                                placeholder="Harga"
                                class="w-24 rounded-xl border bg-background px-3 py-1.5 text-xs font-bold"
                            />
                            <input
                                v-model.number="ensureMenuForm(t.id).stock_qty"
                                type="number"
                                min="0"
                                placeholder="Stok"
                                class="w-16 rounded-xl border bg-background px-2.5 py-1.5 text-xs"
                            />
                            <input
                                v-model="ensureMenuForm(t.id).image_path"
                                type="text"
                                placeholder="URL foto (opsional)"
                                class="min-w-[140px] flex-1 rounded-xl border bg-background px-2.5 py-1.5 text-xs sm:w-36 sm:flex-none"
                            />
                            <label
                                class="inline-flex cursor-pointer items-center gap-1 rounded-xl border bg-background px-2.5 py-1.5 text-[11px] font-bold hover:bg-muted"
                            >
                                <Upload class="h-3 w-3" />
                                <span>{{ uploadingField === `new-menu-${t.id}` ? '...' : 'Upload' }}</span>
                                <input
                                    type="file"
                                    accept="image/*"
                                    class="hidden"
                                    @change="
                                        uploadMediaFile($event, 'menus', `new-menu-${t.id}`, (url) => {
                                            ensureMenuForm(t.id).image_path = url;
                                        })
                                    "
                                />
                            </label>
                            <button type="submit" class="cursor-pointer rounded-xl bg-primary px-3 py-1.5 text-xs font-black text-primary-foreground">
                                + Menu
                            </button>
                        </form>
                    </div>
                </div>

                <!-- Konten Halaman Info Booth & Denah Zona -->
                <div class="shadow-xs space-y-5 rounded-2xl border bg-card p-5">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <h2 class="text-sm font-black">Konten Seksi Bazar, Halaman `/info-booth` &amp; Denah Zona</h2>
                        <button
                            type="button"
                            @click="saveCms"
                            :disabled="cmsForm.processing"
                            class="inline-flex cursor-pointer items-center justify-center gap-1.5 rounded-xl bg-emerald-600 px-4 py-2 text-xs font-black text-white transition-all duration-150 active:scale-95 disabled:opacity-60"
                        >
                            <Loader2 v-if="cmsForm.processing" class="h-3.5 w-3.5 animate-spin" />
                            <Check v-else-if="savedKey === 'cms'" class="h-3.5 w-3.5" />
                            <Save v-else class="h-3.5 w-3.5" />
                            <span>{{ cmsForm.processing ? 'Menyimpan...' : savedKey === 'cms' ? 'Tersimpan' : 'Simpan Konten Info Booth' }}</span>
                        </button>
                    </div>

                    <div class="grid grid-cols-1 gap-3 md:grid-cols-2">
                        <div>
                            <label class="mb-1 block text-xs font-bold">Eyebrow Bazar</label>
                            <input v-model="cmsForm.bazar_eyebrow" type="text" class="w-full rounded-xl border bg-background px-3 py-2 text-xs" />
                        </div>
                        <div>
                            <label class="mb-1 block text-xs font-bold">Judul Bazar di Beranda</label>
                            <input
                                v-model="cmsForm.bazar_heading"
                                type="text"
                                class="w-full rounded-xl border bg-background px-3 py-2 text-xs font-bold"
                            />
                        </div>
                        <div class="md:col-span-2">
                            <label class="mb-1 block text-xs font-bold">Subjudul Bazar di Beranda</label>
                            <input v-model="cmsForm.bazar_subheading" type="text" class="w-full rounded-xl border bg-background px-3 py-2 text-xs" />
                        </div>
                        <div>
                            <label class="mb-1 block text-xs font-bold">Headline Halaman `/info-booth`</label>
                            <input
                                v-model="cmsForm.infobooth_headline"
                                type="text"
                                class="w-full rounded-xl border bg-background px-3 py-2 text-xs font-bold"
                            />
                        </div>
                        <div>
                            <label class="mb-1 block text-xs font-bold">Deskripsi Halaman `/info-booth`</label>
                            <input
                                v-model="cmsForm.infobooth_subheadline"
                                type="text"
                                class="w-full rounded-xl border bg-background px-3 py-2 text-xs"
                            />
                        </div>
                    </div>

                    <div class="space-y-3 border-t pt-4">
                        <div class="flex items-center justify-between">
                            <h3 class="text-xs font-black uppercase tracking-wider text-muted-foreground">Denah Zona Booth (`/info-booth`)</h3>
                            <button
                                type="button"
                                @click="addBazarZone"
                                class="inline-flex cursor-pointer items-center gap-1 rounded-lg bg-primary/10 px-2.5 py-1 text-xs font-bold text-primary"
                            >
                                <Plus class="h-3.5 w-3.5" /> Zona
                            </button>
                        </div>
                        <div class="grid grid-cols-1 gap-3 md:grid-cols-2">
                            <div
                                v-for="(z, idx) in cmsForm.bazar_zones"
                                :key="idx"
                                class="grid grid-cols-12 items-center gap-2 rounded-xl border p-3"
                            >
                                <input
                                    v-model="z.code"
                                    type="text"
                                    placeholder="Zona A"
                                    class="col-span-5 rounded-lg border bg-background px-2.5 py-1.5 text-xs font-bold sm:col-span-3"
                                />
                                <input
                                    v-model="z.booths"
                                    type="text"
                                    placeholder="A-01 s/d A-06"
                                    class="col-span-5 rounded-lg border bg-background px-2.5 py-1.5 text-xs sm:col-span-4"
                                />
                                <button
                                    type="button"
                                    @click="removeBazarZone(idx)"
                                    class="col-span-2 inline-flex cursor-pointer items-center justify-center rounded-lg p-1.5 text-rose-500 hover:bg-rose-500/10 sm:order-4 sm:col-span-1"
                                >
                                    <Trash2 class="h-3.5 w-3.5" />
                                </button>
                                <input
                                    v-model="z.title"
                                    type="text"
                                    placeholder="Kategori Zona"
                                    class="col-span-12 rounded-lg border bg-background px-2.5 py-1.5 text-xs sm:order-3 sm:col-span-4"
                                />
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- SECTION 4: HUB, RUNNER, BIAYA & KOMISI F&B -->
            <div v-else-if="activeSection === 'logistics'" class="space-y-6">
                <form @submit.prevent="saveEvent" class="shadow-xs space-y-5 rounded-2xl border bg-card p-5">
                    <div class="flex flex-col justify-between gap-3 border-b pb-4 sm:flex-row sm:items-center">
                        <div>
                            <h2 class="flex items-center gap-2 text-sm font-black">
                                <Sliders class="h-4 w-4 text-primary" />
                                <span>Pengaturan Operasional, Biaya Runner &amp; Komisi Bazar</span>
                            </h2>
                            <p class="mt-0.5 text-[11px] text-muted-foreground">
                                Mengatur status buka pemesanan publik, biaya jasa runner per transaksi, biaya QRIS, komisi booth, &amp; batas waktu
                                pengambilan di Hub.
                            </p>
                        </div>
                        <div class="flex flex-wrap items-center gap-2">
                            <label
                                :class="[
                                    'flex cursor-pointer items-center gap-2 rounded-xl border px-3.5 py-2 text-xs font-extrabold transition',
                                    eventForm.fb_sales_open
                                        ? 'border-emerald-500/40 bg-emerald-500/10 text-emerald-700 dark:text-emerald-300'
                                        : 'bg-muted/40 text-muted-foreground',
                                ]"
                            >
                                <input v-model="eventForm.fb_sales_open" type="checkbox" class="h-4 w-4 rounded" />
                                <span>{{ eventForm.fb_sales_open ? 'Pemesanan Bazar DIBUKA' : 'Pemesanan Bazar DITUTUP' }}</span>
                            </label>
                            <label
                                :class="[
                                    'flex cursor-pointer items-center gap-2 rounded-xl border px-3.5 py-2 text-xs font-extrabold transition',
                                    eventForm.fb_require_checkin
                                        ? 'border-amber-500/40 bg-amber-500/10 text-amber-800 dark:text-amber-300'
                                        : 'border-sky-500/40 bg-sky-500/10 text-sky-800 dark:text-sky-300',
                                ]"
                                title="Jika aktif, hanya akun dengan minimal 1 e-Ticket berstatus Check-in yang dapat memesan Bazar F&amp;B"
                            >
                                <input v-model="eventForm.fb_require_checkin" type="checkbox" class="h-4 w-4 rounded" />
                                <span>{{ eventForm.fb_require_checkin ? 'Wajib Check-in Tiket' : 'Bebas Pesan Tanpa Check-in' }}</span>
                            </label>
                            <button
                                type="submit"
                                :disabled="eventForm.processing"
                                class="inline-flex cursor-pointer items-center justify-center gap-1.5 rounded-xl bg-primary px-4 py-2 text-xs font-black text-primary-foreground shadow-sm transition-all duration-150 active:scale-95 disabled:opacity-60"
                            >
                                <Loader2 v-if="eventForm.processing" class="h-3.5 w-3.5 animate-spin" />
                                <Check v-else-if="savedKey === 'event'" class="h-3.5 w-3.5" />
                                <Save v-else class="h-3.5 w-3.5" />
                                <span>{{ eventForm.processing ? 'Menyimpan...' : savedKey === 'event' ? 'Tersimpan' : 'Simpan Pengaturan' }}</span>
                            </button>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
                        <div class="rounded-xl border bg-muted/20 p-3.5">
                            <label class="mb-1 block text-xs font-black">Biaya Layanan / Runner Bazar (Rp)</label>
                            <input
                                v-model.number="eventForm.fb_runner_fee"
                                type="number"
                                step="500"
                                min="0"
                                max="500000"
                                class="w-full rounded-xl border bg-background px-3 py-2 text-xs font-black tabular-nums"
                            />
                            <p class="mt-1 text-[10px] text-muted-foreground">
                                Ditampilkan sebagai "Biaya Layanan" di checkout pembeli (1× per batch).
                            </p>
                        </div>
                        <div class="rounded-xl border bg-muted/20 p-3.5">
                            <label class="mb-1 block text-xs font-black">Biaya Transaksi QRIS (%)</label>
                            <input
                                v-model.number="eventForm.qris_fee_percent"
                                type="number"
                                step="0.05"
                                min="0"
                                max="20"
                                class="w-full rounded-xl border bg-background px-3 py-2 text-xs font-black tabular-nums"
                            />
                            <p class="mt-1 text-[10px] text-muted-foreground">MDR QRIS WINPAY standar saat ini 0,70%.</p>
                        </div>
                        <div class="rounded-xl border bg-muted/20 p-3.5">
                            <label class="mb-1 block text-xs font-black">Komisi Panitia F&amp;B (%)</label>
                            <input
                                v-model.number="eventForm.fb_commission_percent"
                                type="number"
                                step="0.5"
                                min="0"
                                max="100"
                                class="w-full rounded-xl border bg-background px-3 py-2 text-xs font-black tabular-nums"
                            />
                            <p class="mt-1 text-[10px] text-muted-foreground">Dipotong otomatis dari omzet bruto masing-masing tenant.</p>
                        </div>
                        <div class="rounded-xl border bg-muted/20 p-3.5">
                            <label class="mb-1 block text-xs font-black">Auto-Complete Hub (Menit)</label>
                            <input
                                v-model.number="eventForm.auto_complete_hub_minutes"
                                type="number"
                                min="5"
                                max="240"
                                class="w-full rounded-xl border bg-background px-3 py-2 text-xs font-black tabular-nums"
                            />
                            <p class="mt-1 text-[10px] text-muted-foreground">Status otomatis selesai jika lupa dikonfirmasi pembeli.</p>
                        </div>
                        <div class="rounded-xl border bg-muted/20 p-3.5 sm:col-span-2">
                            <label class="mb-1 block text-xs font-black">Mode Pembagian Order ke Runner</label>
                            <div class="grid grid-cols-2 gap-1.5 rounded-xl bg-muted/60 p-1">
                                <button
                                    type="button"
                                    @click="eventForm.fb_runner_dispatch_mode = 'open_pool'"
                                    :class="[
                                        'cursor-pointer rounded-lg px-2.5 py-2 text-[11px] font-extrabold transition',
                                        eventForm.fb_runner_dispatch_mode === 'open_pool'
                                            ? 'shadow-xs bg-background text-foreground'
                                            : 'text-muted-foreground hover:text-foreground',
                                    ]"
                                >
                                    Ambil Mandiri (Open Pool)
                                </button>
                                <button
                                    type="button"
                                    @click="eventForm.fb_runner_dispatch_mode = 'auto_assign'"
                                    :class="[
                                        'cursor-pointer rounded-lg px-2.5 py-2 text-[11px] font-extrabold transition',
                                        eventForm.fb_runner_dispatch_mode === 'auto_assign'
                                            ? 'shadow-xs bg-background text-foreground'
                                            : 'text-muted-foreground hover:text-foreground',
                                    ]"
                                >
                                    Pembagian Otomatis Sistem
                                </button>
                            </div>
                            <p class="mt-1 text-[10px] text-muted-foreground">
                                {{
                                    eventForm.fb_runner_dispatch_mode === 'auto_assign'
                                        ? 'Sistem otomatis membagi merata ke runner ONLINE dengan tugas aktif paling sedikit.'
                                        : 'Semua runner ONLINE melihat daftar Siap Ambil & rebutan klaim transaksi.'
                                }}
                            </p>
                        </div>
                        <div class="rounded-xl border bg-muted/20 p-3.5 sm:col-span-2">
                            <label class="mb-1 block text-xs font-black">Batas Maksimal Order Aktif per Runner</label>
                            <input
                                v-model.number="eventForm.fb_runner_max_active"
                                type="number"
                                min="1"
                                max="20"
                                class="w-full rounded-xl border bg-background px-3 py-2 text-xs font-black tabular-nums"
                            />
                            <p class="mt-1 text-[10px] text-muted-foreground">
                                Runner tidak bisa mengambil / ditugaskan order baru sebelum mengantar tugas aktif yang mencapai batas ini.
                            </p>
                        </div>
                    </div>
                </form>

                <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
                    <!-- Hubs -->
                    <div class="shadow-xs flex flex-col space-y-4 rounded-2xl border bg-card p-5">
                        <div class="flex items-center justify-between gap-2">
                            <div>
                                <h2 class="flex items-center gap-2 text-sm font-black">
                                    <MapPin class="h-4 w-4 text-primary" /> Titik Hub Pengantaran ({{ hubs.length }})
                                </h2>
                                <p class="mt-0.5 text-[11px] text-muted-foreground">Lokasi meja serah-terima pesanan runner ke pembeli.</p>
                            </div>
                        </div>
                        <form @submit.prevent="createHub" class="space-y-2.5 rounded-xl border bg-muted/20 p-3">
                            <div class="grid grid-cols-1 gap-2 sm:grid-cols-12">
                                <input
                                    v-model="hubForm.code"
                                    type="text"
                                    required
                                    placeholder="Kode (Cth: HUB-TIMUR)"
                                    class="rounded-xl border bg-background px-3 py-2 font-mono text-xs sm:col-span-4"
                                />
                                <input
                                    v-model="hubForm.name"
                                    type="text"
                                    required
                                    placeholder="Nama Hub Pengambilan"
                                    class="rounded-xl border bg-background px-3 py-2 text-xs font-bold sm:col-span-8"
                                />
                                <input
                                    v-model="hubForm.zone_note"
                                    type="text"
                                    placeholder="Catatan lokasi (Mis: Lobby Timur dekat pintu utama)"
                                    class="rounded-xl border bg-background px-3 py-2 text-xs sm:col-span-8"
                                />
                                <button
                                    type="submit"
                                    :disabled="hubForm.processing"
                                    class="inline-flex cursor-pointer items-center justify-center gap-1 rounded-xl bg-primary px-3 py-2 text-xs font-black text-primary-foreground sm:col-span-4"
                                >
                                    <Plus class="h-3.5 w-3.5" />
                                    <span>Tambah Hub</span>
                                </button>
                            </div>
                        </form>
                        <div class="divide-y rounded-xl border px-3.5">
                            <div v-for="h in hubs" :key="h.id" class="py-3 text-xs">
                                <form v-if="editingHubId === h.id" @submit.prevent="saveHubEdit(h.id)" class="space-y-2 rounded-xl bg-muted/30 p-2.5">
                                    <div class="grid grid-cols-1 gap-2 sm:grid-cols-12">
                                        <input
                                            v-model="hubEditForm.code"
                                            type="text"
                                            required
                                            placeholder="Kode Hub"
                                            class="rounded-xl border bg-background px-2.5 py-1.5 font-mono text-xs sm:col-span-4"
                                        />
                                        <input
                                            v-model="hubEditForm.name"
                                            type="text"
                                            required
                                            placeholder="Nama Hub"
                                            class="rounded-xl border bg-background px-2.5 py-1.5 text-xs font-bold sm:col-span-8"
                                        />
                                        <input
                                            v-model="hubEditForm.zone_note"
                                            type="text"
                                            placeholder="Catatan lokasi"
                                            class="rounded-xl border bg-background px-2.5 py-1.5 text-xs sm:col-span-12"
                                        />
                                    </div>
                                    <div class="flex items-center justify-end gap-1.5">
                                        <button
                                            type="button"
                                            @click="cancelEditHub"
                                            class="cursor-pointer rounded-lg border px-2.5 py-1 text-[11px] font-bold hover:bg-muted"
                                        >
                                            Batal
                                        </button>
                                        <button
                                            type="submit"
                                            :disabled="hubEditForm.processing"
                                            class="inline-flex cursor-pointer items-center gap-1 rounded-lg bg-primary px-3 py-1 text-[11px] font-black text-primary-foreground"
                                        >
                                            <Save class="h-3 w-3" />
                                            <span>Simpan</span>
                                        </button>
                                    </div>
                                </form>

                                <div v-else class="flex items-center justify-between gap-2">
                                    <div class="min-w-0">
                                        <div class="flex flex-wrap items-center gap-1.5">
                                            <span class="font-bold text-foreground">{{ h.name }}</span>
                                            <span class="rounded-md bg-muted px-2 py-0.5 font-mono text-[10px] font-bold text-muted-foreground">
                                                {{ h.code }}
                                            </span>
                                        </div>
                                        <div class="mt-0.5 truncate text-[11px] text-muted-foreground">
                                            {{ h.zone_note || 'Lokasi utama area bazar' }}
                                        </div>
                                    </div>
                                    <div class="flex shrink-0 items-center gap-1.5">
                                        <button
                                            type="button"
                                            @click="toggleHub(h.id)"
                                            :class="[
                                                'cursor-pointer rounded-full px-3 py-1 text-[10px] font-extrabold transition',
                                                h.is_active
                                                    ? 'bg-emerald-500/15 text-emerald-700 hover:bg-emerald-500/25 dark:text-emerald-300'
                                                    : 'bg-muted text-muted-foreground hover:text-foreground',
                                            ]"
                                        >
                                            {{ h.is_active ? 'Aktif' : 'Nonaktif' }}
                                        </button>
                                        <button
                                            type="button"
                                            @click="startEditHub(h)"
                                            title="Edit Hub"
                                            class="inline-flex h-7 w-7 cursor-pointer items-center justify-center rounded-lg border text-muted-foreground transition hover:bg-muted hover:text-foreground"
                                        >
                                            <Pencil class="h-3.5 w-3.5" />
                                        </button>
                                        <button
                                            type="button"
                                            @click="deleteHub(h)"
                                            title="Hapus Hub"
                                            class="inline-flex h-7 w-7 cursor-pointer items-center justify-center rounded-lg border text-rose-600 transition hover:bg-rose-50 dark:hover:bg-rose-950/30"
                                        >
                                            <Trash2 class="h-3.5 w-3.5" />
                                        </button>
                                    </div>
                                </div>
                            </div>
                            <div v-if="hubs.length === 0" class="py-6 text-center text-xs text-muted-foreground">Belum ada titik Hub terdaftar.</div>
                        </div>
                    </div>

                    <!-- Runners -->
                    <div class="shadow-xs flex flex-col space-y-4 rounded-2xl border bg-card p-5">
                        <div class="flex items-center justify-between gap-2">
                            <div>
                                <h2 class="flex items-center gap-2 text-sm font-black">
                                    <Bike class="h-4 w-4 text-amber-500" /> Kurir / Runner Bazar ({{ runners.length }})
                                </h2>
                                <p class="mt-0.5 text-[11px] text-muted-foreground">Petugas pengantar pesanan dari booth ke titik Hub.</p>
                            </div>
                        </div>
                        <form @submit.prevent="createRunner" class="space-y-2.5 rounded-xl border bg-muted/20 p-3">
                            <div class="grid grid-cols-1 gap-2 sm:grid-cols-12">
                                <input
                                    v-model="runnerForm.name"
                                    type="text"
                                    required
                                    placeholder="Nama Runner"
                                    class="rounded-xl border bg-background px-3 py-2 text-xs font-bold sm:col-span-6"
                                />
                                <input
                                    v-model="runnerForm.phone"
                                    type="text"
                                    required
                                    placeholder="No. WA (0812...)"
                                    class="rounded-xl border bg-background px-3 py-2 text-xs sm:col-span-6"
                                />
                                <input
                                    v-model="runnerForm.email"
                                    type="email"
                                    required
                                    placeholder="Email Login Runner"
                                    class="rounded-xl border bg-background px-3 py-2 text-xs sm:col-span-6"
                                />
                                <input
                                    v-model="runnerForm.zone_note"
                                    type="text"
                                    placeholder="Area Tugas (Semua Area)"
                                    class="rounded-xl border bg-background px-3 py-2 text-xs sm:col-span-6"
                                />
                                <input
                                    v-model="runnerForm.password"
                                    type="text"
                                    required
                                    minlength="6"
                                    placeholder="Sandi Login Awal (min. 6)"
                                    class="rounded-xl border bg-background px-3 py-2 font-mono text-xs sm:col-span-7"
                                />
                                <button
                                    type="submit"
                                    :disabled="runnerForm.processing"
                                    class="inline-flex cursor-pointer items-center justify-center gap-1 rounded-xl bg-primary px-3 py-2 text-xs font-black text-primary-foreground sm:col-span-5"
                                >
                                    <Plus class="h-3.5 w-3.5" />
                                    <span>Tambah Runner</span>
                                </button>
                            </div>
                        </form>
                        <div class="divide-y rounded-xl border px-3.5">
                            <div v-for="r in runners" :key="r.id" class="flex items-center justify-between gap-2 py-3 text-xs">
                                <div class="min-w-0">
                                    <div class="flex flex-wrap items-center gap-1.5">
                                        <span class="truncate font-bold text-foreground">{{ r.name }}</span>
                                        <span class="rounded-md bg-muted px-2 py-0.5 font-mono text-[10px] font-bold text-muted-foreground">
                                            {{ r.code }}
                                        </span>
                                    </div>
                                    <div class="mt-0.5 truncate text-[11px] text-muted-foreground">
                                        {{ r.email }} · {{ r.phone }} · {{ r.completed_deliveries_count }} antar selesai
                                    </div>
                                </div>
                                <span
                                    :class="[
                                        'shrink-0 rounded-full px-2.5 py-0.5 text-[10px] font-extrabold uppercase',
                                        r.availability_status === 'online'
                                            ? 'bg-emerald-500/15 text-emerald-700 dark:text-emerald-300'
                                            : r.availability_status === 'busy'
                                              ? 'bg-amber-500/15 text-amber-700 dark:text-amber-300'
                                              : 'bg-muted text-muted-foreground',
                                    ]"
                                >
                                    {{ r.availability_status }}
                                </span>
                            </div>
                            <div v-if="runners.length === 0" class="py-6 text-center text-xs text-muted-foreground">Belum ada runner terdaftar.</div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- SECTION 4: MENU & VISIBILITAS PUBLIK -->
            <div v-else-if="activeSection === 'visibility'" class="space-y-6">
                <div class="shadow-xs flex flex-wrap items-center justify-between gap-3 rounded-2xl border bg-card px-5 py-4">
                    <div>
                        <h2 class="flex items-center gap-2 text-sm font-black text-foreground">
                            <Eye class="h-4 w-4 text-primary" />
                            <span>Kontrol Menu, Halaman &amp; Seksi Halaman Publik</span>
                        </h2>
                        <p class="mt-0.5 text-[11px] text-muted-foreground">
                            Item yang dinonaktifkan otomatis hilang dari navbar, menu mobile, dan beranda. Portal operator (/admin, /gate, /hub,
                            /tenant, /runner) serta halaman tiket (/my/*) tetap aktif.
                        </p>
                    </div>
                    <div class="flex flex-wrap items-center gap-2">
                        <a
                            href="/"
                            target="_blank"
                            rel="noopener noreferrer"
                            class="inline-flex items-center gap-1.5 rounded-xl border bg-background px-3.5 py-2 text-xs font-bold hover:bg-muted"
                        >
                            <span>Lihat Beranda</span>
                            <ExternalLink class="h-3.5 w-3.5" />
                        </a>
                        <button
                            type="button"
                            @click="saveVisibility"
                            :disabled="visibilityForm.processing"
                            class="shadow-xs inline-flex cursor-pointer items-center justify-center gap-1.5 rounded-xl bg-emerald-600 px-4 py-2 text-xs font-black text-white transition-all duration-150 hover:bg-emerald-500 active:scale-95 disabled:opacity-60"
                        >
                            <Loader2 v-if="visibilityForm.processing" class="h-3.5 w-3.5 animate-spin" />
                            <Check v-else-if="savedKey === 'visibility'" class="h-3.5 w-3.5" />
                            <Save v-else class="h-3.5 w-3.5" />
                            <span>{{
                                visibilityForm.processing ? 'Menyimpan...' : savedKey === 'visibility' ? 'Tersimpan' : 'Simpan Pengaturan Visibilitas'
                            }}</span>
                        </button>
                    </div>
                </div>

                <!-- 1. Public Pages & Menus -->
                <div class="shadow-xs space-y-4 rounded-2xl border bg-card p-5">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div>
                            <h3 class="text-sm font-black">1. Menu Navigasi &amp; Halaman Publik</h3>
                            <p class="mt-0.5 text-[11px] text-muted-foreground">
                                Mengatur tampilan menu di Navbar Desktop, Bottom Bar Mobile, Drawer Menu, dan akses rute URL halaman publik.
                            </p>
                        </div>
                        <div class="flex items-center gap-2">
                            <button
                                type="button"
                                @click="setAllVisibility('pages', true)"
                                class="cursor-pointer rounded-lg border bg-background px-2.5 py-1 text-[11px] font-bold hover:bg-muted"
                            >
                                Aktifkan Semua
                            </button>
                            <button
                                type="button"
                                @click="setAllVisibility('pages', false)"
                                class="cursor-pointer rounded-lg border bg-background px-2.5 py-1 text-[11px] font-bold text-rose-600 hover:bg-rose-50 dark:hover:bg-rose-950/30"
                            >
                                Nonaktifkan Semua
                            </button>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 gap-3 md:grid-cols-2">
                        <label
                            v-for="opt in publicPageOptions"
                            :key="opt.key"
                            :class="[
                                'flex cursor-pointer items-start justify-between gap-3 rounded-xl border p-3.5 transition',
                                visibilityForm.pages[opt.key]
                                    ? 'border-emerald-500/35 bg-emerald-50/40 dark:bg-emerald-950/15'
                                    : 'border-border bg-muted/25 opacity-80',
                            ]"
                        >
                            <div class="min-w-0">
                                <div class="flex flex-wrap items-center gap-2">
                                    <span class="text-xs font-black text-foreground">{{ opt.label }}</span>
                                    <span class="rounded bg-muted px-1.5 py-0.5 font-mono text-[10px] text-muted-foreground">{{ opt.path }}</span>
                                </div>
                                <p class="mt-1 text-[11px] leading-relaxed text-muted-foreground">{{ opt.desc }}</p>
                            </div>
                            <div class="flex shrink-0 flex-col items-end gap-1.5">
                                <input v-model="visibilityForm.pages[opt.key]" type="checkbox" class="h-4 w-4 rounded accent-emerald-600" />
                                <span
                                    :class="[
                                        'rounded-full px-2 py-0.5 text-[10px] font-extrabold',
                                        visibilityForm.pages[opt.key]
                                            ? 'bg-emerald-100 text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-300'
                                            : 'bg-slate-200 text-slate-600 dark:bg-slate-800 dark:text-slate-400',
                                    ]"
                                >
                                    {{ visibilityForm.pages[opt.key] ? 'Aktif' : 'Nonaktif' }}
                                </span>
                            </div>
                        </label>
                    </div>
                </div>

                <!-- 2. Home Sections -->
                <div class="shadow-xs space-y-4 rounded-2xl border bg-card p-5">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div>
                            <h3 class="text-sm font-black">2. Seksi Konten Halaman Beranda (<code>/</code>)</h3>
                            <p class="mt-0.5 text-[11px] text-muted-foreground">
                                Mengatur blok konten mana saja yang tampil di Beranda versi Mobile App maupun Desktop Web.
                            </p>
                        </div>
                        <div class="flex items-center gap-2">
                            <button
                                type="button"
                                @click="setAllVisibility('home_sections', true)"
                                class="cursor-pointer rounded-lg border bg-background px-2.5 py-1 text-[11px] font-bold hover:bg-muted"
                            >
                                Tampilkan Semua
                            </button>
                            <button
                                type="button"
                                @click="setAllVisibility('home_sections', false)"
                                class="cursor-pointer rounded-lg border bg-background px-2.5 py-1 text-[11px] font-bold text-rose-600 hover:bg-rose-50 dark:hover:bg-rose-950/30"
                            >
                                Sembunyikan Semua
                            </button>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 gap-3 md:grid-cols-2 lg:grid-cols-3">
                        <label
                            v-for="sec in homeSectionOptions"
                            :key="sec.key"
                            :class="[
                                'flex cursor-pointer items-start justify-between gap-3 rounded-xl border p-3.5 transition',
                                visibilityForm.home_sections[sec.key]
                                    ? 'border-emerald-500/35 bg-emerald-50/40 dark:bg-emerald-950/15'
                                    : 'border-border bg-muted/25 opacity-80',
                            ]"
                        >
                            <div class="min-w-0">
                                <div class="text-xs font-black text-foreground">{{ sec.label }}</div>
                                <p class="mt-1 text-[11px] leading-relaxed text-muted-foreground">{{ sec.desc }}</p>
                            </div>
                            <div class="flex shrink-0 flex-col items-end gap-1.5">
                                <input v-model="visibilityForm.home_sections[sec.key]" type="checkbox" class="h-4 w-4 rounded accent-emerald-600" />
                                <span
                                    :class="[
                                        'rounded-full px-2 py-0.5 text-[10px] font-extrabold',
                                        visibilityForm.home_sections[sec.key]
                                            ? 'bg-emerald-100 text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-300'
                                            : 'bg-slate-200 text-slate-600 dark:bg-slate-800 dark:text-slate-400',
                                    ]"
                                >
                                    {{ visibilityForm.home_sections[sec.key] ? 'Tampil' : 'Sembunyi' }}
                                </span>
                            </div>
                        </label>
                    </div>
                </div>

                <!-- 3. Disabled URL Behavior -->
                <div class="shadow-xs space-y-3 rounded-2xl border bg-card p-5">
                    <div>
                        <h3 class="text-sm font-black">3. Perilaku Jika URL Halaman Nonaktif Diakses Langsung</h3>
                        <p class="mt-0.5 text-[11px] text-muted-foreground">
                            Menentukan respons server apabila pengunjung membuka tautan halaman yang sedang dinonaktifkan (misal langsung membuka
                            <code>/bazar</code>).
                        </p>
                    </div>
                    <div class="grid grid-cols-1 gap-3 md:grid-cols-2">
                        <label
                            :class="[
                                'flex cursor-pointer items-start gap-3 rounded-xl border p-4 transition',
                                visibilityForm.disabled_behavior === 'redirect_home'
                                    ? 'border-emerald-500/40 bg-emerald-50/40 dark:bg-emerald-950/15'
                                    : 'border-border bg-background',
                            ]"
                        >
                            <input v-model="visibilityForm.disabled_behavior" type="radio" value="redirect_home" class="mt-0.5 accent-emerald-600" />
                            <div>
                                <div class="text-xs font-black">Arahkan ke Beranda (<code>/</code>) + Notifikasi Toast</div>
                                <p class="mt-1 text-[11px] text-muted-foreground">
                                    Direkomendasikan. Pengunjung otomatis dikembalikan ke Beranda dengan pesan pemberitahuan ramah.
                                </p>
                            </div>
                        </label>
                        <label
                            :class="[
                                'flex cursor-pointer items-start gap-3 rounded-xl border p-4 transition',
                                visibilityForm.disabled_behavior === 'coming_soon'
                                    ? 'border-emerald-500/40 bg-emerald-50/40 dark:bg-emerald-950/15'
                                    : 'border-border bg-background',
                            ]"
                        >
                            <input v-model="visibilityForm.disabled_behavior" type="radio" value="coming_soon" class="mt-0.5 accent-emerald-600" />
                            <div>
                                <div class="text-xs font-black">Tampilkan Halaman &ldquo;Segera Hadir / Dinonaktifkan&rdquo;</div>
                                <p class="mt-1 text-[11px] text-muted-foreground">
                                    Menampilkan kartu informasi khusus bahwa halaman tersebut sedang dinonaktifkan sementara oleh panitia.
                                </p>
                            </div>
                        </label>
                    </div>
                </div>

                <!-- 4. Ticket Price Masking (?K) -->
                <div class="shadow-xs space-y-3 rounded-2xl border bg-card p-5">
                    <div>
                        <h3 class="text-sm font-black">4. Penyamaran Nominal Harga Tiket (<code>Rp ?K</code>)</h3>
                        <p class="mt-0.5 text-[11px] text-muted-foreground">
                            Menyamarkan seluruh nominal harga tiket (Festival, VIP 2, VIP 1, VVIP, upgrade &amp; tagihan tiket) menjadi
                            <code>Rp ?K</code> di halaman publik &amp; portal, sambil tetap mempertahankan bonus
                            <strong>Voucher Bazar Rp 25.000</strong>
                            dan harga menu Bazar F&amp;B.
                        </p>
                    </div>
                    <div class="grid grid-cols-1 gap-3 md:grid-cols-3">
                        <label
                            :class="[
                                'flex cursor-pointer items-start gap-3 rounded-xl border p-3.5 transition',
                                visibilityForm.ticket_price_mask === 'auto'
                                    ? 'border-emerald-500/40 bg-emerald-50/40 dark:bg-emerald-950/15'
                                    : 'border-border bg-background',
                            ]"
                        >
                            <input v-model="visibilityForm.ticket_price_mask" type="radio" value="auto" class="mt-0.5 accent-emerald-600" />
                            <div>
                                <div class="text-xs font-black">Otomatis saat Mode Simulasi</div>
                                <p class="mt-1 text-[11px] text-muted-foreground">
                                    Samarkan jadi <code>Rp ?K</code> ketika gateway pembayaran aktif adalah Simulasi Lokal; tampilkan harga asli saat
                                    WINPAY Sandbox/Production aktif.
                                </p>
                            </div>
                        </label>
                        <label
                            :class="[
                                'flex cursor-pointer items-start gap-3 rounded-xl border p-3.5 transition',
                                visibilityForm.ticket_price_mask === 'always'
                                    ? 'border-amber-500/40 bg-amber-50/40 dark:bg-amber-950/15'
                                    : 'border-border bg-background',
                            ]"
                        >
                            <input v-model="visibilityForm.ticket_price_mask" type="radio" value="always" class="mt-0.5 accent-amber-600" />
                            <div>
                                <div class="text-xs font-black">Selalu Samarkan (<code>Rp ?K</code>)</div>
                                <p class="mt-1 text-[11px] text-muted-foreground">
                                    Harga tiket tetap disamarkan di halaman publik walaupun sedang uji WINPAY Sandbox.
                                </p>
                            </div>
                        </label>
                        <label
                            :class="[
                                'flex cursor-pointer items-start gap-3 rounded-xl border p-3.5 transition',
                                visibilityForm.ticket_price_mask === 'off'
                                    ? 'border-sky-500/40 bg-sky-50/40 dark:bg-sky-950/15'
                                    : 'border-border bg-background',
                            ]"
                        >
                            <input v-model="visibilityForm.ticket_price_mask" type="radio" value="off" class="mt-0.5 accent-sky-600" />
                            <div>
                                <div class="text-xs font-black">Nonaktif (Tampilkan Nominal Asli)</div>
                                <p class="mt-1 text-[11px] text-muted-foreground">
                                    Harga tiket resmi langsung ditampilkan di seluruh halaman walau masih mode simulasi.
                                </p>
                            </div>
                        </label>
                    </div>
                </div>
            </div>

            <!-- SECTION 4B: SUARA & NADA NOTIFIKASI -->
            <div v-else-if="activeSection === 'notifications'" class="space-y-6">
                <div class="shadow-xs flex flex-wrap items-center justify-between gap-3 rounded-2xl border bg-card px-5 py-4">
                    <div>
                        <h2 class="flex items-center gap-2 text-sm font-black text-foreground">
                            <Volume2 class="h-4 w-4 text-primary" />
                            <span>Studio Nada &amp; Audio Notifikasi</span>
                        </h2>
                        <p class="mt-0.5 text-[11px] text-muted-foreground">
                            Pilih nada jingle bawaan atau upload file suara MP3/WAV kustom (misal voice &ldquo;GALAKSI!&rdquo;) lalu tentukan untuk
                            masing-masing peruntukan.
                        </p>
                    </div>
                    <div class="flex flex-wrap items-center gap-2">
                        <button
                            type="button"
                            @click="resetNotificationSoundsToDefault"
                            class="inline-flex cursor-pointer items-center gap-1.5 rounded-xl border bg-background px-3.5 py-2 text-xs font-bold hover:bg-muted"
                        >
                            <RotateCcw class="h-3.5 w-3.5" />
                            <span>Reset Bawaan</span>
                        </button>
                        <button
                            type="button"
                            @click="saveNotificationSounds"
                            :disabled="notificationSoundsForm.processing"
                            class="shadow-xs inline-flex cursor-pointer items-center justify-center gap-1.5 rounded-xl bg-emerald-600 px-4 py-2 text-xs font-black text-white transition-all duration-150 hover:bg-emerald-500 active:scale-95 disabled:opacity-60"
                        >
                            <Loader2 v-if="notificationSoundsForm.processing" class="h-3.5 w-3.5 animate-spin" />
                            <Check v-else-if="savedKey === 'notification-sounds'" class="h-3.5 w-3.5" />
                            <Save v-else class="h-3.5 w-3.5" />
                            <span>{{
                                notificationSoundsForm.processing
                                    ? 'Menyimpan...'
                                    : savedKey === 'notification-sounds'
                                      ? 'Tersimpan'
                                      : 'Simpan Pengaturan Suara'
                            }}</span>
                        </button>
                    </div>
                </div>

                <!-- 1. Pustaka Audio Upload & Pola Getar HP -->
                <div class="grid grid-cols-1 gap-5 lg:grid-cols-12">
                    <!-- Library Audio Kustom -->
                    <div class="shadow-xs space-y-4 rounded-2xl border bg-card p-5 lg:col-span-7">
                        <div class="flex flex-wrap items-center justify-between gap-3">
                            <div>
                                <h3 class="text-sm font-black">1. Koleksi Audio Upload (MP3 / WAV / OGG / M4A)</h3>
                                <p class="mt-0.5 text-[11px] text-muted-foreground">
                                    Upload file suara pendek (1–3 detik, maks. 5 MB), lalu langsung pilih untuk peruntukan di bawah.
                                </p>
                            </div>
                            <label
                                class="shadow-xs inline-flex cursor-pointer items-center gap-1.5 rounded-xl bg-primary px-3.5 py-2 text-xs font-black text-primary-foreground transition hover:opacity-90 active:scale-95"
                            >
                                <Loader2 v-if="uploadingAudioKey === 'library'" class="h-3.5 w-3.5 animate-spin" />
                                <Upload v-else class="h-3.5 w-3.5" />
                                <span>{{ uploadingAudioKey === 'library' ? 'Mengunggah...' : 'Upload Audio Baru' }}</span>
                                <input
                                    type="file"
                                    accept=".mp3,.wav,.ogg,.m4a,.aac,.webm,audio/*"
                                    class="hidden"
                                    @change="uploadNotificationAudio($event)"
                                />
                            </label>
                        </div>

                        <div
                            v-if="audioUploadError"
                            class="rounded-xl border border-rose-300 bg-rose-50 px-3.5 py-2 text-xs font-semibold text-rose-700 dark:border-rose-500/40 dark:bg-rose-950/40 dark:text-rose-300"
                        >
                            {{ audioUploadError }}
                        </div>

                        <div
                            v-if="notificationSoundsForm.library.length === 0"
                            class="rounded-xl border border-dashed bg-muted/20 px-4 py-6 text-center text-xs text-muted-foreground"
                        >
                            Belum ada audio kustom diunggah. Anda tetap dapat langsung memakai 7 jingle melodi bawaan di bawah, atau upload rekaman
                            suara &ldquo;GALAKSI!&rdquo; Anda di sini.
                        </div>

                        <div v-else class="divide-y rounded-xl border bg-background">
                            <div
                                v-for="audio in notificationSoundsForm.library"
                                :key="audio.url"
                                class="flex flex-wrap items-center justify-between gap-2 px-3.5 py-2.5"
                            >
                                <div class="min-w-0 flex-1">
                                    <div class="truncate text-xs font-bold text-foreground">{{ audio.name }}</div>
                                    <div class="truncate text-[10px] text-muted-foreground">
                                        {{
                                            countAudioUsage(audio.url) > 0
                                                ? `Dipakai oleh ${countAudioUsage(audio.url)} notifikasi`
                                                : 'Tersedia di pustaka (belum dipilih)'
                                        }}
                                    </div>
                                </div>
                                <div class="flex items-center gap-1.5">
                                    <button
                                        type="button"
                                        @click="previewCustomAudio(audio.url, 0.9)"
                                        class="inline-flex cursor-pointer items-center gap-1 rounded-lg border bg-card px-2.5 py-1.5 text-[11px] font-bold hover:bg-muted"
                                    >
                                        <Play class="h-3 w-3 text-emerald-600" />
                                        <span>Putar</span>
                                    </button>
                                    <button
                                        type="button"
                                        @click="removeLibraryAudio(audio.url)"
                                        class="inline-flex cursor-pointer items-center gap-1 rounded-lg border border-rose-200 px-2.5 py-1.5 text-[11px] font-bold text-rose-600 hover:bg-rose-50 dark:border-rose-500/30 dark:hover:bg-rose-950/30"
                                    >
                                        <Trash2 class="h-3 w-3" />
                                        <span>Hapus</span>
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Pola Getar HP -->
                    <div class="shadow-xs space-y-3 rounded-2xl border bg-card p-5 lg:col-span-5">
                        <div>
                            <h3 class="text-sm font-black">2. Pola Getar Perangkat (Mobile &amp; Push)</h3>
                            <p class="mt-0.5 text-[11px] text-muted-foreground">
                                Berlaku saat notifikasi masuk di HP Android atau ketika Web Push latar belakang tampil.
                            </p>
                        </div>
                        <div class="grid grid-cols-1 gap-2 sm:grid-cols-2 lg:grid-cols-1">
                            <label
                                v-for="vib in VIBRATE_PATTERNS"
                                :key="vib.id"
                                :class="[
                                    'flex cursor-pointer items-center justify-between gap-3 rounded-xl border px-3.5 py-2.5 transition',
                                    notificationSoundsForm.vibrate_pattern === vib.id
                                        ? 'border-emerald-500/50 bg-emerald-50/70 dark:bg-emerald-950/30'
                                        : 'bg-background hover:bg-muted/30',
                                ]"
                            >
                                <div class="flex items-center gap-2.5">
                                    <input v-model="notificationSoundsForm.vibrate_pattern" type="radio" :value="vib.id" name="vibrate_pattern" />
                                    <div>
                                        <div class="text-xs font-extrabold text-foreground">{{ vib.label }}</div>
                                        <div class="text-[10px] text-muted-foreground">{{ vib.desc }}</div>
                                    </div>
                                </div>
                                <span
                                    v-if="vib.sequence.length > 0"
                                    class="rounded-md bg-muted px-2 py-0.5 font-mono text-[10px] text-muted-foreground"
                                >
                                    {{ vib.sequence.join('-') }}ms
                                </span>
                            </label>
                        </div>
                    </div>
                </div>

                <!-- 2. Katalog Nada Bawaan (Quick Preview) -->
                <div class="shadow-xs space-y-3 rounded-2xl border bg-card p-5">
                    <div>
                        <h3 class="text-sm font-black">3. Katalog Nada Bawaan Siap Pakai (Klik untuk Mencoba)</h3>
                        <p class="mt-0.5 text-[11px] text-muted-foreground">
                            Semua nada di bawah sudah langsung tersedia di sistem tanpa perlu download atau build ulang.
                        </p>
                    </div>
                    <div class="grid grid-cols-1 gap-2.5 sm:grid-cols-2 xl:grid-cols-4">
                        <button
                            v-for="preset in SOUND_PRESETS"
                            :key="preset.id"
                            type="button"
                            @click="previewSoundPreset(preset.id, 0.9)"
                            class="group flex cursor-pointer items-center justify-between gap-3 rounded-xl border bg-background p-3 text-left transition hover:border-emerald-500/45 hover:bg-emerald-50/40 active:scale-[0.98] dark:hover:bg-emerald-950/25"
                        >
                            <div class="min-w-0">
                                <div class="truncate text-xs font-extrabold text-foreground">{{ preset.name }}</div>
                                <div class="mt-0.5 line-clamp-1 text-[10px] text-muted-foreground">{{ preset.tagline }}</div>
                                <div class="mt-1 font-mono text-[10px] font-bold text-emerald-700 dark:text-emerald-400">
                                    {{ preset.notesLabel }}
                                </div>
                            </div>
                            <span
                                class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-emerald-100 text-emerald-700 transition group-hover:bg-emerald-600 group-hover:text-white dark:bg-emerald-950 dark:text-emerald-300"
                            >
                                <Play class="h-3.5 w-3.5" />
                            </span>
                        </button>
                    </div>
                </div>

                <!-- 3. Penyesuaian Per Peruntukan Notifikasi -->
                <div class="shadow-xs space-y-4 rounded-2xl border bg-card p-5">
                    <div>
                        <h3 class="text-sm font-black">4. Atur Nada Berdasarkan Peruntukan Notifikasi</h3>
                        <p class="mt-0.5 text-[11px] text-muted-foreground">
                            Setiap peran dan jenis notifikasi bisa memakai nada, file upload, dan volume berbeda—atau disenyapkan per kanal.
                        </p>
                    </div>

                    <div class="grid grid-cols-1 gap-4 xl:grid-cols-2">
                        <div
                            v-for="meta in NOTIFICATION_CHANNELS"
                            :key="meta.key"
                            :class="[
                                'space-y-3.5 rounded-2xl border p-4 transition',
                                notificationSoundsForm.channels[meta.key].enabled ? 'bg-background' : 'border-dashed bg-muted/20 opacity-80',
                            ]"
                        >
                            <div class="flex items-start justify-between gap-3">
                                <div class="min-w-0">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <span class="text-xs font-black text-foreground">{{ meta.title }}</span>
                                        <span class="rounded-full bg-muted px-2 py-0.5 text-[10px] font-bold text-muted-foreground">
                                            {{ meta.audience }}
                                        </span>
                                    </div>
                                    <p class="mt-0.5 text-[11px] leading-relaxed text-muted-foreground">{{ meta.description }}</p>
                                </div>

                                <button
                                    type="button"
                                    @click="notificationSoundsForm.channels[meta.key].enabled = !notificationSoundsForm.channels[meta.key].enabled"
                                    :class="[
                                        'inline-flex shrink-0 cursor-pointer items-center gap-1 rounded-full px-2.5 py-1 text-[10px] font-extrabold transition',
                                        notificationSoundsForm.channels[meta.key].enabled
                                            ? 'bg-emerald-600 text-white'
                                            : 'bg-slate-200 text-slate-600 dark:bg-slate-800 dark:text-slate-300',
                                    ]"
                                >
                                    <Volume2 v-if="notificationSoundsForm.channels[meta.key].enabled" class="h-3 w-3" />
                                    <VolumeX v-else class="h-3 w-3" />
                                    <span>{{ notificationSoundsForm.channels[meta.key].enabled ? 'Aktif' : 'Senyap' }}</span>
                                </button>
                            </div>

                            <!-- Source Toggle: Nada Bawaan vs Audio Upload -->
                            <div class="grid grid-cols-2 gap-2 rounded-xl bg-muted/50 p-1">
                                <button
                                    type="button"
                                    @click="notificationSoundsForm.channels[meta.key].source = 'preset'"
                                    :class="[
                                        'cursor-pointer rounded-lg py-1.5 text-[11px] font-extrabold transition',
                                        notificationSoundsForm.channels[meta.key].source === 'preset'
                                            ? 'shadow-xs bg-card text-foreground'
                                            : 'text-muted-foreground hover:text-foreground',
                                    ]"
                                >
                                    Nada Bawaan
                                </button>
                                <button
                                    type="button"
                                    @click="notificationSoundsForm.channels[meta.key].source = 'custom'"
                                    :class="[
                                        'cursor-pointer rounded-lg py-1.5 text-[11px] font-extrabold transition',
                                        notificationSoundsForm.channels[meta.key].source === 'custom'
                                            ? 'shadow-xs bg-card text-foreground'
                                            : 'text-muted-foreground hover:text-foreground',
                                    ]"
                                >
                                    Audio Upload Kustom
                                </button>
                            </div>

                            <!-- Preset Selector -->
                            <div v-if="notificationSoundsForm.channels[meta.key].source === 'preset'" class="space-y-1.5">
                                <label class="block text-[11px] font-bold text-muted-foreground">Pilih Jingle Bawaan</label>
                                <FloatingSelect
                                    v-model="notificationSoundsForm.channels[meta.key].preset"
                                    compact
                                    theme="admin"
                                    :options="SOUND_PRESETS.map((p) => ({ value: p.id, label: `${p.name} (${p.notesLabel})` }))"
                                />
                            </div>

                            <!-- Custom Audio Selector & Quick Upload -->
                            <div v-else class="space-y-2">
                                <label class="block text-[11px] font-bold text-muted-foreground">Pilih File Audio atau Upload Langsung</label>
                                <div class="flex flex-wrap items-center gap-2">
                                    <div class="min-w-0 flex-1">
                                        <FloatingSelect
                                            :model-value="notificationSoundsForm.channels[meta.key].custom_url || ''"
                                            @update:model-value="(val) => selectChannelCustomAudio(meta.key, String(val))"
                                            compact
                                            theme="admin"
                                            :options="[
                                                { value: '', label: '-- Pilih dari Koleksi Audio --' },
                                                ...notificationSoundsForm.library.map((item) => ({ value: item.url, label: item.name })),
                                            ]"
                                        />
                                    </div>
                                    <label
                                        class="inline-flex shrink-0 cursor-pointer items-center gap-1.5 rounded-xl border bg-card px-3 py-2 text-xs font-bold hover:bg-muted"
                                    >
                                        <Loader2 v-if="uploadingAudioKey === meta.key" class="h-3.5 w-3.5 animate-spin" />
                                        <Upload v-else class="h-3.5 w-3.5 text-primary" />
                                        <span>{{ uploadingAudioKey === meta.key ? 'Upload...' : 'Upload Audio' }}</span>
                                        <input
                                            type="file"
                                            accept=".mp3,.wav,.ogg,.m4a,.aac,.webm,audio/*"
                                            class="hidden"
                                            @change="uploadNotificationAudio($event, meta.key)"
                                        />
                                    </label>
                                </div>
                                <div
                                    v-if="!notificationSoundsForm.channels[meta.key].custom_url"
                                    class="text-[10px] font-semibold text-amber-600 dark:text-amber-400"
                                >
                                    Pilih audio dari koleksi atau klik Upload Audio (jika belum diisi, otomatis memakai nada cadangan).
                                </div>
                            </div>

                            <!-- Volume Slider + Test Button -->
                            <div class="flex flex-wrap items-center justify-between gap-3 border-t pt-3">
                                <div class="flex min-w-[160px] flex-1 items-center gap-2.5">
                                    <span class="text-[11px] font-bold text-muted-foreground">Volume</span>
                                    <input
                                        v-model.number="notificationSoundsForm.channels[meta.key].volume"
                                        type="range"
                                        min="0.1"
                                        max="1"
                                        step="0.05"
                                        class="h-1.5 flex-1 cursor-pointer accent-emerald-600"
                                    />
                                    <span class="w-9 text-right font-mono text-[11px] font-bold">
                                        {{ Math.round(notificationSoundsForm.channels[meta.key].volume * 100) }}%
                                    </span>
                                </div>

                                <button
                                    type="button"
                                    :disabled="!notificationSoundsForm.channels[meta.key].enabled"
                                    @click="
                                        previewChannelConfig(
                                            notificationSoundsForm.channels[meta.key],
                                            notificationSoundsForm.vibrate_pattern,
                                            meta.key,
                                        )
                                    "
                                    class="inline-flex cursor-pointer items-center gap-1.5 rounded-xl bg-emerald-50 px-3 py-1.5 text-xs font-extrabold text-emerald-700 ring-1 ring-emerald-500/25 transition hover:bg-emerald-600 hover:text-white active:scale-95 disabled:cursor-not-allowed disabled:opacity-40 dark:bg-emerald-950/50 dark:text-emerald-300"
                                >
                                    <Play class="h-3.5 w-3.5" />
                                    <span>Uji Suara</span>
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- SECTION 4A: BERANDA, JADWAL ACARA, RUNDOWN & VENUE -->
            <div v-else-if="activeSection === 'landing'" class="space-y-6">
                <form @submit.prevent="saveEvent" class="shadow-xs space-y-4 rounded-2xl border bg-card p-5">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <h2 class="text-sm font-black">Identitas Acara, Jadwal Countdown &amp; Venue Utama</h2>
                        <button
                            type="submit"
                            :disabled="eventForm.processing"
                            class="inline-flex cursor-pointer items-center justify-center gap-1.5 rounded-xl bg-primary px-4 py-2 text-xs font-black text-primary-foreground transition-all duration-150 active:scale-95 disabled:opacity-60"
                        >
                            <Loader2 v-if="eventForm.processing" class="h-3.5 w-3.5 animate-spin" />
                            <Check v-else-if="savedKey === 'event'" class="h-3.5 w-3.5" />
                            <Save v-else class="h-3.5 w-3.5" />
                            <span>{{ eventForm.processing ? 'Menyimpan...' : savedKey === 'event' ? 'Tersimpan' : 'Simpan Info Event' }}</span>
                        </button>
                    </div>
                    <div class="grid grid-cols-1 gap-4 md:grid-cols-3">
                        <div>
                            <label class="mb-1 block text-xs font-bold">Nama Event</label>
                            <input v-model="eventForm.name" type="text" class="w-full rounded-xl border bg-background px-3 py-2 text-xs font-bold" />
                        </div>
                        <div class="md:col-span-2">
                            <label class="mb-1 block text-xs font-bold">Tagline Event</label>
                            <input v-model="eventForm.tagline" type="text" class="w-full rounded-xl border bg-background px-3 py-2 text-xs" />
                        </div>
                        <div>
                            <label class="mb-1 block text-xs font-bold">Waktu Mulai (Countdown)</label>
                            <input
                                v-model="eventForm.start_at"
                                type="datetime-local"
                                class="w-full rounded-xl border bg-background px-3 py-2 text-xs"
                            />
                        </div>
                        <div>
                            <label class="mb-1 block text-xs font-bold">Waktu Selesai</label>
                            <input
                                v-model="eventForm.end_at"
                                type="datetime-local"
                                class="w-full rounded-xl border bg-background px-3 py-2 text-xs"
                            />
                        </div>
                        <div>
                            <label class="mb-1 block text-xs font-bold">Nama Lokasi / Venue</label>
                            <input v-model="eventForm.venue_name" type="text" class="w-full rounded-xl border bg-background px-3 py-2 text-xs" />
                        </div>
                        <div class="md:col-span-3">
                            <label class="mb-1 block text-xs font-bold">Alamat Venue Lengkap</label>
                            <input v-model="eventForm.venue_address" type="text" class="w-full rounded-xl border bg-background px-3 py-2 text-xs" />
                        </div>
                    </div>
                </form>

                <div class="space-y-5">
                    <div class="shadow-xs flex flex-wrap items-center justify-between gap-2 rounded-2xl border bg-card px-5 py-3.5">
                        <span class="text-sm font-black">Konten Visual Beranda (Header, Promo Cards, Rundown &amp; Panduan)</span>
                        <button
                            type="button"
                            @click="saveCms"
                            :disabled="cmsForm.processing"
                            class="shadow-xs inline-flex cursor-pointer items-center justify-center gap-1.5 rounded-xl bg-emerald-600 px-4 py-2 text-xs font-black text-white transition-all duration-150 hover:bg-emerald-500 active:scale-95 disabled:opacity-60"
                        >
                            <Loader2 v-if="cmsForm.processing" class="h-3.5 w-3.5 animate-spin" />
                            <Check v-else-if="savedKey === 'cms'" class="h-3.5 w-3.5" />
                            <Save v-else class="h-3.5 w-3.5" />
                            <span>{{ cmsForm.processing ? 'Menyimpan...' : savedKey === 'cms' ? 'Tersimpan' : 'Simpan Konten Beranda' }}</span>
                        </button>
                    </div>

                    <div class="shadow-xs space-y-4 rounded-2xl border bg-card p-5">
                        <h3 class="text-sm font-black">Identitas Header, Tanggal &amp; Dialog Wali Murid</h3>
                        <div class="grid grid-cols-1 gap-3 md:grid-cols-3">
                            <div>
                                <label class="mb-1 block text-xs font-bold">Nama Lembaga / Sub-brand Header</label>
                                <input
                                    v-model="cmsForm.organizer_name"
                                    type="text"
                                    class="w-full rounded-xl border bg-background px-3 py-2 text-xs"
                                />
                            </div>
                            <div>
                                <label class="mb-1 block text-xs font-bold">Teks Tanggal Acara</label>
                                <input
                                    v-model="cmsForm.event_date_label"
                                    type="text"
                                    class="w-full rounded-xl border bg-background px-3 py-2 text-xs"
                                />
                            </div>
                            <div>
                                <label class="mb-1 block text-xs font-bold">Label Jam Open Gate</label>
                                <input
                                    v-model="cmsForm.open_gate_label"
                                    type="text"
                                    class="w-full rounded-xl border bg-background px-3 py-2 text-xs"
                                />
                            </div>
                            <div>
                                <label class="mb-1 block text-xs font-bold">Judul Dialog Wali Murid</label>
                                <input
                                    v-model="cmsForm.parent_dialog_title"
                                    type="text"
                                    class="w-full rounded-xl border bg-background px-3 py-2 text-xs"
                                />
                            </div>
                            <div>
                                <label class="mb-1 block text-xs font-bold">Isi Pesan Dialog Wali Murid</label>
                                <input
                                    v-model="cmsForm.parent_dialog_body"
                                    type="text"
                                    class="w-full rounded-xl border bg-background px-3 py-2 text-xs"
                                />
                            </div>
                            <div>
                                <label class="mb-1 block text-xs font-bold">Teks Tombol Dialog</label>
                                <input
                                    v-model="cmsForm.parent_dialog_button"
                                    type="text"
                                    class="w-full rounded-xl border bg-background px-3 py-2 text-xs"
                                />
                            </div>
                        </div>
                    </div>

                    <div class="shadow-xs flex flex-wrap items-center justify-between gap-3 rounded-2xl border bg-card p-5">
                        <div>
                            <h3 class="text-sm font-black">Kartu Informasi Beranda &amp; Halaman Detail</h3>
                            <p class="mt-0.5 text-[11px] text-muted-foreground">
                                Pengeditan 3 kartu gambar beranda dan halaman informasi detail (acara, venue, bazar) kini berada di menu khusus agar
                                lebih leluasa.
                            </p>
                        </div>
                        <Link
                            href="/admin?tab=info-pages"
                            class="inline-flex items-center gap-1.5 rounded-xl bg-primary px-4 py-2 text-xs font-black text-primary-foreground transition hover:brightness-110"
                        >
                            <BookOpenText class="h-3.5 w-3.5" />
                            <span>Kelola Info Acara &amp; Venue →</span>
                        </Link>
                    </div>

                    <div class="grid grid-cols-1 gap-5 lg:grid-cols-2">
                        <div class="shadow-xs space-y-3 rounded-2xl border bg-card p-5">
                            <div class="flex items-center justify-between">
                                <h3 class="text-sm font-black">Rangkaian Acara (Rundown Timeline)</h3>
                                <button
                                    type="button"
                                    @click="addRundownItem"
                                    class="inline-flex cursor-pointer items-center gap-1 rounded-lg bg-primary/10 px-2.5 py-1 text-xs font-bold text-primary"
                                >
                                    <Plus class="h-3.5 w-3.5" /> Sesi
                                </button>
                            </div>
                            <div v-for="(item, idx) in cmsForm.rundown_items" :key="idx" class="space-y-2 rounded-xl border p-3">
                                <div class="flex items-center gap-2">
                                    <input
                                        v-model="item.time"
                                        type="text"
                                        placeholder="07.30 WIB"
                                        class="w-28 rounded-lg border bg-background px-2.5 py-1.5 text-xs font-bold"
                                    />
                                    <input
                                        v-model="item.title"
                                        type="text"
                                        placeholder="Judul Sesi"
                                        class="flex-1 rounded-lg border bg-background px-2.5 py-1.5 text-xs font-bold"
                                    />
                                    <label
                                        class="inline-flex shrink-0 cursor-pointer items-center gap-1 rounded-lg border px-2 py-1 text-[11px] font-bold"
                                    >
                                        <input v-model="item.is_active" type="checkbox" class="rounded accent-emerald-600" />
                                        <span>{{ item.is_active !== false ? 'Tampil' : 'Sembunyi' }}</span>
                                    </label>
                                    <button
                                        type="button"
                                        @click="removeRundownItem(idx)"
                                        class="cursor-pointer rounded-lg p-1.5 text-rose-500 hover:bg-rose-500/10"
                                    >
                                        <Trash2 class="h-3.5 w-3.5" />
                                    </button>
                                </div>
                                <input
                                    v-model="item.desc"
                                    type="text"
                                    placeholder="Deskripsi singkat"
                                    class="w-full rounded-lg border bg-background px-2.5 py-1.5 text-xs"
                                />
                            </div>
                        </div>

                        <div class="shadow-xs space-y-3 rounded-2xl border bg-card p-5">
                            <h3 class="text-sm font-black">Panduan Venue (3 Kolom Bawah)</h3>
                            <div v-for="(g, idx) in cmsForm.venue_guides" :key="idx" class="space-y-2 rounded-xl border p-3">
                                <div class="flex items-center justify-between gap-2">
                                    <span class="font-mono text-[10px] font-bold uppercase text-muted-foreground">{{
                                        g.key || `Item ${idx + 1}`
                                    }}</span>
                                    <label class="inline-flex cursor-pointer items-center gap-1.5 text-[11px] font-bold">
                                        <input v-model="g.is_active" type="checkbox" class="rounded accent-emerald-600" />
                                        <span>{{ g.is_active !== false ? 'Tampil di Publik' : 'Disembunyikan' }}</span>
                                    </label>
                                </div>
                                <input v-model="g.title" type="text" class="w-full rounded-lg border bg-background px-2.5 py-1.5 text-xs font-bold" />
                                <input v-model="g.desc" type="text" class="w-full rounded-lg border bg-background px-2.5 py-1.5 text-xs" />
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- SECTION 4B-1: HALAMAN & KARTU INFORMASI ACARA / VENUE (/informasi/{slug}) -->
            <div v-else-if="activeSection === 'info-pages'" class="space-y-5">
                <!-- Top Action Bar -->
                <div class="flex flex-wrap items-center justify-between gap-3 rounded-2xl border bg-card px-5 py-4 shadow-sm">
                    <div>
                        <h2 class="flex items-center gap-2 text-sm font-black text-foreground">
                            <BookOpenText class="h-4 w-4 text-primary" />
                            <span>Editor Halaman Informasi Acara, Venue &amp; Bazar</span>
                        </h2>
                        <p class="mt-0.5 text-[11px] text-muted-foreground">
                            Pilih kartu gambar di kiri untuk mengedit isi halaman `/informasi/{slug}` secara leluasa. Perubahan langsung tampil di
                            Beranda &amp; halaman detail.
                        </p>
                    </div>
                    <div class="flex flex-wrap items-center gap-2">
                        <button
                            type="button"
                            @click="addInfoPage"
                            :disabled="infoPagesForm.items.length >= 8"
                            class="inline-flex cursor-pointer items-center gap-1.5 rounded-xl border bg-background px-3.5 py-2 text-xs font-bold text-foreground transition hover:bg-muted disabled:opacity-50"
                        >
                            <Plus class="h-3.5 w-3.5" />
                            <span>Tambah Halaman Info</span>
                        </button>
                        <button
                            type="button"
                            @click="saveInfoPages"
                            :disabled="infoPagesForm.processing"
                            class="inline-flex cursor-pointer items-center gap-1.5 rounded-xl bg-emerald-600 px-4 py-2 text-xs font-black text-white shadow-sm transition-all duration-150 hover:bg-emerald-500 active:scale-95 disabled:opacity-60"
                        >
                            <Loader2 v-if="infoPagesForm.processing" class="h-3.5 w-3.5 animate-spin" />
                            <Check v-else-if="savedKey === 'info-pages'" class="h-3.5 w-3.5" />
                            <Save v-else class="h-3.5 w-3.5" />
                            <span>{{
                                infoPagesForm.processing ? 'Menyimpan...' : savedKey === 'info-pages' ? 'Tersimpan' : 'Simpan Semua Halaman Info'
                            }}</span>
                        </button>
                    </div>
                </div>

                <div class="grid grid-cols-1 gap-5 lg:grid-cols-12">
                    <!-- Left Selector List -->
                    <div class="space-y-3 lg:col-span-4">
                        <div class="rounded-2xl border bg-card p-3.5 shadow-sm">
                            <div class="mb-2.5 flex items-center justify-between px-1">
                                <span class="text-[11px] font-extrabold uppercase tracking-wider text-muted-foreground">
                                    Daftar Halaman ({{ infoPagesForm.items.length }}/8)
                                </span>
                            </div>
                            <div class="space-y-2">
                                <div
                                    v-for="(item, idx) in infoPagesForm.items"
                                    :key="`selector-${idx}`"
                                    @click="selectedInfoPageIdx = idx"
                                    :class="[
                                        'group flex cursor-pointer items-center gap-3 rounded-xl border p-2.5 transition',
                                        selectedInfoPageIdx === idx
                                            ? 'border-primary bg-primary/5 ring-1 ring-primary/30'
                                            : 'border-border bg-background hover:bg-muted/50',
                                    ]"
                                >
                                    <img
                                        :src="item.image"
                                        :alt="item.title"
                                        class="h-14 w-20 shrink-0 rounded-lg object-cover ring-1 ring-black/10"
                                    />
                                    <div class="min-w-0 flex-1">
                                        <div class="flex items-center gap-1.5">
                                            <span class="truncate text-[10px] font-extrabold text-primary">{{ item.badge || 'Informasi' }}</span>
                                            <span
                                                v-if="!item.is_active"
                                                class="rounded bg-rose-500/15 px-1.5 py-0.5 text-[9px] font-bold text-rose-600"
                                                >Nonaktif</span
                                            >
                                            <span
                                                v-else-if="!item.show_on_home"
                                                class="rounded bg-amber-500/15 px-1.5 py-0.5 text-[9px] font-bold text-amber-700"
                                                >Sembunyi Beranda</span
                                            >
                                        </div>
                                        <div class="truncate text-xs font-extrabold text-foreground">{{ item.title || 'Tanpa Judul' }}</div>
                                        <div class="truncate font-mono text-[10px] text-muted-foreground">/informasi/{{ item.slug }}</div>
                                    </div>
                                    <div class="flex flex-col gap-1" @click.stop>
                                        <button
                                            type="button"
                                            @click="moveInfoPage(idx, -1)"
                                            :disabled="idx === 0"
                                            title="Pindah ke atas"
                                            class="cursor-pointer rounded border p-1 text-muted-foreground hover:bg-muted disabled:opacity-30"
                                        >
                                            <ArrowUp class="h-3 w-3" />
                                        </button>
                                        <button
                                            type="button"
                                            @click="moveInfoPage(idx, 1)"
                                            :disabled="idx === infoPagesForm.items.length - 1"
                                            title="Pindah ke bawah"
                                            class="cursor-pointer rounded border p-1 text-muted-foreground hover:bg-muted disabled:opacity-30"
                                        >
                                            <ArrowDown class="h-3 w-3" />
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Right Detail Editor -->
                    <div v-if="activeInfoPage" class="space-y-4 lg:col-span-8">
                        <div class="space-y-5 rounded-2xl border bg-card p-5 shadow-sm">
                            <!-- Live Cover Preview Header -->
                            <div class="relative h-44 overflow-hidden rounded-2xl bg-[#0B251F] sm:h-52">
                                <img :src="activeInfoPage.image" :alt="activeInfoPage.title" class="h-full w-full object-cover object-center" />
                                <div class="absolute inset-0 bg-gradient-to-t from-black/80 via-black/25 to-transparent" />
                                <div class="absolute right-3 top-3 flex items-center gap-2">
                                    <a
                                        :href="`/informasi/${activeInfoPage.slug}`"
                                        target="_blank"
                                        class="inline-flex items-center gap-1 rounded-full bg-white/90 px-3 py-1 text-[11px] font-extrabold text-slate-900 shadow-sm hover:bg-white"
                                    >
                                        <span>Pratinjau Halaman</span>
                                        <ExternalLink class="h-3 w-3" />
                                    </a>
                                    <button
                                        v-if="infoPagesForm.items.length > 1"
                                        type="button"
                                        @click="removeInfoPage(selectedInfoPageIdx)"
                                        class="inline-flex cursor-pointer items-center gap-1 rounded-full bg-rose-600/90 px-2.5 py-1 text-[11px] font-bold text-white hover:bg-rose-600"
                                    >
                                        <Trash2 class="h-3 w-3" />
                                        <span>Hapus</span>
                                    </button>
                                </div>
                                <div class="absolute inset-x-0 bottom-0 p-4 text-white">
                                    <span class="inline-block rounded-full bg-[#F2C24E] px-2.5 py-0.5 text-[10px] font-extrabold text-[#052920]">
                                        {{ activeInfoPage.badge || 'Informasi' }}
                                    </span>
                                    <div class="mt-1 text-lg font-black leading-tight">{{ activeInfoPage.title || 'Judul Informasi' }}</div>
                                    <div class="mt-0.5 truncate text-xs text-white/80">{{ activeInfoPage.subtitle }}</div>
                                </div>
                            </div>

                            <!-- Visibility & Basic Fields -->
                            <div class="flex flex-wrap items-center justify-between gap-3 rounded-xl border bg-muted/20 px-4 py-3 text-xs">
                                <div class="flex flex-wrap items-center gap-4 font-bold">
                                    <label class="flex cursor-pointer items-center gap-2">
                                        <input v-model="activeInfoPage.is_active" type="checkbox" class="rounded" />
                                        <span>Halaman Aktif (Bisa Dibuka)</span>
                                    </label>
                                    <label class="flex cursor-pointer items-center gap-2">
                                        <input v-model="activeInfoPage.show_on_home" type="checkbox" class="rounded" />
                                        <span>Tampilkan Kartu di Beranda</span>
                                    </label>
                                </div>
                                <span class="font-mono text-[11px] text-muted-foreground">/informasi/{{ activeInfoPage.slug }}</span>
                            </div>

                            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                                <div>
                                    <label class="mb-1 block text-xs font-bold">Judul Halaman / Kartu</label>
                                    <input
                                        v-model="activeInfoPage.title"
                                        type="text"
                                        class="w-full rounded-xl border bg-background px-3 py-2 text-xs font-bold"
                                    />
                                </div>
                                <div>
                                    <label class="mb-1 block text-xs font-bold">Label Kategori / Badge</label>
                                    <input
                                        v-model="activeInfoPage.badge"
                                        type="text"
                                        placeholder="Contoh: Informasi Acara & Pentas"
                                        class="w-full rounded-xl border bg-background px-3 py-2 text-xs font-bold"
                                    />
                                </div>
                                <div>
                                    <label class="mb-1 block text-xs font-bold">
                                        URL Slug Halaman
                                        <button
                                            type="button"
                                            @click="activeInfoPage.slug = slugifyInfoTitle(activeInfoPage.title)"
                                            class="ml-2 cursor-pointer text-[10px] font-bold text-primary hover:underline"
                                        >
                                            (Ambil dari judul)
                                        </button>
                                    </label>
                                    <input
                                        v-model="activeInfoPage.slug"
                                        type="text"
                                        class="w-full rounded-xl border bg-background px-3 py-2 font-mono text-xs"
                                    />
                                </div>
                                <div>
                                    <label class="mb-1 block text-xs font-bold">Widget Pendukung Halaman</label>
                                    <FloatingSelect
                                        v-model="activeInfoPage.widget"
                                        compact
                                        theme="admin"
                                        :options="[
                                            { value: 'rundown', label: 'Rangkaian Acara (Rundown)' },
                                            { value: 'tiers', label: 'Daftar Zona Kursi & Kuota Live' },
                                            { value: 'bazar_zones', label: 'Zona Booth Bazar & Hub' },
                                            { value: 'venue_guides', label: 'Panduan Lokasi & Check-in' },
                                            { value: 'none', label: 'Tanpa Widget Tambahan' },
                                        ]"
                                    />
                                </div>
                            </div>

                            <div>
                                <label class="mb-1 block text-xs font-bold">Subjudul Singkat (Tampil di Kartu Beranda)</label>
                                <input
                                    v-model="activeInfoPage.subtitle"
                                    type="text"
                                    class="w-full rounded-xl border bg-background px-3 py-2 text-xs"
                                />
                            </div>

                            <div>
                                <label class="mb-1 block text-xs font-bold">
                                    Isi Artikel Informasi Lengkap
                                    <span class="font-normal text-muted-foreground">(pisahkan paragraf dengan baris kosong)</span>
                                </label>
                                <textarea
                                    v-model="activeInfoPage.detail"
                                    rows="6"
                                    class="w-full rounded-xl border bg-background px-3.5 py-2.5 text-xs leading-relaxed"
                                />
                            </div>

                            <!-- Highlights List -->
                            <div class="space-y-2.5 rounded-xl border bg-muted/15 p-4">
                                <div class="text-xs font-black">Poin Penting / Ringkasan Halaman</div>
                                <div class="space-y-1.5">
                                    <div v-for="(hl, hIdx) in activeInfoPage.highlights" :key="`hl-${hIdx}`" class="flex items-center gap-2">
                                        <input
                                            v-model="activeInfoPage.highlights[hIdx]"
                                            type="text"
                                            class="flex-1 rounded-lg border bg-background px-3 py-1.5 text-xs"
                                        />
                                        <button
                                            type="button"
                                            @click="removeHighlightFromActive(hIdx)"
                                            class="cursor-pointer rounded-lg p-1.5 text-rose-500 hover:bg-rose-500/10"
                                        >
                                            <Trash2 class="h-3.5 w-3.5" />
                                        </button>
                                    </div>
                                </div>
                                <div class="flex items-center gap-2 pt-1">
                                    <input
                                        v-model="newHighlightText"
                                        @keydown.enter.prevent="addHighlightToActive"
                                        type="text"
                                        placeholder="Tambah poin informasi baru lalu Enter..."
                                        class="flex-1 rounded-xl border bg-background px-3 py-2 text-xs"
                                    />
                                    <button
                                        type="button"
                                        @click="addHighlightToActive"
                                        class="cursor-pointer rounded-xl bg-primary px-3.5 py-2 text-xs font-bold text-primary-foreground"
                                    >
                                        + Poin
                                    </button>
                                </div>
                            </div>

                            <!-- Cover Image & CTA Links -->
                            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                                <div class="sm:col-span-2">
                                    <label class="mb-1 block text-xs font-bold">Gambar Header / Kartu Beranda</label>
                                    <div class="flex items-center gap-2">
                                        <input
                                            v-model="activeInfoPage.image"
                                            type="text"
                                            class="min-w-0 flex-1 rounded-xl border bg-background px-3 py-2 font-mono text-xs"
                                        />
                                        <label
                                            class="inline-flex cursor-pointer items-center gap-1.5 rounded-xl border bg-background px-3.5 py-2 text-xs font-bold hover:bg-muted"
                                        >
                                            <Upload class="h-3.5 w-3.5" />
                                            <span>{{ uploadingField === `info-${selectedInfoPageIdx}` ? 'Uploading...' : 'Upload Foto' }}</span>
                                            <input
                                                type="file"
                                                accept="image/*"
                                                class="hidden"
                                                @change="
                                                    uploadMediaFile($event, 'cms', `info-${selectedInfoPageIdx}`, (url) => {
                                                        activeInfoPage.image = url;
                                                    })
                                                "
                                            />
                                        </label>
                                    </div>
                                </div>

                                <div>
                                    <label class="mb-1 block text-xs font-bold">Teks Tombol Utama (CTA)</label>
                                    <input
                                        v-model="activeInfoPage.cta_label"
                                        type="text"
                                        placeholder="Pesan / Klaim Tiket"
                                        class="w-full rounded-xl border bg-background px-3 py-2 text-xs font-bold"
                                    />
                                </div>
                                <div>
                                    <label class="mb-1 block text-xs font-bold">Link Tombol Utama</label>
                                    <input
                                        v-model="activeInfoPage.cta_href"
                                        type="text"
                                        placeholder="/e-ticket"
                                        class="w-full rounded-xl border bg-background px-3 py-2 font-mono text-xs"
                                    />
                                </div>
                                <div>
                                    <label class="mb-1 block text-xs font-bold">Teks Tombol Sekunder (Opsional)</label>
                                    <input
                                        v-model="activeInfoPage.secondary_cta_label"
                                        type="text"
                                        placeholder="Login Wali Murid (KK)"
                                        class="w-full rounded-xl border bg-background px-3 py-2 text-xs"
                                    />
                                </div>
                                <div>
                                    <label class="mb-1 block text-xs font-bold">Link Tombol Sekunder (Opsional)</label>
                                    <input
                                        v-model="activeInfoPage.secondary_cta_href"
                                        type="text"
                                        placeholder="/masuk"
                                        class="w-full rounded-xl border bg-background px-3 py-2 font-mono text-xs"
                                    />
                                </div>
                            </div>

                            <div class="flex justify-end border-t pt-4">
                                <button
                                    type="button"
                                    @click="saveInfoPages"
                                    :disabled="infoPagesForm.processing"
                                    class="inline-flex cursor-pointer items-center gap-1.5 rounded-xl bg-emerald-600 px-5 py-2.5 text-xs font-black text-white shadow-sm transition-all duration-150 hover:bg-emerald-500 active:scale-95 disabled:opacity-60"
                                >
                                    <Loader2 v-if="infoPagesForm.processing" class="h-3.5 w-3.5 animate-spin" />
                                    <Check v-else-if="savedKey === 'info-pages'" class="h-3.5 w-3.5" />
                                    <Save v-else class="h-3.5 w-3.5" />
                                    <span>{{
                                        infoPagesForm.processing
                                            ? 'Menyimpan...'
                                            : savedKey === 'info-pages'
                                              ? 'Tersimpan'
                                              : 'Simpan Perubahan Halaman Info'
                                    }}</span>
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- SECTION 4B-2: LIPUTAN, FOTO & VIDEO (/liputan) -->
            <div v-else-if="activeSection === 'coverages'" class="space-y-6">
                <!-- Tambah Item Liputan Baru -->
                <form @submit.prevent="createCoverage" class="shadow-xs space-y-4 rounded-2xl border bg-card p-5">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <h2 class="flex items-center gap-2 text-sm font-black">
                            <Camera class="h-4 w-4 text-primary" /> Tambah Foto, Video atau Berita Liputan
                        </h2>
                        <a href="/liputan" target="_blank" class="text-xs font-bold text-primary hover:underline">Lihat Halaman Liputan →</a>
                    </div>
                    <div class="grid grid-cols-1 gap-3 md:grid-cols-6">
                        <div class="md:col-span-3">
                            <label class="mb-1 block text-xs font-bold">Judul Liputan / Momen</label>
                            <input
                                v-model="coverageForm.title"
                                type="text"
                                required
                                placeholder="Contoh: Aftermovie Pentas Talenta GALAKSI 2027"
                                class="w-full rounded-xl border bg-background px-3 py-2 text-xs font-bold"
                            />
                        </div>
                        <div>
                            <label class="mb-1 block text-xs font-bold">Tipe Media</label>
                            <FloatingSelect
                                v-model="coverageForm.media_type"
                                compact
                                theme="admin"
                                :options="[
                                    { value: 'photo', label: 'Foto' },
                                    { value: 'video', label: 'Video (YouTube / MP4)' },
                                    { value: 'article', label: 'Berita & Liputan' },
                                ]"
                            />
                        </div>
                        <div>
                            <label class="mb-1 block text-xs font-bold">Kategori</label>
                            <input
                                v-model="coverageForm.category"
                                type="text"
                                placeholder="Pentas Seni / Bazar"
                                class="w-full rounded-xl border bg-background px-3 py-2 text-xs"
                            />
                        </div>
                        <div>
                            <label class="mb-1 block text-xs font-bold">Label Waktu / Edisi</label>
                            <input
                                v-model="coverageForm.published_label"
                                type="text"
                                placeholder="Sorotan Utama"
                                class="w-full rounded-xl border bg-background px-3 py-2 text-xs"
                            />
                        </div>

                        <div class="md:col-span-3">
                            <label class="mb-1 block text-xs font-bold">URL Media (Upload Foto/Video MP4 atau Link YouTube)</label>
                            <div class="flex gap-1.5">
                                <input
                                    v-model="coverageForm.media_url"
                                    type="text"
                                    placeholder="https://youtube.com/... atau upload"
                                    class="min-w-0 flex-1 rounded-xl border bg-background px-3 py-2 text-xs"
                                />
                                <label
                                    class="inline-flex shrink-0 cursor-pointer items-center gap-1 rounded-xl border bg-background px-2.5 py-2 text-[11px] font-bold hover:bg-muted"
                                >
                                    <Upload class="h-3.5 w-3.5" />
                                    <span>{{ uploadingField === 'new-cov-media' ? '...' : 'Upload' }}</span>
                                    <input
                                        type="file"
                                        accept="image/*,video/mp4,video/webm,video/quicktime"
                                        class="hidden"
                                        @change="
                                            uploadMediaFile($event, 'coverages', 'new-cov-media', (url) => {
                                                coverageForm.media_url = url;
                                                if (coverageForm.media_type === 'photo' && !coverageForm.thumbnail_url)
                                                    coverageForm.thumbnail_url = url;
                                            })
                                        "
                                    />
                                </label>
                            </div>
                        </div>

                        <div class="md:col-span-3">
                            <label class="mb-1 block text-xs font-bold">Thumbnail / Cover Gambar (Opsional untuk Video)</label>
                            <div class="flex gap-1.5">
                                <input
                                    v-model="coverageForm.thumbnail_url"
                                    type="text"
                                    placeholder="/images/galaksi/..."
                                    class="min-w-0 flex-1 rounded-xl border bg-background px-3 py-2 text-xs"
                                />
                                <label
                                    class="inline-flex shrink-0 cursor-pointer items-center gap-1 rounded-xl border bg-background px-2.5 py-2 text-[11px] font-bold hover:bg-muted"
                                >
                                    <Upload class="h-3.5 w-3.5" />
                                    <span>{{ uploadingField === 'new-cov-thumb' ? '...' : 'Cover' }}</span>
                                    <input
                                        type="file"
                                        accept="image/*"
                                        class="hidden"
                                        @change="
                                            uploadMediaFile($event, 'coverages', 'new-cov-thumb', (url) => {
                                                coverageForm.thumbnail_url = url;
                                            })
                                        "
                                    />
                                </label>
                            </div>
                        </div>

                        <div class="md:col-span-4">
                            <label class="mb-1 block text-xs font-bold">Ringkasan / Cerita Liputan</label>
                            <textarea
                                v-model="coverageForm.summary"
                                rows="2"
                                placeholder="Ceritakan momen atau rilis kegiatan..."
                                class="w-full rounded-xl border bg-background px-3 py-2 text-xs"
                            />
                        </div>

                        <div class="flex flex-col justify-between gap-2 md:col-span-2">
                            <div class="flex items-center gap-4 pt-2">
                                <label class="flex cursor-pointer items-center gap-1.5 text-xs font-bold">
                                    <input v-model="coverageForm.is_featured" type="checkbox" class="rounded" /> Jadikan Sorotan Utama
                                </label>
                                <input
                                    v-model.number="coverageForm.sort_order"
                                    type="number"
                                    min="1"
                                    title="Urutan"
                                    class="w-16 rounded-xl border bg-background px-2 py-1.5 text-center text-xs font-bold"
                                />
                            </div>
                            <button
                                type="submit"
                                :disabled="coverageForm.processing"
                                class="cursor-pointer rounded-xl bg-primary px-4 py-2 text-xs font-black text-primary-foreground"
                            >
                                + Publikasikan Liputan
                            </button>
                        </div>
                    </div>
                </form>

                <!-- Daftar Item Liputan -->
                <div class="shadow-xs space-y-3 rounded-2xl border bg-card p-5">
                    <h2 class="text-sm font-black">Daftar Publikasi Liputan ({{ coverageEdits.length }})</h2>
                    <div class="space-y-3">
                        <div v-for="cv in coverageEdits" :key="cv.id" class="space-y-2.5 rounded-xl border p-3.5">
                            <div class="grid grid-cols-1 items-center gap-2.5 md:grid-cols-12">
                                <div class="flex items-center gap-2.5 md:col-span-4">
                                    <img
                                        :src="cv.thumbnail_url || cv.media_url || '/images/galaksi/promo-festival.jpg'"
                                        :alt="cv.title"
                                        class="h-11 w-16 shrink-0 rounded-lg border object-cover"
                                    />
                                    <input
                                        v-model="cv.title"
                                        type="text"
                                        class="min-w-0 flex-1 rounded-lg border bg-background px-2.5 py-1.5 text-xs font-bold"
                                    />
                                </div>
                                <div class="md:col-span-2">
                                    <FloatingSelect
                                        v-model="cv.media_type"
                                        compact
                                        theme="admin"
                                        :options="[
                                            { value: 'photo', label: 'Foto' },
                                            { value: 'video', label: 'Video' },
                                            { value: 'article', label: 'Liputan' },
                                        ]"
                                    />
                                </div>
                                <div class="md:col-span-2">
                                    <input
                                        v-model="cv.category"
                                        type="text"
                                        placeholder="Kategori"
                                        class="w-full rounded-lg border bg-background px-2.5 py-1.5 text-xs"
                                    />
                                </div>
                                <div class="flex items-center gap-1.5 md:col-span-2">
                                    <input
                                        v-model="cv.media_url"
                                        type="text"
                                        placeholder="URL Media"
                                        class="min-w-0 flex-1 rounded-lg border bg-background px-2 py-1.5 text-[11px]"
                                    />
                                    <label
                                        class="inline-flex cursor-pointer items-center rounded-lg border bg-background px-2 py-1.5 text-[10px] font-bold hover:bg-muted"
                                    >
                                        <Upload class="h-3 w-3" />
                                        <input
                                            type="file"
                                            accept="image/*,video/mp4,video/webm,video/quicktime"
                                            class="hidden"
                                            @change="
                                                uploadMediaFile($event, 'coverages', `cv-${cv.id}`, (url) => {
                                                    cv.media_url = url;
                                                    if (cv.media_type === 'photo') cv.thumbnail_url = url;
                                                })
                                            "
                                        />
                                    </label>
                                </div>
                                <div class="flex items-center justify-end gap-1.5 md:col-span-2">
                                    <input
                                        v-model.number="cv.sort_order"
                                        type="number"
                                        min="1"
                                        title="Urutan"
                                        class="w-12 rounded-lg border bg-background px-1.5 py-1.5 text-center text-xs font-bold"
                                    />
                                    <button
                                        type="button"
                                        @click="saveCoverageRow(cv)"
                                        :disabled="savingKey === `coverage-${cv.id}`"
                                        :class="[
                                            'inline-flex cursor-pointer items-center gap-1 rounded-lg px-2.5 py-1.5 text-[11px] font-bold transition-all duration-150 active:scale-95 disabled:opacity-60',
                                            savedKey === `coverage-${cv.id}` ? 'bg-emerald-600 text-white' : 'bg-primary text-primary-foreground',
                                        ]"
                                    >
                                        <Loader2 v-if="savingKey === `coverage-${cv.id}`" class="h-3 w-3 animate-spin" />
                                        <Check v-else-if="savedKey === `coverage-${cv.id}`" class="h-3 w-3" />
                                        <span>{{
                                            savingKey === `coverage-${cv.id}`
                                                ? 'Menyimpan...'
                                                : savedKey === `coverage-${cv.id}`
                                                  ? 'Tersimpan'
                                                  : 'Simpan'
                                        }}</span>
                                    </button>
                                    <button
                                        type="button"
                                        @click="deleteCoverageRow(cv.id, cv.title)"
                                        class="cursor-pointer rounded-lg p-1.5 text-rose-500 hover:bg-rose-500/10"
                                    >
                                        <Trash2 class="h-3.5 w-3.5" />
                                    </button>
                                </div>
                            </div>
                            <div class="grid grid-cols-1 items-center gap-2.5 md:grid-cols-12">
                                <input
                                    v-model="cv.summary"
                                    type="text"
                                    placeholder="Ringkasan..."
                                    class="rounded-lg border bg-background px-2.5 py-1.5 text-xs md:col-span-6"
                                />
                                <input
                                    v-model="cv.published_label"
                                    type="text"
                                    placeholder="Label waktu/edisi"
                                    class="rounded-lg border bg-background px-2.5 py-1.5 text-xs md:col-span-2"
                                />
                                <div class="flex items-center gap-4 md:col-span-4">
                                    <label class="flex cursor-pointer items-center gap-1.5 text-[11px] font-bold">
                                        <input v-model="cv.is_featured" type="checkbox" /> Sorotan Utama
                                    </label>
                                    <label class="flex cursor-pointer items-center gap-1.5 text-[11px] font-bold">
                                        <input v-model="cv.is_active" type="checkbox" /> Tampil Publik
                                    </label>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Live Streaming & Akun Sosial Media + Teks Header Halaman Liputan -->
                <div class="shadow-xs space-y-5 rounded-2xl border bg-card p-5">
                    <div class="flex items-center justify-between">
                        <h2 class="text-sm font-black">Live Streaming, Akun Sosmed &amp; Teks Halaman Liputan (`/liputan`)</h2>
                        <button
                            type="button"
                            @click="saveCms"
                            :disabled="cmsForm.processing"
                            class="inline-flex cursor-pointer items-center justify-center gap-1.5 rounded-xl bg-emerald-600 px-3.5 py-1.5 text-xs font-black text-white transition-all duration-150 active:scale-95 disabled:opacity-60"
                        >
                            <Loader2 v-if="cmsForm.processing" class="h-3.5 w-3.5 animate-spin" />
                            <Check v-else-if="savedKey === 'cms'" class="h-3.5 w-3.5" />
                            <Save v-else class="h-3.5 w-3.5" />
                            <span>{{ cmsForm.processing ? 'Menyimpan...' : savedKey === 'cms' ? 'Tersimpan' : 'Simpan Pengaturan Liputan' }}</span>
                        </button>
                    </div>

                    <!-- Live Streaming Info -->
                    <div
                        :class="[
                            'space-y-3 rounded-xl border p-4 transition',
                            cmsForm.livestream_enabled ? '' : 'border-dashed bg-muted/20 opacity-75',
                        ]"
                    >
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <span class="text-xs font-black">Informasi Link Live Streaming</span>
                            <div class="flex flex-wrap items-center gap-3">
                                <label
                                    :class="[
                                        'inline-flex cursor-pointer items-center gap-1.5 rounded-lg border px-2.5 py-1 text-[11px] font-bold transition',
                                        cmsForm.livestream_enabled
                                            ? 'border-emerald-300 bg-emerald-50 text-emerald-800'
                                            : 'border-slate-200 bg-background text-muted-foreground',
                                    ]"
                                >
                                    <input v-model="cmsForm.livestream_enabled" type="checkbox" class="rounded accent-emerald-600" />
                                    <span>Tampil di /liputan</span>
                                </label>
                                <label
                                    v-if="cmsForm.livestream_enabled"
                                    class="flex cursor-pointer items-center gap-2 text-xs font-bold text-rose-600"
                                >
                                    <input v-model="cmsForm.livestream_is_live" type="checkbox" class="rounded accent-rose-600" />
                                    <span>Tandai Sedang LIVE Sekarang</span>
                                </label>
                            </div>
                        </div>
                        <div class="grid grid-cols-1 gap-3 md:grid-cols-3">
                            <div>
                                <label class="mb-1 block text-[11px] font-bold">Judul Siaran Langsung</label>
                                <input
                                    v-model="cmsForm.livestream_title"
                                    type="text"
                                    placeholder="Siaran Langsung GALAKSI 2027"
                                    class="w-full rounded-lg border bg-background px-3 py-2 text-xs font-bold"
                                />
                            </div>
                            <div>
                                <label class="mb-1 block text-[11px] font-bold">Jadwal / Keterangan Status</label>
                                <input
                                    v-model="cmsForm.livestream_status"
                                    type="text"
                                    placeholder="Sabtu, 16 Januari 2027 · 07.30 WIB"
                                    class="w-full rounded-lg border bg-background px-3 py-2 text-xs"
                                />
                            </div>
                            <div>
                                <label class="mb-1 block text-[11px] font-bold">Link URL Live Streaming (YouTube Live / Kanal)</label>
                                <input
                                    v-model="cmsForm.livestream_url"
                                    type="url"
                                    placeholder="https://youtube.com/live/..."
                                    class="w-full rounded-lg border bg-background px-3 py-2 text-xs"
                                />
                            </div>
                        </div>
                    </div>

                    <!-- Akun Sosial Media -->
                    <div
                        :class="[
                            'space-y-3 rounded-xl border p-4 transition',
                            cmsForm.social_links_enabled ? '' : 'border-dashed bg-muted/20 opacity-75',
                        ]"
                    >
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <div>
                                <span class="text-xs font-black">Akun-Akun Sosial Media Resmi</span>
                                <p class="text-[10.5px] text-muted-foreground">
                                    Akun berstatus <strong>Tampil</strong> selalu muncul di footer; centang <em>Tampil di /liputan</em> untuk
                                    menampilkan di halaman Liputan.
                                </p>
                            </div>
                            <div class="flex flex-wrap items-center gap-2">
                                <label
                                    :class="[
                                        'inline-flex cursor-pointer items-center gap-1.5 rounded-lg border px-2.5 py-1 text-[11px] font-bold transition',
                                        cmsForm.social_links_enabled
                                            ? 'border-emerald-300 bg-emerald-50 text-emerald-800'
                                            : 'border-slate-200 bg-background text-muted-foreground',
                                    ]"
                                >
                                    <input v-model="cmsForm.social_links_enabled" type="checkbox" class="rounded accent-emerald-600" />
                                    <span>Tampil di /liputan</span>
                                </label>
                                <button
                                    type="button"
                                    @click="addSocialLink"
                                    class="inline-flex cursor-pointer items-center gap-1 rounded-lg bg-primary/10 px-2.5 py-1 text-[11px] font-bold text-primary"
                                >
                                    <Plus class="h-3 w-3" /> Tambah Sosmed
                                </button>
                            </div>
                        </div>
                        <div
                            v-for="(soc, idx) in cmsForm.social_links"
                            :key="idx"
                            :class="['grid grid-cols-1 items-center gap-2 md:grid-cols-12', soc.is_active === false ? 'opacity-55' : '']"
                        >
                            <input
                                v-model="soc.platform"
                                type="text"
                                placeholder="Platform (Instagram/YouTube/TikTok)"
                                class="rounded-lg border bg-background px-2.5 py-1.5 text-xs font-bold md:col-span-3"
                            />
                            <input
                                v-model="soc.label"
                                type="text"
                                placeholder="@username / Nama Kanal"
                                class="rounded-lg border bg-background px-2.5 py-1.5 text-xs md:col-span-3"
                            />
                            <input
                                v-model="soc.url"
                                type="url"
                                placeholder="https://..."
                                class="rounded-lg border bg-background px-2.5 py-1.5 text-xs md:col-span-4"
                            />
                            <div class="flex items-center justify-end gap-1.5 md:col-span-2">
                                <label
                                    class="inline-flex shrink-0 cursor-pointer items-center gap-1 rounded-lg border px-2 py-1 text-[11px] font-bold"
                                >
                                    <input v-model="soc.is_active" type="checkbox" class="rounded accent-emerald-600" />
                                    <span>{{ soc.is_active !== false ? 'Tampil' : 'Sembunyi' }}</span>
                                </label>
                                <button
                                    type="button"
                                    @click="removeSocialLink(idx)"
                                    class="inline-flex h-8 w-8 shrink-0 cursor-pointer items-center justify-center rounded-lg text-rose-500 hover:bg-rose-500/10"
                                >
                                    <Trash2 class="h-3.5 w-3.5" />
                                </button>
                            </div>
                        </div>
                    </div>

                    <!-- Teks Header -->
                    <div class="grid grid-cols-1 gap-3 md:grid-cols-2">
                        <input
                            v-model="cmsForm.liputan_eyebrow"
                            type="text"
                            placeholder="Eyebrow"
                            class="rounded-xl border bg-background px-3 py-2 text-xs"
                        />
                        <input
                            v-model="cmsForm.liputan_headline"
                            type="text"
                            placeholder="Headline Liputan"
                            class="rounded-xl border bg-background px-3 py-2 text-xs font-bold"
                        />
                        <textarea
                            v-model="cmsForm.liputan_subheadline"
                            rows="2"
                            placeholder="Subheadline Liputan"
                            class="rounded-xl border bg-background px-3 py-2 text-xs md:col-span-2"
                        />
                    </div>
                </div>
            </div>

            <!-- SECTION 4B: SPONSOR & MITRA (LOGOS CRUD, PAGE COPY, & INQUIRIES) -->
            <div v-else-if="activeSection === 'sponsors'" class="space-y-6">
                <!-- Tambah Sponsor Logo -->
                <form @submit.prevent="createSponsor" class="shadow-xs space-y-3 rounded-2xl border bg-card p-5">
                    <h2 class="flex items-center gap-2 text-sm font-black"><Plus class="h-4 w-4 text-primary" /> Tambah Logo Sponsor / Mitra Baru</h2>
                    <div class="grid grid-cols-1 gap-3 md:grid-cols-6">
                        <input
                            v-model="sponsorForm.name"
                            type="text"
                            required
                            placeholder="Nama Brand / Sponsor"
                            class="rounded-xl border bg-background px-3 py-2 text-xs font-bold"
                        />
                        <FloatingSelect
                            v-model="sponsorForm.tier_type"
                            compact
                            theme="admin"
                            :options="[
                                { value: 'main', label: 'Sponsor Utama' },
                                { value: 'partner', label: 'Collaboration Partner' },
                            ]"
                        />
                        <input
                            v-model="sponsorForm.role_label"
                            type="text"
                            placeholder="Peran (mis. Sponsor Utama)"
                            class="rounded-xl border bg-background px-3 py-2 text-xs"
                        />
                        <div class="flex items-center gap-1.5 md:col-span-2">
                            <input
                                v-model="sponsorForm.image_path"
                                type="text"
                                required
                                placeholder="/images/... atau upload"
                                class="min-w-0 flex-1 rounded-xl border bg-background px-3 py-2 text-xs"
                            />
                            <label
                                class="inline-flex cursor-pointer items-center gap-1 rounded-xl border bg-background px-3 py-2 text-xs font-bold hover:bg-muted"
                            >
                                <Upload class="h-3.5 w-3.5" />
                                <span>{{ uploadingField === 'new-sponsor' ? '...' : 'Upload' }}</span>
                                <input
                                    type="file"
                                    accept="image/*"
                                    class="hidden"
                                    @change="
                                        uploadMediaFile($event, 'sponsors', 'new-sponsor', (url) => {
                                            sponsorForm.image_path = url;
                                        })
                                    "
                                />
                            </label>
                        </div>
                        <button
                            type="submit"
                            :disabled="sponsorForm.processing"
                            class="cursor-pointer rounded-xl bg-primary px-4 py-2 text-xs font-black text-primary-foreground"
                        >
                            + Tambah Sponsor
                        </button>
                    </div>
                </form>

                <!-- Daftar Sponsor Logo Aktif -->
                <div class="shadow-xs space-y-3 rounded-2xl border bg-card p-5">
                    <h2 class="text-sm font-black">Daftar Logo Sponsor &amp; Partner ({{ sponsorEdits.length }})</h2>
                    <div class="space-y-2.5">
                        <div
                            v-for="sp in sponsorEdits"
                            :key="sp.id"
                            class="grid grid-cols-1 items-center gap-2.5 rounded-xl border p-3 md:grid-cols-12"
                        >
                            <div class="flex items-center gap-2 md:col-span-3">
                                <img :src="sp.image_path" :alt="sp.name" class="h-10 w-12 shrink-0 rounded-lg border bg-white object-contain p-1" />
                                <input
                                    v-model="sp.name"
                                    type="text"
                                    class="min-w-0 flex-1 rounded-lg border bg-background px-2.5 py-1.5 text-xs font-bold"
                                />
                            </div>
                            <div class="md:col-span-2">
                                <FloatingSelect
                                    v-model="sp.tier_type"
                                    compact
                                    theme="admin"
                                    :options="[
                                        { value: 'main', label: 'Sponsor Utama' },
                                        { value: 'partner', label: 'Partner' },
                                    ]"
                                />
                            </div>
                            <div class="md:col-span-2">
                                <input
                                    v-model="sp.role_label"
                                    type="text"
                                    placeholder="Label Peran"
                                    class="w-full rounded-lg border bg-background px-2.5 py-1.5 text-xs"
                                />
                            </div>
                            <div class="flex items-center gap-1.5 md:col-span-3">
                                <input
                                    v-model="sp.image_path"
                                    type="text"
                                    class="min-w-0 flex-1 rounded-lg border bg-background px-2 py-1.5 text-[11px]"
                                />
                                <label
                                    class="inline-flex cursor-pointer items-center rounded-lg border bg-background px-2 py-1.5 text-[10px] font-bold hover:bg-muted"
                                >
                                    <Upload class="h-3 w-3" />
                                    <input
                                        type="file"
                                        accept="image/*"
                                        class="hidden"
                                        @change="
                                            uploadMediaFile($event, 'sponsors', `sp-${sp.id}`, (url) => {
                                                sp.image_path = url;
                                            })
                                        "
                                    />
                                </label>
                                <input
                                    v-model.number="sp.sort_order"
                                    type="number"
                                    min="1"
                                    class="w-12 rounded-lg border bg-background px-1.5 py-1.5 text-center text-xs font-bold"
                                />
                            </div>
                            <div class="flex items-center justify-end gap-1.5 md:col-span-2">
                                <label class="flex cursor-pointer items-center gap-1 text-[11px] font-bold">
                                    <input v-model="sp.is_active" type="checkbox" /> Aktif
                                </label>
                                <button
                                    type="button"
                                    @click="saveSponsorRow(sp)"
                                    :disabled="savingKey === `sponsor-${sp.id}`"
                                    :class="[
                                        'inline-flex cursor-pointer items-center gap-1 rounded-lg px-2.5 py-1.5 text-[11px] font-bold transition-all duration-150 active:scale-95 disabled:opacity-60',
                                        savedKey === `sponsor-${sp.id}` ? 'bg-emerald-600 text-white' : 'bg-primary text-primary-foreground',
                                    ]"
                                >
                                    <Loader2 v-if="savingKey === `sponsor-${sp.id}`" class="h-3 w-3 animate-spin" />
                                    <Check v-else-if="savedKey === `sponsor-${sp.id}`" class="h-3 w-3" />
                                    <span>{{
                                        savingKey === `sponsor-${sp.id}` ? 'Menyimpan...' : savedKey === `sponsor-${sp.id}` ? 'Tersimpan' : 'Simpan'
                                    }}</span>
                                </button>
                                <button
                                    type="button"
                                    @click="deleteSponsorRow(sp.id, sp.name)"
                                    class="cursor-pointer rounded-lg p-1.5 text-rose-500 hover:bg-rose-500/10"
                                >
                                    <Trash2 class="h-3.5 w-3.5" />
                                </button>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Teks Halaman Sponsor -->
                <div class="shadow-xs space-y-4 rounded-2xl border bg-card p-5">
                    <div class="flex items-center justify-between">
                        <h2 class="text-sm font-black">Konten Halaman Sponsor (`/sponsor`)</h2>
                        <button
                            type="button"
                            @click="saveCms"
                            :disabled="cmsForm.processing"
                            class="inline-flex cursor-pointer items-center justify-center gap-1.5 rounded-xl bg-emerald-600 px-3.5 py-1.5 text-xs font-black text-white transition-all duration-150 active:scale-95 disabled:opacity-60"
                        >
                            <Loader2 v-if="cmsForm.processing" class="h-3.5 w-3.5 animate-spin" />
                            <Check v-else-if="savedKey === 'cms'" class="h-3.5 w-3.5" />
                            <Save v-else class="h-3.5 w-3.5" />
                            <span>{{ cmsForm.processing ? 'Menyimpan...' : savedKey === 'cms' ? 'Tersimpan' : 'Simpan Teks Sponsor' }}</span>
                        </button>
                    </div>
                    <div class="grid grid-cols-1 gap-3 md:grid-cols-2">
                        <input
                            v-model="cmsForm.sponsor_hero_eyebrow"
                            type="text"
                            placeholder="Eyebrow"
                            class="rounded-xl border bg-background px-3 py-2 text-xs"
                        />
                        <input
                            v-model="cmsForm.sponsor_hero_title"
                            type="text"
                            placeholder="Headline Halaman Sponsor"
                            class="rounded-xl border bg-background px-3 py-2 text-xs font-bold"
                        />
                        <textarea
                            v-model="cmsForm.sponsor_hero_desc"
                            rows="2"
                            class="rounded-xl border bg-background px-3 py-2 text-xs md:col-span-2"
                        />
                    </div>
                    <div class="grid grid-cols-1 gap-3 md:grid-cols-3">
                        <div v-for="(imp, idx) in cmsForm.sponsor_impacts" :key="idx" class="space-y-2 rounded-xl border p-3">
                            <input v-model="imp.title" type="text" class="w-full rounded-lg border bg-background px-2.5 py-1.5 text-xs font-bold" />
                            <textarea v-model="imp.desc" rows="2" class="w-full rounded-lg border bg-background px-2.5 py-1.5 text-xs" />
                        </div>
                    </div>
                </div>

                <!-- Tabel Pengajuan Sponsor Masuk -->
                <div class="shadow-2xs rounded-3xl border border-slate-200/80 bg-card p-4 dark:border-border sm:rounded-2xl sm:p-5">
                    <div class="mb-3 flex items-center justify-between">
                        <h2 class="flex items-center gap-2 text-sm font-black">
                            <Award class="h-4 w-4 text-amber-500" /> Pengajuan Sponsor &amp; Kemitraan ({{ sponsorInquiries.length }})
                        </h2>
                    </div>

                    <div class="space-y-2.5 md:hidden">
                        <div
                            v-for="s in sponsorInquiries"
                            :key="`mob-sp-${s.id}`"
                            class="space-y-2 rounded-2xl border border-slate-200/80 bg-muted/20 p-3.5 text-xs dark:border-border"
                        >
                            <div class="flex items-start justify-between gap-2">
                                <div>
                                    <div class="font-bold">{{ s.brand_name }}</div>
                                    <div class="text-[10px] text-muted-foreground">{{ s.created_at }} · {{ s.support_type }}</div>
                                </div>
                                <div class="w-36 shrink-0">
                                    <FloatingSelect
                                        :model-value="s.status"
                                        @update:model-value="(val) => updateSponsorStatus(s.id, String(val))"
                                        compact
                                        theme="admin"
                                        :options="[
                                            { value: 'new', label: 'Baru' },
                                            { value: 'contacted', label: 'Dihubungi' },
                                            { value: 'confirmed', label: 'Terkonfirmasi' },
                                            { value: 'archived', label: 'Arsip' },
                                        ]"
                                    />
                                </div>
                            </div>
                            <div class="border-t pt-2 text-[11px]">
                                <div class="font-semibold">{{ s.pic_name }} ({{ s.contact_info }})</div>
                                <p v-if="s.notes" class="mt-0.5 text-muted-foreground">{{ s.notes }}</p>
                            </div>
                        </div>
                        <div v-if="sponsorInquiries.length === 0" class="py-6 text-center text-xs text-muted-foreground">
                            Belum ada pengajuan sponsor masuk dari halaman publik.
                        </div>
                    </div>

                    <div class="table-scrollbar hidden max-h-[62vh] overflow-auto rounded-xl border border-slate-200/80 dark:border-border md:block">
                        <table class="w-full text-left text-xs">
                            <thead class="sticky top-0 z-10 border-b bg-slate-50 dark:bg-slate-900">
                                <tr class="text-[11px] uppercase text-muted-foreground">
                                    <th class="w-12 py-2.5 pl-3 pr-2">No</th>
                                    <th class="py-2.5 pr-3">Tanggal</th>
                                    <th class="py-2.5 pr-3">Brand / Instansi</th>
                                    <th class="py-2.5 pr-3">PIC &amp; Kontak</th>
                                    <th class="py-2.5 pr-3">Kategori</th>
                                    <th class="py-2.5 pr-3">Catatan</th>
                                    <th class="py-2.5 pr-3">Status</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y">
                                <tr v-for="(s, idx) in sponsorInquiries" :key="s.id" class="hover:bg-muted/25">
                                    <td class="py-2.5 pl-3 pr-2 font-mono text-[11px] tabular-nums text-muted-foreground">{{ idx + 1 }}</td>
                                    <td class="py-2.5 pr-3 text-muted-foreground">{{ s.created_at }}</td>
                                    <td class="py-2.5 pr-3 font-bold">{{ s.brand_name }}</td>
                                    <td class="py-2.5 pr-3">
                                        <div class="font-semibold">{{ s.pic_name }}</div>
                                        <div class="text-[11px] text-muted-foreground">{{ s.contact_info }}</div>
                                    </td>
                                    <td class="py-2.5 pr-3">{{ s.support_type }}</td>
                                    <td class="max-w-xs py-2.5 pr-3 text-muted-foreground">{{ s.notes || '-' }}</td>
                                    <td class="py-2.5">
                                        <div class="relative inline-flex min-w-[135px] items-center">
                                            <select
                                                :value="s.status"
                                                @change="updateSponsorStatus(s.id, ($event.target as HTMLSelectElement).value)"
                                                class="h-8 w-full cursor-pointer appearance-none rounded-xl border border-input bg-background pl-3 pr-8 text-xs font-bold text-foreground transition focus:border-primary focus:outline-none focus:ring-2 focus:ring-primary/20"
                                            >
                                                <option value="new">Baru</option>
                                                <option value="contacted">Dihubungi</option>
                                                <option value="confirmed">Terkonfirmasi</option>
                                                <option value="archived">Arsip</option>
                                            </select>
                                            <ChevronDown class="pointer-events-none absolute right-2.5 h-3.5 w-3.5 text-muted-foreground" />
                                        </div>
                                    </td>
                                </tr>
                                <tr v-if="sponsorInquiries.length === 0">
                                    <td colspan="7" class="py-6 text-center text-muted-foreground">
                                        Belum ada pengajuan sponsor masuk dari halaman publik.
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <!-- SECTION 4B-3: LAB UJI BAYAR QRIS & REKAP REIMBURSE (TERISOLASI) -->
            <div v-else-if="activeSection === 'payment-tests'" class="space-y-6">
                <!-- Isolation Info Banner -->
                <div class="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-emerald-500/30 bg-emerald-500/10 px-5 py-4">
                    <div class="min-w-0">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="rounded-full bg-emerald-600 px-2.5 py-0.5 text-[10px] font-extrabold uppercase text-white">
                                Terisolasi 100%
                            </span>
                            <span class="text-xs font-black text-foreground">
                                Mode Aktif:
                                <span class="text-emerald-700 dark:text-emerald-300">
                                    {{
                                        activePaymentMode === 'winpay_production'
                                            ? 'WINPAY Production (QRIS Real)'
                                            : activePaymentMode === 'winpay_sandbox'
                                              ? 'WINPAY Sandbox'
                                              : 'Simulasi Lokal'
                                    }}
                                </span>
                            </span>
                        </div>
                        <p class="mt-1 text-[11px] leading-relaxed text-muted-foreground">
                            Seluruh transaksi di halaman ini tersimpan di tabel terpisah (<code>payment_tests</code>) dan
                            <strong>tidak masuk</strong> ke penjualan tiket, kuota kursi, order bazar F&amp;B, maupun omzet riil acara.
                        </p>
                    </div>
                    <Link
                        v-if="isSuperAdmin"
                        href="/admin?tab=integrations"
                        class="inline-flex shrink-0 items-center gap-1.5 rounded-xl border bg-background px-3.5 py-2 text-xs font-bold hover:bg-muted"
                    >
                        <Sliders class="h-3.5 w-3.5" />
                        <span>Atur Mode &amp; Key WINPAY</span>
                    </Link>
                </div>

                <!-- Reimburse Summary KPIs -->
                <div class="grid grid-cols-2 gap-3 lg:grid-cols-4">
                    <div class="shadow-xs rounded-2xl border bg-card p-4">
                        <div class="text-[11px] font-semibold text-muted-foreground">Total Terbayar (Lunas)</div>
                        <div class="mt-1 text-lg font-black tabular-nums">{{ formatRupiah(paymentTestSummary?.paid_total || 0) }}</div>
                        <div class="mt-0.5 text-[11px] text-muted-foreground">{{ paymentTestSummary?.paid_count || 0 }} transaksi uji lunas</div>
                    </div>
                    <div class="shadow-xs rounded-2xl border border-amber-500/35 bg-amber-500/10 p-4">
                        <div class="text-[11px] font-bold text-amber-800 dark:text-amber-300">Belum Direimburse (Talangan)</div>
                        <div class="mt-1 text-lg font-black tabular-nums text-amber-700 dark:text-amber-300">
                            {{ formatRupiah(paymentTestSummary?.unreimbursed_total || 0) }}
                        </div>
                        <div class="mt-0.5 text-[11px] text-amber-700/80 dark:text-amber-300/80">
                            {{ paymentTestSummary?.unreimbursed_count || 0 }} transaksi perlu diganti
                        </div>
                    </div>
                    <div class="shadow-xs rounded-2xl border bg-card p-4">
                        <div class="text-[11px] font-semibold text-muted-foreground">Sudah Direimburse</div>
                        <div class="mt-1 text-lg font-black tabular-nums text-emerald-600">
                            {{ formatRupiah(paymentTestSummary?.reimbursed_total || 0) }}
                        </div>
                        <div class="mt-0.5 text-[11px] text-muted-foreground">Sudah diganti bendahara</div>
                    </div>
                    <div class="shadow-xs flex flex-col justify-between rounded-2xl border bg-card p-4">
                        <div>
                            <div class="text-[11px] font-semibold text-muted-foreground">Kirim ke Bendahara</div>
                            <div class="mt-0.5 text-[11px] text-muted-foreground">Salin daftar talangan belum direimburse</div>
                        </div>
                        <button
                            type="button"
                            @click="copyReimburseSummary"
                            :disabled="(paymentTestSummary?.unreimbursed_count || 0) === 0"
                            class="mt-2 inline-flex cursor-pointer items-center justify-center gap-1.5 rounded-xl bg-primary px-3 py-2 text-xs font-black text-primary-foreground transition active:scale-95 disabled:cursor-not-allowed disabled:opacity-50"
                        >
                            <Check v-if="copiedReimburseSummary" class="h-3.5 w-3.5" />
                            <Copy v-else class="h-3.5 w-3.5" />
                            <span>{{ copiedReimburseSummary ? 'Rekap Tersalin!' : 'Salin Rekap Reimburse' }}</span>
                        </button>
                    </div>
                </div>

                <!-- Create Test QRIS + Active QR Preview -->
                <div class="grid grid-cols-1 gap-6 lg:grid-cols-12">
                    <form @submit.prevent="createPaymentTest" class="shadow-xs space-y-4 rounded-2xl border bg-card p-5 lg:col-span-6">
                        <div>
                            <h3 class="text-sm font-black">Buat Transaksi Uji Pembayaran (QRIS / Virtual Account)</h3>
                            <p class="mt-0.5 text-[11px] text-muted-foreground">
                                Ubah harga tiket tidak diperlukan. Masukkan nominal kecil untuk mengetes QRIS atau Virtual Account &amp; callback
                                WINPAY secara langsung.
                            </p>
                        </div>

                        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                            <div>
                                <label class="mb-1.5 block text-xs font-bold">Metode Uji Bayar</label>
                                <div class="grid grid-cols-2 gap-2">
                                    <button
                                        type="button"
                                        @click="paymentTestForm.payment_method = 'qris'"
                                        :class="[
                                            'flex cursor-pointer items-center justify-center gap-1.5 rounded-xl border px-3 py-2 text-xs font-black transition',
                                            paymentTestForm.payment_method === 'qris'
                                                ? 'border-emerald-600 bg-emerald-600 text-white'
                                                : 'bg-background hover:bg-muted',
                                        ]"
                                    >
                                        <QrCode class="h-3.5 w-3.5" />
                                        <span>QRIS</span>
                                    </button>
                                    <button
                                        type="button"
                                        @click="paymentTestForm.payment_method = 'va'"
                                        :class="[
                                            'flex cursor-pointer items-center justify-center gap-1.5 rounded-xl border px-3 py-2 text-xs font-black transition',
                                            paymentTestForm.payment_method === 'va'
                                                ? 'border-indigo-600 bg-indigo-600 text-white'
                                                : 'bg-background hover:bg-muted',
                                        ]"
                                    >
                                        <Building2 class="h-3.5 w-3.5" />
                                        <span>Virtual Account</span>
                                    </button>
                                </div>
                            </div>
                            <div v-if="paymentTestForm.payment_method === 'va'">
                                <label class="mb-1.5 block text-xs font-bold">Channel Bank VA (WINPAY SNAP)</label>
                                <FloatingSelect
                                    v-model="paymentTestForm.payment_channel"
                                    compact
                                    theme="admin"
                                    :options="
                                        (paymentChannelSettings?.available_va_channels || []).map((ch) => ({
                                            value: ch.code,
                                            label: `${ch.code} — ${ch.name}`,
                                        }))
                                    "
                                />
                            </div>
                        </div>

                        <div>
                            <label class="mb-1.5 block text-xs font-bold">Pilih Cepat Nominal</label>
                            <div class="flex flex-wrap gap-2">
                                <button
                                    v-for="preset in [100, 500, 1000, 2500, 5000]"
                                    :key="preset"
                                    type="button"
                                    @click="paymentTestForm.amount = preset"
                                    :class="[
                                        'cursor-pointer rounded-xl border px-3 py-1.5 text-xs font-bold transition active:scale-95',
                                        Number(paymentTestForm.amount) === preset
                                            ? 'border-primary bg-primary text-primary-foreground'
                                            : 'bg-background hover:bg-muted',
                                    ]"
                                >
                                    {{ formatRupiah(preset) }}
                                </button>
                            </div>
                        </div>

                        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                            <div>
                                <label class="mb-1 block text-xs font-bold">Nominal Uji Coba (Rp)</label>
                                <input
                                    v-model.number="paymentTestForm.amount"
                                    type="number"
                                    min="1"
                                    max="50000000"
                                    required
                                    class="w-full rounded-xl border bg-background px-3 py-2 text-xs font-black tabular-nums"
                                />
                            </div>
                            <div>
                                <label class="mb-1 block text-xs font-bold">Nama Penanggung / Tester</label>
                                <input
                                    v-model="paymentTestForm.tester_name"
                                    type="text"
                                    required
                                    :placeholder="currentAdminName"
                                    class="w-full rounded-xl border bg-background px-3 py-2 text-xs font-bold"
                                />
                            </div>
                        </div>

                        <div class="grid grid-cols-1 gap-3 sm:grid-cols-12">
                            <div class="sm:col-span-7">
                                <label class="mb-1 block text-xs font-bold">Catatan Uji / Reimburse (Opsional)</label>
                                <input
                                    v-model="paymentTestForm.notes"
                                    type="text"
                                    placeholder="Mis. Tes QRIS Production + Callback dari HP"
                                    class="w-full rounded-xl border bg-background px-3 py-2 text-xs"
                                />
                            </div>
                            <div class="sm:col-span-5">
                                <label class="mb-1 block text-xs font-bold">Batas Waktu QR (WINPAY)</label>
                                <FloatingSelect
                                    v-model="paymentTestForm.expiry_minutes"
                                    compact
                                    theme="admin"
                                    :options="[
                                        { value: 5, label: '5 Menit (Uji Cepat)' },
                                        { value: 15, label: '15 Menit (Standar SNAP)' },
                                        { value: 30, label: '30 Menit' },
                                    ]"
                                />
                            </div>
                        </div>

                        <div
                            v-if="paymentTestError"
                            class="rounded-xl border border-rose-500/30 bg-rose-500/10 px-3.5 py-2.5 text-xs font-bold text-rose-600"
                        >
                            {{ paymentTestError }}
                        </div>

                        <button
                            type="submit"
                            :disabled="paymentTestForm.processing"
                            :class="[
                                'inline-flex w-full cursor-pointer items-center justify-center gap-2 rounded-xl px-4 py-2.5 text-xs font-black text-white shadow-sm transition active:scale-[0.99] disabled:opacity-60',
                                paymentTestForm.payment_method === 'va' ? 'bg-indigo-600 hover:bg-indigo-500' : 'bg-emerald-600 hover:bg-emerald-500',
                            ]"
                        >
                            <Loader2 v-if="paymentTestForm.processing" class="h-4 w-4 animate-spin" />
                            <Building2 v-else-if="paymentTestForm.payment_method === 'va'" class="h-4 w-4" />
                            <QrCode v-else class="h-4 w-4" />
                            <span>{{
                                paymentTestForm.processing
                                    ? paymentTestForm.payment_method === 'va'
                                        ? 'Membuat Virtual Account...'
                                        : 'Membuat QRIS...'
                                    : paymentTestForm.payment_method === 'va'
                                      ? `Generate VA ${paymentTestForm.payment_channel} (${formatRupiah(Number(paymentTestForm.amount || 0))})`
                                      : `Generate QRIS Uji Bayar (${formatRupiah(Number(paymentTestForm.amount || 0))})`
                            }}</span>
                        </button>
                    </form>

                    <!-- Active QR Card -->
                    <div class="shadow-xs flex flex-col justify-between rounded-2xl border bg-card p-5 lg:col-span-6">
                        <template v-if="activePaymentTest">
                            <div class="flex flex-wrap items-start justify-between gap-2 border-b pb-3">
                                <div>
                                    <div class="flex flex-wrap items-center gap-2">
                                        <span class="font-mono text-sm font-black">{{ activePaymentTest.test_code }}</span>
                                        <span
                                            :class="[
                                                'rounded-full px-2 py-0.5 text-[10px] font-extrabold',
                                                activePaymentTest.is_va
                                                    ? 'bg-indigo-100 text-indigo-700 dark:bg-indigo-900/40 dark:text-indigo-300'
                                                    : 'bg-emerald-100 text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-300',
                                            ]"
                                        >
                                            {{ activePaymentTest.method_label || 'QRIS' }}
                                        </span>
                                        <span
                                            :class="[
                                                'rounded-full px-2.5 py-0.5 text-[10px] font-extrabold uppercase',
                                                activePaymentTest.status === 'paid'
                                                    ? 'bg-emerald-100 text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-300'
                                                    : activePaymentTest.status === 'cancelled' || isPaymentTestExpired(activePaymentTest)
                                                      ? 'bg-rose-100 text-rose-700 dark:bg-rose-900/40 dark:text-rose-300'
                                                      : 'bg-amber-100 text-amber-800 dark:bg-amber-900/40 dark:text-amber-300',
                                            ]"
                                        >
                                            {{
                                                activePaymentTest.status === 'paid'
                                                    ? 'LUNAS'
                                                    : activePaymentTest.status === 'cancelled'
                                                      ? 'DIBATALKAN'
                                                      : isPaymentTestExpired(activePaymentTest)
                                                        ? 'KEDALUWARSA'
                                                        : 'MENUNGGU BAYAR'
                                            }}
                                        </span>
                                    </div>
                                    <div class="mt-0.5 text-[11px] text-muted-foreground">
                                        {{ activePaymentTest.tester_name }} · {{ activePaymentTest.mode }}
                                        <span v-if="activePaymentTest.notes"> · {{ activePaymentTest.notes }}</span>
                                    </div>
                                    <div
                                        v-if="activePaymentTest.status === 'pending' && activePaymentTest.expires_at"
                                        :class="[
                                            'mt-1.5 inline-flex items-center gap-1.5 rounded-full px-2.5 py-0.5 text-[11px] font-bold',
                                            isPaymentTestExpired(activePaymentTest)
                                                ? 'bg-rose-500/15 text-rose-600 dark:text-rose-400'
                                                : 'bg-amber-500/15 text-amber-700 dark:text-amber-300',
                                        ]"
                                    >
                                        <Clock class="h-3 w-3" />
                                        <span v-if="isPaymentTestExpired(activePaymentTest)">Batas waktu QR habis (00:00)</span>
                                        <span v-else
                                            >Sisa waktu QR:
                                            <strong class="font-mono tabular-nums">{{
                                                formatPaymentTestCountdown(activePaymentTest.expires_at)
                                            }}</strong></span
                                        >
                                    </div>
                                </div>
                                <div class="text-right">
                                    <div class="text-lg font-black tabular-nums text-emerald-600">
                                        {{ formatRupiah(activePaymentTest.amount) }}
                                    </div>
                                    <div v-if="activePaymentTest.paid_at" class="text-[10px] font-semibold text-muted-foreground">
                                        Lunas: {{ activePaymentTest.paid_at }}
                                    </div>
                                </div>
                            </div>

                            <div class="my-4 flex flex-col items-center justify-center">
                                <div
                                    v-if="activePaymentTest.status === 'cancelled' || isPaymentTestExpired(activePaymentTest)"
                                    class="flex w-full max-w-sm flex-col items-center rounded-2xl border border-rose-500/30 bg-rose-500/10 p-5 text-center"
                                >
                                    <Ban v-if="activePaymentTest.status === 'cancelled'" class="h-9 w-9 text-rose-500" />
                                    <Clock v-else class="h-9 w-9 text-rose-500" />
                                    <div class="mt-2 text-xs font-black text-rose-600 dark:text-rose-400">
                                        {{
                                            activePaymentTest.status === 'cancelled'
                                                ? `${activePaymentTest.is_va ? 'Virtual Account' : 'QRIS'} Telah Dibatalkan`
                                                : `${activePaymentTest.is_va ? 'Virtual Account' : 'QRIS'} Sudah Kedaluwarsa (Expired)`
                                        }}
                                    </div>
                                    <p class="mt-1 text-[11px] leading-relaxed text-muted-foreground">
                                        {{
                                            activePaymentTest.status === 'cancelled'
                                                ? 'Transaksi ini dibatalkan sehingga tidak lagi dapat dibayar.'
                                                : 'Batas waktu pembayaran sudah habis (00:00). Buat transaksi uji baru di sebelah kiri.'
                                        }}
                                    </p>
                                </div>
                                <div
                                    v-else-if="activePaymentTest.is_va && activePaymentTest.va_number"
                                    class="w-full max-w-md space-y-3 rounded-2xl border border-indigo-500/30 bg-indigo-500/5 p-5 text-center"
                                >
                                    <div
                                        class="inline-flex items-center gap-1.5 rounded-full bg-indigo-600 px-3 py-1 text-[11px] font-black text-white"
                                    >
                                        <Building2 class="h-3.5 w-3.5" />
                                        <span>{{ activePaymentTest.method_label || `VA ${activePaymentTest.va_channel}` }}</span>
                                    </div>
                                    <div>
                                        <div class="text-[10px] font-bold uppercase tracking-wider text-muted-foreground">Nomor Virtual Account</div>
                                        <div class="mt-1 flex items-center justify-center gap-2">
                                            <span class="font-mono text-xl font-black tracking-wider text-foreground">
                                                {{ activePaymentTest.va_number }}
                                            </span>
                                            <button
                                                type="button"
                                                @click="copyTestVaNumber(activePaymentTest.va_number)"
                                                class="inline-flex cursor-pointer items-center gap-1 rounded-lg border bg-background px-2 py-1 text-[10px] font-bold hover:bg-muted"
                                            >
                                                <Check v-if="copiedTestVaNumber" class="h-3 w-3 text-emerald-600" />
                                                <Copy v-else class="h-3 w-3" />
                                                <span>{{ copiedTestVaNumber ? 'Tersalin' : 'Salin' }}</span>
                                            </button>
                                        </div>
                                        <div v-if="activePaymentTest.va_name" class="mt-1 text-xs font-semibold text-muted-foreground">
                                            a.n. {{ activePaymentTest.va_name }}
                                        </div>
                                    </div>
                                    <p class="text-[11px] text-muted-foreground">
                                        Transfer tepat sebesar <strong class="text-foreground">{{ formatRupiah(activePaymentTest.amount) }}</strong>
                                        melalui M-Banking / ATM / Internet Banking.
                                    </p>
                                </div>
                                <QrCodeCanvas
                                    v-else-if="activePaymentTest.qr_string"
                                    :value="activePaymentTest.qr_string"
                                    :size="190"
                                    :with-logo="false"
                                    :download-file-name="`qris-uji-${activePaymentTest.test_code}.png`"
                                    :download-label="`${activePaymentTest.test_code} · ${formatRupiah(activePaymentTest.amount)}`"
                                />
                                <div v-else-if="activePaymentTest.payment_url && !paymentTestQrImgFailed" class="flex flex-col items-center gap-2">
                                    <div class="shadow-xs rounded-2xl border bg-white p-3">
                                        <img
                                            :src="
                                                paymentTestQrImgTriedProxy
                                                    ? `/admin/payment-tests/${activePaymentTest.id}/qr-image`
                                                    : activePaymentTest.payment_url
                                            "
                                            :alt="`QRIS ${activePaymentTest.test_code}`"
                                            @error="handlePaymentTestQrImgError"
                                            class="h-48 w-48 rounded-lg object-contain"
                                        />
                                    </div>
                                    <a
                                        :href="`/admin/payment-tests/${activePaymentTest.id}/qr-image?download=1`"
                                        :download="`qris-uji-${activePaymentTest.test_code}.png`"
                                        class="inline-flex cursor-pointer items-center justify-center gap-1.5 rounded-full border bg-background px-3.5 py-1.5 text-[11px] font-extrabold text-primary transition hover:bg-primary hover:text-primary-foreground"
                                    >
                                        <Download class="h-3.5 w-3.5" />
                                        <span>Unduh QR</span>
                                    </a>
                                    <span class="text-[11px] font-semibold text-muted-foreground"
                                        >Scan QRIS di atas dengan aplikasi e-Wallet / M-Banking</span
                                    >
                                </div>
                                <div v-else-if="activePaymentTest.payment_url" class="flex flex-col items-center gap-2.5 text-center">
                                    <a
                                        :href="activePaymentTest.payment_url"
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        class="inline-flex items-center gap-2 rounded-2xl bg-emerald-600 px-5 py-3 text-xs font-black text-white shadow-sm hover:bg-emerald-500"
                                    >
                                        <QrCode class="h-4 w-4" />
                                        <span>Tampilkan Halaman QRIS WINPAY</span>
                                        <ExternalLink class="h-3.5 w-3.5" />
                                    </a>
                                    <p class="max-w-xs text-[11px] text-muted-foreground">
                                        WINPAY mengembalikan halaman QRIS interaktif (`qrUrl`). Klik tombol di atas untuk membuka QRIS di tab baru
                                        lalu scan.
                                    </p>
                                </div>
                                <p v-else class="text-xs text-muted-foreground">QR string &amp; URL QRIS belum tersedia.</p>
                            </div>
                            <details v-if="activePaymentTest.raw_payload" class="mb-3 rounded-xl border bg-muted/20 px-3 py-2 text-[11px]">
                                <summary class="cursor-pointer font-bold text-muted-foreground">Lihat Response API WINPAY (Debug)</summary>
                                <pre class="mt-2 max-h-40 overflow-auto whitespace-pre-wrap break-all font-mono text-[10px] text-foreground/80">{{
                                    JSON.stringify(activePaymentTest.raw_payload, null, 2)
                                }}</pre>
                            </details>

                            <div class="flex flex-wrap items-center justify-center gap-2 border-t pt-3">
                                <button
                                    v-if="
                                        (activePaymentTest.status === 'pending' || activePaymentTest.status === 'expired') &&
                                        activePaymentTest.gateway === 'winpay'
                                    "
                                    type="button"
                                    :disabled="paymentTestBusyId === activePaymentTest.id"
                                    @click="checkPaymentTestStatus(activePaymentTest.id)"
                                    class="inline-flex cursor-pointer items-center gap-1.5 rounded-xl bg-primary px-4 py-2 text-xs font-black text-primary-foreground active:scale-95 disabled:opacity-60"
                                >
                                    <RefreshCw :class="['h-3.5 w-3.5', paymentTestBusyId === activePaymentTest.id ? 'animate-spin' : '']" />
                                    <span>Cek Status WINPAY</span>
                                </button>
                                <button
                                    v-if="activePaymentTest.status === 'pending' && !isPaymentTestExpired(activePaymentTest)"
                                    type="button"
                                    :disabled="paymentTestBusyId === activePaymentTest.id"
                                    @click="
                                        cancelPaymentTest(
                                            activePaymentTest.id,
                                            activePaymentTest.test_code,
                                            activePaymentTest.gateway === 'winpay',
                                            Boolean(activePaymentTest.is_va),
                                        )
                                    "
                                    class="inline-flex cursor-pointer items-center gap-1.5 rounded-xl border border-rose-500/30 bg-rose-500/10 px-3.5 py-2 text-xs font-black text-rose-600 hover:bg-rose-500/20 active:scale-95 disabled:opacity-60 dark:text-rose-400"
                                >
                                    <Ban class="h-3.5 w-3.5" />
                                    <span>{{ activePaymentTest.gateway === 'winpay' ? 'Batalkan di WINPAY' : 'Batalkan' }}</span>
                                </button>
                                <button
                                    v-if="
                                        activePaymentTest.status === 'pending' &&
                                        !isPaymentTestExpired(activePaymentTest) &&
                                        activePaymentTest.gateway === 'manual_sim'
                                    "
                                    type="button"
                                    :disabled="paymentTestBusyId === activePaymentTest.id"
                                    @click="simulatePaymentTestPaid(activePaymentTest.id)"
                                    class="inline-flex cursor-pointer items-center gap-1.5 rounded-xl bg-amber-500 px-4 py-2 text-xs font-black text-slate-950 active:scale-95 disabled:opacity-60"
                                >
                                    <Zap class="h-3.5 w-3.5" />
                                    <span>Simulasikan Lunas</span>
                                </button>
                                <button
                                    v-if="activePaymentTest.status === 'paid'"
                                    type="button"
                                    :disabled="paymentTestBusyId === activePaymentTest.id"
                                    @click="togglePaymentTestReimburse(activePaymentTest.id, Boolean(activePaymentTest.reimbursed_at))"
                                    :class="[
                                        'inline-flex cursor-pointer items-center gap-1.5 rounded-xl px-4 py-2 text-xs font-black active:scale-95 disabled:opacity-60',
                                        activePaymentTest.reimbursed_at
                                            ? 'border bg-background text-foreground hover:bg-muted'
                                            : 'bg-emerald-600 text-white hover:bg-emerald-500',
                                    ]"
                                >
                                    <Check class="h-3.5 w-3.5" />
                                    <span>{{ activePaymentTest.reimbursed_at ? 'Batalkan Tanda Reimburse' : 'Tandai Sudah Direimburse' }}</span>
                                </button>
                                <a
                                    v-if="
                                        activePaymentTest.payment_url &&
                                        activePaymentTest.status === 'pending' &&
                                        !isPaymentTestExpired(activePaymentTest)
                                    "
                                    :href="activePaymentTest.payment_url"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    class="inline-flex items-center gap-1.5 rounded-xl border bg-background px-3.5 py-2 text-xs font-bold hover:bg-muted"
                                >
                                    <span>Buka URL Bayar</span>
                                    <ExternalLink class="h-3.5 w-3.5" />
                                </a>
                            </div>
                        </template>
                        <div v-else class="flex min-h-[260px] flex-col items-center justify-center text-center">
                            <QrCode class="h-10 w-10 text-muted-foreground/40" />
                            <div class="mt-2 text-sm font-black">Belum Ada QRIS Uji Coba</div>
                            <p class="mt-1 max-w-xs text-xs text-muted-foreground">
                                Buat QRIS uji coba di formulir sebelah kiri untuk langsung memindai &amp; mencatat status reimburse.
                            </p>
                        </div>
                    </div>
                </div>

                <!-- Ledger Table of Payment Tests & Reimbursements -->
                <div class="shadow-xs overflow-hidden rounded-2xl border bg-card">
                    <div class="flex flex-wrap items-center justify-between gap-2 border-b px-5 py-3.5">
                        <div>
                            <h3 class="text-sm font-black">Daftar Uji Pembayaran &amp; Status Reimburse</h3>
                            <p class="text-[11px] text-muted-foreground">
                                Setiap pembayaran uji coba lunas tercatat lengkap dengan nama tester &amp; status penggantian dana.
                            </p>
                        </div>
                        <button
                            type="button"
                            @click="refreshAdminSection"
                            class="inline-flex cursor-pointer items-center gap-1.5 rounded-xl border bg-background px-3 py-1.5 text-xs font-bold hover:bg-muted"
                        >
                            <RefreshCw :class="['h-3.5 w-3.5', isRefreshingSection ? 'animate-spin' : '']" />
                            <span>Segarkan Status</span>
                        </button>
                    </div>
                    <div v-if="(paymentTests || []).length === 0" class="p-8 text-center text-xs text-muted-foreground">
                        Belum ada riwayat uji pembayaran terisolasi.
                    </div>
                    <div v-else class="table-scrollbar max-h-[62vh] overflow-auto">
                        <table class="w-full text-left text-xs">
                            <thead
                                class="sticky top-0 z-10 border-b bg-slate-50 text-[10px] font-bold uppercase text-muted-foreground dark:bg-slate-900"
                            >
                                <tr>
                                    <th class="w-12 py-2.5 pl-4 pr-2">No</th>
                                    <th class="px-4 py-2.5">Kode &amp; Catatan</th>
                                    <th class="px-4 py-2.5">Tester &amp; Mode</th>
                                    <th class="px-4 py-2.5">Nominal</th>
                                    <th class="px-4 py-2.5">Status Bayar</th>
                                    <th class="px-4 py-2.5">Status Reimburse</th>
                                    <th class="px-4 py-2.5 text-right">Aksi</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y">
                                <tr v-for="(pt, idx) in paymentTests" :key="pt.id" class="hover:bg-muted/20">
                                    <td class="py-3 pl-4 pr-2 font-mono text-[11px] tabular-nums text-muted-foreground">{{ idx + 1 }}</td>
                                    <td class="px-4 py-3">
                                        <div class="font-mono font-black">{{ pt.test_code }}</div>
                                        <div class="text-[11px] text-muted-foreground">{{ pt.notes || '-' }}</div>
                                        <div class="text-[10px] text-muted-foreground/75">{{ pt.created_at }}</div>
                                    </td>
                                    <td class="px-4 py-3">
                                        <div class="font-bold">{{ pt.tester_name }}</div>
                                        <div class="mt-0.5 flex flex-wrap items-center gap-1">
                                            <span class="rounded bg-muted px-1.5 py-0.5 font-mono text-[10px]">{{ pt.mode }}</span>
                                            <span
                                                :class="[
                                                    'rounded px-1.5 py-0.5 text-[10px] font-bold',
                                                    pt.is_va
                                                        ? 'bg-indigo-100 text-indigo-700 dark:bg-indigo-900/40 dark:text-indigo-300'
                                                        : 'bg-emerald-100 text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-300',
                                                ]"
                                            >
                                                {{ pt.method_label || 'QRIS' }}
                                            </span>
                                        </div>
                                        <div v-if="pt.va_number" class="mt-0.5 font-mono text-[10px] text-muted-foreground">
                                            VA: {{ pt.va_number }}
                                        </div>
                                    </td>
                                    <td class="px-4 py-3 font-black tabular-nums">{{ formatRupiah(pt.amount) }}</td>
                                    <td class="px-4 py-3">
                                        <span
                                            :class="[
                                                'inline-flex rounded-full px-2.5 py-0.5 text-[10px] font-extrabold uppercase',
                                                pt.status === 'paid'
                                                    ? 'bg-emerald-100 text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-300'
                                                    : pt.status === 'cancelled' || isPaymentTestExpired(pt)
                                                      ? 'bg-rose-100 text-rose-700 dark:bg-rose-900/40 dark:text-rose-300'
                                                      : 'bg-amber-100 text-amber-800 dark:bg-amber-900/40 dark:text-amber-300',
                                            ]"
                                        >
                                            {{
                                                pt.status === 'paid'
                                                    ? 'Lunas'
                                                    : pt.status === 'cancelled'
                                                      ? 'Dibatalkan'
                                                      : isPaymentTestExpired(pt)
                                                        ? 'Kedaluwarsa'
                                                        : 'Pending'
                                            }}
                                        </span>
                                        <div
                                            v-if="pt.status === 'pending' && pt.expires_at && !isPaymentTestExpired(pt)"
                                            class="mt-0.5 font-mono text-[10px] font-bold tabular-nums text-amber-700 dark:text-amber-300"
                                        >
                                            Sisa: {{ formatPaymentTestCountdown(pt.expires_at) }}
                                        </div>
                                        <div v-if="pt.paid_at" class="mt-0.5 text-[10px] text-muted-foreground">{{ pt.paid_at }}</div>
                                    </td>
                                    <td class="px-4 py-3">
                                        <template v-if="pt.status !== 'paid'">
                                            <span class="text-[11px] text-muted-foreground">-</span>
                                        </template>
                                        <template v-else-if="pt.reimbursed_at">
                                            <span
                                                class="inline-flex rounded-full bg-emerald-100 px-2.5 py-0.5 text-[10px] font-extrabold text-emerald-700 dark:bg-emerald-900/40 dark:text-emerald-300"
                                            >
                                                Sudah Direimburse
                                            </span>
                                            <div class="mt-0.5 text-[10px] text-muted-foreground">
                                                {{ pt.reimbursed_at }}<span v-if="pt.reimbursed_note"> · {{ pt.reimbursed_note }}</span>
                                            </div>
                                        </template>
                                        <template v-else>
                                            <span
                                                class="inline-flex rounded-full bg-amber-100 px-2.5 py-0.5 text-[10px] font-extrabold text-amber-800 dark:bg-amber-900/40 dark:text-amber-300"
                                            >
                                                Belum Direimburse
                                            </span>
                                        </template>
                                    </td>
                                    <td class="px-4 py-3 text-right">
                                        <div class="flex flex-wrap justify-end gap-1.5">
                                            <button
                                                type="button"
                                                @click="selectedPaymentTestId = pt.id"
                                                class="cursor-pointer rounded-lg border bg-background px-2.5 py-1 text-[11px] font-bold hover:bg-muted"
                                            >
                                                {{ pt.is_va ? 'Detail VA' : 'QR' }}
                                            </button>
                                            <button
                                                v-if="(pt.status === 'pending' || pt.status === 'expired') && pt.gateway === 'winpay'"
                                                type="button"
                                                :disabled="paymentTestBusyId === pt.id"
                                                @click="checkPaymentTestStatus(pt.id)"
                                                class="cursor-pointer rounded-lg bg-primary/10 px-2.5 py-1 text-[11px] font-bold text-primary hover:bg-primary/20"
                                            >
                                                Cek Status
                                            </button>
                                            <button
                                                v-if="pt.status === 'pending' && !isPaymentTestExpired(pt)"
                                                type="button"
                                                :disabled="paymentTestBusyId === pt.id"
                                                @click="cancelPaymentTest(pt.id, pt.test_code, pt.gateway === 'winpay', Boolean(pt.is_va))"
                                                class="cursor-pointer rounded-lg bg-rose-500/10 px-2.5 py-1 text-[11px] font-bold text-rose-600 hover:bg-rose-500/20 dark:text-rose-400"
                                            >
                                                Batalkan
                                            </button>
                                            <button
                                                v-if="pt.status === 'pending' && !isPaymentTestExpired(pt) && pt.gateway === 'manual_sim'"
                                                type="button"
                                                :disabled="paymentTestBusyId === pt.id"
                                                @click="simulatePaymentTestPaid(pt.id)"
                                                class="cursor-pointer rounded-lg bg-amber-500/15 px-2.5 py-1 text-[11px] font-bold text-amber-700 hover:bg-amber-500/25"
                                            >
                                                Simulasikan
                                            </button>
                                            <button
                                                v-if="pt.status === 'paid'"
                                                type="button"
                                                :disabled="paymentTestBusyId === pt.id"
                                                @click="togglePaymentTestReimburse(pt.id, Boolean(pt.reimbursed_at))"
                                                class="cursor-pointer rounded-lg bg-emerald-500/15 px-2.5 py-1 text-[11px] font-bold text-emerald-700 hover:bg-emerald-500/25"
                                            >
                                                {{ pt.reimbursed_at ? 'Batal Reimburse' : 'Tandai Reimburse' }}
                                            </button>
                                            <button
                                                type="button"
                                                :disabled="paymentTestBusyId === pt.id"
                                                @click="
                                                    deletePaymentTest(
                                                        pt.id,
                                                        pt.test_code,
                                                        pt.status === 'pending' && pt.gateway === 'winpay',
                                                        Boolean(pt.is_va),
                                                    )
                                                "
                                                class="cursor-pointer rounded-lg p-1.5 text-rose-500 hover:bg-rose-500/10"
                                                title="Hapus catatan uji coba"
                                            >
                                                <Trash2 class="h-3.5 w-3.5" />
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <!-- SECTION 4B-BIS: MULTI-EDITION / PERIODE ACARA -->
            <div v-else-if="activeSection === 'editions'" class="space-y-6">
                <!-- Daftar Semua Edisi / Arsip -->
                <div class="shadow-2xs rounded-2xl border bg-card p-4 sm:p-5">
                    <h3 class="mb-3 flex items-center gap-2 text-sm font-black">
                        <Calendar class="h-4 w-4 text-primary" /> Arsip &amp; Daftar Edisi GALAKSI ({{ (props.editions || []).length }})
                    </h3>

                    <!-- Mobile Cards -->
                    <div class="space-y-2.5 md:hidden">
                        <div
                            v-for="ed in props.editions || []"
                            :key="`mob-ed-${ed.id}`"
                            :class="[
                                'space-y-2 rounded-2xl border p-3.5 text-xs',
                                ed.is_active ? 'border-emerald-500/45 bg-emerald-500/5' : 'bg-muted/20',
                            ]"
                        >
                            <div class="flex items-start justify-between gap-2">
                                <div>
                                    <div class="font-black text-foreground">{{ ed.name }}</div>
                                    <div class="text-[11px] font-semibold text-muted-foreground">
                                        {{ ed.edition_label }} · {{ ed.start_at_label || '-' }}
                                    </div>
                                </div>
                                <span
                                    v-if="ed.is_active"
                                    class="shrink-0 rounded-full bg-emerald-600 px-2.5 py-0.5 text-[10px] font-extrabold text-white"
                                >
                                    AKTIF
                                </span>
                            </div>
                            <div class="grid grid-cols-4 gap-1.5 rounded-xl border bg-background/80 p-2 text-center text-[10px]">
                                <div>
                                    <div class="font-black">{{ ed.families_count }}</div>
                                    <div class="text-muted-foreground">KK</div>
                                </div>
                                <div>
                                    <div class="font-black">{{ ed.tickets_count }}</div>
                                    <div class="text-muted-foreground">Tiket</div>
                                </div>
                                <div>
                                    <div class="font-black">{{ ed.food_orders_count }}</div>
                                    <div class="text-muted-foreground">Bazar</div>
                                </div>
                                <div>
                                    <div class="font-black">{{ ed.sponsors_count }}</div>
                                    <div class="text-muted-foreground">Mitra</div>
                                </div>
                            </div>
                            <div class="flex flex-wrap items-center gap-2 pt-1">
                                <button
                                    v-if="!ed.is_active"
                                    type="button"
                                    @click="activateEdition(ed)"
                                    class="min-w-[120px] flex-1 cursor-pointer rounded-xl bg-primary px-3 py-2 text-xs font-extrabold text-primary-foreground"
                                >
                                    Aktifkan Edisi Ini
                                </button>
                                <button
                                    type="button"
                                    @click="openEditEditionModal(ed)"
                                    class="inline-flex cursor-pointer items-center justify-center gap-1 rounded-xl border bg-background px-3 py-2 text-xs font-bold hover:bg-muted"
                                >
                                    <Pencil class="h-3.5 w-3.5" /> Edit
                                </button>
                                <button
                                    type="button"
                                    :disabled="ed.is_active"
                                    :title="ed.is_active ? 'Edisi aktif tidak bisa dihapus' : 'Hapus edisi ini'"
                                    @click="deleteEdition(ed)"
                                    :class="[
                                        'inline-flex items-center justify-center gap-1 rounded-xl border px-3 py-2 text-xs font-bold',
                                        ed.is_active
                                            ? 'cursor-not-allowed border-muted bg-muted/40 text-muted-foreground opacity-45'
                                            : 'cursor-pointer border-rose-500/35 bg-rose-500/10 text-rose-700 hover:bg-rose-500/20 dark:text-rose-300',
                                    ]"
                                >
                                    <Trash2 class="h-3.5 w-3.5" /> Hapus
                                </button>
                            </div>
                        </div>
                    </div>

                    <!-- Desktop Table -->
                    <div class="table-scrollbar hidden max-h-[62vh] overflow-auto rounded-xl border border-slate-200/80 dark:border-border md:block">
                        <table class="w-full text-left text-xs">
                            <thead class="sticky top-0 z-10 border-b bg-slate-50 dark:bg-slate-900">
                                <tr class="text-[11px] uppercase text-muted-foreground">
                                    <th class="w-12 py-2.5 pl-3 pr-2">No</th>
                                    <th class="py-2.5 pr-3">Tahun / Label</th>
                                    <th class="py-2.5 pr-3">Nama Acara</th>
                                    <th class="py-2.5 pr-3">Tanggal</th>
                                    <th class="py-2.5 pr-3">Data KK</th>
                                    <th class="py-2.5 pr-3">Tiket</th>
                                    <th class="py-2.5 pr-3">Bazar</th>
                                    <th class="py-2.5 pr-3">Status</th>
                                    <th class="py-2.5 pl-2 pr-3 text-right">Aksi</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y">
                                <tr v-for="(ed, idx) in props.editions || []" :key="`ed-${ed.id}`" class="hover:bg-muted/25">
                                    <td class="py-2.5 pl-3 pr-2 font-mono text-[11px] tabular-nums text-muted-foreground">{{ idx + 1 }}</td>
                                    <td class="py-2.5 pr-3 font-mono font-bold">{{ ed.edition_year }} · {{ ed.edition_label }}</td>
                                    <td class="py-2.5 pr-3 font-semibold">{{ ed.name }}</td>
                                    <td class="py-2.5 pr-3 text-muted-foreground">{{ ed.start_at_label || '-' }}</td>
                                    <td class="py-2.5 pr-3 font-bold">{{ ed.families_count }} KK</td>
                                    <td class="py-2.5 pr-3 font-bold">{{ ed.tickets_count }}</td>
                                    <td class="py-2.5 pr-3 font-bold">{{ ed.food_orders_count }}</td>
                                    <td class="py-2.5 pr-3">
                                        <span
                                            v-if="ed.is_active"
                                            class="rounded-full bg-emerald-500/15 px-2.5 py-0.5 text-[10px] font-extrabold text-emerald-700 dark:text-emerald-300"
                                        >
                                            Aktif
                                        </span>
                                        <span v-else class="rounded-full bg-muted px-2.5 py-0.5 text-[10px] font-semibold text-muted-foreground">
                                            Arsip
                                        </span>
                                    </td>
                                    <td class="py-2.5 pl-2 pr-3 text-right">
                                        <div class="inline-flex items-center justify-end gap-1.5">
                                            <button
                                                v-if="!ed.is_active"
                                                type="button"
                                                @click="activateEdition(ed)"
                                                class="cursor-pointer rounded-lg border bg-primary px-2.5 py-1 text-[11px] font-extrabold text-primary-foreground hover:bg-primary/90"
                                            >
                                                Aktifkan
                                            </button>
                                            <span
                                                v-else
                                                class="rounded-lg bg-emerald-500/10 px-2 py-1 text-[11px] font-bold text-emerald-700 dark:text-emerald-300"
                                            >
                                                Berjalan
                                            </span>
                                            <button
                                                type="button"
                                                @click="openEditEditionModal(ed)"
                                                class="inline-flex cursor-pointer items-center gap-1 rounded-lg border bg-background px-2.5 py-1 text-[11px] font-bold hover:bg-muted"
                                            >
                                                <Pencil class="h-3 w-3" /> Edit
                                            </button>
                                            <button
                                                type="button"
                                                :disabled="ed.is_active"
                                                :title="ed.is_active ? 'Edisi aktif tidak bisa dihapus' : 'Hapus edisi ini'"
                                                @click="deleteEdition(ed)"
                                                :class="[
                                                    'inline-flex items-center gap-1 rounded-lg border px-2.5 py-1 text-[11px] font-bold',
                                                    ed.is_active
                                                        ? 'cursor-not-allowed border-muted bg-muted/40 text-muted-foreground opacity-45'
                                                        : 'cursor-pointer border-rose-500/35 bg-rose-500/10 text-rose-700 hover:bg-rose-500/20 dark:text-rose-300',
                                                ]"
                                            >
                                                <Trash2 class="h-3 w-3" /> Hapus
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>

                <!-- Buat Edisi Baru (Mis. 2029, 2031, dst.) -->
                <form @submit.prevent="createEdition" class="shadow-xs space-y-4 rounded-2xl border bg-card p-4 sm:p-5">
                    <div>
                        <h3 class="flex items-center gap-2 text-sm font-black">
                            <Plus class="h-4 w-4 text-primary" /> Buat Edisi / Tahun Acara Baru (Mandiri per Periode)
                        </h3>
                        <p class="mt-0.5 text-[11px] text-muted-foreground">
                            Cocok saat acara digelar ulang 2 atau 3 tahun kemudian (misalnya GALAKSI 2029). Kursi VVIP (104 kursi) &amp; kuota tiket
                            dimulai dari 0, sedangkan data KK siswa kosong agar Anda bisa import manual khusus siswa periode baru tersebut.
                        </p>
                    </div>

                    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4">
                        <div>
                            <label class="mb-1 block text-[11px] font-bold">Tahun Acara</label>
                            <input
                                v-model.number="editionForm.edition_year"
                                type="number"
                                min="2024"
                                max="2099"
                                required
                                class="w-full rounded-xl border bg-background px-3 py-2 font-mono text-xs font-bold"
                            />
                        </div>
                        <div>
                            <label class="mb-1 block text-[11px] font-bold">Label Edisi</label>
                            <input
                                v-model="editionForm.edition_label"
                                type="text"
                                placeholder="Edisi 2029"
                                class="w-full rounded-xl border bg-background px-3 py-2 text-xs"
                            />
                        </div>
                        <div class="sm:col-span-2">
                            <label class="mb-1 block text-[11px] font-bold">Nama Resmi Acara</label>
                            <input
                                v-model="editionForm.name"
                                type="text"
                                required
                                placeholder="GALAKSI 2029 - Gelaran Aktualisasi Talenta..."
                                class="w-full rounded-xl border bg-background px-3 py-2 text-xs font-bold"
                            />
                        </div>
                        <div class="sm:col-span-2">
                            <label class="mb-1 block text-[11px] font-bold">Lokasi Venue</label>
                            <input v-model="editionForm.venue_name" type="text" class="w-full rounded-xl border bg-background px-3 py-2 text-xs" />
                        </div>
                        <div>
                            <label class="mb-1 block text-[11px] font-bold">Mulai Acara</label>
                            <input
                                v-model="editionForm.start_at"
                                type="datetime-local"
                                class="w-full rounded-xl border bg-background px-3 py-2 text-xs"
                            />
                        </div>
                        <div>
                            <label class="mb-1 block text-[11px] font-bold">Selesai Acara</label>
                            <input
                                v-model="editionForm.end_at"
                                type="datetime-local"
                                class="w-full rounded-xl border bg-background px-3 py-2 text-xs"
                            />
                        </div>
                    </div>

                    <div class="grid grid-cols-1 gap-2 rounded-xl border bg-muted/20 p-3 text-xs sm:grid-cols-2 lg:grid-cols-4">
                        <label class="flex cursor-pointer items-center gap-2 font-semibold">
                            <input v-model="editionForm.copy_tiers_and_rules" type="checkbox" class="rounded" />
                            <span>Salin Template Harga &amp; Kategori Tiket</span>
                        </label>
                        <label class="flex cursor-pointer items-center gap-2 font-semibold">
                            <input v-model="editionForm.copy_hubs_and_tenants" type="checkbox" class="rounded" />
                            <span>Salin Template Hub, Tenant &amp; Menu</span>
                        </label>
                        <label class="flex cursor-pointer items-center gap-2 font-semibold">
                            <input v-model="editionForm.copy_cms_and_sponsors" type="checkbox" class="rounded" />
                            <span>Salin Pengaturan Konten CMS &amp; Sponsor</span>
                        </label>
                        <label class="flex cursor-pointer items-center gap-2 font-bold text-emerald-700 dark:text-emerald-300">
                            <input v-model="editionForm.activate_now" type="checkbox" class="rounded" />
                            <span>Langsung Aktifkan Sekarang</span>
                        </label>
                    </div>

                    <div class="flex justify-end">
                        <button
                            type="submit"
                            :disabled="editionForm.processing"
                            class="inline-flex cursor-pointer items-center gap-1.5 rounded-xl bg-primary px-5 py-2.5 text-xs font-black text-primary-foreground shadow-sm transition active:scale-95 disabled:opacity-60"
                        >
                            <Loader2 v-if="editionForm.processing" class="h-3.5 w-3.5 animate-spin" />
                            <Plus v-else class="h-3.5 w-3.5" />
                            <span>{{ editionForm.processing ? 'Membuat Edisi...' : 'Buat Edisi Acara Baru' }}</span>
                        </button>
                    </div>
                </form>
            </div>

            <!-- SECTION 4B-QUATER: RESET DATA GRANULAR PER MODUL & UNIT (KHUSUS SUPER ADMIN) -->
            <div v-else-if="activeSection === 'data-reset' && isSuperAdmin" class="space-y-6">
                <div class="rounded-2xl border border-amber-500/35 bg-amber-500/10 p-4 sm:p-5">
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div class="min-w-0">
                            <h2 class="flex items-center gap-2 text-sm font-black text-amber-900 dark:text-amber-300">
                                <AlertTriangle class="h-4 w-4 shrink-0" />
                                <span>Pusat Reset Data Selektif ({{ event.edition_label || event.name }})</span>
                            </h2>
                            <p class="mt-1 text-xs leading-relaxed text-amber-900/80 dark:text-amber-200/80">
                                Centang hanya modul atau komponen data yang benar-benar ingin dikosongkan/dipulihkan pada edisi aktif ini.
                                <strong>Daftar Uji Pembayaran &amp; Status Reimburse</strong> tidak akan tersentuh kecuali Anda mencentangnya secara
                                eksplisit di bagian Log &amp; Lab Uji Bayar.
                            </p>
                        </div>
                        <button
                            v-if="dataResetForm.targets.length > 0 || dataResetForm.family_units.length > 0"
                            type="button"
                            @click="clearResetSelection"
                            class="inline-flex cursor-pointer items-center gap-1 rounded-xl border bg-background px-3 py-1.5 text-xs font-bold hover:bg-muted"
                        >
                            <RotateCcw class="h-3.5 w-3.5" />
                            <span>Kosongkan Pilihan</span>
                        </button>
                    </div>
                </div>

                <form @submit.prevent="submitSelectiveDataReset" class="space-y-5">
                    <div class="grid grid-cols-1 gap-4 lg:grid-cols-2">
                        <!-- 1. TICKETING, KURSI VVIP & GATE -->
                        <div class="shadow-xs space-y-3 rounded-2xl border bg-card p-5">
                            <div class="flex items-center justify-between gap-2 border-b pb-2.5">
                                <div class="flex items-center gap-2">
                                    <Ticket class="h-4 w-4 text-emerald-600" />
                                    <h3 class="text-sm font-black">1. Ticketing, Kursi VVIP &amp; Check-in Gate</h3>
                                </div>
                                <span class="rounded-full bg-muted px-2.5 py-0.5 text-[10px] font-bold text-muted-foreground">
                                    {{ resetStats?.ticketing?.tickets_all ?? 0 }} tiket
                                </span>
                            </div>
                            <div class="space-y-2 text-xs">
                                <label
                                    class="flex cursor-pointer items-start gap-2.5 rounded-xl border p-3 transition hover:bg-muted/40"
                                    :class="hasResetTarget('tickets_all') ? 'border-rose-500/50 bg-rose-500/5' : ''"
                                >
                                    <input
                                        type="checkbox"
                                        :checked="hasResetTarget('tickets_all')"
                                        @change="toggleResetTarget('tickets_all')"
                                        class="mt-0.5 rounded"
                                    />
                                    <div class="min-w-0 flex-1">
                                        <div class="flex items-center justify-between gap-2 font-bold">
                                            <span>Reset Penuh Semua Order &amp; E-Ticket</span>
                                            <span class="font-mono text-[11px] text-muted-foreground"
                                                >{{ resetStats?.ticketing?.ticket_orders ?? 0 }} order /
                                                {{ resetStats?.ticketing?.tickets_all ?? 0 }} tiket</span
                                            >
                                        </div>
                                        <p class="mt-0.5 text-[11px] text-muted-foreground">
                                            Menghapus semua order tiket, e-ticket, upgrade, log scan gate, mereset kuota tier &amp; klaim KK ke 0,
                                            serta melepaskan kursi VVIP.
                                        </p>
                                    </div>
                                </label>
                                <label
                                    class="flex cursor-pointer items-start gap-2.5 rounded-xl border p-3 transition hover:bg-muted/40"
                                    :class="hasResetTarget('ticket_pending') ? 'border-amber-500/50 bg-amber-500/5' : ''"
                                >
                                    <input
                                        type="checkbox"
                                        :checked="hasResetTarget('ticket_pending')"
                                        @change="toggleResetTarget('ticket_pending')"
                                        class="mt-0.5 rounded"
                                    />
                                    <div class="min-w-0 flex-1">
                                        <div class="flex items-center justify-between gap-2 font-bold">
                                            <span>Bersihkan Order &amp; Upgrade Pending / Kedaluwarsa Saja</span>
                                            <span class="font-mono text-[11px] text-muted-foreground"
                                                >{{ resetStats?.ticketing?.ticket_pending ?? 0 }} pending</span
                                            >
                                        </div>
                                        <p class="mt-0.5 text-[11px] text-muted-foreground">
                                            Tiket yang sudah LUNAS tetap aman. Hanya menghapus antrean belum bayar/batal/expired &amp; melepas kursi
                                            VVIP yang tertahan.
                                        </p>
                                    </div>
                                </label>
                                <label
                                    class="flex cursor-pointer items-start gap-2.5 rounded-xl border p-3 transition hover:bg-muted/40"
                                    :class="hasResetTarget('ticket_upgrades') ? 'border-amber-500/50 bg-amber-500/5' : ''"
                                >
                                    <input
                                        type="checkbox"
                                        :checked="hasResetTarget('ticket_upgrades')"
                                        @change="toggleResetTarget('ticket_upgrades')"
                                        class="mt-0.5 rounded"
                                    />
                                    <div class="min-w-0 flex-1">
                                        <div class="flex items-center justify-between gap-2 font-bold">
                                            <span>Reset Riwayat Upgrade Kelas Tiket</span>
                                            <span class="font-mono text-[11px] text-muted-foreground"
                                                >{{ resetStats?.ticketing?.ticket_upgrades ?? 0 }} upgrade</span
                                            >
                                        </div>
                                        <p class="mt-0.5 text-[11px] text-muted-foreground">
                                            Mengembalikan tiket yang di-upgrade ke kelas awal dan menghitung ulang kuota kelas tiket.
                                        </p>
                                    </div>
                                </label>
                                <label
                                    class="flex cursor-pointer items-start gap-2.5 rounded-xl border p-3 transition hover:bg-muted/40"
                                    :class="hasResetTarget('vvip_seats') ? 'border-amber-500/50 bg-amber-500/5' : ''"
                                >
                                    <input
                                        type="checkbox"
                                        :checked="hasResetTarget('vvip_seats')"
                                        @change="toggleResetTarget('vvip_seats')"
                                        class="mt-0.5 rounded"
                                    />
                                    <div class="min-w-0 flex-1">
                                        <div class="flex items-center justify-between gap-2 font-bold">
                                            <span>Kosongkan Kunci &amp; Kepemilikan Kursi VVIP</span>
                                            <span class="font-mono text-[11px] text-muted-foreground"
                                                >{{ resetStats?.ticketing?.vvip_seats_occupied ?? 0 }} terisi/hold</span
                                            >
                                        </div>
                                        <p class="mt-0.5 text-[11px] text-muted-foreground">
                                            Mengembalikan status seluruh kursi VVIP ({{ vvipSeats.length }} kursi) ke <code>AVAILABLE</code>.
                                        </p>
                                    </div>
                                </label>
                                <label
                                    class="flex cursor-pointer items-start gap-2.5 rounded-xl border p-3 transition hover:bg-muted/40"
                                    :class="hasResetTarget('ticket_checkins') ? 'border-sky-500/50 bg-sky-500/5' : ''"
                                >
                                    <input
                                        type="checkbox"
                                        :checked="hasResetTarget('ticket_checkins')"
                                        @change="toggleResetTarget('ticket_checkins')"
                                        class="mt-0.5 rounded"
                                    />
                                    <div class="min-w-0 flex-1">
                                        <div class="flex items-center justify-between gap-2 font-bold">
                                            <span>Reset Status Check-in Gate &amp; Log Scan (Setelah Gladi)</span>
                                            <span class="font-mono text-[11px] text-muted-foreground"
                                                >{{ resetStats?.ticketing?.ticket_checkins ?? 0 }} sudah scan</span
                                            >
                                        </div>
                                        <p class="mt-0.5 text-[11px] text-muted-foreground">
                                            Tiket tidak dihapus, hanya statusnya dikembalikan menjadi <code>ACTIVE</code> agar siap discan lagi di
                                            hari-H.
                                        </p>
                                    </div>
                                </label>
                            </div>
                        </div>

                        <!-- 2. WALI MURID / KK PER UNIT -->
                        <div class="shadow-xs space-y-3 rounded-2xl border bg-card p-5">
                            <div class="flex items-center justify-between gap-2 border-b pb-2.5">
                                <div class="flex items-center gap-2">
                                    <KeyRound class="h-4 w-4 text-emerald-600" />
                                    <h3 class="text-sm font-black">2. Data Wali Murid / KK (Bisa Pilih Unit)</h3>
                                </div>
                                <span class="rounded-full bg-muted px-2.5 py-0.5 text-[10px] font-bold text-muted-foreground">
                                    {{ resetStats?.families?.total_families ?? 0 }} KK
                                </span>
                            </div>

                            <!-- Unit Selector -->
                            <div class="rounded-xl border bg-muted/25 p-3">
                                <div class="mb-2 flex flex-wrap items-center justify-between gap-2">
                                    <span class="text-[11px] font-extrabold uppercase tracking-wider text-muted-foreground"
                                        >Target Unit Wali Murid</span
                                    >
                                    <span class="text-[10px] font-semibold text-muted-foreground">
                                        {{
                                            dataResetForm.family_units.length === 0
                                                ? 'Semua Unit (PAUD, SD, SMP)'
                                                : `Khusus unit: ${dataResetForm.family_units.join(', ')}`
                                        }}
                                    </span>
                                </div>
                                <div class="flex flex-wrap gap-2">
                                    <button
                                        type="button"
                                        @click="dataResetForm.family_units = []"
                                        :class="[
                                            'cursor-pointer rounded-xl border px-3 py-1.5 text-xs font-bold transition',
                                            dataResetForm.family_units.length === 0
                                                ? 'border-emerald-600 bg-emerald-600 text-white'
                                                : 'bg-background text-muted-foreground hover:bg-muted',
                                        ]"
                                    >
                                        Semua Unit ({{ resetStats?.families?.total_families ?? 0 }} KK)
                                    </button>
                                    <button
                                        v-for="u in ['PAUD', 'SD', 'SMP'] as const"
                                        :key="u"
                                        type="button"
                                        @click="toggleResetFamilyUnit(u)"
                                        :class="[
                                            'cursor-pointer rounded-xl border px-3 py-1.5 text-xs font-bold transition',
                                            dataResetForm.family_units.includes(u)
                                                ? 'border-emerald-600 bg-emerald-600/15 text-emerald-800 ring-1 ring-emerald-600/30 dark:text-emerald-300'
                                                : 'bg-background text-muted-foreground hover:bg-muted',
                                        ]"
                                    >
                                        {{ u }} ({{ resetStats?.families?.unit_students?.[u] ?? 0 }} siswa /
                                        {{ resetStats?.families?.unit_families?.[u] ?? 0 }} KK)
                                    </button>
                                </div>
                            </div>

                            <div class="space-y-2 text-xs">
                                <label
                                    class="flex cursor-pointer items-start gap-2.5 rounded-xl border p-3 transition hover:bg-muted/40"
                                    :class="hasResetTarget('family_links') ? 'border-amber-500/50 bg-amber-500/5' : ''"
                                >
                                    <input
                                        type="checkbox"
                                        :checked="hasResetTarget('family_links')"
                                        @change="toggleResetTarget('family_links')"
                                        class="mt-0.5 rounded"
                                    />
                                    <div class="min-w-0 flex-1">
                                        <div class="flex items-center justify-between gap-2 font-bold">
                                            <span>Lepas Tautan Akun Orang Tua ↔ KK</span>
                                            <span class="font-mono text-[11px] text-muted-foreground"
                                                >{{ resetStats?.families?.linked_accounts ?? 0 }} tautan</span
                                            >
                                        </div>
                                        <p class="mt-0.5 text-[11px] text-muted-foreground">
                                            Akun login user tetap ada, tetapi orang tua harus verifikasi ulang NIS/KK &amp; tanggal lahir saat masuk.
                                        </p>
                                    </div>
                                </label>
                                <label
                                    class="flex cursor-pointer items-start gap-2.5 rounded-xl border p-3 transition hover:bg-muted/40"
                                    :class="hasResetTarget('family_claimed_quota') ? 'border-amber-500/50 bg-amber-500/5' : ''"
                                >
                                    <input
                                        type="checkbox"
                                        :checked="hasResetTarget('family_claimed_quota')"
                                        @change="toggleResetTarget('family_claimed_quota')"
                                        class="mt-0.5 rounded"
                                    />
                                    <div class="min-w-0 flex-1">
                                        <div class="flex items-center justify-between gap-2 font-bold">
                                            <span>Reset Kuota Klaim Tiket Gratis (jadi 0)</span>
                                            <span class="font-mono text-[11px] text-muted-foreground"
                                                >{{ resetStats?.families?.claimed_families ?? 0 }} KK sudah klaim</span
                                            >
                                        </div>
                                        <p class="mt-0.5 text-[11px] text-muted-foreground">
                                            Data siswa &amp; KK tetap ada, hanya <code>claimed_count</code> dikembalikan ke 0.
                                        </p>
                                    </div>
                                </label>
                                <label
                                    class="flex cursor-pointer items-start gap-2.5 rounded-xl border p-3 transition hover:bg-muted/40"
                                    :class="hasResetTarget('family_records') ? 'border-rose-500/50 bg-rose-500/5' : ''"
                                >
                                    <input
                                        type="checkbox"
                                        :checked="hasResetTarget('family_records')"
                                        @change="toggleResetTarget('family_records')"
                                        class="mt-0.5 rounded"
                                    />
                                    <div class="min-w-0 flex-1">
                                        <div class="font-bold text-rose-700 dark:text-rose-400">
                                            Hapus Data Siswa &amp; KK Wali Murid ({{
                                                dataResetForm.family_units.length === 0 ? 'Semua Unit' : dataResetForm.family_units.join(', ')
                                            }})
                                        </div>
                                        <p class="mt-0.5 text-[11px] text-muted-foreground">
                                            Jika memilih 1 unit (mis. PAUD saja), hanya anak unit tersebut yang dihapus; KK lintas unit (yang masih
                                            punya anak SD/SMP) tetap aman dipertahankan.
                                        </p>
                                    </div>
                                </label>
                            </div>
                        </div>

                        <!-- 3. BAZAR F&B, TENANT, RUNNER & VOUCHER -->
                        <div class="shadow-xs space-y-3 rounded-2xl border bg-card p-5">
                            <div class="flex items-center justify-between gap-2 border-b pb-2.5">
                                <div class="flex items-center gap-2">
                                    <Store class="h-4 w-4 text-orange-600" />
                                    <h3 class="text-sm font-black">3. Bazar F&amp;B, Tenant, Runner &amp; Voucher</h3>
                                </div>
                                <span class="rounded-full bg-muted px-2.5 py-0.5 text-[10px] font-bold text-muted-foreground">
                                    {{ resetStats?.bazar?.food_orders ?? 0 }} order
                                </span>
                            </div>
                            <div class="space-y-2 text-xs">
                                <label
                                    class="flex cursor-pointer items-start gap-2.5 rounded-xl border p-3 transition hover:bg-muted/40"
                                    :class="hasResetTarget('food_orders') ? 'border-rose-500/50 bg-rose-500/5' : ''"
                                >
                                    <input
                                        type="checkbox"
                                        :checked="hasResetTarget('food_orders')"
                                        @change="toggleResetTarget('food_orders')"
                                        class="mt-0.5 rounded"
                                    />
                                    <div class="min-w-0 flex-1">
                                        <div class="flex items-center justify-between gap-2 font-bold">
                                            <span>Kosongkan Order, Batch Bayar &amp; Keuangan F&amp;B</span>
                                            <span class="font-mono text-[11px] text-muted-foreground"
                                                >{{ resetStats?.bazar?.food_orders ?? 0 }} order /
                                                {{ resetStats?.bazar?.food_batches ?? 0 }} batch</span
                                            >
                                        </div>
                                        <p class="mt-0.5 text-[11px] text-muted-foreground">
                                            Tenant, menu &amp; runner tetap aman; hanya transaksi order &amp; pembayaran F&amp;B yang dihapus + hold
                                            stok dikembalikan.
                                        </p>
                                    </div>
                                </label>
                                <label
                                    class="flex cursor-pointer items-start gap-2.5 rounded-xl border p-3 transition hover:bg-muted/40"
                                    :class="hasResetTarget('bazar_vouchers_reset') ? 'border-sky-500/50 bg-sky-500/5' : ''"
                                >
                                    <input
                                        type="checkbox"
                                        :checked="hasResetTarget('bazar_vouchers_reset')"
                                        @change="toggleResetTarget('bazar_vouchers_reset')"
                                        class="mt-0.5 rounded"
                                    />
                                    <div class="min-w-0 flex-1">
                                        <div class="flex items-center justify-between gap-2 font-bold">
                                            <span>Pulihkan Status Voucher Bazar Terpakai Jadi Aktif</span>
                                            <span class="font-mono text-[11px] text-muted-foreground"
                                                >{{ resetStats?.bazar?.bazar_vouchers_used ?? 0 }} terpakai</span
                                            >
                                        </div>
                                        <p class="mt-0.5 text-[11px] text-muted-foreground">
                                            Voucher VVIP yang sudah dipakai dikembalikan menjadi aktif lagi tanpa menghapus vouchernya.
                                        </p>
                                    </div>
                                </label>
                                <label
                                    class="flex cursor-pointer items-start gap-2.5 rounded-xl border p-3 transition hover:bg-muted/40"
                                    :class="hasResetTarget('bazar_vouchers_delete') ? 'border-rose-500/50 bg-rose-500/5' : ''"
                                >
                                    <input
                                        type="checkbox"
                                        :checked="hasResetTarget('bazar_vouchers_delete')"
                                        @change="toggleResetTarget('bazar_vouchers_delete')"
                                        class="mt-0.5 rounded"
                                    />
                                    <div class="min-w-0 flex-1">
                                        <div class="flex items-center justify-between gap-2 font-bold">
                                            <span>Hapus Seluruh Voucher Bazar VVIP</span>
                                            <span class="font-mono text-[11px] text-muted-foreground"
                                                >{{ resetStats?.bazar?.bazar_vouchers_all ?? 0 }} voucher</span
                                            >
                                        </div>
                                    </div>
                                </label>
                                <label
                                    class="flex cursor-pointer items-start gap-2.5 rounded-xl border p-3 transition hover:bg-muted/40"
                                    :class="hasResetTarget('menu_stock_restore') ? 'border-emerald-500/50 bg-emerald-500/5' : ''"
                                >
                                    <input
                                        type="checkbox"
                                        :checked="hasResetTarget('menu_stock_restore')"
                                        @change="toggleResetTarget('menu_stock_restore')"
                                        class="mt-0.5 rounded"
                                    />
                                    <div class="min-w-0 flex-1">
                                        <div class="flex items-center justify-between gap-2 font-bold">
                                            <span>Pulihkan Status Tersedia &amp; Stok Tertahan Menu</span>
                                            <span class="font-mono text-[11px] text-muted-foreground"
                                                >{{ resetStats?.bazar?.menu_unavailable_or_reserved ?? 0 }} menu perlu pulih</span
                                            >
                                        </div>
                                    </div>
                                </label>
                                <label
                                    class="flex cursor-pointer items-start gap-2.5 rounded-xl border p-3 transition hover:bg-muted/40"
                                    :class="hasResetTarget('tenants_and_menus') ? 'border-rose-500/50 bg-rose-500/5' : ''"
                                >
                                    <input
                                        type="checkbox"
                                        :checked="hasResetTarget('tenants_and_menus')"
                                        @change="toggleResetTarget('tenants_and_menus')"
                                        class="mt-0.5 rounded"
                                    />
                                    <div class="min-w-0 flex-1">
                                        <div class="flex items-center justify-between gap-2 font-bold text-rose-700 dark:text-rose-400">
                                            <span>Hapus Semua Tenant, Menu &amp; Order F&amp;B Terkait</span>
                                            <span class="font-mono text-[11px]"
                                                >{{ resetStats?.bazar?.tenants ?? 0 }} tenant / {{ resetStats?.bazar?.menu_items ?? 0 }} menu</span
                                            >
                                        </div>
                                    </div>
                                </label>
                                <label
                                    class="flex cursor-pointer items-start gap-2.5 rounded-xl border p-3 transition hover:bg-muted/40"
                                    :class="hasResetTarget('runners') ? 'border-rose-500/50 bg-rose-500/5' : ''"
                                >
                                    <input
                                        type="checkbox"
                                        :checked="hasResetTarget('runners')"
                                        @change="toggleResetTarget('runners')"
                                        class="mt-0.5 rounded"
                                    />
                                    <div class="min-w-0 flex-1">
                                        <div class="flex items-center justify-between gap-2 font-bold">
                                            <span>Hapus Data Kurir / Runner Bazar</span>
                                            <span class="font-mono text-[11px] text-muted-foreground"
                                                >{{ resetStats?.bazar?.runners ?? 0 }} runner</span
                                            >
                                        </div>
                                    </div>
                                </label>
                            </div>
                        </div>

                        <!-- 4. AKUN, KONTEN & LOG / LAB UJI BAYAR -->
                        <div class="space-y-4">
                            <div class="shadow-xs space-y-3 rounded-2xl border bg-card p-5">
                                <div class="flex items-center gap-2 border-b pb-2.5">
                                    <UserCog class="h-4 w-4 text-violet-600" />
                                    <h3 class="text-sm font-black">4. Akun Pengguna (Admin Tetap Aman)</h3>
                                </div>
                                <div class="space-y-2 text-xs">
                                    <label
                                        class="flex cursor-pointer items-start gap-2.5 rounded-xl border p-3 transition hover:bg-muted/40"
                                        :class="hasResetTarget('buyer_accounts') ? 'border-rose-500/50 bg-rose-500/5' : ''"
                                    >
                                        <input
                                            type="checkbox"
                                            :checked="hasResetTarget('buyer_accounts')"
                                            @change="toggleResetTarget('buyer_accounts')"
                                            class="mt-0.5 rounded"
                                        />
                                        <div class="min-w-0 flex-1">
                                            <div class="flex items-center justify-between gap-2 font-bold">
                                                <span>Hapus Akun Pembeli / Wali Murid (<code>buyer</code>)</span>
                                                <span class="font-mono text-[11px] text-muted-foreground"
                                                    >{{ resetStats?.users?.buyer_accounts ?? 0 }} akun</span
                                                >
                                            </div>
                                            <p class="mt-0.5 text-[11px] text-muted-foreground">
                                                Akun Super Admin, Admin Panitia, &amp; Petugas tidak ikut terhapus.
                                            </p>
                                        </div>
                                    </label>
                                    <label
                                        class="flex cursor-pointer items-start gap-2.5 rounded-xl border p-3 transition hover:bg-muted/40"
                                        :class="hasResetTarget('operator_accounts') ? 'border-rose-500/50 bg-rose-500/5' : ''"
                                    >
                                        <input
                                            type="checkbox"
                                            :checked="hasResetTarget('operator_accounts')"
                                            @change="toggleResetTarget('operator_accounts')"
                                            class="mt-0.5 rounded"
                                        />
                                        <div class="min-w-0 flex-1">
                                            <div class="flex items-center justify-between gap-2 font-bold">
                                                <span>Hapus Akun Petugas Lapangan (Gate/Hub/Tenant/Runner)</span>
                                                <span class="font-mono text-[11px] text-muted-foreground"
                                                    >{{ resetStats?.users?.operator_accounts ?? 0 }} akun</span
                                                >
                                            </div>
                                        </div>
                                    </label>
                                </div>
                            </div>

                            <div class="shadow-xs space-y-3 rounded-2xl border bg-card p-5">
                                <div class="flex items-center gap-2 border-b pb-2.5">
                                    <Award class="h-4 w-4 text-sky-600" />
                                    <h3 class="text-sm font-black">5. Konten, Sponsor &amp; Liputan</h3>
                                </div>
                                <div class="space-y-2 text-xs">
                                    <label
                                        class="flex cursor-pointer items-center justify-between gap-2 rounded-xl border p-2.5 transition hover:bg-muted/40"
                                    >
                                        <span class="flex items-center gap-2.5 font-bold">
                                            <input
                                                type="checkbox"
                                                :checked="hasResetTarget('sponsor_inquiries')"
                                                @change="toggleResetTarget('sponsor_inquiries')"
                                                class="rounded"
                                            />
                                            <span>Hapus Pengajuan / Inquiry Sponsor Masuk</span>
                                        </span>
                                        <span class="font-mono text-[11px] text-muted-foreground">{{
                                            resetStats?.content?.sponsor_inquiries ?? 0
                                        }}</span>
                                    </label>
                                    <label
                                        class="flex cursor-pointer items-center justify-between gap-2 rounded-xl border p-2.5 transition hover:bg-muted/40"
                                    >
                                        <span class="flex items-center gap-2.5 font-bold">
                                            <input
                                                type="checkbox"
                                                :checked="hasResetTarget('sponsors')"
                                                @change="toggleResetTarget('sponsors')"
                                                class="rounded"
                                            />
                                            <span>Hapus Daftar Logo Sponsor Resmi</span>
                                        </span>
                                        <span class="font-mono text-[11px] text-muted-foreground">{{ resetStats?.content?.sponsors ?? 0 }}</span>
                                    </label>
                                    <label
                                        class="flex cursor-pointer items-center justify-between gap-2 rounded-xl border p-2.5 transition hover:bg-muted/40"
                                    >
                                        <span class="flex items-center gap-2.5 font-bold">
                                            <input
                                                type="checkbox"
                                                :checked="hasResetTarget('coverages')"
                                                @change="toggleResetTarget('coverages')"
                                                class="rounded"
                                            />
                                            <span>Hapus Item Liputan Acara</span>
                                        </span>
                                        <span class="font-mono text-[11px] text-muted-foreground">{{ resetStats?.content?.coverages ?? 0 }}</span>
                                    </label>
                                </div>
                            </div>

                            <div class="shadow-xs space-y-3 rounded-2xl border bg-card p-5">
                                <div class="flex items-center gap-2 border-b pb-2.5">
                                    <FlaskConical class="h-4 w-4 text-rose-600" />
                                    <h3 class="text-sm font-black">6. Log Notifikasi &amp; Lab Uji Bayar</h3>
                                </div>
                                <div class="space-y-2 text-xs">
                                    <label
                                        class="flex cursor-pointer items-center justify-between gap-2 rounded-xl border p-2.5 transition hover:bg-muted/40"
                                    >
                                        <span class="flex items-center gap-2.5 font-bold">
                                            <input
                                                type="checkbox"
                                                :checked="hasResetTarget('notification_logs')"
                                                @change="toggleResetTarget('notification_logs')"
                                                class="rounded"
                                            />
                                            <span>Kosongkan Log Notifikasi WA / Email</span>
                                        </span>
                                        <span class="font-mono text-[11px] text-muted-foreground">{{
                                            resetStats?.logs_and_tests?.notification_logs ?? 0
                                        }}</span>
                                    </label>
                                    <label
                                        class="flex cursor-pointer items-start justify-between gap-2 rounded-xl border p-2.5 transition hover:bg-muted/40"
                                    >
                                        <span class="flex items-start gap-2.5 font-bold">
                                            <input
                                                type="checkbox"
                                                :checked="hasResetTarget('payment_tests_pending')"
                                                @change="toggleResetTarget('payment_tests_pending')"
                                                class="mt-0.5 rounded"
                                            />
                                            <span>
                                                Hapus Uji Bayar Pending / Expired / Batal Saja
                                                <span class="block text-[10px] font-normal text-muted-foreground"
                                                    >Catatan Uji Bayar yang sudah Lunas &amp; Reimburse tetap aman.</span
                                                >
                                            </span>
                                        </span>
                                        <span class="font-mono text-[11px] text-muted-foreground">{{
                                            resetStats?.logs_and_tests?.payment_tests_pending ?? 0
                                        }}</span>
                                    </label>
                                    <label
                                        class="flex cursor-pointer items-start justify-between gap-2 rounded-xl border border-rose-500/25 p-2.5 transition hover:bg-rose-500/5"
                                    >
                                        <span class="flex items-start gap-2.5 font-bold text-rose-700 dark:text-rose-400">
                                            <input
                                                type="checkbox"
                                                :checked="hasResetTarget('payment_tests_all')"
                                                @change="toggleResetTarget('payment_tests_all')"
                                                class="mt-0.5 rounded"
                                            />
                                            <span>
                                                Hapus SELURUH Daftar Uji Pembayaran &amp; Status Reimburse
                                                <span class="block text-[10px] font-normal text-muted-foreground"
                                                    >Kosongkan seluruh tabel <code>payment_tests</code> (termasuk catatan talangan/reimburse).</span
                                                >
                                            </span>
                                        </span>
                                        <span class="font-mono text-[11px] text-rose-700 dark:text-rose-400">{{
                                            resetStats?.logs_and_tests?.payment_tests_all ?? 0
                                        }}</span>
                                    </label>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Execution Bar -->
                    <div class="shadow-xs rounded-2xl border border-rose-500/35 bg-rose-500/5 p-5">
                        <div class="flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">
                            <div class="min-w-0">
                                <div class="text-xs font-black text-rose-700 dark:text-rose-400">
                                    Konfirmasi Eksekusi Reset ({{ dataResetForm.targets.length }} item dipilih)
                                </div>
                                <div v-if="dataResetForm.targets.length > 0" class="mt-1.5 flex flex-wrap gap-1.5">
                                    <span
                                        v-for="t in dataResetForm.targets"
                                        :key="t"
                                        class="inline-flex items-center gap-1 rounded-full bg-rose-500/15 px-2.5 py-0.5 text-[10px] font-bold text-rose-700 dark:text-rose-300"
                                    >
                                        <span>{{ resetTargetLabels[t] || t }}</span>
                                    </span>
                                </div>
                                <p v-else class="mt-1 text-[11px] text-muted-foreground">
                                    Centang minimal satu item di atas untuk mengaktifkan tombol reset.
                                </p>
                            </div>

                            <div class="flex shrink-0 flex-col gap-2 sm:flex-row sm:items-center">
                                <input
                                    v-model="dataResetForm.confirm_text"
                                    type="text"
                                    placeholder="Ketik RESET"
                                    class="w-full rounded-xl border bg-background px-3.5 py-2 font-mono text-xs font-bold sm:w-44"
                                />
                                <button
                                    type="submit"
                                    :disabled="
                                        dataResetForm.processing || dataResetForm.targets.length === 0 || dataResetForm.confirm_text !== 'RESET'
                                    "
                                    class="inline-flex cursor-pointer items-center justify-center gap-1.5 rounded-xl bg-rose-600 px-5 py-2.5 text-xs font-black text-white shadow-sm transition active:scale-95 disabled:cursor-not-allowed disabled:opacity-50"
                                >
                                    <Loader2 v-if="dataResetForm.processing" class="h-3.5 w-3.5 animate-spin" />
                                    <Trash2 v-else class="h-3.5 w-3.5" />
                                    <span>{{ dataResetForm.processing ? 'Memproses...' : 'Jalankan Reset Data Terpilih' }}</span>
                                </button>
                            </div>
                        </div>
                        <p v-if="dataResetForm.errors.targets || dataResetForm.errors.confirm_text" class="mt-2 text-xs font-bold text-rose-600">
                            {{ dataResetForm.errors.targets || dataResetForm.errors.confirm_text }}
                        </p>
                    </div>
                </form>
            </div>

            <!-- SECTION 4C: INTEGRASI & KONFIGURASI .ENV (PER-SECTION SAVE) -->
            <div v-else-if="activeSection === 'integrations' && isSuperAdmin" class="space-y-6">
                <div class="shadow-xs flex flex-wrap items-center justify-between gap-3 rounded-2xl border bg-card px-5 py-3.5">
                    <div>
                        <div class="text-xs font-black">Mode Sinkronisasi Server</div>
                        <div class="text-[11px] text-muted-foreground">
                            Setiap blok integrasi di bawah menyimpan secara terpisah dengan tombol Simpannya masing-masing.
                        </div>
                    </div>
                    <label
                        class="flex cursor-pointer items-center gap-2 rounded-xl border bg-muted/30 px-3 py-2 text-xs font-bold text-emerald-700 dark:text-emerald-300"
                    >
                        <input v-model="syncEnvFile" type="checkbox" class="rounded" />
                        <span>Sinkronkan juga ke file `.env` server</span>
                    </label>
                </div>

                <!-- 1. App & Domain -->
                <form @submit.prevent="saveAppEnv" class="shadow-xs space-y-4 rounded-2xl border bg-card p-5">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <h2 class="flex items-center gap-2 text-sm font-black">
                            <Sliders class="h-4 w-4 text-primary" /> Konfigurasi Aplikasi &amp; Domain (`.env`)
                        </h2>
                        <button
                            type="submit"
                            :disabled="appEnvForm.processing"
                            class="inline-flex cursor-pointer items-center gap-1.5 rounded-xl bg-primary px-4 py-2 text-xs font-black text-primary-foreground shadow-sm transition-all duration-150 active:scale-95 disabled:opacity-60"
                        >
                            <Loader2 v-if="appEnvForm.processing" class="h-3.5 w-3.5 animate-spin" />
                            <Save v-else class="h-3.5 w-3.5" />
                            <span>{{ appEnvForm.processing ? 'Menyimpan...' : 'Simpan Aplikasi & Domain' }}</span>
                        </button>
                    </div>
                    <div class="grid grid-cols-1 gap-4 md:grid-cols-4">
                        <div>
                            <label class="mb-1 block text-xs font-bold">APP_NAME</label>
                            <input
                                v-model="appEnvForm.app_name"
                                type="text"
                                class="w-full rounded-xl border bg-background px-3 py-2 text-xs font-bold"
                            />
                        </div>
                        <div class="md:col-span-2">
                            <label class="mb-1 block text-xs font-bold">APP_URL</label>
                            <input
                                v-model="appEnvForm.app_url"
                                type="url"
                                class="w-full rounded-xl border bg-background px-3 py-2 font-mono text-xs"
                            />
                        </div>
                        <div class="flex flex-wrap items-center gap-4 pt-1 md:pt-5">
                            <div class="w-40">
                                <FloatingSelect
                                    v-model="appEnvForm.app_locale"
                                    compact
                                    theme="admin"
                                    :options="[
                                        { value: 'id', label: 'Bahasa: ID' },
                                        { value: 'en', label: 'Language: EN' },
                                    ]"
                                />
                            </div>
                            <label class="flex cursor-pointer items-center gap-1.5 text-xs font-bold">
                                <input v-model="appEnvForm.app_debug" type="checkbox" class="rounded" /> Debug Mode
                            </label>
                        </div>
                    </div>
                </form>

                <!-- 2. WINPAY SNAP API (Asymmetric RSA-SHA256) -->
                <form @submit.prevent="saveWinpayEnv" class="shadow-xs space-y-4 rounded-2xl border bg-card p-5">
                    <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                        <div class="min-w-0 flex-1">
                            <h3 class="text-sm font-black">Payment Gateway QRIS (WINPAY SNAP API)</h3>
                            <p class="mt-0.5 text-[11px] text-muted-foreground">
                                Sesuai standar <code class="font-mono">docs.winpay.id/category/snap-api</code> — Asymmetric Without Get Token
                                (RSA-SHA256). Kredensial Sandbox &amp; Production tersimpan terpisah.
                            </p>
                        </div>
                        <div class="flex shrink-0 flex-wrap items-center gap-2">
                            <button
                                type="button"
                                :disabled="testingWinpay"
                                @click="testWinpayConfig"
                                class="inline-flex cursor-pointer items-center gap-1.5 rounded-xl border bg-background px-3 py-2 text-xs font-bold hover:bg-muted"
                            >
                                <ShieldCheck class="h-3.5 w-3.5 text-emerald-600" />
                                <span>{{ testingWinpay ? 'Menguji...' : 'Uji Signature RSA' }}</span>
                            </button>
                            <button
                                type="submit"
                                :disabled="winpayEnvForm.processing"
                                class="inline-flex cursor-pointer items-center gap-1.5 rounded-xl bg-primary px-4 py-2 text-xs font-black text-primary-foreground shadow-sm transition-all duration-150 active:scale-95 disabled:opacity-60"
                            >
                                <Loader2 v-if="winpayEnvForm.processing" class="h-3.5 w-3.5 animate-spin" />
                                <Save v-else class="h-3.5 w-3.5" />
                                <span>{{ winpayEnvForm.processing ? 'Menyimpan...' : 'Simpan Payment WINPAY' }}</span>
                            </button>
                        </div>
                    </div>

                    <!-- 1-Click Payment Mode Switcher -->
                    <div class="space-y-2.5 rounded-2xl border bg-muted/25 p-3.5">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <span class="text-xs font-black">Switch Cepat Mode Pembayaran</span>
                            <span class="text-[11px] text-muted-foreground">Simpan kredensial di bawah dulu sebelum beralih ke Sandbox / Live.</span>
                        </div>
                        <div class="grid grid-cols-1 gap-2 sm:grid-cols-3">
                            <button
                                type="button"
                                :disabled="switchingPaymentMode"
                                @click="switchActivePaymentMode('manual_sim')"
                                :class="[
                                    'flex cursor-pointer items-center justify-between gap-2 rounded-xl border p-3 text-left transition active:scale-[0.98] disabled:opacity-60',
                                    activePaymentMode === 'manual_sim'
                                        ? 'shadow-xs border-primary bg-primary text-primary-foreground'
                                        : 'bg-background text-foreground hover:bg-muted',
                                ]"
                            >
                                <div class="flex items-center gap-2">
                                    <Zap class="h-4 w-4 shrink-0" />
                                    <div>
                                        <div class="text-xs font-black">Simulasi Lokal</div>
                                        <div
                                            :class="[
                                                'text-[10px]',
                                                activePaymentMode === 'manual_sim' ? 'text-primary-foreground/80' : 'text-muted-foreground',
                                            ]"
                                        >
                                            Tanpa API WINPAY
                                        </div>
                                    </div>
                                </div>
                                <span
                                    :class="[
                                        'rounded-full px-2 py-0.5 text-[10px] font-extrabold',
                                        activePaymentMode === 'manual_sim' ? 'bg-white/20 text-white' : 'bg-muted text-muted-foreground',
                                    ]"
                                >
                                    {{ activePaymentMode === 'manual_sim' ? 'Aktif' : 'Pilih' }}
                                </span>
                            </button>

                            <button
                                type="button"
                                :disabled="switchingPaymentMode"
                                @click="switchActivePaymentMode('winpay_sandbox')"
                                :class="[
                                    'flex cursor-pointer items-center justify-between gap-2 rounded-xl border p-3 text-left transition active:scale-[0.98] disabled:opacity-60',
                                    activePaymentMode === 'winpay_sandbox'
                                        ? 'shadow-xs border-amber-500 bg-amber-500 text-slate-950'
                                        : 'bg-background text-foreground hover:bg-muted',
                                ]"
                            >
                                <div class="flex items-center gap-2">
                                    <FlaskConical class="h-4 w-4 shrink-0" />
                                    <div>
                                        <div class="text-xs font-black">WINPAY Sandbox</div>
                                        <div
                                            :class="[
                                                'text-[10px]',
                                                activePaymentMode === 'winpay_sandbox'
                                                    ? 'text-slate-900'
                                                    : paymentMode?.sandbox_ready
                                                      ? 'text-emerald-600'
                                                      : 'text-amber-600',
                                            ]"
                                        >
                                            {{ paymentMode?.sandbox_ready ? 'Kredensial Siap' : 'Key belum lengkap' }}
                                        </div>
                                    </div>
                                </div>
                                <span
                                    :class="[
                                        'rounded-full px-2 py-0.5 text-[10px] font-extrabold',
                                        activePaymentMode === 'winpay_sandbox' ? 'bg-black/15 text-slate-950' : 'bg-muted text-muted-foreground',
                                    ]"
                                >
                                    {{ activePaymentMode === 'winpay_sandbox' ? 'Aktif' : 'Pilih' }}
                                </span>
                            </button>

                            <button
                                type="button"
                                :disabled="switchingPaymentMode"
                                @click="switchActivePaymentMode('winpay_production')"
                                :class="[
                                    'flex cursor-pointer items-center justify-between gap-2 rounded-xl border p-3 text-left transition active:scale-[0.98] disabled:opacity-60',
                                    activePaymentMode === 'winpay_production'
                                        ? 'shadow-xs border-emerald-600 bg-emerald-600 text-white'
                                        : 'bg-background text-foreground hover:bg-muted',
                                ]"
                            >
                                <div class="flex items-center gap-2">
                                    <ShieldCheck class="h-4 w-4 shrink-0" />
                                    <div>
                                        <div class="text-xs font-black">WINPAY Production</div>
                                        <div
                                            :class="[
                                                'text-[10px]',
                                                activePaymentMode === 'winpay_production'
                                                    ? 'text-emerald-100'
                                                    : paymentMode?.production_ready
                                                      ? 'text-emerald-600'
                                                      : 'text-rose-600',
                                            ]"
                                        >
                                            {{ paymentMode?.production_ready ? 'Kredensial Siap' : 'Key belum lengkap' }}
                                        </div>
                                    </div>
                                </div>
                                <span
                                    :class="[
                                        'rounded-full px-2 py-0.5 text-[10px] font-extrabold',
                                        activePaymentMode === 'winpay_production' ? 'bg-white/20 text-white' : 'bg-muted text-muted-foreground',
                                    ]"
                                >
                                    {{ activePaymentMode === 'winpay_production' ? 'Aktif' : 'Pilih' }}
                                </span>
                            </button>
                        </div>

                        <p v-if="paymentModeSwitchError" class="text-xs font-bold text-rose-600">
                            {{ paymentModeSwitchError }}
                        </p>
                    </div>

                    <TicketPriceMaskToggleCard :active-payment-mode="activePaymentMode" compact />

                    <!-- Quick Sandbox vs Production Environment Selector -->
                    <div class="flex flex-wrap items-center justify-between gap-3 rounded-xl bg-muted/40 p-3">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="text-xs font-bold">Mode WINPAY:</span>
                            <button
                                type="button"
                                @click="setWinpayEnv('sandbox')"
                                :class="[
                                    'cursor-pointer rounded-lg px-3 py-1.5 text-xs font-extrabold transition',
                                    !isWinpayProduction
                                        ? 'shadow-xs bg-amber-500 text-slate-950'
                                        : 'border bg-background text-muted-foreground hover:text-foreground',
                                ]"
                            >
                                Sandbox (sandbox-snap.winpay.id)
                            </button>
                            <button
                                type="button"
                                @click="setWinpayEnv('production')"
                                :class="[
                                    'cursor-pointer rounded-lg px-3 py-1.5 text-xs font-extrabold transition',
                                    isWinpayProduction
                                        ? 'shadow-xs bg-emerald-600 text-white'
                                        : 'border bg-background text-muted-foreground hover:text-foreground',
                                ]"
                            >
                                Production (snap.winpay.id)
                            </button>
                        </div>

                        <div class="flex flex-wrap items-center gap-2 text-[11px]">
                            <span class="font-semibold text-muted-foreground">Callback URL:</span>
                            <code class="min-w-0 break-all rounded bg-background px-2 py-1 font-mono text-[11px] font-bold">
                                {{ `${String(appEnvForm.app_url || '').replace(/\/$/, '')}/webhooks/winpay` }}
                            </code>
                            <button
                                type="button"
                                @click="copyText(`${String(appEnvForm.app_url || '').replace(/\/$/, '')}/webhooks/winpay`)"
                                class="shrink-0 cursor-pointer rounded-md border bg-background px-2 py-1 text-[10px] font-bold hover:bg-muted"
                            >
                                {{ copiedCallback ? 'Disalin' : 'Salin' }}
                            </button>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 gap-4 md:grid-cols-4">
                        <div>
                            <label class="mb-1 block text-xs font-bold">PAYMENT_DRIVER</label>
                            <FloatingSelect
                                v-model="winpayEnvForm.payment_driver"
                                compact
                                theme="admin"
                                :options="[
                                    { value: 'manual_sim', label: 'manual_sim (Simulasi Lokal)' },
                                    { value: 'winpay', label: 'winpay (WINPAY SNAP QRIS)' },
                                ]"
                            />
                        </div>
                        <div>
                            <label class="mb-1 block text-xs font-bold">Biaya Transaksi QRIS (%)</label>
                            <input
                                v-model.number="winpayEnvForm.qris_fee_percent"
                                type="number"
                                step="0.05"
                                min="0"
                                max="20"
                                class="w-full rounded-xl border bg-background px-3 py-2 text-xs font-bold"
                            />
                        </div>
                        <div>
                            <label class="mb-1 block text-xs font-bold"> Merchant ID ({{ isWinpayProduction ? 'Production' : 'Sandbox' }}) </label>
                            <input
                                v-model="activeWinpayMerchantId"
                                type="text"
                                placeholder="Contoh: 123456"
                                class="w-full rounded-xl border bg-background px-3 py-2 font-mono text-xs"
                            />
                        </div>
                        <div>
                            <label class="mb-1 block text-xs font-bold">
                                Partner ID / X-PARTNER-ID ({{ isWinpayProduction ? 'Production' : 'Sandbox' }})
                            </label>
                            <input
                                v-model="activeWinpayPartnerId"
                                type="text"
                                placeholder="Client Key UUID dari WINPAY"
                                class="w-full rounded-xl border bg-background px-3 py-2 font-mono text-xs"
                            />
                        </div>
                        <div class="md:col-span-2">
                            <label class="mb-1 block text-xs font-bold">Base URL ({{ isWinpayProduction ? 'Production' : 'Sandbox' }})</label>
                            <input
                                v-model="activeWinpayBaseUrl"
                                type="text"
                                class="w-full rounded-xl border bg-background px-3 py-2 font-mono text-xs"
                            />
                        </div>
                        <div>
                            <label class="mb-1 block text-xs font-bold">CHANNEL-ID</label>
                            <input
                                v-model="winpayEnvForm.winpay_channel_id"
                                type="text"
                                placeholder="WEB"
                                class="w-full rounded-xl border bg-background px-3 py-2 font-mono text-xs"
                            />
                        </div>
                        <div>
                            <label class="mb-1 block text-xs font-bold">Terminal ID (Opsional)</label>
                            <input
                                v-model="winpayEnvForm.winpay_terminal_id"
                                type="text"
                                placeholder="Mis. A01"
                                class="w-full rounded-xl border bg-background px-3 py-2 font-mono text-xs"
                            />
                        </div>
                        <div class="md:col-span-2">
                            <label class="mb-1 block text-xs font-bold">Sub Merchant ID (Opsional)</label>
                            <input
                                v-model="winpayEnvForm.winpay_sub_merchant_id"
                                type="text"
                                placeholder="Kosongkan jika tidak menggunakan aggregator"
                                class="w-full rounded-xl border bg-background px-3 py-2 font-mono text-xs"
                            />
                        </div>
                        <div class="md:col-span-2">
                            <label class="mb-1 block text-xs font-bold">Path File `.pem` Private Key (Opsional)</label>
                            <input
                                v-model="winpayEnvForm.winpay_private_key_path"
                                type="text"
                                placeholder="storage/app/winpay_private.pem"
                                class="w-full rounded-xl border bg-background px-3 py-2 font-mono text-xs"
                            />
                        </div>
                    </div>

                    <!-- Merchant Private Key + WINPAY Public Key -->
                    <div class="grid grid-cols-1 gap-4 border-t pt-4 md:grid-cols-2">
                        <div class="space-y-2">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <label class="text-xs font-bold">
                                    RSA Private Key Merchant ({{ isWinpayProduction ? 'Production' : 'Sandbox' }})
                                    <span v-if="activeWinpayPrivateKeyConfigured" class="text-[10px] text-emerald-600">(Tersimpan)</span>
                                </label>
                                <button
                                    type="button"
                                    :disabled="generatingRsa"
                                    @click="generateMerchantRsaKeys"
                                    class="cursor-pointer rounded-lg bg-primary/10 px-2.5 py-1 text-[11px] font-bold text-primary hover:bg-primary/20"
                                >
                                    {{ generatingRsa ? 'Membuat...' : 'Generate RSA Key Pair 2048-bit' }}
                                </button>
                            </div>
                            <textarea
                                v-model="activeWinpayPrivateKey"
                                rows="4"
                                placeholder="Tempel isi RSA Private Key (PEM PKCS#1 / PKCS#8 atau base64), kosongkan bila tidak ingin mengubah key tersimpan."
                                class="w-full rounded-xl border bg-background px-3 py-2 font-mono text-[11px]"
                            />
                            <div v-if="generatedMerchantPublicKey" class="space-y-1.5 rounded-xl border border-emerald-500/30 bg-emerald-500/5 p-3">
                                <div class="flex items-center justify-between">
                                    <span class="text-[11px] font-extrabold text-emerald-700"
                                        >Public Key Merchant Anda (Daftarkan di Dashboard WINPAY):</span
                                    >
                                    <button
                                        type="button"
                                        @click="copyText(generatedMerchantPublicKey)"
                                        class="cursor-pointer rounded bg-emerald-600 px-2 py-0.5 text-[10px] font-bold text-white"
                                    >
                                        Salin Public Key
                                    </button>
                                </div>
                                <textarea
                                    readonly
                                    :value="generatedMerchantPublicKey"
                                    rows="3"
                                    class="w-full rounded-lg border bg-background px-2.5 py-1.5 font-mono text-[10px]"
                                />
                            </div>
                        </div>

                        <div class="space-y-2">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <label class="text-xs font-bold">
                                    WINPAY Public Key ({{ isWinpayProduction ? 'Production' : 'Sandbox' }} — Callback Verification)
                                </label>
                                <button
                                    v-if="!isWinpayProduction"
                                    type="button"
                                    @click="activeWinpayPublicKey = WINPAY_SANDBOX_PUBLIC_KEY"
                                    class="cursor-pointer rounded-lg bg-amber-500/15 px-2.5 py-1 text-[11px] font-bold text-amber-700 hover:bg-amber-500/25"
                                >
                                    Isi Public Key Sandbox WINPAY
                                </button>
                            </div>
                            <textarea
                                v-model="activeWinpayPublicKey"
                                rows="4"
                                placeholder="Tempel Public Key WINPAY (PEM atau base64). Mode Sandbox otomatis fallback ke Public Key Sandbox WINPAY bila kosong; Production wajib isi Public Key dari WINPAY."
                                class="w-full rounded-xl border bg-background px-3 py-2 font-mono text-[11px]"
                            />
                            <p class="text-[11px] leading-relaxed text-muted-foreground">
                                Mendukung callback QRIS (<code class="font-mono">/v1.0/qr/qr-mpm-notify</code>) &amp; Virtual Account (<code
                                    class="font-mono"
                                    >/v1.0/transfer-va/payment</code
                                >) maupun <code class="font-mono">/webhooks/winpay</code> (<code class="font-mono">SHA256withRSA</code>), serta query
                                status &amp; pembatalan.
                            </p>
                        </div>
                    </div>
                </form>

                <!-- 2B. Kebijakan Metode Pembayaran (QRIS / Virtual Account & Channel Bank) -->
                <form @submit.prevent="savePaymentChannelSettings" class="shadow-xs space-y-5 rounded-2xl border bg-card p-5">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div>
                            <h3 class="flex items-center gap-2 text-sm font-black">
                                <Building2 class="h-4 w-4 text-indigo-600" />
                                <span>Metode Pembayaran &amp; Channel Virtual Account (QRIS / VA)</span>
                            </h3>
                            <p class="mt-0.5 text-[11px] text-muted-foreground">
                                Tentukan metode pembayaran untuk transaksi Ticketing &amp; Bazar F&amp;B secara independen, dan pilih channel VA mana
                                saja yang ingin ditampilkan kepada pembeli.
                            </p>
                        </div>
                        <div class="flex items-center gap-2">
                            <span
                                v-if="savedKey === 'payment-channels'"
                                class="inline-flex items-center gap-1 rounded-xl bg-emerald-500/15 px-3 py-1.5 text-xs font-black text-emerald-700 dark:text-emerald-300"
                            >
                                <Check class="h-3.5 w-3.5" /> Tersimpan
                            </span>
                            <button
                                type="submit"
                                :disabled="paymentChannelForm.processing"
                                class="inline-flex cursor-pointer items-center gap-1.5 rounded-xl bg-primary px-4 py-2 text-xs font-black text-primary-foreground shadow-sm transition-all duration-150 active:scale-95 disabled:opacity-60"
                            >
                                <Loader2 v-if="paymentChannelForm.processing" class="h-3.5 w-3.5 animate-spin" />
                                <Save v-else class="h-3.5 w-3.5" />
                                <span>{{ paymentChannelForm.processing ? 'Menyimpan...' : 'Simpan Metode & Channel VA' }}</span>
                            </button>
                        </div>
                    </div>

                    <!-- Mode per Scope -->
                    <div class="grid grid-cols-1 gap-4 lg:grid-cols-3">
                        <div class="rounded-xl border bg-muted/20 p-4">
                            <label class="mb-2 block text-xs font-black text-foreground">Mode Pembayaran Tiket (Festival, VIP 1 &amp; VIP 2)</label>
                            <div class="grid grid-cols-1 gap-2 sm:grid-cols-3">
                                <button
                                    v-for="opt in [
                                        { id: 'qris_only', title: 'QRIS Saja', desc: 'Instan semua e-Wallet' },
                                        { id: 'va_only', title: 'VA Saja', desc: 'Transfer Bank VA' },
                                        { id: 'both', title: 'QRIS + VA', desc: 'Pembeli bebas pilih' },
                                    ]"
                                    :key="opt.id"
                                    type="button"
                                    @click="paymentChannelForm.ticketing_mode = opt.id as 'qris_only' | 'va_only' | 'both'"
                                    :class="[
                                        'cursor-pointer rounded-xl border p-2.5 text-left transition',
                                        paymentChannelForm.ticketing_mode === opt.id
                                            ? 'border-emerald-600 bg-emerald-500/10 ring-1 ring-emerald-600'
                                            : 'bg-background hover:bg-muted',
                                    ]"
                                >
                                    <div class="text-xs font-black">{{ opt.title }}</div>
                                    <div class="mt-0.5 text-[10px] text-muted-foreground">{{ opt.desc }}</div>
                                </button>
                            </div>
                        </div>

                        <div class="rounded-xl border bg-muted/20 p-4">
                            <label class="mb-2 block text-xs font-black text-foreground">Mode Pembayaran Kursi VVIP</label>
                            <div class="grid grid-cols-1 gap-2 sm:grid-cols-3">
                                <button
                                    v-for="opt in [
                                        { id: 'qris_only', title: 'QRIS Saja', desc: 'Instan semua e-Wallet' },
                                        { id: 'va_only', title: 'VA Saja', desc: 'Transfer Bank VA' },
                                        { id: 'both', title: 'QRIS + VA', desc: 'Pembeli bebas pilih' },
                                    ]"
                                    :key="opt.id"
                                    type="button"
                                    @click="paymentChannelForm.vvip_ticketing_mode = opt.id as 'qris_only' | 'va_only' | 'both'"
                                    :class="[
                                        'cursor-pointer rounded-xl border p-2.5 text-left transition',
                                        paymentChannelForm.vvip_ticketing_mode === opt.id
                                            ? 'border-amber-600 bg-amber-500/10 ring-1 ring-amber-600'
                                            : 'bg-background hover:bg-muted',
                                    ]"
                                >
                                    <div class="text-xs font-black">{{ opt.title }}</div>
                                    <div class="mt-0.5 text-[10px] text-muted-foreground">{{ opt.desc }}</div>
                                </button>
                            </div>
                        </div>

                        <div class="rounded-xl border bg-muted/20 p-4">
                            <label class="mb-2 block text-xs font-black text-foreground">Mode Pembayaran Bazar F&amp;B</label>
                            <div class="grid grid-cols-1 gap-2 sm:grid-cols-3">
                                <button
                                    v-for="opt in [
                                        { id: 'qris_only', title: 'QRIS Saja', desc: 'Instan semua e-Wallet' },
                                        { id: 'va_only', title: 'VA Saja', desc: 'Transfer Bank VA' },
                                        { id: 'both', title: 'QRIS + VA', desc: 'Pembeli bebas pilih' },
                                    ]"
                                    :key="opt.id"
                                    type="button"
                                    @click="paymentChannelForm.bazar_mode = opt.id as 'qris_only' | 'va_only' | 'both'"
                                    :class="[
                                        'cursor-pointer rounded-xl border p-2.5 text-left transition',
                                        paymentChannelForm.bazar_mode === opt.id
                                            ? 'border-indigo-600 bg-indigo-500/10 ring-1 ring-indigo-600'
                                            : 'bg-background hover:bg-muted',
                                    ]"
                                >
                                    <div class="text-xs font-black">{{ opt.title }}</div>
                                    <div class="mt-0.5 text-[10px] text-muted-foreground">{{ opt.desc }}</div>
                                </button>
                            </div>
                        </div>
                    </div>

                    <!-- VA Fee Configuration -->
                    <div class="grid grid-cols-1 gap-4 rounded-xl border bg-muted/20 p-4 md:grid-cols-2">
                        <div>
                            <label class="mb-1 block text-xs font-bold">Biaya Admin Virtual Account (Rp per Transaksi)</label>
                            <input
                                v-model.number="paymentChannelForm.va_fee_amount"
                                type="number"
                                min="0"
                                max="50000"
                                step="500"
                                class="w-full rounded-xl border bg-background px-3 py-2 text-xs font-black tabular-nums"
                            />
                            <p class="mt-1 text-[10px] text-muted-foreground">
                                Standar tarif VA WINPAY: Rp 4.500 per transaksi VA lunas. (Biaya QRIS tetap menggunakan % QRIS di pengaturan di atas).
                            </p>
                        </div>
                        <div>
                            <label class="mb-1 block text-xs font-bold">Pembebanan Biaya Transaksi VA</label>
                            <div class="grid grid-cols-2 gap-2">
                                <button
                                    type="button"
                                    @click="paymentChannelForm.va_fee_charged_to_buyer = true"
                                    :class="[
                                        'cursor-pointer rounded-xl border px-3 py-2 text-left text-xs font-bold transition',
                                        paymentChannelForm.va_fee_charged_to_buyer
                                            ? 'border-primary bg-primary/10 text-primary'
                                            : 'bg-background hover:bg-muted',
                                    ]"
                                >
                                    <div>Dibebankan ke Pembeli</div>
                                    <div class="text-[10px] font-normal text-muted-foreground">
                                        +{{ formatRupiah(paymentChannelForm.va_fee_amount) }} saat checkout
                                    </div>
                                </button>
                                <button
                                    type="button"
                                    @click="paymentChannelForm.va_fee_charged_to_buyer = false"
                                    :class="[
                                        'cursor-pointer rounded-xl border px-3 py-2 text-left text-xs font-bold transition',
                                        !paymentChannelForm.va_fee_charged_to_buyer
                                            ? 'border-primary bg-primary/10 text-primary'
                                            : 'bg-background hover:bg-muted',
                                    ]"
                                >
                                    <div>Ditanggung Panitia</div>
                                    <div class="text-[10px] font-normal text-muted-foreground">Biaya admin pembeli Rp 0</div>
                                </button>
                            </div>
                        </div>
                    </div>

                    <!-- Checklist of all 16 Winpay SNAP VA Channels -->
                    <div class="space-y-3">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <div>
                                <div class="text-xs font-black">
                                    Pilih Channel Bank Virtual Account ({{ paymentChannelForm.enabled_va_channels.length }} /
                                    {{ (paymentChannelSettings?.available_va_channels || []).length }} Aktif)
                                </div>
                                <p class="text-[11px] text-muted-foreground">
                                    Daftar lengkap 16 channel VA resmi dokumentasi WINPAY SNAP. Aktifkan hanya bank yang sudah di-approve tim WINPAY
                                    untuk merchant Anda.
                                </p>
                            </div>
                            <div class="flex flex-wrap gap-1.5">
                                <button
                                    type="button"
                                    @click="selectDefaultVaChannels"
                                    class="cursor-pointer rounded-lg border bg-background px-2.5 py-1 text-[11px] font-bold hover:bg-muted"
                                >
                                    Bank Utama (6)
                                </button>
                                <button
                                    type="button"
                                    @click="selectAllVaChannels"
                                    class="cursor-pointer rounded-lg border bg-background px-2.5 py-1 text-[11px] font-bold hover:bg-muted"
                                >
                                    Pilih Semua (16)
                                </button>
                                <button
                                    type="button"
                                    @click="clearVaChannels"
                                    class="cursor-pointer rounded-lg border bg-background px-2.5 py-1 text-[11px] font-bold text-rose-600 hover:bg-rose-500/10"
                                >
                                    Kosongkan
                                </button>
                            </div>
                        </div>

                        <div
                            v-if="
                                (paymentChannelForm.ticketing_mode !== 'qris_only' ||
                                    paymentChannelForm.vvip_ticketing_mode !== 'qris_only' ||
                                    paymentChannelForm.bazar_mode !== 'qris_only') &&
                                paymentChannelForm.enabled_va_channels.length === 0
                            "
                            class="rounded-xl border border-amber-500/40 bg-amber-500/10 px-3.5 py-2.5 text-xs font-bold text-amber-800 dark:text-amber-300"
                        >
                            Mode VA aktif di Tiket, VVIP, atau Bazar, namun belum ada channel bank VA yang dicentang. Pilih minimal 1 bank agar
                            pembeli dapat memilih VA.
                        </div>

                        <div class="grid grid-cols-1 gap-2.5 sm:grid-cols-2 lg:grid-cols-4">
                            <button
                                v-for="ch in paymentChannelSettings?.available_va_channels || []"
                                :key="ch.code"
                                type="button"
                                @click="toggleVaChannel(ch.code)"
                                :class="[
                                    'flex cursor-pointer items-start gap-2.5 rounded-xl border p-3 text-left transition',
                                    paymentChannelForm.enabled_va_channels.includes(ch.code)
                                        ? 'border-indigo-600 bg-indigo-500/10 ring-1 ring-indigo-600'
                                        : 'bg-background opacity-75 hover:bg-muted hover:opacity-100',
                                ]"
                            >
                                <span
                                    :class="[
                                        'mt-0.5 flex h-4 w-4 shrink-0 items-center justify-center rounded border text-[10px] font-black',
                                        paymentChannelForm.enabled_va_channels.includes(ch.code)
                                            ? 'border-indigo-600 bg-indigo-600 text-white'
                                            : 'border-muted-foreground/40 bg-background',
                                    ]"
                                >
                                    <Check v-if="paymentChannelForm.enabled_va_channels.includes(ch.code)" class="h-3 w-3" />
                                </span>
                                <div class="min-w-0 flex-1">
                                    <div class="flex items-center justify-between gap-1">
                                        <span class="font-mono text-xs font-black">{{ ch.code }}</span>
                                        <span class="rounded bg-muted px-1.5 py-0.5 text-[9px] font-bold uppercase text-muted-foreground">
                                            {{ ch.tier }}
                                        </span>
                                    </div>
                                    <div class="mt-0.5 truncate text-[11px] font-bold text-foreground">{{ ch.name }}</div>
                                    <div class="mt-0.5 text-[10px] text-muted-foreground">{{ ch.group }}</div>
                                </div>
                            </button>
                        </div>

                        <div
                            v-if="Object.keys(paymentChannelForm.errors).length > 0"
                            class="rounded-xl border border-rose-500/30 bg-rose-500/10 px-3.5 py-2.5 text-xs font-bold text-rose-600"
                        >
                            {{ Object.values(paymentChannelForm.errors)[0] }}
                        </div>

                        <div class="rounded-xl border border-dashed bg-muted/20 px-3.5 py-2.5 text-[11px] text-muted-foreground">
                            <strong>Endpoint Callback VA WINPAY:</strong> Daftarkan
                            <code class="font-mono text-foreground">{{
                                `${String(appEnvForm.app_url || '').replace(/\/$/, '')}/v1.0/transfer-va/payment`
                            }}</code>
                            (atau
                            <code class="font-mono text-foreground">{{
                                `${String(appEnvForm.app_url || '').replace(/\/$/, '')}/webhooks/winpay`
                            }}</code
                            >) pada dashboard WINPAY Anda agar pembayaran Virtual Account otomatis lunas real-time.
                        </div>
                    </div>
                </form>

                <!-- 3. Fonnte WhatsApp -->
                <form @submit.prevent="saveWaEnv" class="shadow-xs space-y-4 rounded-2xl border bg-card p-5">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <h3 class="text-sm font-black">Notifikasi WhatsApp (Fonnte)</h3>
                        <button
                            type="submit"
                            :disabled="waEnvForm.processing"
                            class="inline-flex cursor-pointer items-center gap-1.5 rounded-xl bg-primary px-4 py-2 text-xs font-black text-primary-foreground shadow-sm transition-all duration-150 active:scale-95 disabled:opacity-60"
                        >
                            <Loader2 v-if="waEnvForm.processing" class="h-3.5 w-3.5 animate-spin" />
                            <Save v-else class="h-3.5 w-3.5" />
                            <span>{{ waEnvForm.processing ? 'Menyimpan...' : 'Simpan WhatsApp' }}</span>
                        </button>
                    </div>
                    <div class="grid grid-cols-1 gap-4 md:grid-cols-3">
                        <div>
                            <label class="mb-1 block text-xs font-bold">WHATSAPP_DRIVER</label>
                            <FloatingSelect
                                v-model="waEnvForm.whatsapp_driver"
                                compact
                                theme="admin"
                                :options="[
                                    { value: 'log', label: 'log (Simpan ke Log Database Saja)' },
                                    { value: 'fonnte', label: 'fonnte (Kirim WA Live via Fonnte)' },
                                ]"
                            />
                        </div>
                        <div>
                            <label class="mb-1 block text-xs font-bold">
                                FONNTE_TOKEN
                                <span v-if="envSettings?.fonnte_token_configured" class="text-[10px] text-emerald-600"
                                    >(Tersimpan {{ envSettings?.fonnte_token_preview }})</span
                                >
                            </label>
                            <input
                                v-model="waEnvForm.fonnte_token"
                                type="password"
                                placeholder="Isi token API Fonnte"
                                class="w-full rounded-xl border bg-background px-3 py-2 font-mono text-xs"
                            />
                        </div>
                        <div>
                            <label class="mb-1 block text-xs font-bold">FONNTE_ENDPOINT</label>
                            <input
                                v-model="waEnvForm.fonnte_endpoint"
                                type="url"
                                class="w-full rounded-xl border bg-background px-3 py-2 font-mono text-xs"
                            />
                        </div>
                    </div>
                </form>

                <!-- 4. Reverb & Web Push VAPID -->
                <form @submit.prevent="saveRealtimeEnv" class="shadow-xs space-y-4 rounded-2xl border bg-card p-5">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <h3 class="flex items-center gap-2 text-sm font-black">
                            <KeyRound class="h-4 w-4 text-amber-500" /> Real-Time Laravel Reverb &amp; Web Push PWA (VAPID)
                        </h3>
                        <button
                            type="submit"
                            :disabled="realtimeEnvForm.processing"
                            class="inline-flex cursor-pointer items-center gap-1.5 rounded-xl bg-primary px-4 py-2 text-xs font-black text-primary-foreground shadow-sm transition-all duration-150 active:scale-95 disabled:opacity-60"
                        >
                            <Loader2 v-if="realtimeEnvForm.processing" class="h-3.5 w-3.5 animate-spin" />
                            <Save v-else class="h-3.5 w-3.5" />
                            <span>{{ realtimeEnvForm.processing ? 'Menyimpan...' : 'Simpan Realtime & Push' }}</span>
                        </button>
                    </div>
                    <div class="grid grid-cols-1 gap-4 md:grid-cols-4">
                        <div>
                            <label class="mb-1 block text-xs font-bold">BROADCAST_CONNECTION</label>
                            <FloatingSelect
                                v-model="realtimeEnvForm.broadcast_connection"
                                compact
                                theme="admin"
                                :options="[
                                    { value: 'reverb', label: 'reverb' },
                                    { value: 'log', label: 'log' },
                                    { value: 'null', label: 'null' },
                                ]"
                            />
                        </div>
                        <div>
                            <label class="mb-1 block text-xs font-bold">REVERB_APP_ID</label>
                            <input
                                v-model="realtimeEnvForm.reverb_app_id"
                                type="text"
                                class="w-full rounded-xl border bg-background px-3 py-2 font-mono text-xs"
                            />
                        </div>
                        <div>
                            <label class="mb-1 block text-xs font-bold">REVERB_APP_KEY</label>
                            <input
                                v-model="realtimeEnvForm.reverb_app_key"
                                type="text"
                                class="w-full rounded-xl border bg-background px-3 py-2 font-mono text-xs"
                            />
                        </div>
                        <div>
                            <label class="mb-1 block text-xs font-bold">
                                REVERB_APP_SECRET
                                <span v-if="envSettings?.reverb_app_secret_configured" class="text-[10px] text-emerald-600"
                                    >({{ envSettings?.reverb_app_secret_preview }})</span
                                >
                            </label>
                            <input
                                v-model="realtimeEnvForm.reverb_app_secret"
                                type="password"
                                placeholder="Kosongkan agar tetap sama"
                                class="w-full rounded-xl border bg-background px-3 py-2 font-mono text-xs"
                            />
                        </div>
                        <div>
                            <label class="mb-1 block text-xs font-bold">REVERB_HOST</label>
                            <input
                                v-model="realtimeEnvForm.reverb_host"
                                type="text"
                                class="w-full rounded-xl border bg-background px-3 py-2 font-mono text-xs"
                            />
                        </div>
                        <div>
                            <label class="mb-1 block text-xs font-bold">REVERB_PORT</label>
                            <input
                                v-model.number="realtimeEnvForm.reverb_port"
                                type="number"
                                class="w-full rounded-xl border bg-background px-3 py-2 font-mono text-xs"
                            />
                        </div>
                        <div>
                            <label class="mb-1 block text-xs font-bold">REVERB_SCHEME</label>
                            <FloatingSelect
                                v-model="realtimeEnvForm.reverb_scheme"
                                compact
                                theme="admin"
                                :options="[
                                    { value: 'http', label: 'http' },
                                    { value: 'https', label: 'https' },
                                ]"
                            />
                        </div>
                        <div>
                            <label class="mb-1 block text-xs font-bold">VAPID_SUBJECT</label>
                            <input
                                v-model="realtimeEnvForm.vapid_subject"
                                type="text"
                                class="w-full rounded-xl border bg-background px-3 py-2 font-mono text-xs"
                            />
                        </div>
                        <div class="md:col-span-2">
                            <label class="mb-1 block text-xs font-bold">VAPID_PUBLIC_KEY</label>
                            <input
                                v-model="realtimeEnvForm.vapid_public_key"
                                type="text"
                                class="w-full rounded-xl border bg-background px-3 py-2 font-mono text-xs"
                            />
                        </div>
                        <div class="md:col-span-2">
                            <label class="mb-1 block text-xs font-bold">
                                VAPID_PRIVATE_KEY
                                <span v-if="envSettings?.vapid_private_key_configured" class="text-[10px] text-emerald-600"
                                    >(Tersimpan {{ envSettings?.vapid_private_key_preview }})</span
                                >
                            </label>
                            <input
                                v-model="realtimeEnvForm.vapid_private_key"
                                type="password"
                                placeholder="Kosongkan agar tetap sama"
                                class="w-full rounded-xl border bg-background px-3 py-2 font-mono text-xs"
                            />
                        </div>
                    </div>
                </form>

                <!-- Quick Test WhatsApp -->
                <form
                    @submit.prevent="sendWaTest"
                    class="shadow-2xs flex flex-col gap-3 rounded-3xl border border-slate-200/80 bg-card p-4 dark:border-border sm:flex-row sm:flex-wrap sm:items-center sm:rounded-2xl sm:p-5"
                >
                    <div class="min-w-[180px]">
                        <div class="text-xs font-black">Uji Kirim Pesan WhatsApp (Fonnte)</div>
                        <div class="text-[11px] text-muted-foreground">Menguji driver WhatsApp aktif saat ini.</div>
                    </div>
                    <input
                        v-model="waTestForm.phone"
                        type="text"
                        required
                        placeholder="No. WA Tujuan (0812...)"
                        class="w-full rounded-xl border bg-background px-3 py-2 text-xs sm:w-48"
                    />
                    <input
                        v-model="waTestForm.message"
                        type="text"
                        class="w-full min-w-0 rounded-xl border bg-background px-3 py-2 text-xs sm:flex-1"
                    />
                    <button
                        type="submit"
                        :disabled="waTestForm.processing"
                        class="inline-flex w-full cursor-pointer items-center justify-center gap-1.5 rounded-xl bg-emerald-600 px-4 py-2.5 text-xs font-black text-white sm:w-auto sm:py-2"
                    >
                        <Send class="h-3.5 w-3.5" />
                        <span>Kirim Tes WA</span>
                    </button>
                </form>
            </div>

            <!-- SECTION 5: FINANCE BAZAR (TENANT & RUNNER) & KEUANGAN TICKETING -->
            <div v-else-if="activeSection === 'finance'" class="space-y-5">
                <!-- Primary Finance Module Switcher: Bazar F&B vs Ticketing -->
                <div
                    class="shadow-2xs flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-slate-200/80 bg-card p-2 dark:border-border"
                >
                    <div class="flex flex-wrap items-center gap-1.5">
                        <button
                            type="button"
                            @click="financeMainTab = 'bazar'"
                            :class="[
                                'inline-flex cursor-pointer items-center gap-2 rounded-xl px-4 py-2 text-xs font-extrabold transition',
                                financeMainTab === 'bazar'
                                    ? 'bg-primary text-primary-foreground shadow-sm'
                                    : 'text-muted-foreground hover:bg-muted/60 hover:text-foreground',
                            ]"
                        >
                            <Store class="h-3.5 w-3.5" />
                            <span>Keuangan Bazar F&amp;B</span>
                        </button>
                        <button
                            type="button"
                            @click="financeMainTab = 'tickets'"
                            :class="[
                                'inline-flex cursor-pointer items-center gap-2 rounded-xl px-4 py-2 text-xs font-extrabold transition',
                                financeMainTab === 'tickets'
                                    ? 'bg-primary text-primary-foreground shadow-sm'
                                    : 'text-muted-foreground hover:bg-muted/60 hover:text-foreground',
                            ]"
                        >
                            <Ticket class="h-3.5 w-3.5" />
                            <span>Keuangan Ticketing</span>
                        </button>
                    </div>

                    <div v-if="financeMainTab === 'bazar'" class="flex items-center gap-1.5 rounded-xl bg-muted/50 p-1">
                        <button
                            type="button"
                            @click="bazarFinanceSubTab = 'tenants'"
                            :class="[
                                'inline-flex cursor-pointer items-center gap-1.5 rounded-lg px-3 py-1.5 text-[11px] font-extrabold transition',
                                bazarFinanceSubTab === 'tenants'
                                    ? 'shadow-xs bg-card text-foreground'
                                    : 'text-muted-foreground hover:text-foreground',
                            ]"
                        >
                            <Store class="h-3.5 w-3.5 text-primary" />
                            <span>Tenant / Booth ({{ tenantSettlement.length }})</span>
                        </button>
                        <button
                            type="button"
                            @click="bazarFinanceSubTab = 'runners'"
                            :class="[
                                'inline-flex cursor-pointer items-center gap-1.5 rounded-lg px-3 py-1.5 text-[11px] font-extrabold transition',
                                bazarFinanceSubTab === 'runners'
                                    ? 'shadow-xs bg-card text-foreground'
                                    : 'text-muted-foreground hover:text-foreground',
                            ]"
                        >
                            <Bike class="h-3.5 w-3.5 text-amber-500" />
                            <span>Runner / Kurir ({{ runnerFinance?.by_runner.length ?? 0 }})</span>
                        </button>
                    </div>
                </div>

                <!-- TAB 1: KEUANGAN BAZAR -->
                <template v-if="financeMainTab === 'bazar'">
                    <!-- SUB-TAB 1A: KEUANGAN TENANT / BOOTH -->
                    <template v-if="bazarFinanceSubTab === 'tenants'">
                        <div class="grid grid-cols-2 gap-3 lg:grid-cols-4">
                            <div class="shadow-xs rounded-2xl border bg-card p-4">
                                <div class="text-[11px] font-semibold text-muted-foreground">Omzet Kotor Menu Booth</div>
                                <div class="mt-1 text-lg font-black tabular-nums">{{ formatRupiah(stats.fb_gross) }}</div>
                                <div class="mt-0.5 text-[10px] text-muted-foreground">
                                    Dari {{ tenantSettlement.reduce((acc, r) => acc + r.total_orders, 0) }} pesanan terbayar
                                </div>
                            </div>
                            <div class="shadow-xs rounded-2xl border bg-card p-4">
                                <div class="text-[11px] font-semibold text-muted-foreground">Komisi Panitia ({{ event.fb_commission_percent }}%)</div>
                                <div class="mt-1 text-lg font-black tabular-nums text-emerald-600">{{ formatRupiah(stats.fb_commission) }}</div>
                                <div class="mt-0.5 text-[10px] text-muted-foreground">Hak panitia penyelenggara</div>
                            </div>
                            <div class="shadow-xs rounded-2xl border bg-card p-4">
                                <div class="text-[11px] font-semibold text-muted-foreground">Total Hak Bersih Seluruh Booth</div>
                                <div class="mt-1 text-lg font-black tabular-nums text-primary">
                                    {{ formatRupiah(tenantSettlement.reduce((acc, r) => acc + r.net_payout, 0)) }}
                                </div>
                                <div class="mt-0.5 text-[10px] text-muted-foreground">Disetorkan ke {{ tenantSettlement.length }} booth</div>
                            </div>
                            <div class="shadow-xs rounded-2xl border bg-card p-4">
                                <div class="text-[11px] font-semibold text-muted-foreground">Biaya Layanan Runner + Transaksi</div>
                                <div class="mt-1 text-lg font-black tabular-nums text-amber-600">
                                    {{ formatRupiah(stats.runner_fee_total) }}
                                </div>
                                <div class="mt-0.5 text-[10px] text-muted-foreground">
                                    Total biaya transaksi event: {{ formatRupiah(stats.qris_fee_total) }}
                                </div>
                            </div>
                        </div>

                        <div class="shadow-2xs rounded-3xl border border-slate-200/80 bg-card p-4 dark:border-border sm:rounded-2xl sm:p-5">
                            <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                                <div>
                                    <h2 class="text-sm font-black">
                                        Rekap &amp; Rincian Keuangan Per Booth (Komisi {{ event.fb_commission_percent }}%)
                                    </h2>
                                    <p class="mt-0.5 text-[11px] text-muted-foreground">
                                        Klik baris booth mana saja untuk membuka atau menutup detail transaksi pesanannya.
                                    </p>
                                </div>
                            </div>

                            <!-- Mobile Accordion Cards -->
                            <div class="space-y-2.5 md:hidden">
                                <div
                                    v-for="row in tenantSettlement"
                                    :key="`mob-fin-${row.tenant_id}`"
                                    class="overflow-hidden rounded-2xl border border-slate-200/80 bg-muted/15 text-xs dark:border-border"
                                >
                                    <button
                                        type="button"
                                        @click="expandedTenantId = expandedTenantId === row.tenant_id ? null : row.tenant_id"
                                        class="w-full cursor-pointer p-3.5 text-left transition hover:bg-muted/30"
                                    >
                                        <div class="flex items-center justify-between gap-2">
                                            <div class="flex min-w-0 items-center gap-2">
                                                <ChevronDown
                                                    :class="[
                                                        'h-4 w-4 shrink-0 text-muted-foreground transition-transform',
                                                        expandedTenantId === row.tenant_id ? 'rotate-180 text-primary' : '',
                                                    ]"
                                                />
                                                <div class="min-w-0">
                                                    <div class="truncate font-bold">{{ row.tenant_name }}</div>
                                                    <div class="text-[10px] text-muted-foreground">{{ row.booth_number }}</div>
                                                </div>
                                            </div>
                                            <span class="shrink-0 rounded-full bg-primary/10 px-2.5 py-0.5 text-[10px] font-bold text-primary">
                                                {{ row.total_orders }} order
                                            </span>
                                        </div>
                                        <div class="mt-2.5 grid grid-cols-3 gap-2 border-t pt-2 text-[11px]">
                                            <div>
                                                <span class="block text-[10px] text-muted-foreground">Bruto</span>
                                                <span class="font-bold tabular-nums">{{ formatRupiah(row.gross) }}</span>
                                            </div>
                                            <div>
                                                <span class="block text-[10px] text-muted-foreground">Komisi</span>
                                                <span class="font-bold tabular-nums text-emerald-600 dark:text-emerald-400">{{
                                                    formatRupiah(row.commission)
                                                }}</span>
                                            </div>
                                            <div class="text-right">
                                                <span class="block text-[10px] text-muted-foreground">Hak Bersih</span>
                                                <span class="font-black tabular-nums text-primary">{{ formatRupiah(row.net_payout) }}</span>
                                            </div>
                                        </div>
                                    </button>
                                    <div
                                        v-if="expandedTenantId === row.tenant_id && row.orders?.length"
                                        class="space-y-2 border-t bg-background/80 p-3 text-[11px]"
                                    >
                                        <div class="text-[10px] font-extrabold uppercase tracking-wider text-muted-foreground">
                                            Detail Transaksi Booth ({{ row.orders.length }})
                                        </div>
                                        <div v-for="o in row.orders" :key="`mob-ord-${o.id}`" class="rounded-xl border bg-card p-2.5">
                                            <div class="flex items-center justify-between gap-2">
                                                <span class="font-mono font-bold">{{ o.order_number }}</span>
                                                <span class="rounded-full bg-muted px-2 py-0.5 text-[10px] font-semibold">{{ o.status_label }}</span>
                                            </div>
                                            <div class="mt-1 text-[10px] text-muted-foreground">
                                                {{ o.paid_at }} · {{ o.buyer_name }} · {{ o.hub_name }}
                                            </div>
                                            <div class="mt-1 text-[11px] font-medium">
                                                {{ o.items.map((it) => `${it.qty}x ${it.name}`).join(', ') }}
                                            </div>
                                            <div class="mt-1.5 flex items-center justify-between border-t pt-1.5 text-[10px]">
                                                <span
                                                    >Bruto {{ formatRupiah(o.subtotal_amount) }} · Komisi
                                                    {{ formatRupiah(o.commission_amount) }}</span
                                                >
                                                <strong class="text-primary">Net {{ formatRupiah(o.tenant_net_amount) }}</strong>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                <div v-if="tenantSettlement.length === 0" class="py-6 text-center text-xs text-muted-foreground">
                                    Belum ada transaksi F&amp;B terbayar.
                                </div>
                            </div>

                            <!-- Desktop Accordion Table -->
                            <div
                                class="table-scrollbar hidden max-h-[62vh] overflow-auto rounded-xl border border-slate-200/80 dark:border-border md:block"
                            >
                                <table class="w-full text-left text-xs">
                                    <thead class="sticky top-0 z-10 border-b bg-slate-50 dark:bg-slate-900">
                                        <tr class="text-[11px] uppercase text-muted-foreground">
                                            <th class="w-10 py-2.5 pl-3 pr-1">No</th>
                                            <th class="w-8 py-2.5 pr-2" />
                                            <th class="py-2.5 pr-3">Tenant / Usaha</th>
                                            <th class="py-2.5 pr-3">Booth</th>
                                            <th class="py-2.5 pr-3">Order</th>
                                            <th class="py-2.5 pr-3">Omzet Kotor</th>
                                            <th class="py-2.5 pr-3">Komisi Panitia</th>
                                            <th class="py-2.5 pl-2 pr-3 text-right">Hak Bersih Tenant</th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y">
                                        <template v-for="(row, rowIdx) in tenantSettlement" :key="row.tenant_id">
                                            <tr
                                                @click="expandedTenantId = expandedTenantId === row.tenant_id ? null : row.tenant_id"
                                                class="cursor-pointer transition hover:bg-muted/40"
                                            >
                                                <td class="py-3 pl-3 pr-1 font-mono text-[11px] tabular-nums text-muted-foreground">
                                                    {{ rowIdx + 1 }}
                                                </td>
                                                <td class="py-3 pr-2 text-muted-foreground">
                                                    <ChevronRight
                                                        :class="[
                                                            'h-4 w-4 transition-transform',
                                                            expandedTenantId === row.tenant_id ? 'rotate-90 text-primary' : '',
                                                        ]"
                                                    />
                                                </td>
                                                <td class="py-3 pr-3">
                                                    <div class="font-bold text-foreground">{{ row.tenant_name }}</div>
                                                    <div v-if="row.category" class="text-[10px] text-muted-foreground">{{ row.category }}</div>
                                                </td>
                                                <td class="py-3 pr-3">{{ row.booth_number }}</td>
                                                <td class="py-3 pr-3 font-bold tabular-nums">{{ row.total_orders }}</td>
                                                <td class="py-3 pr-3 font-semibold tabular-nums">{{ formatRupiah(row.gross) }}</td>
                                                <td class="py-3 pr-3 font-semibold tabular-nums text-emerald-600 dark:text-emerald-400">
                                                    {{ formatRupiah(row.commission) }}
                                                </td>
                                                <td class="py-3 pl-2 pr-3 text-right font-black tabular-nums text-primary">
                                                    {{ formatRupiah(row.net_payout) }}
                                                </td>
                                            </tr>
                                            <tr v-if="expandedTenantId === row.tenant_id" class="bg-muted/20">
                                                <td colspan="8" class="p-3.5">
                                                    <div class="rounded-xl border bg-background p-3">
                                                        <div class="mb-2 flex items-center justify-between text-[11px] font-black text-foreground">
                                                            <span>Detail Transaksi {{ row.tenant_name }} ({{ row.orders?.length ?? 0 }} Order)</span>
                                                            <span class="text-muted-foreground">Klik baris lagi untuk menutup</span>
                                                        </div>
                                                        <div class="table-scrollbar max-h-72 overflow-auto rounded-lg border">
                                                            <table class="w-full text-left text-[11px]">
                                                                <thead class="sticky top-0 z-10 border-b bg-slate-50 dark:bg-slate-900">
                                                                    <tr class="text-[10px] uppercase text-muted-foreground">
                                                                        <th class="w-10 py-2 pl-2.5 pr-2">No</th>
                                                                        <th class="py-2 pr-3">No. Order &amp; Waktu</th>
                                                                        <th class="py-2 pr-3">Pemesan &amp; Hub</th>
                                                                        <th class="py-2 pr-3">Rincian Item Menu</th>
                                                                        <th class="py-2 pr-3">Status</th>
                                                                        <th class="py-2 pr-3 text-right">Omzet</th>
                                                                        <th class="py-2 pr-3 text-right">Komisi</th>
                                                                        <th class="py-2 pl-2 pr-2.5 text-right">Hak Bersih</th>
                                                                    </tr>
                                                                </thead>
                                                                <tbody class="divide-y">
                                                                    <tr v-for="(o, oIdx) in row.orders || []" :key="`dsk-ord-${o.id}`">
                                                                        <td
                                                                            class="py-2 pl-2.5 pr-2 font-mono text-[10px] tabular-nums text-muted-foreground"
                                                                        >
                                                                            {{ oIdx + 1 }}
                                                                        </td>
                                                                        <td class="py-2 pr-3">
                                                                            <div class="font-mono font-bold">{{ o.order_number }}</div>
                                                                            <div class="text-[10px] text-muted-foreground">
                                                                                {{ o.paid_at || '-' }}
                                                                            </div>
                                                                        </td>
                                                                        <td class="py-2 pr-3">
                                                                            <div class="font-semibold">{{ o.buyer_name }}</div>
                                                                            <div class="text-[10px] text-muted-foreground">
                                                                                {{ o.hub_name
                                                                                }}<span v-if="o.runner_name"> · Runner: {{ o.runner_name }}</span>
                                                                            </div>
                                                                        </td>
                                                                        <td class="py-2 pr-3">
                                                                            <span v-for="(it, idx) in o.items" :key="idx">
                                                                                {{ idx > 0 ? ', ' : '' }}{{ it.qty }}× {{ it.name }}
                                                                            </span>
                                                                        </td>
                                                                        <td class="py-2 pr-3">
                                                                            <span class="rounded-full bg-muted px-2 py-0.5 text-[10px] font-bold">
                                                                                {{ o.status_label }}
                                                                            </span>
                                                                        </td>
                                                                        <td class="py-2 pr-3 text-right tabular-nums">
                                                                            {{ formatRupiah(o.subtotal_amount) }}
                                                                        </td>
                                                                        <td class="py-2 pr-3 text-right tabular-nums text-emerald-600">
                                                                            {{ formatRupiah(o.commission_amount) }}
                                                                        </td>
                                                                        <td class="py-2 pl-2 pr-2.5 text-right font-black tabular-nums text-primary">
                                                                            {{ formatRupiah(o.tenant_net_amount) }}
                                                                        </td>
                                                                    </tr>
                                                                </tbody>
                                                            </table>
                                                        </div>
                                                    </div>
                                                </td>
                                            </tr>
                                        </template>
                                        <tr v-if="tenantSettlement.length === 0">
                                            <td colspan="8" class="py-6 text-center text-muted-foreground">Belum ada transaksi F&amp;B terbayar.</td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </template>

                    <!-- SUB-TAB 1B: KEUANGAN RUNNER -->
                    <template v-else>
                        <div class="grid grid-cols-2 gap-3 lg:grid-cols-4">
                            <div class="shadow-xs rounded-2xl border bg-card p-4">
                                <div class="text-[11px] font-semibold text-muted-foreground">Total Jasa Runner Diselesaikan</div>
                                <div class="mt-1 text-lg font-black tabular-nums text-amber-600">
                                    {{ formatRupiah(runnerFinance?.summary.total_runner_earnings ?? 0) }}
                                </div>
                                <div class="mt-0.5 text-[10px] text-muted-foreground">
                                    Dari {{ runnerFinance?.summary.completed_batches ?? 0 }} batch sampai Hub
                                </div>
                            </div>
                            <div class="shadow-xs rounded-2xl border bg-card p-4">
                                <div class="text-[11px] font-semibold text-muted-foreground">Pengantaran Selesai / Tiba di Hub</div>
                                <div class="mt-1 text-lg font-black tabular-nums text-emerald-600">
                                    {{ runnerFinance?.summary.total_deliveries ?? 0 }} order
                                </div>
                                <div class="mt-0.5 text-[10px] text-muted-foreground">
                                    {{ runnerFinance?.summary.active_deliveries ?? 0 }} order sedang jalan
                                </div>
                            </div>
                            <div class="shadow-xs rounded-2xl border bg-card p-4">
                                <div class="text-[11px] font-semibold text-muted-foreground">Total Dana Runner Terbayar (Batch)</div>
                                <div class="mt-1 text-lg font-black tabular-nums">
                                    {{ formatRupiah(runnerFinance?.summary.paid_batch_runner_fee ?? 0) }}
                                </div>
                                <div class="mt-0.5 text-[10px] text-muted-foreground">Akumulasi biaya runner seluruh batch lunas</div>
                            </div>
                            <div class="shadow-xs rounded-2xl border bg-card p-4">
                                <div class="text-[11px] font-semibold text-muted-foreground">Tarif Runner Aktif Saat Ini</div>
                                <div class="mt-1 text-lg font-black tabular-nums text-primary">
                                    {{ formatRupiah(runnerFinance?.summary.fee_per_tx ?? 0) }}
                                </div>
                                <div class="mt-0.5 text-[10px] text-muted-foreground">Per transaksi / batch checkout</div>
                            </div>
                        </div>

                        <div class="shadow-2xs rounded-3xl border border-slate-200/80 bg-card p-4 dark:border-border sm:rounded-2xl sm:p-5">
                            <div class="mb-3">
                                <h2 class="text-sm font-black">Rekap &amp; Detail Jasa Pengantaran Per Runner</h2>
                                <p class="mt-0.5 text-[11px] text-muted-foreground">
                                    Klik baris nama runner untuk melihat rincian order, booth asal, hub tujuan, dan fee per batch yang telah diantar.
                                </p>
                            </div>

                            <!-- Mobile Accordion Cards -->
                            <div class="space-y-2.5 md:hidden">
                                <div
                                    v-for="r in runnerFinance?.by_runner || []"
                                    :key="`mob-run-${r.runner_id}`"
                                    class="overflow-hidden rounded-2xl border border-slate-200/80 bg-muted/15 text-xs dark:border-border"
                                >
                                    <button
                                        type="button"
                                        @click="expandedRunnerId = expandedRunnerId === r.runner_id ? null : r.runner_id"
                                        class="w-full cursor-pointer p-3.5 text-left transition hover:bg-muted/30"
                                    >
                                        <div class="flex items-center justify-between gap-2">
                                            <div class="flex min-w-0 items-center gap-2">
                                                <ChevronDown
                                                    :class="[
                                                        'h-4 w-4 shrink-0 text-muted-foreground transition-transform',
                                                        expandedRunnerId === r.runner_id ? 'rotate-180 text-primary' : '',
                                                    ]"
                                                />
                                                <div class="min-w-0">
                                                    <div class="truncate font-bold">{{ r.name }} ({{ r.code }})</div>
                                                    <div class="text-[10px] text-muted-foreground">{{ r.zone_note || 'Semua Area' }}</div>
                                                </div>
                                            </div>
                                            <span class="shrink-0 font-black tabular-nums text-amber-600">
                                                {{ formatRupiah(r.total_earnings) }}
                                            </span>
                                        </div>
                                        <div class="mt-2 flex items-center justify-between border-t pt-2 text-[10px] text-muted-foreground">
                                            <span>{{ r.deliveries_count }} order ({{ r.batches_count }} batch selesai)</span>
                                            <span>{{ r.active_count }} sedang diantar</span>
                                        </div>
                                    </button>
                                    <div v-if="expandedRunnerId === r.runner_id" class="space-y-2 border-t bg-background/80 p-3 text-[11px]">
                                        <div v-if="r.deliveries.length === 0" class="py-3 text-center text-muted-foreground">
                                            Belum ada pengantaran selesai oleh runner ini.
                                        </div>
                                        <div v-for="d in r.deliveries" :key="`mob-del-${d.id}`" class="rounded-xl border bg-card p-2.5">
                                            <div class="flex items-center justify-between gap-2">
                                                <span class="font-mono font-bold">{{ d.order_number }}</span>
                                                <span class="font-black text-amber-600">
                                                    {{ d.fee_counted > 0 ? formatRupiah(d.fee_counted) : 'Satu batch' }}
                                                </span>
                                            </div>
                                            <div class="mt-1 text-[10px] text-muted-foreground">
                                                {{ d.booth_number }} {{ d.tenant_name }} → {{ d.hub_name }} · {{ d.arrived_at || '-' }}
                                            </div>
                                            <div class="mt-1 text-[11px] font-medium">{{ d.items_summary }}</div>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- Desktop Accordion Table -->
                            <div
                                class="table-scrollbar hidden max-h-[62vh] overflow-auto rounded-xl border border-slate-200/80 dark:border-border md:block"
                            >
                                <table class="w-full text-left text-xs">
                                    <thead class="sticky top-0 z-10 border-b bg-slate-50 dark:bg-slate-900">
                                        <tr class="text-[11px] uppercase text-muted-foreground">
                                            <th class="w-10 py-2.5 pl-3 pr-1">No</th>
                                            <th class="w-8 py-2.5 pr-2" />
                                            <th class="py-2.5 pr-3">Runner</th>
                                            <th class="py-2.5 pr-3">Area / Status</th>
                                            <th class="py-2.5 pr-3">Order Selesai</th>
                                            <th class="py-2.5 pr-3">Batch Unik</th>
                                            <th class="py-2.5 pr-3">Sedang Jalan</th>
                                            <th class="py-2.5 pl-2 pr-3 text-right">Total Jasa Runner</th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y">
                                        <template v-for="(r, rIdx) in runnerFinance?.by_runner || []" :key="r.runner_id">
                                            <tr
                                                @click="expandedRunnerId = expandedRunnerId === r.runner_id ? null : r.runner_id"
                                                class="cursor-pointer transition hover:bg-muted/40"
                                            >
                                                <td class="py-3 pl-3 pr-1 font-mono text-[11px] tabular-nums text-muted-foreground">
                                                    {{ rIdx + 1 }}
                                                </td>
                                                <td class="py-3 pr-2 text-muted-foreground">
                                                    <ChevronRight
                                                        :class="[
                                                            'h-4 w-4 transition-transform',
                                                            expandedRunnerId === r.runner_id ? 'rotate-90 text-primary' : '',
                                                        ]"
                                                    />
                                                </td>
                                                <td class="py-3 pr-3">
                                                    <div class="font-bold text-foreground">{{ r.name }}</div>
                                                    <div class="font-mono text-[10px] text-muted-foreground">{{ r.code }} · {{ r.phone || '-' }}</div>
                                                </td>
                                                <td class="py-3 pr-3">
                                                    <div>{{ r.zone_note || 'Semua Area' }}</div>
                                                    <span class="text-[10px] font-bold uppercase text-muted-foreground">{{
                                                        r.availability_status
                                                    }}</span>
                                                </td>
                                                <td class="py-3 pr-3 font-bold tabular-nums">{{ r.deliveries_count }}</td>
                                                <td class="py-3 pr-3 tabular-nums">{{ r.batches_count }}</td>
                                                <td class="py-3 pr-3 tabular-nums">{{ r.active_count }}</td>
                                                <td class="py-3 pl-2 pr-3 text-right font-black tabular-nums text-amber-600">
                                                    {{ formatRupiah(r.total_earnings) }}
                                                </td>
                                            </tr>
                                            <tr v-if="expandedRunnerId === r.runner_id" class="bg-muted/20">
                                                <td colspan="8" class="p-3.5">
                                                    <div class="rounded-xl border bg-background p-3">
                                                        <div class="mb-2 flex items-center justify-between text-[11px] font-black">
                                                            <span>Detail Pengantaran {{ r.name }} ({{ r.deliveries.length }} Order)</span>
                                                            <span class="text-muted-foreground">Fee dihitung 1× per Batch Pengiriman</span>
                                                        </div>
                                                        <div
                                                            v-if="r.deliveries.length === 0"
                                                            class="py-4 text-center text-[11px] text-muted-foreground"
                                                        >
                                                            Belum ada pengantaran yang tiba di Hub oleh runner ini.
                                                        </div>
                                                        <div v-else class="table-scrollbar max-h-72 overflow-auto rounded-lg border">
                                                            <table class="w-full text-left text-[11px]">
                                                                <thead class="sticky top-0 z-10 border-b bg-slate-50 dark:bg-slate-900">
                                                                    <tr class="text-[10px] uppercase text-muted-foreground">
                                                                        <th class="w-10 py-2 pl-2.5 pr-2">No</th>
                                                                        <th class="py-2 pr-3">No. Order &amp; Batch</th>
                                                                        <th class="py-2 pr-3">Rute (Booth → Hub)</th>
                                                                        <th class="py-2 pr-3">Pembeli &amp; Menu</th>
                                                                        <th class="py-2 pr-3">Waktu Tiba</th>
                                                                        <th class="py-2 pl-2 pr-2.5 text-right">Jasa Runner</th>
                                                                    </tr>
                                                                </thead>
                                                                <tbody class="divide-y">
                                                                    <tr v-for="(d, dIdx) in r.deliveries" :key="`dsk-del-${d.id}`">
                                                                        <td
                                                                            class="py-2 pl-2.5 pr-2 font-mono text-[10px] tabular-nums text-muted-foreground"
                                                                        >
                                                                            {{ dIdx + 1 }}
                                                                        </td>
                                                                        <td class="py-2 pr-3">
                                                                            <div class="font-mono font-bold">{{ d.order_number }}</div>
                                                                            <div class="font-mono text-[10px] text-muted-foreground">
                                                                                {{ d.batch_number }}
                                                                            </div>
                                                                        </td>
                                                                        <td class="py-2 pr-3">
                                                                            <div class="font-semibold">{{ d.booth_number }} {{ d.tenant_name }}</div>
                                                                            <div class="text-[10px] text-muted-foreground">→ {{ d.hub_name }}</div>
                                                                        </td>
                                                                        <td class="py-2 pr-3">
                                                                            <div class="font-semibold">{{ d.buyer_name }}</div>
                                                                            <div class="text-[10px] text-muted-foreground">{{ d.items_summary }}</div>
                                                                        </td>
                                                                        <td class="py-2 pr-3 text-muted-foreground">{{ d.arrived_at || '-' }}</td>
                                                                        <td
                                                                            class="py-2 pl-2 pr-2.5 text-right font-black tabular-nums text-amber-600"
                                                                        >
                                                                            {{ d.fee_counted > 0 ? formatRupiah(d.fee_counted) : 'Gabung 1 Batch' }}
                                                                        </td>
                                                                    </tr>
                                                                </tbody>
                                                            </table>
                                                        </div>
                                                    </div>
                                                </td>
                                            </tr>
                                        </template>
                                        <tr v-if="(runnerFinance?.by_runner.length ?? 0) === 0">
                                            <td colspan="8" class="py-6 text-center text-muted-foreground">Belum ada runner terdaftar.</td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </template>
                </template>

                <!-- TAB 2: KEUANGAN TICKETING -->
                <template v-else>
                    <div class="grid grid-cols-2 gap-3 lg:grid-cols-5">
                        <div class="shadow-xs rounded-2xl border bg-card p-4">
                            <div class="text-[11px] font-semibold text-muted-foreground">Total Pemasukan Tiket</div>
                            <div class="mt-1 text-lg font-black tabular-nums text-primary">
                                {{ formatRupiah(ticketFinance?.summary.total_revenue ?? 0) }}
                            </div>
                            <div class="mt-0.5 text-[10px] text-muted-foreground">Penjualan baru + seluruh upgrade kelas</div>
                        </div>
                        <div class="shadow-xs rounded-2xl border bg-card p-4">
                            <div class="text-[11px] font-semibold text-muted-foreground">Penjualan Order Baru</div>
                            <div class="mt-1 text-lg font-black tabular-nums">
                                {{ formatRupiah(ticketFinance?.summary.ticket_gross ?? 0) }}
                            </div>
                            <div class="mt-0.5 text-[10px] text-muted-foreground">
                                {{ ticketFinance?.summary.paid_orders_count ?? 0 }} transaksi lunas
                            </div>
                        </div>
                        <div class="shadow-xs rounded-2xl border bg-card p-4">
                            <div class="text-[11px] font-semibold text-muted-foreground">Pemasukan Upgrade Kelas</div>
                            <div class="mt-1 text-lg font-black tabular-nums text-emerald-600">
                                {{ formatRupiah(ticketFinance?.summary.upgrade_gross ?? 0) }}
                            </div>
                            <div class="mt-0.5 text-[10px] text-muted-foreground">
                                {{ ticketFinance?.summary.upgrades_count ?? 0 }} tiket di-upgrade
                            </div>
                        </div>
                        <div class="shadow-xs rounded-2xl border bg-card p-4">
                            <div class="text-[11px] font-semibold text-muted-foreground">Donasi Kursi VVIP</div>
                            <div class="mt-1 text-lg font-black tabular-nums text-amber-600">
                                {{ formatRupiah(ticketFinance?.summary.vvip_donation_total ?? 0) }}
                            </div>
                            <div class="mt-0.5 text-[10px] text-muted-foreground">
                                {{ ticketFinance?.summary.free_kk_tickets_count ?? 0 }} gratis KK ·
                                {{ ticketFinance?.summary.paid_tickets_count ?? 0 }} berbayar
                            </div>
                        </div>
                        <div class="shadow-xs col-span-2 rounded-2xl border bg-card p-4 lg:col-span-1">
                            <div class="text-[11px] font-semibold text-muted-foreground">Biaya Transaksi QRIS Tiket</div>
                            <div class="mt-1 text-lg font-black tabular-nums">
                                {{ formatRupiah(ticketFinance?.summary.qris_fee_total ?? 0) }}
                            </div>
                            <div class="mt-0.5 text-[10px] text-muted-foreground">
                                {{ ticketFinance?.summary.checked_in_count ?? 0 }} / {{ ticketFinance?.summary.active_tickets_count ?? 0 }} sudah
                                check-in
                            </div>
                        </div>
                    </div>

                    <!-- Rekap Per Kelas Tiket dengan Accordion Detail -->
                    <div class="shadow-2xs rounded-3xl border border-slate-200/80 bg-card p-4 dark:border-border sm:rounded-2xl sm:p-5">
                        <div class="mb-3">
                            <h2 class="text-sm font-black">Rekap &amp; Rincian Keuangan Per Kelas Tiket</h2>
                            <p class="mt-0.5 text-[11px] text-muted-foreground">
                                Klik baris kelas tiket untuk melihat detail transaksi pembelian awal dan upgrade yang masuk ke kelas tersebut.
                            </p>
                        </div>

                        <!-- Mobile Cards -->
                        <div class="space-y-2.5 md:hidden">
                            <div
                                v-for="tr in ticketFinance?.by_tier || []"
                                :key="`mob-tf-${tr.tier_id}`"
                                class="overflow-hidden rounded-2xl border border-slate-200/80 bg-muted/15 text-xs dark:border-border"
                            >
                                <button
                                    type="button"
                                    @click="expandedTierId = expandedTierId === tr.tier_id ? null : tr.tier_id"
                                    class="w-full cursor-pointer p-3.5 text-left transition hover:bg-muted/30"
                                >
                                    <div class="flex items-center justify-between gap-2">
                                        <div class="flex items-center gap-2">
                                            <ChevronDown
                                                :class="[
                                                    'h-4 w-4 shrink-0 text-muted-foreground transition-transform',
                                                    expandedTierId === tr.tier_id ? 'rotate-180 text-primary' : '',
                                                ]"
                                            />
                                            <div>
                                                <div class="font-black">{{ tr.name }}</div>
                                                <div class="text-[10px] text-muted-foreground">
                                                    Terisi {{ tr.sold_count }} / {{ tr.quota }} · Sisa {{ tr.available_quota }}
                                                    <span v-if="tr.reserved_count > 0"> ({{ tr.reserved_count }} ditahan)</span>
                                                </div>
                                            </div>
                                        </div>
                                        <span class="font-black tabular-nums text-primary">{{ formatRupiah(tr.total_revenue) }}</span>
                                    </div>
                                    <div class="mt-2 grid grid-cols-3 gap-2 border-t pt-2 text-[10px]">
                                        <div>
                                            <span class="block text-muted-foreground">Order Awal</span>
                                            <strong class="tabular-nums">{{ formatRupiah(tr.initial_revenue) }}</strong>
                                        </div>
                                        <div>
                                            <span class="block text-muted-foreground">Upgrade Masuk</span>
                                            <strong class="tabular-nums text-emerald-600">{{ formatRupiah(tr.upgrade_in_revenue) }}</strong>
                                        </div>
                                        <div class="text-right">
                                            <span class="block text-muted-foreground">Gratis KK / Check-in</span>
                                            <strong>{{ tr.free_kk_count }} / {{ tr.checked_in_count }}</strong>
                                        </div>
                                    </div>
                                </button>
                                <div v-if="expandedTierId === tr.tier_id" class="space-y-2 border-t bg-background/80 p-3 text-[11px]">
                                    <div v-if="tr.transactions.length === 0" class="py-3 text-center text-muted-foreground">
                                        Belum ada transaksi berbayar di kelas ini.
                                    </div>
                                    <div v-for="tx in tr.transactions" :key="`mob-tx-${tx.id}`" class="rounded-xl border bg-card p-2.5">
                                        <div class="flex items-center justify-between gap-2">
                                            <span class="font-mono font-bold">{{ tx.ref_number }}</span>
                                            <strong class="text-primary">{{ formatRupiah(tx.amount) }}</strong>
                                        </div>
                                        <div class="mt-0.5 text-[10px] text-muted-foreground">
                                            {{ tx.type }} · {{ tx.buyer_name }} · {{ tx.qty }} tiket
                                            <span v-if="tx.seat_codes"> ({{ tx.seat_codes }})</span>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Desktop Table -->
                        <div
                            class="table-scrollbar hidden max-h-[62vh] overflow-auto rounded-xl border border-slate-200/80 dark:border-border md:block"
                        >
                            <table class="w-full text-left text-xs">
                                <thead class="sticky top-0 z-10 border-b bg-slate-50 dark:bg-slate-900">
                                    <tr class="text-[11px] uppercase text-muted-foreground">
                                        <th class="w-10 py-2.5 pl-3 pr-1">No</th>
                                        <th class="w-8 py-2.5 pr-2" />
                                        <th class="py-2.5 pr-3">Kelas Tiket</th>
                                        <th class="py-2.5 pr-3">Kuota / Terisi / Ditahan</th>
                                        <th class="py-2.5 pr-3">Gratis KK</th>
                                        <th class="py-2.5 pr-3 text-right">Order Awal</th>
                                        <th class="py-2.5 pr-3 text-right">Upgrade Masuk</th>
                                        <th class="py-2.5 pl-2 pr-3 text-right">Total Pemasukan</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y">
                                    <template v-for="(tr, trIdx) in ticketFinance?.by_tier || []" :key="tr.tier_id">
                                        <tr
                                            @click="expandedTierId = expandedTierId === tr.tier_id ? null : tr.tier_id"
                                            class="cursor-pointer transition hover:bg-muted/40"
                                        >
                                            <td class="py-3 pl-3 pr-1 font-mono text-[11px] tabular-nums text-muted-foreground">{{ trIdx + 1 }}</td>
                                            <td class="py-3 pr-2 text-muted-foreground">
                                                <ChevronRight
                                                    :class="[
                                                        'h-4 w-4 transition-transform',
                                                        expandedTierId === tr.tier_id ? 'rotate-90 text-primary' : '',
                                                    ]"
                                                />
                                            </td>
                                            <td class="py-3 pr-3 font-bold">
                                                <div>{{ tr.name }}</div>
                                                <div class="font-mono text-[10px] text-muted-foreground">{{ tr.code }}</div>
                                            </td>
                                            <td class="py-3 pr-3 tabular-nums">
                                                <span class="font-bold">{{ tr.sold_count }}</span> / {{ tr.quota }}
                                                <span class="text-muted-foreground">(Sisa {{ tr.available_quota }})</span>
                                                <span
                                                    v-if="tr.reserved_count > 0"
                                                    class="ml-1 rounded bg-amber-500/15 px-1.5 py-0.5 text-[10px] font-bold text-amber-700"
                                                >
                                                    {{ tr.reserved_count }} hold
                                                </span>
                                            </td>
                                            <td class="py-3 pr-3 tabular-nums">{{ tr.free_kk_count }} tiket</td>
                                            <td class="py-3 pr-3 text-right tabular-nums">{{ formatRupiah(tr.initial_revenue) }}</td>
                                            <td class="py-3 pr-3 text-right tabular-nums text-emerald-600">
                                                {{ formatRupiah(tr.upgrade_in_revenue) }}
                                                <span v-if="tr.upgrade_in_count > 0" class="text-[10px] text-muted-foreground">
                                                    ({{ tr.upgrade_in_count }}×)
                                                </span>
                                            </td>
                                            <td class="py-3 pl-2 pr-3 text-right font-black tabular-nums text-primary">
                                                {{ formatRupiah(tr.total_revenue) }}
                                            </td>
                                        </tr>
                                        <tr v-if="expandedTierId === tr.tier_id" class="bg-muted/20">
                                            <td colspan="8" class="p-3.5">
                                                <div class="rounded-xl border bg-background p-3">
                                                    <div class="mb-2 flex items-center justify-between text-[11px] font-black">
                                                        <span>Detail Transaksi {{ tr.name }} ({{ tr.transactions.length }} Catatan)</span>
                                                        <span class="text-muted-foreground">Klik baris lagi untuk menutup</span>
                                                    </div>
                                                    <div
                                                        v-if="tr.transactions.length === 0"
                                                        class="py-4 text-center text-[11px] text-muted-foreground"
                                                    >
                                                        Belum ada transaksi lunas pada kelas ini.
                                                    </div>
                                                    <div v-else class="table-scrollbar max-h-72 overflow-auto rounded-lg border">
                                                        <table class="w-full text-left text-[11px]">
                                                            <thead class="sticky top-0 z-10 border-b bg-slate-50 dark:bg-slate-900">
                                                                <tr class="text-[10px] uppercase text-muted-foreground">
                                                                    <th class="w-10 py-2 pl-2.5 pr-2">No</th>
                                                                    <th class="py-2 pr-3">No. Ref &amp; Waktu</th>
                                                                    <th class="py-2 pr-3">Jenis Transaksi</th>
                                                                    <th class="py-2 pr-3">Pembeli / Wali</th>
                                                                    <th class="py-2 pr-3">Qty / Kursi</th>
                                                                    <th class="py-2 pr-3 text-right">Biaya QRIS</th>
                                                                    <th class="py-2 pl-2 pr-2.5 text-right">Nominal Tiket</th>
                                                                </tr>
                                                            </thead>
                                                            <tbody class="divide-y">
                                                                <tr v-for="(tx, txIdx) in tr.transactions" :key="`dsk-tx-${tx.id}`">
                                                                    <td
                                                                        class="py-2 pl-2.5 pr-2 font-mono text-[10px] tabular-nums text-muted-foreground"
                                                                    >
                                                                        {{ txIdx + 1 }}
                                                                    </td>
                                                                    <td class="py-2 pr-3">
                                                                        <div class="font-mono font-bold">{{ tx.ref_number }}</div>
                                                                        <div class="text-[10px] text-muted-foreground">{{ tx.paid_at || '-' }}</div>
                                                                    </td>
                                                                    <td class="py-2 pr-3 font-semibold">{{ tx.type }}</td>
                                                                    <td class="py-2 pr-3">{{ tx.buyer_name }}</td>
                                                                    <td class="py-2 pr-3">
                                                                        {{ tx.qty }} tiket<span v-if="tx.seat_codes"> ({{ tx.seat_codes }})</span>
                                                                    </td>
                                                                    <td class="py-2 pr-3 text-right tabular-nums text-muted-foreground">
                                                                        {{ formatRupiah(tx.qris_fee_amount) }}
                                                                    </td>
                                                                    <td class="py-2 pl-2 pr-2.5 text-right font-black tabular-nums text-primary">
                                                                        {{ formatRupiah(tx.amount) }}
                                                                    </td>
                                                                </tr>
                                                            </tbody>
                                                        </table>
                                                    </div>
                                                </div>
                                            </td>
                                        </tr>
                                    </template>
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <!-- Ringkasan Upgrade Kelas -->
                    <div
                        v-if="(ticketFinance?.upgrades_by_path.length ?? 0) > 0"
                        class="shadow-2xs rounded-3xl border border-slate-200/80 bg-card p-4 dark:border-border sm:rounded-2xl sm:p-5"
                    >
                        <h2 class="mb-3 text-sm font-black">Rincian Pemasukan Upgrade Kelas Tiket</h2>
                        <div class="table-scrollbar max-h-[62vh] overflow-auto rounded-xl border border-slate-200/80 dark:border-border">
                            <table class="w-full text-left text-xs">
                                <thead class="sticky top-0 z-10 border-b bg-slate-50 dark:bg-slate-900">
                                    <tr class="text-[11px] uppercase text-muted-foreground">
                                        <th class="w-12 py-2.5 pl-3 pr-2">No</th>
                                        <th class="py-2.5 pr-3">Jalur Upgrade</th>
                                        <th class="py-2.5 pr-3">Jumlah</th>
                                        <th class="py-2.5 pr-3 text-right">Selisih Harga</th>
                                        <th class="py-2.5 pr-3 text-right">Biaya Upgrade</th>
                                        <th class="py-2.5 pr-3 text-right">Donasi Tambahan</th>
                                        <th class="py-2.5 pl-2 pr-3 text-right">Total Pemasukan Upgrade</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y">
                                    <tr v-for="(up, upIdx) in ticketFinance?.upgrades_by_path || []" :key="up.path" class="hover:bg-muted/25">
                                        <td class="py-2.5 pl-3 pr-2 font-mono text-[11px] tabular-nums text-muted-foreground">{{ upIdx + 1 }}</td>
                                        <td class="py-2.5 pr-3 font-bold">{{ up.path }}</td>
                                        <td class="py-2.5 pr-3 tabular-nums">{{ up.count }}×</td>
                                        <td class="py-2.5 pr-3 text-right tabular-nums">{{ formatRupiah(up.base_diff_total) }}</td>
                                        <td class="py-2.5 pr-3 text-right tabular-nums">{{ formatRupiah(up.upgrade_fee_total) }}</td>
                                        <td class="py-2.5 pr-3 text-right tabular-nums text-amber-600">
                                            {{ formatRupiah(up.extra_donation_total) }}
                                        </td>
                                        <td class="py-2.5 pl-2 pr-3 text-right font-black tabular-nums text-emerald-600">
                                            {{ formatRupiah(up.total_amount) }}
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </template>
            </div>

            <!-- SECTION 10: MANAJEMEN USER & OPERATOR -->
            <div v-else-if="activeSection === 'users'" class="space-y-5">
                <!-- Sub-Tabs khusus Super Admin: Akun Pengguna vs Pengaturan Akun Demo -->
                <div
                    v-if="currentUserRole === 'super_admin' && loginDemoSettings"
                    class="shadow-2xs flex flex-wrap items-center gap-2 rounded-2xl border border-slate-200/80 bg-card p-2 dark:border-border"
                >
                    <button
                        type="button"
                        @click="usersTab = 'accounts'"
                        :class="[
                            'inline-flex cursor-pointer items-center gap-2 rounded-xl px-4 py-2 text-xs font-extrabold transition',
                            usersTab === 'accounts'
                                ? 'bg-primary text-primary-foreground shadow-sm'
                                : 'text-muted-foreground hover:bg-muted/60 hover:text-foreground',
                        ]"
                    >
                        <UserCog class="h-3.5 w-3.5" />
                        <span>Daftar &amp; Tambah Akun</span>
                        <span
                            :class="[
                                'rounded-full px-2 py-0.5 text-[10px] font-black',
                                usersTab === 'accounts' ? 'bg-white/20 text-white' : 'bg-muted text-foreground',
                            ]"
                        >
                            {{ (users ?? []).length }}
                        </span>
                    </button>

                    <button
                        type="button"
                        @click="usersTab = 'demo'"
                        :class="[
                            'inline-flex cursor-pointer items-center gap-2 rounded-xl px-4 py-2 text-xs font-extrabold transition',
                            usersTab === 'demo'
                                ? 'bg-amber-600 text-white shadow-sm'
                                : 'text-muted-foreground hover:bg-muted/60 hover:text-foreground',
                        ]"
                    >
                        <KeyRound class="h-3.5 w-3.5" />
                        <span>Pengaturan Akun Demo</span>
                        <span
                            :class="[
                                'rounded-full px-2 py-0.5 text-[10px] font-black',
                                usersTab === 'demo'
                                    ? 'bg-white/20 text-white'
                                    : loginDemoForm.enabled
                                      ? 'bg-emerald-500/15 text-emerald-700 dark:text-emerald-300'
                                      : 'bg-muted text-muted-foreground',
                            ]"
                        >
                            {{ loginDemoForm.enabled ? 'Aktif' : 'Nonaktif' }}
                        </span>
                    </button>
                </div>

                <!-- Tab 2 (Super Admin Only): Pengaturan Akun Demo -->
                <form
                    v-if="currentUserRole === 'super_admin' && loginDemoSettings && usersTab === 'demo'"
                    @submit.prevent="saveLoginDemoSettings"
                    class="shadow-xs space-y-4 rounded-2xl border border-amber-500/35 bg-amber-500/[0.04] p-4 sm:p-5"
                >
                    <div class="flex flex-col justify-between gap-3 sm:flex-row sm:items-center">
                        <div>
                            <div class="flex flex-wrap items-center gap-2">
                                <h2 class="flex items-center gap-2 text-sm font-black">
                                    <KeyRound class="h-4 w-4 text-amber-600" /> Pengaturan Akun Demo di Halaman Login
                                </h2>
                                <span
                                    :class="[
                                        'rounded-full px-2.5 py-0.5 text-[10px] font-extrabold',
                                        loginDemoForm.enabled
                                            ? 'bg-emerald-500/15 text-emerald-700 dark:text-emerald-300'
                                            : 'bg-slate-200 text-slate-700 dark:bg-slate-800 dark:text-slate-300',
                                    ]"
                                >
                                    {{ loginDemoForm.enabled ? 'AKTIF DI LOGIN' : 'DISEMBUNYIKAN' }}
                                </span>
                            </div>
                            <p class="mt-0.5 text-[11px] text-muted-foreground">
                                Khusus <strong>Super Admin</strong>: tentukan apakah daftar akun demo tampil di halaman login (Pengunjung/Wali Murid,
                                Tenant, Runner, Resepsionis/Gate, Hub, Admin Panitia). Akun <strong>Super Admin dikecualikan otomatis</strong> demi
                                keamanan.
                            </p>
                        </div>

                        <label
                            class="flex shrink-0 cursor-pointer items-center gap-2 rounded-xl border bg-background px-3.5 py-2 text-xs font-extrabold"
                        >
                            <input v-model="loginDemoForm.enabled" type="checkbox" class="h-4 w-4 rounded" />
                            <span>{{ loginDemoForm.enabled ? 'Tampilkan Akun Demo' : 'Sembunyikan Semua Demo' }}</span>
                        </label>
                    </div>

                    <div v-if="loginDemoForm.enabled" class="space-y-4 border-t border-amber-500/20 pt-4">
                        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                            <div>
                                <label class="mb-1 block text-[11px] font-bold">Mode Pemilihan Akun Demo</label>
                                <FloatingSelect
                                    v-model="loginDemoForm.selection_mode"
                                    compact
                                    theme="admin"
                                    :options="[
                                        { value: 'auto', label: 'Otomatis (Semua Peran Non-SuperAdmin)' },
                                        { value: 'custom', label: 'Pilih Akun User Secara Manual' },
                                    ]"
                                />
                            </div>

                            <div>
                                <label class="mb-1 block text-[11px] font-bold">Catatan / Autofill Sandi Demo</label>
                                <input
                                    v-model="loginDemoForm.demo_password_hint"
                                    type="text"
                                    placeholder="Kosongkan jika manual / mis: password"
                                    class="w-full rounded-xl border bg-background px-3 py-2 font-mono text-xs"
                                />
                            </div>
                        </div>

                        <!-- Manual User Picker grouped by role (excluding Super Admin) -->
                        <div v-if="loginDemoForm.selection_mode === 'custom'" class="space-y-3 rounded-2xl border bg-card p-3.5 sm:p-4">
                            <div class="flex flex-col justify-between gap-2.5 sm:flex-row sm:items-center">
                                <span class="text-xs font-extrabold">
                                    Pilih User yang Dijadikan Demo ({{ loginDemoForm.demo_user_ids.length }} dipilih · Super Admin terkecualikan)
                                </span>
                                <div class="flex flex-wrap items-center gap-1.5">
                                    <button
                                        type="button"
                                        @click="selectAllDemoUsers"
                                        class="cursor-pointer rounded-lg border bg-background px-2.5 py-1 text-[11px] font-bold hover:bg-muted"
                                    >
                                        Pilih Semua
                                    </button>
                                    <button
                                        type="button"
                                        @click="clearAllDemoUsers"
                                        class="cursor-pointer rounded-lg border bg-background px-2.5 py-1 text-[11px] font-bold text-rose-600 hover:bg-rose-50"
                                    >
                                        Kosongkan
                                    </button>
                                </div>
                            </div>

                            <!-- Search Nama / Email / HP / Keluarga -->
                            <div class="relative">
                                <Search class="pointer-events-none absolute left-3 top-2.5 h-3.5 w-3.5 text-muted-foreground" />
                                <input
                                    v-model="demoUserSearch"
                                    type="text"
                                    placeholder="Cari nama user, email, no. WA, atau nama keluarga..."
                                    class="h-9 w-full rounded-xl border bg-background pl-8 pr-8 text-xs font-medium"
                                />
                                <button
                                    v-if="demoUserSearch"
                                    type="button"
                                    @click="demoUserSearch = ''"
                                    aria-label="Hapus pencarian"
                                    class="absolute right-2.5 top-2 flex h-5 w-5 cursor-pointer items-center justify-center rounded-full text-muted-foreground hover:bg-muted hover:text-foreground"
                                >
                                    <X class="h-3.5 w-3.5" />
                                </button>
                            </div>

                            <div
                                v-if="demoEligibleUsersByRole.length === 0"
                                class="rounded-xl border border-dashed py-8 text-center text-xs text-muted-foreground"
                            >
                                Tidak ada akun aktif yang cocok dengan pencarian "{{ demoUserSearch }}".
                            </div>

                            <div v-else class="grid grid-cols-1 gap-3 md:grid-cols-2 lg:grid-cols-3">
                                <div
                                    v-for="group in demoEligibleUsersByRole"
                                    :key="group.role"
                                    class="flex flex-col space-y-2 rounded-xl border bg-muted/20 p-3"
                                >
                                    <div class="flex items-center justify-between gap-2">
                                        <span :class="['rounded-full px-2.5 py-0.5 text-[10px] font-extrabold', group.badgeClass]">
                                            {{ group.title }}
                                        </span>
                                        <span class="text-[10px] font-bold text-muted-foreground">
                                            {{ demoUserSearch.trim() ? `${group.users.length} / ${group.totalCount}` : group.totalCount }} akun
                                        </span>
                                    </div>
                                    <div
                                        class="max-h-56 space-y-1.5 overflow-y-auto overscroll-contain rounded-xl border border-border/50 bg-background/50 p-1.5"
                                    >
                                        <label
                                            v-for="u in group.users"
                                            :key="`demo-pick-${u.id}`"
                                            class="flex cursor-pointer items-start gap-2 rounded-lg border bg-background p-2 text-xs transition hover:border-primary/40"
                                        >
                                            <input
                                                type="checkbox"
                                                :checked="loginDemoForm.demo_user_ids.includes(u.id)"
                                                @change="toggleDemoUser(u.id)"
                                                class="mt-0.5 h-3.5 w-3.5 shrink-0 rounded"
                                            />
                                            <div class="min-w-0 flex-1">
                                                <div class="truncate font-bold text-foreground">{{ u.name }}</div>
                                                <div class="truncate font-mono text-[10px] text-muted-foreground">
                                                    {{ u.phone || u.email }}
                                                </div>
                                                <div
                                                    v-if="u.linked_family_label"
                                                    class="mt-0.5 truncate text-[10px] font-bold text-emerald-700 dark:text-emerald-300"
                                                >
                                                    {{ u.linked_family_label }}
                                                </div>
                                            </div>
                                        </label>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="flex justify-end">
                        <button
                            type="submit"
                            :disabled="loginDemoForm.processing"
                            class="inline-flex cursor-pointer items-center gap-1.5 rounded-xl bg-amber-600 px-4 py-2 text-xs font-black text-white shadow-sm transition hover:bg-amber-500 active:scale-95 disabled:opacity-60"
                        >
                            <Loader2 v-if="loginDemoForm.processing" class="h-3.5 w-3.5 animate-spin" />
                            <Save v-else class="h-3.5 w-3.5" />
                            <span>{{ loginDemoForm.processing ? 'Menyimpan...' : 'Simpan Pengaturan Akun Demo' }}</span>
                        </button>
                    </div>
                </form>

                <!-- Tab 1: Tambah Akun & Daftar Akun Pengguna -->
                <template v-if="usersTab === 'accounts' || currentUserRole !== 'super_admin' || !loginDemoSettings">
                    <form @submit.prevent="submitCreateUser" class="shadow-xs space-y-3 rounded-2xl border bg-card p-4 sm:p-5">
                        <h2 class="flex items-center gap-2 text-sm font-black">
                            <UserCog class="h-4 w-4 text-primary" /> Tambah Akun User / Petugas Baru
                        </h2>
                        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-6">
                            <div>
                                <label class="mb-1 block text-[11px] font-bold">Nama Lengkap</label>
                                <input
                                    v-model="userCreateForm.name"
                                    type="text"
                                    required
                                    placeholder="Nama petugas / admin"
                                    class="w-full rounded-xl border bg-background px-3 py-2 text-xs"
                                />
                            </div>
                            <div>
                                <label class="mb-1 block text-[11px] font-bold">Email Login</label>
                                <input
                                    v-model="userCreateForm.email"
                                    type="email"
                                    required
                                    placeholder="petugas@galaksi.sch.id"
                                    class="w-full rounded-xl border bg-background px-3 py-2 text-xs"
                                />
                            </div>
                            <div>
                                <label class="mb-1 block text-[11px] font-bold">No. HP / WA</label>
                                <input
                                    v-model="userCreateForm.phone"
                                    type="text"
                                    placeholder="0812xxxxxxxx"
                                    class="w-full rounded-xl border bg-background px-3 py-2 text-xs"
                                />
                            </div>
                            <div>
                                <label class="mb-1 block text-[11px] font-bold">Role / Hak Akses</label>
                                <FloatingSelect v-model="userCreateForm.role" compact theme="admin" :options="availableRoleOptions" />
                            </div>
                            <div>
                                <label class="mb-1 block text-[11px] font-bold">Password Awal</label>
                                <input
                                    v-model="userCreateForm.password"
                                    type="text"
                                    required
                                    minlength="6"
                                    placeholder="Minimal 6 karakter"
                                    class="w-full rounded-xl border bg-background px-3 py-2 font-mono text-xs"
                                />
                            </div>
                            <div class="flex items-end">
                                <button
                                    type="submit"
                                    :disabled="userCreateForm.processing"
                                    class="inline-flex h-9 w-full cursor-pointer items-center justify-center gap-1.5 rounded-xl bg-primary px-4 text-xs font-black text-primary-foreground disabled:opacity-50"
                                >
                                    <Plus class="h-3.5 w-3.5" />
                                    <span>Buat Akun</span>
                                </button>
                            </div>
                        </div>
                        <div v-if="Object.keys(userCreateForm.errors).length > 0" class="space-y-0.5 text-xs font-bold text-rose-600">
                            <div v-for="(err, k) in userCreateForm.errors" :key="k">{{ err }}</div>
                        </div>
                    </form>

                    <div class="shadow-2xs rounded-3xl border border-slate-200/80 bg-card p-4 dark:border-border sm:rounded-2xl sm:p-5">
                        <div class="mb-4 flex flex-col justify-between gap-3 lg:flex-row lg:items-center">
                            <div>
                                <h2 class="text-sm font-black">Daftar Akun Pengguna ({{ filteredUsers.length }} / {{ (users ?? []).length }})</h2>
                                <p class="mt-0.5 text-[11px] text-muted-foreground">
                                    Filter berdasarkan peran (termasuk pemisahan <strong>Wali Murid SAANS</strong> &amp;
                                    <strong>Pengunjung Umum</strong>).
                                </p>
                            </div>
                            <div class="flex w-full flex-col gap-2 sm:flex-row sm:items-center lg:w-auto">
                                <div class="w-full sm:w-60">
                                    <FloatingSelect v-model="userRoleFilter" compact theme="admin" :options="userRoleFilterOptions" />
                                </div>
                                <div class="relative w-full sm:w-64">
                                    <Search class="pointer-events-none absolute left-3 top-2.5 h-3.5 w-3.5 text-muted-foreground" />
                                    <input
                                        v-model="userSearch"
                                        type="text"
                                        placeholder="Cari nama, email, HP, keluarga..."
                                        class="h-9 w-full rounded-xl border bg-background pl-8 pr-3 text-xs"
                                    />
                                </div>
                            </div>
                        </div>

                        <!-- Mobile User Cards -->
                        <div class="space-y-2.5 md:hidden">
                            <div
                                v-for="u in filteredUsers"
                                :key="`mob-usr-${u.id}`"
                                :class="[
                                    'space-y-2 rounded-2xl border border-slate-200/80 bg-muted/20 p-3.5 text-xs dark:border-border',
                                    { 'opacity-65': !u.is_active },
                                ]"
                            >
                                <div class="flex items-start justify-between gap-2">
                                    <div class="min-w-0">
                                        <div class="flex flex-wrap items-center gap-1.5">
                                            <span class="truncate font-bold">{{ u.name }}</span>
                                            <span
                                                v-if="u.id === currentUserId"
                                                class="rounded-full bg-primary/15 px-2 py-0.5 text-[9px] font-extrabold text-primary"
                                            >
                                                Anda
                                            </span>
                                        </div>
                                        <div class="truncate text-[11px] text-muted-foreground">{{ u.email }}</div>
                                        <div class="text-[11px] text-muted-foreground">{{ u.phone || '-' }}</div>
                                    </div>
                                    <span
                                        :class="[
                                            'shrink-0 rounded-full px-2.5 py-0.5 text-[10px] font-bold',
                                            u.is_active ? 'bg-emerald-500/15 text-emerald-700' : 'bg-rose-500/15 text-rose-700',
                                        ]"
                                    >
                                        {{ u.is_active ? 'Aktif' : 'Nonaktif' }}
                                    </span>
                                </div>

                                <div class="flex items-center justify-between gap-2 border-t pt-2">
                                    <div class="flex flex-col items-start gap-1">
                                        <span
                                            :class="[
                                                'rounded-full px-2.5 py-0.5 text-[10px] font-extrabold',
                                                u.role === 'buyer' && isParentAccount(u)
                                                    ? 'border border-emerald-500/30 bg-emerald-500/15 text-emerald-700 dark:text-emerald-300'
                                                    : u.role === 'buyer'
                                                      ? 'border border-slate-300/80 bg-slate-100 text-slate-700 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-300'
                                                      : 'border bg-background text-foreground',
                                            ]"
                                        >
                                            {{ u.role === 'buyer' ? (isParentAccount(u) ? 'Wali Murid SAANS' : 'Pengunjung Umum') : u.role_label }}
                                        </span>
                                        <span v-if="u.linked_family_label" class="text-[10px] font-semibold text-emerald-700 dark:text-emerald-300">
                                            {{ u.linked_family_label }}
                                        </span>
                                    </div>
                                    <div v-if="canManageUserRow(u)" class="flex flex-wrap items-center justify-end gap-1.5">
                                        <button
                                            v-if="isParentAccount(u)"
                                            type="button"
                                            @click="unlinkUserFamilyRow(u)"
                                            class="inline-flex cursor-pointer items-center gap-1 rounded-lg border border-amber-300 bg-amber-50 px-2 py-1 text-[10px] font-bold text-amber-800 hover:bg-amber-100"
                                        >
                                            Lepas Tautan
                                        </button>
                                        <button
                                            type="button"
                                            @click="openEditUser(u)"
                                            class="inline-flex cursor-pointer items-center gap-1 rounded-lg border bg-background px-2.5 py-1 text-[10px] font-bold"
                                        >
                                            <Pencil class="h-3 w-3" /> Edit
                                        </button>
                                        <button
                                            v-if="u.id !== currentUserId"
                                            type="button"
                                            @click="toggleUserStatus(u)"
                                            class="inline-flex cursor-pointer items-center gap-1 rounded-lg border bg-background px-2 py-1 text-[10px] font-bold"
                                        >
                                            <Power class="h-3 w-3" />
                                        </button>
                                        <button
                                            v-if="u.id !== currentUserId"
                                            type="button"
                                            @click="deleteUserRow(u)"
                                            class="inline-flex cursor-pointer items-center gap-1 rounded-lg border border-rose-200 px-2 py-1 text-[10px] font-bold text-rose-600"
                                        >
                                            <Trash2 class="h-3 w-3" />
                                        </button>
                                    </div>
                                </div>
                            </div>
                            <div v-if="filteredUsers.length === 0" class="py-6 text-center text-xs text-muted-foreground">
                                Tidak ada akun yang cocok dengan pencarian.
                            </div>
                        </div>

                        <!-- Desktop User Table -->
                        <div
                            class="table-scrollbar hidden max-h-[62vh] overflow-auto rounded-xl border border-slate-200/80 dark:border-border md:block"
                        >
                            <table class="w-full text-left text-xs">
                                <thead class="sticky top-0 z-10 border-b bg-slate-50 dark:bg-slate-900">
                                    <tr class="text-[11px] uppercase text-muted-foreground">
                                        <th class="w-12 py-2.5 pl-3 pr-2">No</th>
                                        <th class="py-2.5 pr-3">Nama</th>
                                        <th class="py-2.5 pr-3">Email</th>
                                        <th class="py-2.5 pr-3">No. WA</th>
                                        <th class="py-2.5 pr-3">Role</th>
                                        <th class="py-2.5 pr-3">Status</th>
                                        <th class="py-2.5 pl-2 pr-3 text-right">Aksi</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y">
                                    <tr v-for="(u, uIdx) in filteredUsers" :key="u.id" :class="['hover:bg-muted/25', { 'opacity-60': !u.is_active }]">
                                        <td class="py-2.5 pl-3 pr-2 font-mono text-[11px] tabular-nums text-muted-foreground">{{ uIdx + 1 }}</td>
                                        <td class="py-2.5 pr-3 font-bold">
                                            {{ u.name }}
                                            <span
                                                v-if="u.id === currentUserId"
                                                class="ml-1 rounded-full bg-primary/15 px-2 py-0.5 text-[10px] font-extrabold text-primary"
                                            >
                                                Anda
                                            </span>
                                        </td>
                                        <td class="py-2.5 pr-3 font-mono text-[11px]">{{ u.email }}</td>
                                        <td class="py-2.5 pr-3">{{ u.phone || '-' }}</td>
                                        <td class="py-2.5 pr-3">
                                            <div class="flex flex-col items-start gap-1">
                                                <span
                                                    :class="[
                                                        'rounded-full px-2.5 py-0.5 text-[11px] font-bold',
                                                        u.role === 'buyer' && isParentAccount(u)
                                                            ? 'border border-emerald-500/30 bg-emerald-500/15 text-emerald-700 dark:text-emerald-300'
                                                            : u.role === 'buyer'
                                                              ? 'border border-slate-300/80 bg-slate-100 text-slate-700 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-300'
                                                              : 'border bg-muted/40 text-foreground',
                                                    ]"
                                                >
                                                    {{
                                                        u.role === 'buyer'
                                                            ? isParentAccount(u)
                                                                ? 'Wali Murid SAANS'
                                                                : 'Pengunjung Umum'
                                                            : u.role_label
                                                    }}
                                                </span>
                                                <span
                                                    v-if="u.linked_family_label"
                                                    class="text-[10px] font-semibold text-emerald-700 dark:text-emerald-300"
                                                >
                                                    {{ u.linked_family_label }}
                                                </span>
                                            </div>
                                        </td>
                                        <td class="py-2.5 pr-3">
                                            <span
                                                :class="[
                                                    'rounded-full px-2.5 py-0.5 text-[10px] font-bold',
                                                    u.is_active ? 'bg-emerald-500/15 text-emerald-700' : 'bg-rose-500/15 text-rose-700',
                                                ]"
                                            >
                                                {{ u.is_active ? 'Aktif' : 'Nonaktif' }}
                                            </span>
                                        </td>
                                        <td class="py-2.5 pl-2 pr-3 text-right">
                                            <div v-if="canManageUserRow(u)" class="inline-flex flex-wrap items-center justify-end gap-1.5">
                                                <button
                                                    v-if="isParentAccount(u)"
                                                    type="button"
                                                    @click="unlinkUserFamilyRow(u)"
                                                    class="cursor-pointer rounded-lg border border-amber-300 bg-amber-50 px-2.5 py-1 text-[11px] font-bold text-amber-800 hover:bg-amber-100"
                                                >
                                                    Lepas Tautan
                                                </button>
                                                <button
                                                    type="button"
                                                    @click="openEditUser(u)"
                                                    class="cursor-pointer rounded-lg border px-2.5 py-1 text-[11px] font-bold hover:bg-muted"
                                                >
                                                    Edit / Password
                                                </button>
                                                <button
                                                    v-if="u.id !== currentUserId"
                                                    type="button"
                                                    @click="toggleUserStatus(u)"
                                                    class="cursor-pointer rounded-lg border px-2.5 py-1 text-[11px] font-bold hover:bg-muted"
                                                >
                                                    {{ u.is_active ? 'Nonaktifkan' : 'Aktifkan' }}
                                                </button>
                                                <button
                                                    v-if="u.id !== currentUserId"
                                                    type="button"
                                                    @click="deleteUserRow(u)"
                                                    class="cursor-pointer rounded-lg border border-rose-200 px-2 py-1 text-[11px] font-bold text-rose-600 hover:bg-rose-50"
                                                >
                                                    Hapus
                                                </button>
                                            </div>
                                            <span v-else class="text-[11px] text-muted-foreground">Khusus Super Admin</span>
                                        </td>
                                    </tr>
                                    <tr v-if="filteredUsers.length === 0">
                                        <td colspan="7" class="py-6 text-center text-muted-foreground">
                                            Tidak ada akun yang cocok dengan pencarian.
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </template>
            </div>
        </div>

        <!-- Edit User Modal / Mobile Bottom Sheet -->
        <div
            v-if="editingUser"
            class="backdrop-blur-xs fixed inset-0 z-50 flex items-end justify-center bg-black/60 p-0 sm:items-center sm:p-4"
            @click.self="editingUser = null"
        >
            <div
                class="galaksi-sheet-enter w-full max-w-md rounded-t-3xl border bg-card p-5 pb-[calc(1.5rem+env(safe-area-inset-bottom))] shadow-xl sm:rounded-2xl sm:pb-5"
            >
                <div class="mx-auto mb-3 h-1 w-10 rounded-full bg-muted-foreground/25 sm:hidden" />
                <div class="flex items-center justify-between border-b pb-3">
                    <div>
                        <div class="text-[10px] font-bold uppercase tracking-wider text-muted-foreground">Manajemen User</div>
                        <h3 class="text-sm font-black">Edit Akun: {{ editingUser.name }}</h3>
                    </div>
                    <button type="button" @click="editingUser = null" class="cursor-pointer rounded-full p-1 hover:bg-muted">
                        <X class="h-4 w-4" />
                    </button>
                </div>

                <form @submit.prevent="submitEditUser" class="mt-4 space-y-3">
                    <div>
                        <label class="mb-1 block text-xs font-bold">Nama Lengkap</label>
                        <input v-model="userEditForm.name" type="text" required class="w-full rounded-xl border bg-background px-3 py-2 text-xs" />
                    </div>
                    <div>
                        <label class="mb-1 block text-xs font-bold">Email Login</label>
                        <input v-model="userEditForm.email" type="email" required class="w-full rounded-xl border bg-background px-3 py-2 text-xs" />
                    </div>
                    <div class="grid grid-cols-2 gap-2.5">
                        <div>
                            <label class="mb-1 block text-xs font-bold">No. HP / WA</label>
                            <input v-model="userEditForm.phone" type="text" class="w-full rounded-xl border bg-background px-3 py-2 text-xs" />
                        </div>
                        <div>
                            <label class="mb-1 block text-xs font-bold">Role</label>
                            <FloatingSelect v-model="userEditForm.role" compact theme="admin" :options="availableRoleOptions" />
                        </div>
                    </div>
                    <div>
                        <label class="mb-1 block text-xs font-bold">Password Baru (Opsional)</label>
                        <input
                            v-model="userEditForm.password"
                            type="text"
                            minlength="6"
                            placeholder="Kosongkan jika tidak ingin ubah password"
                            class="w-full rounded-xl border bg-background px-3 py-2 font-mono text-xs"
                        />
                    </div>
                    <label v-if="editingUser.id !== currentUserId" class="flex items-center gap-2 text-xs font-bold">
                        <input v-model="userEditForm.is_active" type="checkbox" class="rounded" />
                        <span>Akun Aktif (Boleh Login)</span>
                    </label>

                    <div v-if="Object.keys(userEditForm.errors).length > 0" class="space-y-0.5 text-xs font-bold text-rose-600">
                        <div v-for="(err, k) in userEditForm.errors" :key="k">{{ err }}</div>
                    </div>

                    <button
                        type="submit"
                        :disabled="userEditForm.processing"
                        class="inline-flex w-full cursor-pointer items-center justify-center gap-1.5 rounded-xl bg-primary px-4 py-2.5 text-xs font-black text-primary-foreground transition-all duration-150 active:scale-95 disabled:opacity-60"
                    >
                        <Loader2 v-if="userEditForm.processing" class="h-3.5 w-3.5 animate-spin" />
                        <Save v-else class="h-3.5 w-3.5" />
                        <span>{{ userEditForm.processing ? 'Menyimpan...' : 'Simpan Perubahan Akun' }}</span>
                    </button>
                </form>
            </div>
        </div>

        <!-- Modal Input Manual Pembelian Tiket (Tanpa Payment Gateway) -->
        <div
            v-if="showManualTicketModal"
            class="backdrop-blur-xs fixed inset-0 z-50 flex items-end justify-center bg-black/60 p-0 sm:items-center sm:p-4"
            @click.self="showManualTicketModal = false"
        >
            <div
                class="galaksi-sheet-enter flex max-h-[92dvh] w-full max-w-xl flex-col overflow-hidden rounded-t-3xl border bg-card shadow-2xl sm:rounded-2xl"
            >
                <div class="flex items-center justify-between border-b px-5 py-4">
                    <div>
                        <div class="text-[10px] font-extrabold uppercase tracking-wider text-primary">Input Offline · Tanpa Payment Gateway</div>
                        <h3 class="text-sm font-black">Input Pembelian Tiket Manual</h3>
                    </div>
                    <button type="button" @click="showManualTicketModal = false" class="cursor-pointer rounded-full p-1 hover:bg-muted">
                        <X class="h-4 w-4" />
                    </button>
                </div>

                <form
                    @submit.prevent="submitManualTicketOrder"
                    class="flex-1 space-y-4 overflow-y-auto p-5 pb-[calc(1.5rem+env(safe-area-inset-bottom))] text-xs sm:pb-5"
                >
                    <!-- Kategori Pembeli -->
                    <div>
                        <label class="mb-1.5 block text-xs font-bold">Kategori Pembeli</label>
                        <div class="grid grid-cols-2 gap-2">
                            <button
                                type="button"
                                @click="
                                    manualBuyerMode = 'public';
                                    manualTicketForm.family_id = '';
                                "
                                :class="[
                                    'cursor-pointer rounded-xl border px-3 py-2 text-xs font-bold transition',
                                    manualBuyerMode === 'public'
                                        ? 'border-primary bg-primary/10 text-primary'
                                        : 'bg-background text-muted-foreground hover:text-foreground',
                                ]"
                            >
                                Pengunjung Umum
                            </button>
                            <button
                                type="button"
                                @click="manualBuyerMode = 'parent'"
                                :class="[
                                    'cursor-pointer rounded-xl border px-3 py-2 text-xs font-bold transition',
                                    manualBuyerMode === 'parent'
                                        ? 'border-primary bg-primary/10 text-primary'
                                        : 'bg-background text-muted-foreground hover:text-foreground',
                                ]"
                            >
                                Wali Murid (KK)
                            </button>
                        </div>
                    </div>

                    <!-- Pilih Siswa / Anak Wali Murid -->
                    <div v-if="manualBuyerMode === 'parent'" class="space-y-2 rounded-xl border bg-muted/25 p-3">
                        <label class="block text-[11px] font-bold">Pilih Nama Siswa / Anak (Wali Murid)</label>
                        <input
                            v-model="manualFamilyQuery"
                            type="text"
                            placeholder="Cari nama anak / kelas / unit / nama wali..."
                            class="w-full rounded-lg border bg-background px-3 py-1.5 text-xs"
                        />
                        <FloatingSelect v-model="manualTicketForm.family_id" compact theme="admin" :options="manualFamilyOptions" />
                    </div>

                    <!-- Data Pembeli -->
                    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                        <div>
                            <label class="mb-1 block text-xs font-bold">Nama Pembeli / Pemegang Tiket</label>
                            <input
                                v-model="manualTicketForm.buyer_name"
                                type="text"
                                required
                                placeholder="Misal: Ibu Aisyah"
                                class="w-full rounded-xl border bg-background px-3 py-2 text-xs"
                            />
                        </div>
                        <div>
                            <label class="mb-1 block text-xs font-bold">No. WhatsApp / HP</label>
                            <input
                                v-model="manualTicketForm.buyer_phone"
                                type="text"
                                required
                                placeholder="08xxxxxxxxxx"
                                class="w-full rounded-xl border bg-background px-3 py-2 text-xs"
                            />
                        </div>
                    </div>

                    <div>
                        <label class="mb-1 block text-xs font-bold">Email (Opsional)</label>
                        <input
                            v-model="manualTicketForm.buyer_email"
                            type="email"
                            placeholder="email@contoh.com (jika ada)"
                            class="w-full rounded-xl border bg-background px-3 py-2 text-xs"
                        />
                    </div>

                    <!-- Kelas, Jumlah, & Nominal -->
                    <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
                        <div class="sm:col-span-2">
                            <label class="mb-1 block text-xs font-bold">Kelas Tiket</label>
                            <FloatingSelect v-model="manualTicketForm.tier_id" compact theme="admin" :options="manualTierOptions" />
                        </div>
                        <div>
                            <label class="mb-1 block text-xs font-bold">Jumlah Tiket</label>
                            <input
                                v-model.number="manualTicketForm.qty"
                                type="number"
                                min="1"
                                max="20"
                                required
                                class="w-full rounded-xl border bg-background px-3 py-2 text-xs font-bold tabular-nums"
                            />
                        </div>
                    </div>

                    <div>
                        <div class="mb-1 flex items-center justify-between gap-2">
                            <label class="text-xs font-bold">Nominal Total Diterima (Rp)</label>
                            <button
                                v-if="manualAmountTouched"
                                type="button"
                                @click="
                                    manualAmountTouched = false;
                                    recalculateManualAmount(true);
                                "
                                class="cursor-pointer text-[11px] font-bold text-primary hover:underline"
                            >
                                Hitung ulang otomatis
                            </button>
                        </div>
                        <input
                            v-model.number="manualTicketForm.total_amount"
                            @input="manualAmountTouched = true"
                            type="number"
                            min="0"
                            step="1000"
                            required
                            class="w-full rounded-xl border bg-background px-3 py-2 text-sm font-black tabular-nums text-primary"
                        />
                        <p class="mt-1 text-[11px] text-muted-foreground">
                            Isi <code>0</code> jika gratis / komplimen. Transaksi ini langsung berstatus <strong>Lunas</strong> tanpa melalui payment
                            gateway WINPAY.
                        </p>
                    </div>

                    <!-- Pilihan Kursi VIP1 / VIP2 -->
                    <div
                        v-if="selectedManualTier && (selectedManualTier.code === 'VIP1' || selectedManualTier.code === 'VIP2') && vipSeatMap"
                        class="space-y-2 rounded-xl border bg-muted/20 p-3"
                    >
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <div>
                                <div class="text-xs font-bold">Pilihan Kursi {{ selectedManualTier.name }}</div>
                                <div class="text-[11px] text-muted-foreground">
                                    {{
                                        manualTicketForm.seat_codes.length > 0
                                            ? `Terpilih (${manualTicketForm.seat_codes.length}/${manualTicketForm.qty}): ${manualTicketForm.seat_codes.join(', ')}`
                                            : 'Kosongkan untuk otomatis dipilihkan kursi kosong terdepan.'
                                    }}
                                </div>
                            </div>
                            <button
                                type="button"
                                @click="showManualVipSeatPicker = true"
                                class="cursor-pointer rounded-lg border bg-background px-3 py-1.5 text-[11px] font-bold text-primary hover:bg-muted"
                            >
                                {{ manualTicketForm.seat_codes.length > 0 ? 'Ubah Kursi di Denah' : 'Pilih Kursi di Denah' }}
                            </button>
                        </div>
                    </div>

                    <!-- Pilihan Kursi VVIP (Opsional saat create) -->
                    <div v-else-if="selectedManualTier && selectedManualTier.code === 'VVIP'" class="space-y-2 rounded-xl border bg-muted/20 p-3">
                        <div class="flex items-center justify-between gap-2">
                            <div class="text-xs font-bold">Kursi VVIP (Opsional · Maks {{ manualTicketForm.qty }})</div>
                            <button
                                v-if="manualTicketForm.seat_codes.length > 0"
                                type="button"
                                @click="manualTicketForm.seat_codes = []"
                                class="cursor-pointer text-[11px] font-bold text-rose-600 hover:underline"
                            >
                                Kosongkan pilihan
                            </button>
                        </div>
                        <p class="text-[11px] text-muted-foreground">
                            Bisa dipilih sekarang atau dibiarkan kosong untuk diatur nanti pada tab <strong>Kursi VVIP</strong>. Setiap tiket VVIP
                            otomatis mendapat 1 Voucher Bazar Rp 25.000.
                        </p>
                        <div class="flex max-h-32 flex-wrap gap-1.5 overflow-y-auto pt-1">
                            <button
                                v-for="s in availableVvipSeatsForAssign"
                                :key="`man-vvip-${s.id}`"
                                type="button"
                                @click="toggleManualVvipSeat(s.seat_code)"
                                :class="[
                                    'cursor-pointer rounded-lg border px-2 py-1 font-mono text-[10px] font-bold transition',
                                    manualTicketForm.seat_codes.includes(s.seat_code)
                                        ? 'border-amber-500 bg-amber-500 text-slate-950'
                                        : 'bg-background text-foreground hover:border-amber-400',
                                ]"
                            >
                                {{ s.seat_code }}
                            </button>
                        </div>
                    </div>

                    <div class="space-y-2.5 rounded-xl border bg-muted/15 p-3">
                        <label class="flex cursor-pointer items-center gap-2 text-xs font-bold">
                            <input v-model="manualTicketForm.create_account" type="checkbox" class="rounded" />
                            <span>Buatkan Akun Login Portal untuk Pembeli (jika belum terdaftar)</span>
                        </label>
                        <div v-if="manualTicketForm.create_account" class="grid grid-cols-1 gap-2 sm:grid-cols-2">
                            <div>
                                <label class="mb-1 block text-[11px] font-semibold text-muted-foreground">Kata Sandi Awal Akun</label>
                                <input
                                    v-model="manualTicketForm.account_password"
                                    type="text"
                                    minlength="6"
                                    placeholder="galaksi2027"
                                    class="w-full rounded-lg border bg-background px-2.5 py-1.5 font-mono text-xs"
                                />
                            </div>
                            <div class="flex items-end text-[10.5px] leading-snug text-muted-foreground">
                                Pembeli bisa login di <strong>/masuk</strong> pakai <strong>No. WA / Email</strong> + sandi ini untuk buka QR Check-in
                                &amp; pesan Bazar.
                            </div>
                        </div>
                    </div>

                    <label class="flex cursor-pointer items-center gap-2 rounded-xl border bg-muted/15 px-3 py-2.5 text-xs font-semibold">
                        <input v-model="manualTicketForm.send_notification" type="checkbox" class="rounded" />
                        <span>Kirim link e-Ticket &amp; info login akun via WhatsApp / Push ke pembeli</span>
                    </label>

                    <div v-if="Object.keys(manualTicketForm.errors).length > 0" class="space-y-0.5 text-xs font-bold text-rose-600">
                        <div v-for="(err, k) in manualTicketForm.errors" :key="k">{{ err }}</div>
                    </div>

                    <button
                        type="submit"
                        :disabled="manualTicketForm.processing"
                        class="inline-flex w-full cursor-pointer items-center justify-center gap-1.5 rounded-xl bg-primary px-4 py-2.5 text-xs font-black text-primary-foreground transition active:scale-95 disabled:opacity-60"
                    >
                        <Loader2 v-if="manualTicketForm.processing" class="h-3.5 w-3.5 animate-spin" />
                        <Save v-else class="h-3.5 w-3.5" />
                        <span>{{ manualTicketForm.processing ? 'Menerbitkan e-Ticket...' : 'Simpan & Terbitkan e-Ticket Sekarang' }}</span>
                    </button>
                </form>
            </div>
        </div>

        <!-- Modal Denah Pemilihan Kursi VIP 1 / VIP 2 untuk Input Manual -->
        <div
            v-if="showManualVipSeatPicker && vipSeatMap && selectedManualTier"
            class="backdrop-blur-xs fixed inset-0 z-[60] flex items-end justify-center bg-black/70 p-0 sm:items-center sm:p-4"
            @click.self="showManualVipSeatPicker = false"
        >
            <div
                class="flex max-h-[92dvh] w-full max-w-4xl flex-col overflow-hidden rounded-t-3xl border bg-white text-slate-900 shadow-2xl sm:rounded-2xl"
            >
                <div class="flex items-center justify-between border-b px-5 py-3.5">
                    <div>
                        <div class="text-[10px] font-bold uppercase tracking-wider text-slate-500">Pemilihan Kursi Manual</div>
                        <h3 class="text-sm font-black">
                            Pilih {{ manualTicketForm.qty }} Kursi {{ selectedManualTier.name }}
                            <span class="ml-1 text-primary">({{ manualTicketForm.seat_codes.length }}/{{ manualTicketForm.qty }})</span>
                        </h3>
                    </div>
                    <button
                        type="button"
                        @click="showManualVipSeatPicker = false"
                        class="cursor-pointer rounded-xl bg-primary px-3.5 py-1.5 text-xs font-black text-white"
                    >
                        Selesai
                    </button>
                </div>
                <div class="flex-1 overflow-y-auto p-4">
                    <AuditoriumSeatPicker
                        :seat-map="vipSeatMap"
                        :vip1-target-count="selectedManualTier.code === 'VIP1' ? Number(manualTicketForm.qty || 1) : 0"
                        :vip2-target-count="selectedManualTier.code === 'VIP2' ? Number(manualTicketForm.qty || 1) : 0"
                        :focus-tier="selectedManualTier.code === 'VIP1' ? 'VIP1' : 'VIP2'"
                        v-model:selected-seat-codes="manualTicketForm.seat_codes"
                    />
                </div>
            </div>
        </div>

        <!-- Modal Edit Order Tiket -->
        <div
            v-if="editingTicketOrder"
            class="backdrop-blur-xs fixed inset-0 z-50 flex items-end justify-center bg-black/60 p-0 sm:items-center sm:p-4"
            @click.self="editingTicketOrder = null"
        >
            <div
                class="galaksi-sheet-enter flex max-h-[92dvh] w-full max-w-lg flex-col overflow-hidden rounded-t-3xl border bg-card shadow-2xl sm:rounded-2xl"
            >
                <div class="flex items-center justify-between border-b px-5 py-4">
                    <div>
                        <div class="font-mono text-[10px] font-bold uppercase text-primary">{{ editingTicketOrder.order_number }}</div>
                        <h3 class="text-sm font-black">Edit Order &amp; Data Pembeli</h3>
                    </div>
                    <button type="button" @click="editingTicketOrder = null" class="cursor-pointer rounded-full p-1 hover:bg-muted">
                        <X class="h-4 w-4" />
                    </button>
                </div>

                <form
                    @submit.prevent="submitEditTicketOrder"
                    class="flex-1 space-y-3.5 overflow-y-auto p-5 pb-[calc(1.5rem+env(safe-area-inset-bottom))] text-xs sm:pb-5"
                >
                    <div>
                        <label class="mb-1 block text-xs font-bold">Nama Pembeli / Wali</label>
                        <input
                            v-model="orderEditForm.buyer_name"
                            type="text"
                            required
                            class="w-full rounded-xl border bg-background px-3 py-2 text-xs"
                        />
                    </div>
                    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                        <div>
                            <label class="mb-1 block text-xs font-bold">No. WhatsApp / HP</label>
                            <input
                                v-model="orderEditForm.buyer_phone"
                                type="text"
                                required
                                class="w-full rounded-xl border bg-background px-3 py-2 text-xs"
                            />
                        </div>
                        <div>
                            <label class="mb-1 block text-xs font-bold">Email (Opsional)</label>
                            <input
                                v-model="orderEditForm.buyer_email"
                                type="email"
                                class="w-full rounded-xl border bg-background px-3 py-2 text-xs"
                            />
                        </div>
                    </div>

                    <div class="space-y-2 rounded-xl border bg-muted/20 p-3">
                        <label class="block text-xs font-bold">Tautkan Siswa / Wali Murid (Opsional)</label>
                        <input
                            v-model="editOrderFamilyQuery"
                            type="text"
                            placeholder="Cari nama anak / kelas / unit / nama wali..."
                            class="w-full rounded-lg border bg-background px-3 py-1.5 text-xs"
                        />
                        <FloatingSelect v-model="orderEditForm.family_id" compact theme="admin" :options="editOrderFamilyOptions" />
                    </div>

                    <div v-if="editingTicketOrder.channel === 'manual'">
                        <label class="mb-1 block text-xs font-bold">Nominal Total Order (Rp)</label>
                        <input
                            v-model.number="orderEditForm.total_amount"
                            type="number"
                            min="0"
                            step="1000"
                            required
                            class="w-full rounded-xl border bg-background px-3 py-2 text-xs font-black tabular-nums text-primary"
                        />
                    </div>

                    <div v-if="orderEditForm.tickets.length > 0" class="space-y-2 rounded-xl border bg-muted/20 p-3">
                        <div class="text-[11px] font-extrabold uppercase tracking-wider text-muted-foreground">
                            Pemegang Per e-Ticket ({{ orderEditForm.tickets.length }})
                        </div>
                        <div
                            v-for="tk in orderEditForm.tickets"
                            :key="tk.id"
                            class="grid grid-cols-1 gap-2 rounded-lg border bg-background p-2.5 sm:grid-cols-2"
                        >
                            <div>
                                <div class="mb-1 font-mono text-[10px] font-bold text-primary">{{ tk.ticket_code }}</div>
                                <input
                                    v-model="tk.holder_name"
                                    type="text"
                                    required
                                    placeholder="Nama pemegang"
                                    class="w-full rounded-lg border bg-background px-2.5 py-1.5 text-xs"
                                />
                            </div>
                            <div>
                                <div class="mb-1 text-[10px] font-semibold text-muted-foreground">No. HP Pemegang</div>
                                <input
                                    v-model="tk.holder_phone"
                                    type="text"
                                    placeholder="08xxxxxxxxxx"
                                    class="w-full rounded-lg border bg-background px-2.5 py-1.5 text-xs"
                                />
                            </div>
                        </div>
                    </div>

                    <div v-if="Object.keys(orderEditForm.errors).length > 0" class="space-y-0.5 text-xs font-bold text-rose-600">
                        <div v-for="(err, k) in orderEditForm.errors" :key="k">{{ err }}</div>
                    </div>

                    <button
                        type="submit"
                        :disabled="orderEditForm.processing"
                        class="inline-flex w-full cursor-pointer items-center justify-center gap-1.5 rounded-xl bg-primary px-4 py-2.5 text-xs font-black text-primary-foreground transition active:scale-95 disabled:opacity-60"
                    >
                        <Loader2 v-if="orderEditForm.processing" class="h-3.5 w-3.5 animate-spin" />
                        <Save v-else class="h-3.5 w-3.5" />
                        <span>{{ orderEditForm.processing ? 'Menyimpan...' : 'Simpan Perubahan Order' }}</span>
                    </button>
                </form>
            </div>
        </div>

        <!-- Modal Edit e-Ticket (Pemegang, Kelas & Kursi) -->
        <div
            v-if="editingTicket"
            class="backdrop-blur-xs fixed inset-0 z-50 flex items-end justify-center bg-black/60 p-0 sm:items-center sm:p-4"
            @click.self="editingTicket = null"
        >
            <div
                class="galaksi-sheet-enter w-full max-w-md rounded-t-3xl border bg-card p-5 pb-[calc(1.5rem+env(safe-area-inset-bottom))] shadow-xl sm:rounded-2xl sm:pb-5"
            >
                <div class="flex items-center justify-between border-b pb-3">
                    <div>
                        <div class="font-mono text-[10px] font-bold uppercase text-primary">{{ editingTicket.ticket_code }}</div>
                        <h3 class="text-sm font-black">Edit e-Ticket: {{ editingTicket.holder_name }}</h3>
                    </div>
                    <button type="button" @click="editingTicket = null" class="cursor-pointer rounded-full p-1 hover:bg-muted">
                        <X class="h-4 w-4" />
                    </button>
                </div>

                <form @submit.prevent="submitEditTicket" class="mt-4 space-y-3 text-xs">
                    <div>
                        <label class="mb-1 block text-xs font-bold">Nama Pemegang Tiket</label>
                        <input
                            v-model="ticketEditForm.holder_name"
                            type="text"
                            required
                            class="w-full rounded-xl border bg-background px-3 py-2 text-xs"
                        />
                    </div>
                    <div>
                        <label class="mb-1 block text-xs font-bold">No. HP / WhatsApp</label>
                        <input v-model="ticketEditForm.holder_phone" type="text" class="w-full rounded-xl border bg-background px-3 py-2 text-xs" />
                    </div>
                    <div>
                        <label class="mb-1 block text-xs font-bold">Kelas Tiket</label>
                        <FloatingSelect v-model="ticketEditForm.tier_id" compact theme="admin" :options="manualTierOptions" />
                    </div>
                    <div>
                        <label class="mb-1 block text-xs font-bold">Nomor Kursi ({{ ticketEditTargetTier?.name || '-' }})</label>
                        <FloatingSelect v-model="ticketEditForm.seat_code" compact theme="admin" :options="ticketEditSeatOptions" />
                    </div>
                    <div v-if="editingTicket.order_channel === 'manual'">
                        <label class="mb-1 block text-xs font-bold">Nilai Tiket Ini (Rp)</label>
                        <input
                            v-model.number="ticketEditForm.total_paid_amount"
                            type="number"
                            min="0"
                            step="1000"
                            class="w-full rounded-xl border bg-background px-3 py-2 text-xs font-black tabular-nums text-primary"
                        />
                    </div>

                    <div v-if="Object.keys(ticketEditForm.errors).length > 0" class="space-y-0.5 text-xs font-bold text-rose-600">
                        <div v-for="(err, k) in ticketEditForm.errors" :key="k">{{ err }}</div>
                    </div>

                    <button
                        type="submit"
                        :disabled="ticketEditForm.processing"
                        class="inline-flex w-full cursor-pointer items-center justify-center gap-1.5 rounded-xl bg-primary px-4 py-2.5 text-xs font-black text-primary-foreground transition active:scale-95 disabled:opacity-60"
                    >
                        <Loader2 v-if="ticketEditForm.processing" class="h-3.5 w-3.5 animate-spin" />
                        <Save v-else class="h-3.5 w-3.5" />
                        <span>{{ ticketEditForm.processing ? 'Menyimpan...' : 'Simpan Perubahan e-Ticket' }}</span>
                    </button>
                </form>
            </div>
        </div>

        <!-- Modal Edit Edisi & Periode Acara -->
        <div
            v-if="editingEdition"
            class="backdrop-blur-xs fixed inset-0 z-50 flex items-end justify-center bg-black/60 p-0 sm:items-center sm:p-4"
            @click.self="editingEdition = null"
        >
            <div
                class="galaksi-sheet-enter w-full max-w-lg rounded-t-3xl border bg-card p-5 pb-[calc(1.5rem+env(safe-area-inset-bottom))] shadow-xl sm:rounded-2xl sm:pb-5"
            >
                <div class="flex items-center justify-between border-b pb-3">
                    <div>
                        <div class="font-mono text-[10px] font-bold uppercase text-primary">{{ editingEdition.code }}</div>
                        <h3 class="text-sm font-black">Edit Edisi &amp; Periode Acara</h3>
                    </div>
                    <button type="button" @click="editingEdition = null" class="cursor-pointer rounded-full p-1 hover:bg-muted">
                        <X class="h-4 w-4" />
                    </button>
                </div>

                <form @submit.prevent="saveEditedEdition" class="mt-4 space-y-3 text-xs">
                    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                        <div>
                            <label class="mb-1 block text-xs font-bold">Tahun Acara</label>
                            <input
                                v-model.number="editEditionForm.edition_year"
                                type="number"
                                min="2024"
                                max="2099"
                                required
                                class="w-full rounded-xl border bg-background px-3 py-2 font-mono text-xs font-bold"
                            />
                        </div>
                        <div>
                            <label class="mb-1 block text-xs font-bold">Label Edisi</label>
                            <input
                                v-model="editEditionForm.edition_label"
                                type="text"
                                placeholder="Edisi 2029"
                                class="w-full rounded-xl border bg-background px-3 py-2 text-xs"
                            />
                        </div>
                    </div>

                    <div>
                        <label class="mb-1 block text-xs font-bold">Nama Resmi Acara</label>
                        <input
                            v-model="editEditionForm.name"
                            type="text"
                            required
                            class="w-full rounded-xl border bg-background px-3 py-2 text-xs font-bold"
                        />
                    </div>

                    <div>
                        <label class="mb-1 block text-xs font-bold">Tagline Acara (Opsional)</label>
                        <input v-model="editEditionForm.tagline" type="text" class="w-full rounded-xl border bg-background px-3 py-2 text-xs" />
                    </div>

                    <div>
                        <label class="mb-1 block text-xs font-bold">Lokasi Venue</label>
                        <input v-model="editEditionForm.venue_name" type="text" class="w-full rounded-xl border bg-background px-3 py-2 text-xs" />
                    </div>

                    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                        <div>
                            <label class="mb-1 block text-xs font-bold">Mulai Acara</label>
                            <input
                                v-model="editEditionForm.start_at"
                                type="datetime-local"
                                class="w-full rounded-xl border bg-background px-3 py-2 text-xs"
                            />
                        </div>
                        <div>
                            <label class="mb-1 block text-xs font-bold">Selesai Acara</label>
                            <input
                                v-model="editEditionForm.end_at"
                                type="datetime-local"
                                class="w-full rounded-xl border bg-background px-3 py-2 text-xs"
                            />
                        </div>
                    </div>

                    <div v-if="Object.keys(editEditionForm.errors).length > 0" class="space-y-0.5 text-xs font-bold text-rose-600">
                        <div v-for="(err, k) in editEditionForm.errors" :key="k">{{ err }}</div>
                    </div>

                    <div class="flex items-center justify-end gap-2 pt-1">
                        <button
                            type="button"
                            @click="editingEdition = null"
                            class="cursor-pointer rounded-xl border bg-background px-4 py-2 text-xs font-bold hover:bg-muted"
                        >
                            Batal
                        </button>
                        <button
                            type="submit"
                            :disabled="editEditionForm.processing"
                            class="inline-flex cursor-pointer items-center justify-center gap-1.5 rounded-xl bg-primary px-4 py-2 text-xs font-black text-primary-foreground transition active:scale-95 disabled:opacity-60"
                        >
                            <Loader2 v-if="editEditionForm.processing" class="h-3.5 w-3.5 animate-spin" />
                            <Save v-else class="h-3.5 w-3.5" />
                            <span>{{ editEditionForm.processing ? 'Menyimpan...' : 'Simpan Perubahan' }}</span>
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <TicketScheduleFlyerModal
            :open="showFlyerPreview"
            :flyer="previewFlyerPayload"
            audience="guest"
            @close="showFlyerPreview = false"
            @dismiss-today="showFlyerPreview = false"
        />
    </AppLayout>
</template>
