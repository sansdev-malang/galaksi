<script setup lang="ts">
import { SidebarGroup, SidebarGroupLabel, SidebarMenu, SidebarMenuButton, SidebarMenuItem, useSidebar } from '@/components/ui/sidebar';
import { type NavItem, type SharedData } from '@/types';
import { Link, usePage } from '@inertiajs/vue3';

withDefaults(
    defineProps<{
        items: NavItem[];
        label?: string;
    }>(),
    {
        label: 'Menu',
    },
);

const page = usePage<SharedData>();
const { setOpenMobile } = useSidebar();

function isItemActive(item: NavItem): boolean {
    if (typeof item.isActive === 'boolean') return item.isActive;
    const href = item.href || '';
    const current = page.url || '';
    if (href === '/admin') {
        return current === '/admin' || current === '/admin?tab=overview';
    }
    return current === href;
}
</script>

<template>
    <SidebarGroup class="px-2.5 py-1">
        <SidebarGroupLabel class="px-2 text-[10px] font-extrabold uppercase tracking-[0.16em] text-muted-foreground/80">
            {{ label }}
        </SidebarGroupLabel>
        <SidebarMenu class="gap-0.5">
            <SidebarMenuItem v-for="item in items" :key="item.title">
                <SidebarMenuButton
                    as-child
                    :is-active="isItemActive(item)"
                    :tooltip="item.title"
                    class="rounded-xl px-2.5 py-2 text-[13px] font-medium text-foreground/75 transition hover:bg-muted/80 hover:text-foreground data-[active=true]:bg-[#FDF6E4] data-[active=true]:font-bold data-[active=true]:text-[#8A5A0A] data-[active=true]:ring-1 data-[active=true]:ring-[#EBD9AA] dark:data-[active=true]:bg-amber-500/15 dark:data-[active=true]:text-amber-300 dark:data-[active=true]:ring-amber-500/30"
                >
                    <Link :href="item.href" @click="setOpenMobile(false)">
                        <component v-if="item.icon" :is="item.icon" class="h-4 w-4 shrink-0" />
                        <span>{{ item.title }}</span>
                    </Link>
                </SidebarMenuButton>
            </SidebarMenuItem>
        </SidebarMenu>
    </SidebarGroup>
</template>
