<script setup>
defineProps({ name: String });
</script>

<template>
    <svg class="h-5 w-5 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
        <template v-if="name === 'dashboard'">
            <rect x="3" y="3" width="7" height="7" rx="1" /><rect x="14" y="3" width="7" height="7" rx="1" />
            <rect x="3" y="14" width="7" height="7" rx="1" /><rect x="14" y="14" width="7" height="7" rx="1" />
        </template>
        <template v-else-if="name === 'absensi'">
            <rect x="5" y="4" width="14" height="17" rx="2" /><path d="M9 4V3h6v1" /><path d="M9 13l2 2 4-4" />
        </template>
        <template v-else-if="name === 'siswa'">
            <circle cx="9" cy="8" r="3.5" /><path d="M2.5 20c0-3.6 2.9-6 6.5-6s6.5 2.4 6.5 6" />
            <circle cx="17.5" cy="9" r="2.5" /><path d="M17 14.2c2.6.2 4.5 2 4.5 4.8" />
        </template>
        <template v-else-if="name === 'risiko'">
            <path d="M12 3l9.5 17h-19L12 3z" /><path d="M12 10v4" /><path d="M12 17.5v.01" />
        </template>
        <template v-else-if="name === 'analitik'">
            <path d="M4 20V10" /><path d="M10 20V4" /><path d="M16 20v-7" /><path d="M22 20H2" />
        </template>
        <template v-else-if="name === 'kelas'">
            <path d="M3 21h18" /><path d="M5 21V8l7-4 7 4v13" /><path d="M9 21v-6h6v6" /><path d="M9 11h.01M15 11h.01" />
        </template>
        <template v-else-if="name === 'libur'">
            <rect x="3" y="5" width="18" height="16" rx="2" /><path d="M16 3v4M8 3v4M3 11h18" /><path d="M9 16l2 2 4-4" />
        </template>
        <template v-else-if="name === 'pengguna'">
            <circle cx="12" cy="8" r="3.5" /><path d="M5 20c0-3.6 3.1-6 7-6s7 2.4 7 6" />
        </template>
        <template v-else-if="name === 'kirim'">
            <path d="M21 3L10 14" /><path d="M21 3l-7 18-4-7-7-4 18-7z" />
        </template>
        <template v-else-if="name === 'notifikasi'">
            <path d="M6 9a6 6 0 1112 0c0 5 2 6.5 2 6.5H4S6 14 6 9z" /><path d="M10 19a2 2 0 004 0" />
        </template>
    </svg>
</template>
