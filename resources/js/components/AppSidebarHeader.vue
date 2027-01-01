<script setup lang="ts">
import { Breadcrumb, BreadcrumbItem, BreadcrumbLink, BreadcrumbList, BreadcrumbPage, BreadcrumbSeparator } from '@/components/ui/breadcrumb';
import { SidebarTrigger } from '@/components/ui/sidebar';
import { ROLE_THEMES, useRoleTheme } from '@/composables/useRoleTheme';
import type { BreadcrumbItemType } from '@/types';
import { Link, usePage } from '@inertiajs/vue3';
import { ScanLine, UserRound } from 'lucide-vue-next';
import { computed } from 'vue';

defineProps<{
    breadcrumbs?: BreadcrumbItemType[];
}>();

defineEmits<{
    openMobileMenu: [];
}>();

const page = usePage<{ auth?: { user?: { role?: string } } }>();
const role = computed(() => page.props.auth?.user?.role || '');
const currentUrl = computed(() => page.url || '');
const canAccessGate = computed(() => ['super_admin', 'admin', 'gate_officer', 'hub_officer'].includes(role.value));
const isOnGatePage = computed(() => currentUrl.value.startsWith('/gate'));
const { roleTheme } = useRoleTheme();

const headerTheme = computed(() => {
    if (currentUrl.value.startsWith('/gate')) return ROLE_THEMES.gate_officer;
    if (currentUrl.value.startsWith('/hub')) return ROLE_THEMES.hub_officer;
    if (currentUrl.value.startsWith('/tenant')) return ROLE_THEMES.tenant;
    if (currentUrl.value.startsWith('/runner')) return ROLE_THEMES.runner;
    return roleTheme.value;
});
</script>

<template>
    <header
        :class="[
            'relative sticky top-0 z-20 flex min-h-[calc(3.5rem+env(safe-area-inset-top))] shrink-0 items-center justify-between gap-2 border-b-0 px-4 pt-[env(safe-area-inset-top)] transition-[width,height] ease-linear group-has-[[data-collapsible=icon]]/sidebar-wrapper:h-12 sm:px-6 md:h-14 md:min-h-0 md:border-b md:border-border md:bg-card/85 md:pt-0 md:backdrop-blur-md',
            headerTheme.heroPastelHeaderClass,
        ]"
    >
        <div :class="['pointer-events-none absolute inset-x-0 top-0 hidden h-[3px] bg-gradient-to-r md:block', headerTheme.accentStripeGradient]" />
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
                    headerTheme.badgeClass,
                ]"
            >
                <span class="h-1.5 w-1.5 rounded-full bg-current" />
                <span>{{ headerTheme.badgeLabel }}</span>
            </span>
            <Link
                v-if="canAccessGate && !isOnGatePage"
                href="/gate"
                title="Gate Check-in"
                class="inline-flex h-9 w-9 items-center justify-center rounded-full bg-white/90 text-[#1E242B] ring-1 ring-black/[0.06] transition hover:bg-white sm:h-auto sm:w-auto sm:gap-1.5 sm:bg-secondary sm:px-3 sm:py-1 sm:text-[11px] sm:font-bold sm:text-secondary-foreground sm:ring-0 sm:hover:bg-primary sm:hover:text-primary-foreground"
            >
                <ScanLine class="h-4 w-4 sm:h-3.5 sm:w-3.5" />
                <span class="hidden sm:inline">Gate Check-in</span>
            </Link>
            <slot name="mobile-actions" />
            <button
                type="button"
                @click="$emit('openMobileMenu')"
                aria-label="Menu Akun &amp; Portal"
                :class="[
                    'shadow-xs flex h-9 w-9 cursor-pointer items-center justify-center rounded-full transition active:scale-90 md:hidden',
                    headerTheme.pillBgClass,
                ]"
            >
                <UserRound :class="['h-[18px] w-[18px]', headerTheme.pillIconClass]" />
            </button>
        </div>
    </header>
</template>
