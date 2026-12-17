<script setup lang="ts">
import AppContent from '@/components/AppContent.vue';
import AppShell from '@/components/AppShell.vue';
import AppSidebar from '@/components/AppSidebar.vue';
import AppSidebarHeader from '@/components/AppSidebarHeader.vue';
import type { BreadcrumbItemType } from '@/types';
import { usePage } from '@inertiajs/vue3';
import { CheckCircle2, X, XCircle } from 'lucide-vue-next';
import { computed, ref, watch } from 'vue';

interface Props {
    breadcrumbs?: BreadcrumbItemType[];
}

withDefaults(defineProps<Props>(), {
    breadcrumbs: () => [],
});

const page = usePage<{ flash?: { success?: string | null; error?: string | null } }>();
const flashSuccess = computed(() => page.props.flash?.success ?? null);
const flashError = computed(() => page.props.flash?.error ?? null);
const dismissedSuccess = ref<string | null>(null);
const dismissedError = ref<string | null>(null);

watch(flashSuccess, (val) => {
    if (val) dismissedSuccess.value = null;
});
watch(flashError, (val) => {
    if (val) dismissedError.value = null;
});
</script>

<template>
    <AppShell variant="sidebar">
        <AppSidebar />
        <AppContent variant="sidebar">
            <AppSidebarHeader :breadcrumbs="breadcrumbs" />
            <div
                v-if="(flashSuccess && dismissedSuccess !== flashSuccess) || (flashError && dismissedError !== flashError)"
                class="w-full space-y-2 px-4 pt-4 sm:px-6"
            >
                <div
                    v-if="flashSuccess && dismissedSuccess !== flashSuccess"
                    class="flex items-center justify-between gap-2 rounded-xl border border-emerald-500/35 bg-emerald-500/10 px-4 py-2.5 text-xs font-bold text-emerald-800 dark:text-emerald-200"
                >
                    <div class="flex items-center gap-2">
                        <CheckCircle2 class="h-4 w-4 shrink-0 text-emerald-600" />
                        <span>{{ flashSuccess }}</span>
                    </div>
                    <button type="button" @click="dismissedSuccess = flashSuccess" class="cursor-pointer opacity-70 hover:opacity-100">
                        <X class="h-3.5 w-3.5" />
                    </button>
                </div>
                <div
                    v-if="flashError && dismissedError !== flashError"
                    class="flex items-center justify-between gap-2 rounded-xl border border-rose-500/35 bg-rose-500/10 px-4 py-2.5 text-xs font-bold text-rose-800 dark:text-rose-200"
                >
                    <div class="flex items-center gap-2">
                        <XCircle class="h-4 w-4 shrink-0 text-rose-600" />
                        <span>{{ flashError }}</span>
                    </div>
                    <button type="button" @click="dismissedError = flashError" class="cursor-pointer opacity-70 hover:opacity-100">
                        <X class="h-3.5 w-3.5" />
                    </button>
                </div>
            </div>
            <slot />
        </AppContent>
    </AppShell>
</template>
