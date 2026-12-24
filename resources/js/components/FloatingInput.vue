<script setup lang="ts">
import { Eye, EyeOff } from 'lucide-vue-next';
import type { Component } from 'vue';
import { computed, ref } from 'vue';

interface Props {
    modelValue: string;
    id: string;
    label: string;
    type?: string;
    required?: boolean;
    autofocus?: boolean;
    readonly?: boolean;
    preventAutofill?: boolean;
    autocomplete?: string;
    inputmode?: 'text' | 'search' | 'none' | 'tel' | 'url' | 'email' | 'numeric' | 'decimal';
    hasError?: boolean;
    icon?: Component;
    inputClass?: string;
}

const props = withDefaults(defineProps<Props>(), {
    type: 'text',
    required: false,
    autofocus: false,
    readonly: false,
    preventAutofill: false,
    autocomplete: undefined,
    inputmode: undefined,
    hasError: false,
    icon: undefined,
    inputClass: '',
});

const emit = defineEmits<{
    (e: 'update:modelValue', value: string): void;
}>();

const showPassword = ref(false);
const autofillLocked = ref(props.preventAutofill && !props.readonly);
const isPassword = computed(() => props.type === 'password');
const resolvedType = computed(() => (isPassword.value ? (showPassword.value ? 'text' : 'password') : props.type));
const resolvedReadonly = computed(() => props.readonly || autofillLocked.value);
const resolvedAutofocus = computed(() => (props.preventAutofill ? false : props.autofocus));
const resolvedAutocomplete = computed(() => props.autocomplete ?? (props.preventAutofill ? 'off' : undefined));

function unlockAutofill(event: Event) {
    if (!autofillLocked.value) return;
    autofillLocked.value = false;
    const target = event.currentTarget as HTMLInputElement | null;
    if (target && !props.readonly) {
        target.readOnly = false;
    }
}
</script>

<template>
    <div class="galaksi-float-group">
        <input
            :id="id"
            :value="modelValue"
            @input="emit('update:modelValue', ($event.target as HTMLInputElement).value)"
            @pointerdown="unlockAutofill"
            @touchstart="unlockAutofill"
            @keydown="unlockAutofill"
            @focus="unlockAutofill"
            :type="resolvedType"
            :required="required"
            :autofocus="resolvedAutofocus"
            :readonly="resolvedReadonly"
            :autocomplete="resolvedAutocomplete"
            :inputmode="inputmode"
            :data-1p-ignore="preventAutofill ? 'true' : undefined"
            :data-lpignore="preventAutofill ? 'true' : undefined"
            :data-bwignore="preventAutofill ? 'true' : undefined"
            :data-form-type="preventAutofill ? 'other' : undefined"
            placeholder=" "
            :class="[
                'galaksi-float-input',
                {
                    'has-icon': Boolean(icon),
                    'has-trailing': isPassword,
                    'has-error': hasError,
                    'is-autofill-guard': autofillLocked && !readonly,
                },
                inputClass,
            ]"
        />
        <span v-if="icon" class="galaksi-float-icon">
            <component :is="icon" class="h-4 w-4" />
        </span>
        <label :for="id" class="galaksi-float-label">{{ label }}</label>
        <button
            v-if="isPassword"
            type="button"
            @click="showPassword = !showPassword"
            :aria-label="showPassword ? 'Sembunyikan kata sandi' : 'Tampilkan kata sandi'"
            :aria-pressed="showPassword"
            class="absolute inset-y-0 right-0 z-[3] flex cursor-pointer items-center px-3.5 text-slate-400 transition-colors hover:text-[#007B69]"
        >
            <EyeOff v-if="showPassword" class="h-4 w-4" />
            <Eye v-else class="h-4 w-4" />
        </button>
    </div>
</template>
