<script setup>
import { computed } from 'vue';
import { Link } from '@inertiajs/vue3';

const props = defineProps({
    variant: { type: String, default: 'primary' }, // primary | secondary | ghost | danger
    href: { type: String, default: null },
    type: { type: String, default: 'button' },
    disabled: { type: Boolean, default: false },
    size: { type: String, default: 'md' }, // sm | md
});

const cls = computed(() => [
    'inline-flex items-center justify-center gap-2 rounded-md font-semibold transition focus:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 focus-visible:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-50',
    props.size === 'sm' ? 'px-3 py-1.5 text-sm' : 'px-4 py-2 text-sm',
    {
        primary: 'bg-indigo-600 text-white hover:bg-indigo-500',
        secondary: 'border border-gray-300 bg-white text-gray-700 hover:bg-gray-50',
        ghost: 'text-indigo-600 hover:bg-indigo-50',
        danger: 'bg-red-600 text-white hover:bg-red-500',
    }[props.variant],
]);
</script>

<template>
    <Link v-if="href" :href="href" :class="cls"><slot /></Link>
    <button v-else :type="type" :disabled="disabled" :class="cls"><slot /></button>
</template>
