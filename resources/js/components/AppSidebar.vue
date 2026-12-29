<script setup lang="ts">
import NavFooter from '@/components/NavFooter.vue';
import NavMain from '@/components/NavMain.vue';
import NavUser from '@/components/NavUser.vue';
import { Sidebar, SidebarContent, SidebarFooter, SidebarHeader, SidebarMenu, SidebarMenuButton, SidebarMenuItem } from '@/components/ui/sidebar';
import { useRoleTheme } from '@/composables/useRoleTheme';
import { type NavItem } from '@/types';
import { Link, usePage } from '@inertiajs/vue3';
import {
    Award,
    Bike,
    BookOpenText,
    Calendar,
    Camera,
    Coins,
    ExternalLink,
    Eye,
    Home,
    LayoutDashboard,
    MapPin,
    QrCode,
    Radio,
    ReceiptText,
    RotateCcw,
    ScanLine,
    Sliders,
    Sparkles,
    Store,
    Ticket,
    UserCog,
    Users,
    UtensilsCrossed,
    Volume2,
} from 'lucide-vue-next';
import { computed } from 'vue';
import AppLogo from './AppLogo.vue';

const page = usePage<{ auth?: { user?: { role?: string } } }>();
const role = computed(() => page.props.auth?.user?.role || '');
const isSuperAdmin = computed(() => role.value === 'super_admin');
const isAdmin = computed(() => role.value === 'super_admin' || role.value === 'admin');
const { roleTheme } = useRoleTheme();

const overviewItems: NavItem[] = [
    { title: 'Dashboard', href: '/dashboard', icon: Home },
    { title: 'Monitor Live Order', href: '/admin', icon: LayoutDashboard },
    { title: 'User Online', href: '/admin/online-users', icon: Radio },
];

const managementDropdownItems = computed<NavItem[]>(() => [
    {
        title: 'Ticketing & Gate',
        href: '/admin?tab=ticket-sales',
        icon: Ticket,
        items: [
            { title: 'Transaksi & Kursi', href: '/admin?tab=ticket-sales', icon: ReceiptText },
            { title: 'Kelas & Harga Tiket', href: '/admin?tab=eticket', icon: Ticket },
            { title: 'Wali Murid', href: '/admin?tab=families', icon: Users },
            { title: 'Keuangan Ticketing', href: '/admin?tab=finance&sub=tickets', icon: Coins },
            { title: 'Scan Gate & Check-in', href: '/gate', icon: ScanLine },
        ],
    },
    {
        title: 'Bazar F&B',
        href: '/admin?tab=bazar',
        icon: Store,
        items: [
            { title: 'Tenant, Menu & Booth', href: '/admin?tab=bazar', icon: Store },
            { title: 'Hub Bazar Utama', href: '/hub', icon: MapPin },
            { title: 'Hub, Runner & Komisi', href: '/admin?tab=logistics', icon: Bike },
            { title: 'Keuangan Bazar', href: '/admin?tab=finance&sub=bazar', icon: Coins },
        ],
    },
    {
        title: 'Konten & Sponsor',
        href: '/admin?tab=landing',
        icon: Sparkles,
        items: [
            { title: 'Sponsor & Mitra', href: '/admin?tab=sponsors', icon: Award },
            { title: 'Beranda & Rundown', href: '/admin?tab=landing', icon: Sparkles },
            { title: 'Info Acara & Venue', href: '/admin?tab=info-pages', icon: BookOpenText },
            { title: 'Liputan & Live', href: '/admin?tab=coverages', icon: Camera },
        ],
    },
    {
        title: 'Pengaturan Sistem',
        href: '/admin?tab=visibility',
        icon: Sliders,
        items: [
            { title: 'Edisi & Periode Acara', href: '/admin?tab=editions', icon: Calendar },
            { title: 'Menu & Visibilitas', href: '/admin?tab=visibility', icon: Eye },
            { title: 'Suara Notifikasi', href: '/admin?tab=notifications', icon: Volume2 },
            { title: 'Manajemen User', href: '/admin?tab=users', icon: UserCog },
            { title: 'Uji Bayar & Reimburse', href: '/admin?tab=payment-tests', icon: QrCode },
            ...(isSuperAdmin.value
                ? [
                      { title: 'Reset Data', href: '/admin?tab=data-reset', icon: RotateCcw },
                      { title: 'Integrasi & .env', href: '/admin?tab=integrations', icon: Sliders },
                  ]
                : []),
        ],
    },
]);

const operatorOnlyItems = computed<NavItem[]>(() => {
    if (isAdmin.value) return [];
    const r = role.value;
    const items: NavItem[] = [];

    if (r === 'gate_officer') {
        items.push({ title: 'Meja Resepsionis / Gate', href: '/gate', icon: ScanLine });
        items.push({ title: 'Portal Hub Bazar', href: '/hub', icon: MapPin });
    }
    if (r === 'hub_officer') {
        items.push({ title: 'Portal Hub Bazar', href: '/hub', icon: MapPin });
        items.push({ title: 'Meja Resepsionis / Gate', href: '/gate', icon: ScanLine });
    }
    if (r === 'tenant') {
        items.push({ title: 'Portal Tenant F&B', href: '/tenant', icon: Store });
    }
    if (r === 'runner') {
        items.push({ title: 'Portal Runner / Kurir', href: '/runner', icon: Bike });
    }

    return items;
});

const footerNavItems: NavItem[] = [
    { title: 'Beranda', href: '/', icon: ExternalLink },
    { title: 'e-Ticket', href: '/e-ticket', icon: Ticket },
    { title: 'Bazar F&B', href: '/bazar', icon: UtensilsCrossed },
    { title: 'Liputan', href: '/liputan', icon: Camera },
];
</script>

<template>
    <Sidebar collapsible="icon" variant="inset">
        <div :class="['h-1 w-full shrink-0 rounded-t-lg bg-gradient-to-r', roleTheme.accentStripeGradient]" />
        <SidebarHeader class="pb-2 pt-3">
            <SidebarMenu>
                <SidebarMenuItem>
                    <SidebarMenuButton size="lg" as-child class="hover:bg-muted/70">
                        <Link :href="route('dashboard')">
                            <AppLogo />
                        </Link>
                    </SidebarMenuButton>
                </SidebarMenuItem>
            </SidebarMenu>
        </SidebarHeader>

        <SidebarContent class="gap-1.5 py-2">
            <template v-if="isAdmin">
                <NavMain label="Ringkasan" :items="overviewItems" />
                <NavMain label="Manajemen" :items="managementDropdownItems" />
            </template>
            <NavMain v-else-if="operatorOnlyItems.length > 0" label="Portal Petugas" :items="operatorOnlyItems" />
        </SidebarContent>

        <SidebarFooter class="gap-2 pt-2">
            <NavFooter :items="footerNavItems" />
            <NavUser />
        </SidebarFooter>
    </Sidebar>
    <slot />
</template>
