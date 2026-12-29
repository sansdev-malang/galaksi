<script setup lang="ts">
import { Collapsible, CollapsibleContent, CollapsibleTrigger } from '@/components/ui/collapsible';
import {
    SidebarGroup,
    SidebarGroupLabel,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
    SidebarMenuSub,
    SidebarMenuSubButton,
    SidebarMenuSubItem,
    useSidebar,
} from '@/components/ui/sidebar';
import { type NavItem, type SharedData } from '@/types';
import { Link, usePage } from '@inertiajs/vue3';
import { ChevronRight } from 'lucide-vue-next';
import { reactive, watch } from 'vue';

const props = withDefaults(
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

function parseUrlParts(raw: string): { path: string; params: URLSearchParams } {
    const [pathPart, queryPart = ''] = raw.split('?');
    return {
        path: pathPart.replace(/\/+$/, '') || '/',
        params: new URLSearchParams(queryPart),
    };
}

function isItemActive(item: NavItem): boolean {
    if (typeof item.isActive === 'boolean') return item.isActive;
    const href = item.href || '';
    const current = page.url || '';

    const targetParts = parseUrlParts(href);
    const currentParts = parseUrlParts(current);

    if (targetParts.path === '/admin' && Array.from(targetParts.params.keys()).length === 0) {
        if (currentParts.path !== '/admin') return false;
        const tab = currentParts.params.get('tab');
        return tab === null || tab === '' || tab === 'overview';
    }
    if (targetParts.path === '/admin/online-users') {
        return currentParts.path.startsWith('/admin/online-users');
    }
    if (targetParts.path !== currentParts.path) {
        return false;
    }

    for (const [key, val] of targetParts.params.entries()) {
        if (currentParts.params.get(key) !== val) {
            return false;
        }
    }

    return true;
}

function hasActiveChild(item: NavItem): boolean {
    return Boolean(item.items?.some((sub) => isItemActive(sub)));
}

const openGroups = reactive<Record<string, boolean>>({});

function syncActiveGroups() {
    props.items.forEach((item) => {
        if (item.items && item.items.length > 0 && hasActiveChild(item)) {
            openGroups[item.title] = true;
        } else if (item.items && item.items.length > 0 && !(item.title in openGroups)) {
            openGroups[item.title] = false;
        }
    });
}

watch(
    () => page.url,
    () => {
        syncActiveGroups();
    },
    { immediate: true },
);
</script>

<template>
    <SidebarGroup class="px-2.5 py-1">
        <SidebarGroupLabel v-if="label" class="px-2 text-[10px] font-extrabold uppercase tracking-[0.16em] text-muted-foreground/80">
            {{ label }}
        </SidebarGroupLabel>
        <SidebarMenu class="gap-0.5">
            <template v-for="item in items" :key="item.title">
                <Collapsible v-if="item.items && item.items.length > 0" as-child v-model:open="openGroups[item.title]" class="group/collapsible">
                    <SidebarMenuItem>
                        <CollapsibleTrigger as-child>
                            <SidebarMenuButton
                                :tooltip="item.title"
                                :is-active="hasActiveChild(item) && !openGroups[item.title]"
                                class="cursor-pointer rounded-xl px-2.5 py-2 text-[13px] font-semibold text-foreground/80 transition hover:bg-muted/80 hover:text-foreground data-[active=true]:bg-sidebar-accent data-[active=true]:font-bold data-[active=true]:text-sidebar-accent-foreground data-[active=true]:ring-1 data-[active=true]:ring-sidebar-primary/25"
                            >
                                <component v-if="item.icon" :is="item.icon" class="h-4 w-4 shrink-0" />
                                <span class="truncate">{{ item.title }}</span>
                                <ChevronRight
                                    class="ml-auto h-3.5 w-3.5 shrink-0 text-muted-foreground transition-transform duration-200 group-data-[state=open]/collapsible:rotate-90"
                                />
                            </SidebarMenuButton>
                        </CollapsibleTrigger>
                        <CollapsibleContent>
                            <SidebarMenuSub class="mr-0 pr-0">
                                <SidebarMenuSubItem v-for="sub in item.items" :key="sub.title">
                                    <SidebarMenuSubButton
                                        as-child
                                        size="sm"
                                        :is-active="isItemActive(sub)"
                                        class="h-8 rounded-lg px-2.5 text-[12.5px] font-medium text-foreground/75 transition hover:bg-muted/80 hover:text-foreground data-[active=true]:bg-sidebar-accent data-[active=true]:font-bold data-[active=true]:text-sidebar-accent-foreground data-[active=true]:ring-1 data-[active=true]:ring-sidebar-primary/25"
                                    >
                                        <Link :href="sub.href" @click="setOpenMobile(false)">
                                            <component v-if="sub.icon" :is="sub.icon" class="h-3.5 w-3.5 shrink-0" />
                                            <span>{{ sub.title }}</span>
                                        </Link>
                                    </SidebarMenuSubButton>
                                </SidebarMenuSubItem>
                            </SidebarMenuSub>
                        </CollapsibleContent>
                    </SidebarMenuItem>
                </Collapsible>

                <SidebarMenuItem v-else>
                    <SidebarMenuButton
                        as-child
                        :is-active="isItemActive(item)"
                        :tooltip="item.title"
                        class="rounded-xl px-2.5 py-2 text-[13px] font-medium text-foreground/75 transition hover:bg-muted/80 hover:text-foreground data-[active=true]:bg-sidebar-accent data-[active=true]:font-bold data-[active=true]:text-sidebar-accent-foreground data-[active=true]:ring-1 data-[active=true]:ring-sidebar-primary/25"
                    >
                        <Link :href="item.href" @click="setOpenMobile(false)">
                            <component v-if="item.icon" :is="item.icon" class="h-4 w-4 shrink-0" />
                            <span>{{ item.title }}</span>
                        </Link>
                    </SidebarMenuButton>
                </SidebarMenuItem>
            </template>
        </SidebarMenu>
    </SidebarGroup>
</template>
