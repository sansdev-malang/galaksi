<script setup lang="ts">
import { Breadcrumb, BreadcrumbItem, BreadcrumbLink, BreadcrumbList, BreadcrumbPage, BreadcrumbSeparator } from '@/components/ui/breadcrumb';
import { SidebarTrigger } from '@/components/ui/sidebar';
import { useRoleTheme } from '@/composables/useRoleTheme';
import type { BreadcrumbItemType } from '@/types';
import { Link, usePage } from '@inertiajs/vue3';
import { ExternalLink, ScanLine, UserRound } from 'lucide-vue-next';
import { computed } from 'vue';

defineProps<{
    breadcrumbs?: BreadcrumbItemType[];
}>();

defineEmits<{
    openMobileMenu: [];
}>();

const page = usePage<{ auth?: { user?: { role?: string } } }>();
const role = computed(() => page.props.auth?.user?.role || '');
const canAccessGate = computed(() => ['super_admin', 'admin', 'gate_officer', 'hub_officer'].includes(role.value));
const isOnGatePage = computed(() => (page.url || '').startsWith('/gate'));
const { roleTheme } = useRoleTheme();
</script>

<template>
    <header
        class="relative sticky top-0 z-20 flex h-14 shrink-0 items-center justify-between gap-2 border-b bg-card/85 px-4 backdrop-blur-md transition-[width,height] ease-linear group-has-[[data-collapsible=icon]]/sidebar-wrapper:h-12 sm:px-6"
    >
        <div :class="['pointer-events-none absolute inset-x-0 top-0 h-[3px] bg-gradient-to-r', roleTheme.accentStripeGradient]" />
        <div class="flex min-w-0 flex-1 items-center gap-2 sm:gap-2.5">
            <SidebarTrigger class="-ml-1 hidden shrink-0 text-foreground/80 hover:text-primary md:inline-flex" />
            <div class="hidden h-4 w-px shrink-0 bg-border md:block" />
            <Link href="/dashboard" class="flex shrink-0 items-center md:hidden">
                <img src="/images/logo-galaksi.webp" alt="GALAKSI" width="30" height="30" decoding="async" class="h-7 w-7 object-contain" />
            </Link>
            <template v-if="breadcrumbs && breadcrumbs.length > 0">
                <Breadcrumb class="min-w-0">
                    <BreadcrumbList class="flex-nowrap text-xs font-semibold">
                        <template v-for="(item, index) in breadcrumbs" :key="index">
                            <BreadcrumbItem class="min-w-0">
                                <template v-if="index === breadcrumbs.length - 1">
                                    <BreadcrumbPage class="truncate text-sm font-extrabold text-foreground md:text-xs md:font-bold">{{
                                        item.title
                                    }}</BreadcrumbPage>
                                </template>
                                <template v-else>
                                    <BreadcrumbLink :href="item.href" class="hidden truncate text-muted-foreground hover:text-primary sm:inline">
                                        {{ item.title }}
                                    </BreadcrumbLink>
                                </template>
                            </BreadcrumbItem>
                            <BreadcrumbSeparator v-if="index !== breadcrumbs.length - 1" class="hidden sm:inline-flex" />
                        </template>
                    </BreadcrumbList>
                </Breadcrumb>
            </template>
        </div>

        <div class="flex shrink-0 items-center gap-1.5 sm:gap-2">
            <span
                :class="[
                    'hidden items-center gap-1.5 rounded-full px-2.5 py-1 text-[10px] font-extrabold uppercase tracking-wider sm:inline-flex',
                    roleTheme.badgeClass,
                ]"
            >
                <span class="h-1.5 w-1.5 rounded-full bg-current" />
                <span>{{ roleTheme.badgeLabel }}</span>
            </span>
            <Link
                v-if="canAccessGate && !isOnGatePage"
                href="/gate"
                title="Gate Check-in"
                class="inline-flex h-8 w-8 items-center justify-center rounded-full bg-secondary text-secondary-foreground transition hover:bg-primary hover:text-primary-foreground sm:h-auto sm:w-auto sm:gap-1.5 sm:px-3 sm:py-1 sm:text-[11px] sm:font-bold"
            >
                <ScanLine class="h-3.5 w-3.5" />
                <span class="hidden sm:inline">Gate Check-in</span>
            </Link>
            <a
                href="/"
                target="_blank"
                rel="noopener noreferrer"
                title="Situs Publik (Buka di tab baru)"
                class="inline-flex h-8 items-center gap-1.5 rounded-full border bg-background px-2.5 text-[11px] font-bold text-foreground transition hover:border-primary hover:text-primary sm:h-auto sm:px-3 sm:py-1"
            >
                <span class="hidden sm:inline">Situs Publik</span>
                <span class="sm:hidden">Web</span>
                <ExternalLink class="h-3 w-3" />
            </a>
            <button
                type="button"
                @click="$emit('openMobileMenu')"
                aria-label="Menu Akun &amp; Portal"
                :class="[
                    'flex h-8 w-8 cursor-pointer items-center justify-center rounded-full transition active:scale-90 md:hidden',
                    roleTheme.pillBgClass,
                ]"
            >
                <UserRound :class="['h-4 w-4', roleTheme.pillIconClass]" />
            </button>
        </div>
    </header>
</template>
