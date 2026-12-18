<script setup lang="ts">
import NavFooter from '@/components/NavFooter.vue';
import NavMain from '@/components/NavMain.vue';
import NavUser from '@/components/NavUser.vue';
import { Sidebar, SidebarContent, SidebarFooter, SidebarHeader, SidebarMenu, SidebarMenuButton, SidebarMenuItem } from '@/components/ui/sidebar';
import { type NavItem } from '@/types';
import { Link, usePage } from '@inertiajs/vue3';
import {
    Award,
    Bike,
    BookOpenText,
    Camera,
    Coins,
    ExternalLink,
    Eye,
    Home,
    LayoutDashboard,
    MapPin,
    ReceiptText,
    ScanLine,
    Sliders,
    Sparkles,
    Store,
    Ticket,
    UserCog,
    Users,
    UtensilsCrossed,
} from 'lucide-vue-next';
import { computed } from 'vue';
import AppLogo from './AppLogo.vue';

const page = usePage<{ auth?: { user?: { role?: string } } }>();
const role = computed(() => page.props.auth?.user?.role || '');
const isAdmin = computed(() => role.value === 'super_admin' || role.value === 'admin');

const overviewItems: NavItem[] = [
    { title: 'Dashboard', href: '/dashboard', icon: Home },
    { title: 'Monitor Live Order', href: '/admin', icon: LayoutDashboard },
];

const ticketingItems: NavItem[] = [
    { title: 'Transaksi & Kursi', href: '/admin?tab=ticket-sales', icon: ReceiptText },
    { title: 'Kelas & Harga Tiket', href: '/admin?tab=eticket', icon: Ticket },
    { title: 'Wali Murid (KK)', href: '/admin?tab=families', icon: Users },
    { title: 'Scan Gate & Check-in', href: '/gate', icon: ScanLine },
];

const bazarSponsorItems: NavItem[] = [
    { title: 'Tenant, Menu & Booth', href: '/admin?tab=bazar', icon: Store },
    { title: 'Hub Bazar Utama', href: '/hub', icon: MapPin },
    { title: 'Hub, Runner & Komisi', href: '/admin?tab=logistics', icon: Bike },
    { title: 'Rekap Keuangan', href: '/admin?tab=finance', icon: Coins },
    { title: 'Sponsor & Mitra', href: '/admin?tab=sponsors', icon: Award },
];

const cmsSystemItems: NavItem[] = [
    { title: 'Manajemen User', href: '/admin?tab=users', icon: UserCog },
    { title: 'Menu & Visibilitas', href: '/admin?tab=visibility', icon: Eye },
    { title: 'Beranda & Rundown', href: '/admin?tab=landing', icon: Sparkles },
    { title: 'Info Acara & Venue', href: '/admin?tab=info-pages', icon: BookOpenText },
    { title: 'Liputan & Live', href: '/admin?tab=coverages', icon: Camera },
    { title: 'Integrasi & .env', href: '/admin?tab=integrations', icon: Sliders },
];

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
                <NavMain label="Ticketing & Gate" :items="ticketingItems" />
                <NavMain label="Bazar & Sponsor" :items="bazarSponsorItems" />
                <NavMain label="Konten & Sistem" :items="cmsSystemItems" />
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
