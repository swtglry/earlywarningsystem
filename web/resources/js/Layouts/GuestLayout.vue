<script setup>
defineProps({ title: { type: String, default: null } });
</script>

<template>
    <div class="flex min-h-screen flex-col items-center justify-center bg-gray-50 px-4 py-10">
        <div class="mb-6 flex flex-col items-center text-center">
            <span class="flex h-12 w-12 items-center justify-center rounded-xl bg-indigo-600 text-white">
                <svg class="h-6 w-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="M12 3l8 3v6c0 4.5-3.2 8-8 9-4.8-1-8-4.5-8-9V6l8-3z" /><path d="M9 12l2 2 4-4" />
                </svg>
            </span>
            <h1 class="mt-3 text-lg font-semibold text-gray-900">EWS Kehadiran</h1>
            <p class="text-sm text-gray-500">Sistem Peringatan Dini · SMK Negeri 6 Manado</p>
        </div>
        <div class="w-full max-w-md rounded-lg border border-gray-200 bg-white p-6 shadow-sm">
            <h2 v-if="title" class="mb-4 text-base font-semibold text-gray-900">{{ title }}</h2>
            <slot />
        </div>
    </div>
</template>
