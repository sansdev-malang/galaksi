<script setup lang="ts">
import { Breadcrumb, BreadcrumbItem, BreadcrumbLink, BreadcrumbList, BreadcrumbPage, BreadcrumbSeparator } from '@/components/ui/breadcrumb';
import { SidebarTrigger } from '@/components/ui/sidebar';
import type { BreadcrumbItemType } from '@/types';
import { Link, usePage } from '@inertiajs/vue3';
import { ExternalLink, ScanLine } from 'lucide-vue-next';
import { computed } from 'vue';

defineProps<{
    breadcrumbs?: BreadcrumbItemType[];
}>();

const page = usePage<{ auth?: { user?: { role?: string } } }>();
const role = computed(() => page.props.auth?.user?.role || '');
const canAccessGate = computed(() => ['super_admin', 'admin', 'gate_officer', 'hub_officer'].includes(role.value));
const isOnGatePage = computed(() => (page.url || '').startsWith('/gate'));
</script>

<template>
    <header
        class="sticky top-0 z-20 flex h-14 shrink-0 items-center justify-between gap-2 border-b bg-card/85 px-4 backdrop-blur-md transition-[width,height] ease-linear group-has-[[data-collapsible=icon]]/sidebar-wrapper:h-12 sm:px-6"
    >
        <div class="flex min-w-0 items-center gap-2.5">
            <SidebarTrigger class="-ml-1 text-foreground/80 hover:text-primary" />
            <div class="h-4 w-px bg-border" />
            <template v-if="breadcrumbs && breadcrumbs.length > 0">
                <Breadcrumb>
                    <BreadcrumbList class="text-xs font-semibold">
                        <template v-for="(item, index) in breadcrumbs" :key="index">
                            <BreadcrumbItem>
                                <template v-if="index === breadcrumbs.length - 1">
                                    <BreadcrumbPage class="font-bold text-foreground">{{ item.title }}</BreadcrumbPage>
                                </template>
                                <template v-else>
                                    <BreadcrumbLink :href="item.href" class="text-muted-foreground hover:text-primary">
                                        {{ item.title }}
                                    </BreadcrumbLink>
                                </template>
                            </BreadcrumbItem>
                            <BreadcrumbSeparator v-if="index !== breadcrumbs.length - 1" />
                        </template>
                    </BreadcrumbList>
                </Breadcrumb>
            </template>
        </div>

        <div class="flex shrink-0 items-center gap-2">
            <Link
                v-if="canAccessGate && !isOnGatePage"
                href="/gate"
                class="hidden items-center gap-1.5 rounded-full bg-secondary px-3 py-1 text-[11px] font-bold text-secondary-foreground transition hover:bg-primary hover:text-primary-foreground sm:inline-flex"
            >
                <ScanLine class="h-3.5 w-3.5" />
                <span>Gate Check-in</span>
            </Link>
            <a
                href="/"
                target="_blank"
                rel="noopener noreferrer"
                class="inline-flex items-center gap-1.5 rounded-full border bg-background px-3 py-1 text-[11px] font-bold text-foreground transition hover:border-primary hover:text-primary"
            >
                <span>Situs Publik</span>
                <ExternalLink class="h-3 w-3" />
            </a>
        </div>
    </header>
</template>
