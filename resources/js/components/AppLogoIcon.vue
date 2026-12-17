<script setup lang="ts">
import type { HTMLAttributes } from 'vue';

defineOptions({
    inheritAttrs: false,
});

interface Props {
    className?: HTMLAttributes['class'];
}

defineProps<Props>();
</script>

<template>
    <img src="/images/logo-galaksi.webp" alt="Logo GALAKSI" decoding="async" :class="['object-contain', className]" v-bind="$attrs" />
</template>
