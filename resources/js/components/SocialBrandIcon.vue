<script setup lang="ts">
import { Globe } from 'lucide-vue-next';
import { computed, useId } from 'vue';

const props = withDefaults(
    defineProps<{
        platform: string;
        label?: string;
        url?: string;
        sizeClass?: string;
    }>(),
    {
        label: '',
        url: '',
        sizeClass: 'h-5 w-5',
    },
);

const gradId = useId();
const key = computed(() => `${props.platform} ${props.label} ${props.url}`.toLowerCase().trim());
</script>

<template>
    <!-- Instagram -->
    <svg v-if="key.includes('instagram') || key === 'ig'" viewBox="0 0 24 24" :class="sizeClass" aria-hidden="true">
        <defs>
            <linearGradient :id="gradId" x1="15%" y1="90%" x2="85%" y2="10%">
                <stop offset="0%" stop-color="#FFDC80" />
                <stop offset="25%" stop-color="#F77737" />
                <stop offset="55%" stop-color="#E1306C" />
                <stop offset="85%" stop-color="#833AB4" />
                <stop offset="100%" stop-color="#5851DB" />
            </linearGradient>
        </defs>
        <rect x="2" y="2" width="20" height="20" rx="6" :fill="`url(#${gradId})`" />
        <rect x="5.5" y="5.5" width="13" height="13" rx="3.8" fill="none" stroke="#FFFFFF" stroke-width="1.75" />
        <circle cx="12" cy="12" r="3.1" fill="none" stroke="#FFFFFF" stroke-width="1.75" />
        <circle cx="16" cy="8" r="1.05" fill="#FFFFFF" />
    </svg>

    <!-- YouTube -->
    <svg v-else-if="key.includes('youtube') || key === 'yt'" viewBox="0 0 24 24" :class="sizeClass" aria-hidden="true">
        <path
            d="M22.54 6.42a2.78 2.78 0 0 0-1.94-2C18.88 4 12 4 12 4s-6.88 0-8.6.46a2.78 2.78 0 0 0-1.94 2A29 29 0 0 0 1 11.75a29 29 0 0 0 .46 5.33A2.78 2.78 0 0 0 3.4 19.1c1.72.46 8.6.46 8.6.46s6.88 0 8.6-.46a2.78 2.78 0 0 0 1.94-2 29 29 0 0 0 .46-5.25 29 29 0 0 0-.46-5.43z"
            fill="#FF0000"
        />
        <polygon points="9.75 15.02 15.5 11.75 9.75 8.48 9.75 15.02" fill="#FFFFFF" />
    </svg>

    <!-- TikTok -->
    <svg v-else-if="key.includes('tiktok')" viewBox="0 0 24 24" :class="sizeClass" aria-hidden="true">
        <rect x="2" y="2" width="20" height="20" rx="5.5" fill="#111111" />
        <path
            d="M14.3 5.8v7.6a2.75 2.75 0 1 1-2.15-2.68v1.95a1.15 1.15 0 1 0 .65 1.03V5.8h1.5c.35 1.55 1.55 2.72 3.15 2.95v1.65a4.6 4.6 0 0 1-3.15-1.15z"
            fill="#25F4EE"
            transform="translate(-0.45,-0.35)"
        />
        <path
            d="M14.3 5.8v7.6a2.75 2.75 0 1 1-2.15-2.68v1.95a1.15 1.15 0 1 0 .65 1.03V5.8h1.5c.35 1.55 1.55 2.72 3.15 2.95v1.65a4.6 4.6 0 0 1-3.15-1.15z"
            fill="#FE2C55"
            transform="translate(0.45,0.35)"
        />
        <path
            d="M14.3 5.8v7.6a2.75 2.75 0 1 1-2.15-2.68v1.95a1.15 1.15 0 1 0 .65 1.03V5.8h1.5c.35 1.55 1.55 2.72 3.15 2.95v1.65a4.6 4.6 0 0 1-3.15-1.15z"
            fill="#FFFFFF"
        />
    </svg>

    <!-- Facebook -->
    <svg v-else-if="key.includes('facebook') || key === 'fb'" viewBox="0 0 24 24" :class="sizeClass" aria-hidden="true">
        <circle cx="12" cy="12" r="10" fill="#1877F2" />
        <path
            d="M13.5 19v-6.2h2.1l.35-2.4H13.5V8.85c0-.7.2-1.15 1.2-1.15h1.3V5.55c-.22-.03-1-.1-1.9-.1-1.88 0-3.15 1.15-3.15 3.25v1.7H8.8v2.4h2.15V19h2.55z"
            fill="#FFFFFF"
        />
    </svg>

    <!-- WhatsApp -->
    <svg v-else-if="key.includes('whatsapp') || key === 'wa'" viewBox="0 0 24 24" :class="sizeClass" aria-hidden="true">
        <circle cx="12" cy="12" r="10" fill="#25D366" />
        <path
            d="M16.2 14.35c-.22-.11-1.3-.64-1.5-.72s-.35-.11-.5.11-.57.72-.7.86-.26.17-.48.06a6.1 6.1 0 0 1-1.8-1.11 6.8 6.8 0 0 1-1.25-1.55c-.13-.22 0-.34.1-.45.1-.1.22-.26.33-.39s.15-.22.22-.37.04-.28-.02-.39-.5-1.2-.68-1.64c-.18-.43-.36-.37-.5-.38h-.42a.82.82 0 0 0-.6.28 2.5 2.5 0 0 0-.78 1.86 4.35 4.35 0 0 0 .91 2.31 9.95 9.95 0 0 0 3.81 3.37 12.8 12.8 0 0 0 1.27.47 3.05 3.05 0 0 0 1.4.09 2.3 2.3 0 0 0 1.5-1.06 1.85 1.85 0 0 0 .13-1.06c-.06-.1-.2-.16-.42-.27z"
            fill="#FFFFFF"
        />
    </svg>

    <!-- GALAKSI Official Site -->
    <img
        v-else-if="key.includes('galaksi')"
        src="/images/logo-galaksi.png"
        alt="GALAKSI"
        :class="['object-contain', sizeClass]"
    />

    <!-- SAANS Official School Site -->
    <img
        v-else-if="key.includes('saans') || key.includes('sekolah')"
        src="/images/logo-saans-portrait.png"
        alt="SAANS"
        :class="['object-contain', sizeClass]"
    />

    <!-- Website / Default -->
    <span
        v-else
        :class="['inline-flex items-center justify-center rounded-full bg-[#007B69] text-white', sizeClass]"
        aria-hidden="true"
    >
        <Globe class="h-[58%] w-[58%]" />
    </span>
</template>
