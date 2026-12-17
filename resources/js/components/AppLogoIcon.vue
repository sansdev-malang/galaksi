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
    <img src="/images/logo-galaksi.png" alt="Logo GALAKSI" :class="['object-contain', className]" v-bind="$attrs" />
</template>
