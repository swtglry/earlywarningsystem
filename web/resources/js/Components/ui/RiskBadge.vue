<script setup>
defineProps({ level: String });

const cls = {
    Rendah: 'bg-green-50 text-green-800 ring-green-600/20',
    Sedang: 'bg-amber-50 text-amber-800 ring-amber-600/20',
    Tinggi: 'bg-red-50 text-red-800 ring-red-600/20',
};
const dot = { Rendah: 'bg-green-500', Sedang: 'bg-amber-500', Tinggi: 'bg-red-500' };
</script>

<template>
    <span :class="cls[level]" class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-0.5 text-sm font-medium ring-1 ring-inset">
        <span :class="dot[level]" class="h-1.5 w-1.5 rounded-full" aria-hidden="true"></span>{{ level }}
    </span>
</template>
