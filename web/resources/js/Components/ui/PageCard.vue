<script setup>
defineProps({
    title: { type: String, default: null },
    description: { type: String, default: null },
    flush: { type: Boolean, default: false }, // tanpa padding isi (untuk tabel penuh)
});
</script>

<template>
    <section class="rounded-lg border border-gray-200 bg-white shadow-sm">
        <header
            v-if="title || $slots.actions"
            class="flex flex-wrap items-start justify-between gap-3 border-b border-gray-100 px-5 py-4"
        >
            <div class="min-w-0">
                <h2 class="text-base font-semibold text-gray-900">{{ title }}</h2>
                <p v-if="description" class="mt-0.5 text-sm text-gray-500">{{ description }}</p>
            </div>
            <div v-if="$slots.actions" class="flex flex-wrap items-center gap-2"><slot name="actions" /></div>
        </header>
        <div :class="flush ? '' : 'p-5'"><slot /></div>
    </section>
</template>
