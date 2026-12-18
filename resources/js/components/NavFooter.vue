<script setup lang="ts">
import { SidebarGroup, SidebarGroupContent, useSidebar } from '@/components/ui/sidebar';
import { type NavItem } from '@/types';

interface Props {
    items: NavItem[];
    class?: string;
}

defineProps<Props>();
const { setOpenMobile } = useSidebar();
</script>

<template>
    <SidebarGroup :class="`px-2.5 py-1 group-data-[collapsible=icon]:hidden ${$props.class || ''}`">
        <SidebarGroupContent>
            <div class="mb-1.5 px-1 text-[10px] font-extrabold uppercase tracking-[0.15em] text-muted-foreground">Lihat Halaman Publik</div>
            <div class="grid grid-cols-2 gap-1.5">
                <a
                    v-for="item in items"
                    :key="item.title"
                    :href="item.href"
                    target="_blank"
                    rel="noopener noreferrer"
                    @click="setOpenMobile(false)"
                    class="flex items-center gap-1.5 rounded-lg border bg-muted/40 px-2.5 py-1.5 text-[11px] font-semibold text-foreground/80 transition hover:border-amber-300 hover:bg-[#FDF6E4] hover:text-[#8A5A0A]"
                >
                    <component v-if="item.icon" :is="item.icon" class="h-3 w-3 shrink-0 opacity-80" />
                    <span class="truncate">{{ item.title }}</span>
                </a>
            </div>
        </SidebarGroupContent>
    </SidebarGroup>
</template>
