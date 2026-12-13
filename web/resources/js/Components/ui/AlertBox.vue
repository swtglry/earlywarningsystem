<script setup>
defineProps({ type: { type: String, default: 'info' } }); // success | error | warning | info

const cls = {
    success: 'border-green-200 bg-green-50 text-green-800',
    error: 'border-red-200 bg-red-50 text-red-800',
    warning: 'border-amber-200 bg-amber-50 text-amber-800',
    info: 'border-blue-200 bg-blue-50 text-blue-800',
};
</script>

<template>
    <div :class="cls[type]" class="rounded-md border px-4 py-3 text-sm" :role="type === 'error' ? 'alert' : 'status'">
        <slot />
    </div>
</template>
