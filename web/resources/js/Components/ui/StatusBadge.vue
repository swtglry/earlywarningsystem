<script setup>
defineProps({ status: String });

const cls = {
    Hadir: 'bg-green-50 text-green-800 ring-green-600/20',
    Terlambat: 'bg-amber-50 text-amber-800 ring-amber-600/20',
    Sakit: 'bg-blue-50 text-blue-800 ring-blue-600/20',
    Izin: 'bg-sky-50 text-sky-800 ring-sky-600/20',
    Alpa: 'bg-red-50 text-red-800 ring-red-600/20',
};
</script>

<template>
    <span :class="cls[status]" class="inline-flex items-center rounded-full px-2.5 py-0.5 text-sm font-medium ring-1 ring-inset">
        <slot>{{ status }}</slot>
    </span>
</template>
