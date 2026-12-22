<script setup lang="ts">
import { useRoleTheme } from '@/composables/useRoleTheme';

interface Props {
    class?: string;
}

defineProps<Props>();

const { roleTheme } = useRoleTheme();
</script>

<template>
    <img src="/images/logo-galaksi.webp" alt="Logo GALAKSI" width="36" height="36" decoding="async" class="size-9 shrink-0 object-contain" />
    <div class="ml-1.5 grid flex-1 text-left text-sm leading-tight">
        <span class="truncate text-sm font-extrabold tracking-tight text-foreground">GALAKSI 2027</span>
        <span :class="['mt-0.5 truncate text-[10px] font-bold uppercase tracking-[0.14em]', roleTheme.desktopEyebrowClass]">
            {{ roleTheme.shortTag }}
        </span>
    </div>
</template>
