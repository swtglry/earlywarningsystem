<script setup>
import { computed } from 'vue';
import { Link } from '@inertiajs/vue3';

const props = defineProps({
    label: String,
    value: [String, Number],
    hint: { type: String, default: null },
    href: { type: String, default: null },
    tone: { type: String, default: 'default' }, // default | danger | warning | success
});

const valueCls = computed(
    () => ({ default: 'text-gray-900', danger: 'text-red-700', warning: 'text-amber-700', success: 'text-green-700' })[props.tone],
);
const base = 'block rounded-lg border border-gray-200 bg-white p-5 shadow-sm';
</script>

<template>
    <Link v-if="href" :href="href" :class="[base, 'transition hover:border-indigo-300 hover:shadow']">
        <div class="text-sm text-gray-500">{{ label }}</div>
        <div :class="valueCls" class="mt-1 text-3xl font-semibold">{{ value }}</div>
        <div v-if="hint" class="mt-1 text-sm text-gray-500">{{ hint }}</div>
    </Link>
    <div v-else :class="base">
        <div class="text-sm text-gray-500">{{ label }}</div>
        <div :class="valueCls" class="mt-1 text-3xl font-semibold">{{ value }}</div>
        <div v-if="hint" class="mt-1 text-sm text-gray-500">{{ hint }}</div>
    </div>
</template>
