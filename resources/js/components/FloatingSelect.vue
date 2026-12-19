<script setup lang="ts">
import { Check, ChevronDown } from 'lucide-vue-next';
import type { Component } from 'vue';
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';

export interface SelectOption {
    value: string | number;
    label: string;
    description?: string;
}

interface Props {
    modelValue: string | number | null | undefined;
    options: SelectOption[];
    id?: string;
    label?: string;
    placeholder?: string;
    icon?: Component;
    hasError?: boolean;
    disabled?: boolean;
    compact?: boolean;
    theme?: 'public' | 'admin' | 'hero';
}

const props = withDefaults(defineProps<Props>(), {
    id: undefined,
    label: '',
    placeholder: 'Pilih opsi...',
    icon: undefined,
    hasError: false,
    disabled: false,
    compact: false,
    theme: 'public',
});

const emit = defineEmits<{
    (e: 'update:modelValue', value: string | number): void;
    (e: 'change', value: string | number): void;
}>();

const isOpen = ref(false);
const rootRef = ref<HTMLElement | null>(null);

const selectedOption = computed(() => props.options.find((opt) => String(opt.value) === String(props.modelValue ?? '')) ?? null);

const displayText = computed(() => selectedOption.value?.label || props.placeholder);

function toggleOpen() {
    if (props.disabled) return;
    isOpen.value = !isOpen.value;
}

function selectOption(opt: SelectOption) {
    emit('update:modelValue', opt.value);
    emit('change', opt.value);
    isOpen.value = false;
}

function handleDocumentClick(event: MouseEvent) {
    if (rootRef.value && !rootRef.value.contains(event.target as Node)) {
        isOpen.value = false;
    }
}

function handleKeydown(event: KeyboardEvent) {
    if (event.key === 'Escape') {
        isOpen.value = false;
    }
}

onMounted(() => {
    document.addEventListener('click', handleDocumentClick);
    document.addEventListener('keydown', handleKeydown);
});

onBeforeUnmount(() => {
    document.removeEventListener('click', handleDocumentClick);
    document.removeEventListener('keydown', handleKeydown);
});
</script>

<template>
    <div ref="rootRef" class="galaksi-float-group relative w-full">
        <button
            :id="id"
            type="button"
            :disabled="disabled"
            @click="toggleOpen"
            :aria-expanded="isOpen"
            :class="[
                'flex w-full cursor-pointer items-center justify-between gap-2 text-left transition-all duration-150 focus:outline-none disabled:cursor-not-allowed disabled:opacity-60',
                compact ? 'h-9 rounded-xl px-3 text-xs font-bold' : 'h-[3.1rem] rounded-[0.95rem] px-3.5 text-[13.5px] font-semibold',
                icon ? (compact ? 'pl-8' : 'pl-[2.65rem]') : '',
                theme === 'admin'
                    ? 'border border-border bg-background text-foreground hover:border-primary/50'
                    : theme === 'hero'
                      ? 'border border-white/25 bg-white/95 text-slate-900 shadow-sm'
                      : 'border border-[#D6E0DD] bg-white text-[#14201E] hover:border-[#007B69]/50',
                hasError
                    ? 'border-rose-500 ring-1 ring-rose-500'
                    : isOpen
                      ? theme === 'admin'
                          ? 'border-primary ring-1 ring-primary'
                          : 'border-[#007B69] ring-1 ring-[#007B69]'
                      : '',
            ]"
        >
            <span
                v-if="icon"
                :class="[
                    'pointer-events-none absolute top-1/2 -translate-y-1/2 transition-colors',
                    compact ? 'left-2.5' : 'left-3.5',
                    isOpen ? (theme === 'admin' ? 'text-primary' : 'text-[#007B69]') : theme === 'admin' ? 'text-muted-foreground' : 'text-[#7A8885]',
                ]"
            >
                <component :is="icon" :class="compact ? 'h-3.5 w-3.5' : 'h-4 w-4'" />
            </span>

            <span :class="['min-w-0 flex-1 truncate', !selectedOption && 'opacity-70']">
                {{ displayText }}
            </span>

            <ChevronDown
                :class="[
                    'h-4 w-4 shrink-0 transition-transform duration-200',
                    isOpen ? 'rotate-180' : '',
                    isOpen ? (theme === 'admin' ? 'text-primary' : 'text-[#007B69]') : theme === 'admin' ? 'text-muted-foreground' : 'text-[#7A8885]',
                ]"
            />
        </button>

        <!-- Floating Outlined Label (Google Material Style) -->
        <label
            v-if="label && !compact"
            :for="id"
            :class="[
                'pointer-events-none absolute left-3 top-0 z-[2] -translate-y-1/2 rounded px-1 text-[11px] font-bold transition-colors',
                theme === 'admin' ? 'bg-background' : 'bg-white',
                hasError
                    ? 'text-rose-600'
                    : isOpen
                      ? theme === 'admin'
                          ? 'text-primary'
                          : 'text-[#007B69]'
                      : theme === 'admin'
                        ? 'text-muted-foreground'
                        : 'text-[#546460]',
            ]"
        >
            {{ label }}
        </label>

        <!-- Styled Popover Dropdown Panel -->
        <Transition
            enter-active-class="transition duration-150 ease-out"
            enter-from-class="translate-y-1 opacity-0 scale-[0.98]"
            enter-to-class="translate-y-0 opacity-100 scale-100"
            leave-active-class="transition duration-100 ease-in"
            leave-from-class="translate-y-0 opacity-100 scale-100"
            leave-to-class="translate-y-1 opacity-0 scale-[0.98]"
        >
            <div
                v-if="isOpen"
                :class="[
                    'absolute left-0 right-0 z-50 mt-1.5 max-h-64 overflow-y-auto rounded-2xl p-1.5 shadow-[0_18px_42px_rgba(16,42,35,0.16)]',
                    theme === 'admin' ? 'border border-border bg-popover text-popover-foreground' : 'border border-[#DCE5E2] bg-white text-[#14201E]',
                ]"
            >
                <button
                    v-for="opt in options"
                    :key="String(opt.value)"
                    type="button"
                    @click="selectOption(opt)"
                    :class="[
                        'flex w-full cursor-pointer items-center justify-between gap-2.5 rounded-xl px-3 py-2 text-left text-xs transition',
                        String(opt.value) === String(modelValue ?? '')
                            ? theme === 'admin'
                                ? 'bg-primary/12 font-extrabold text-primary'
                                : 'bg-[#EBF6F3] font-extrabold text-[#005E50]'
                            : theme === 'admin'
                              ? 'font-medium text-foreground hover:bg-muted'
                              : 'font-medium text-[#14201E] hover:bg-[#F5F9F8]',
                    ]"
                >
                    <div class="min-w-0 flex-1">
                        <div class="truncate">{{ opt.label }}</div>
                        <div v-if="opt.description" :class="['truncate text-[10px]', theme === 'admin' ? 'text-muted-foreground' : 'text-[#60706D]']">
                            {{ opt.description }}
                        </div>
                    </div>
                    <Check
                        v-if="String(opt.value) === String(modelValue ?? '')"
                        :class="['h-4 w-4 shrink-0', theme === 'admin' ? 'text-primary' : 'text-[#007B69]']"
                    />
                </button>
                <div
                    v-if="options.length === 0"
                    :class="['px-3 py-2.5 text-center text-xs', theme === 'admin' ? 'text-muted-foreground' : 'text-[#60706D]']"
                >
                    Tidak ada pilihan tersedia
                </div>
            </div>
        </Transition>
    </div>
</template>
