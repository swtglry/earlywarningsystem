<script setup>
import { computed, ref } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';
import NavIcon from '@/Components/ui/NavIcon.vue';
import AlertBox from '@/Components/ui/AlertBox.vue';

defineProps({
    title: { type: String, default: null },
    subtitle: { type: String, default: null },
});

const page = usePage();
const open = ref(false);

const user = computed(() => page.props.auth?.user ?? {});
const role = computed(() => page.props.ews?.role ?? user.value.role ?? 'wali_kelas');
const unread = computed(() => page.props.ews?.unread ?? 0);
const flash = computed(() => page.props.flash ?? null);
const error = computed(() => page.props.error ?? null);

const roleLabel = computed(
    () => ({ admin: 'Admin', guru_bk: 'Guru BK / Kesiswaan', wali_kelas: 'Wali Kelas' })[role.value] ?? role.value,
);

// Semua menu; tiap butir bisa dibatasi peran. Wali kelas memakai versi ringkas.
const groups = [
    { label: 'Utama', items: [{ label: 'Dashboard', route: 'dashboard', pattern: 'dashboard', icon: 'dashboard' }] },
    {
        label: 'Kehadiran',
        items: [
            { label: 'Input Absensi', route: 'absensi.index', pattern: 'absensi.*', icon: 'absensi' },
            { label: 'Data Siswa', route: 'siswa.index', pattern: 'siswa.*', icon: 'siswa' },
        ],
    },
    {
        label: 'Peringatan Dini',
        items: [
            { label: 'Risiko Siswa', route: 'risiko.index', pattern: 'risiko.*', icon: 'risiko' },
            { label: 'Analitik', route: 'analitik.index', pattern: 'analitik.*', icon: 'analitik', hideFor: ['wali_kelas'] },
            { label: 'Notifikasi', route: 'notifikasi.index', pattern: 'notifikasi.*', icon: 'notifikasi', badge: true },
            { label: 'Status Pengiriman', route: 'pengiriman.index', pattern: 'pengiriman.*', icon: 'kirim' },
        ],
    },
    {
        label: 'Master Data',
        only: ['admin', 'guru_bk'],
        items: [
            { label: 'Kelas', route: 'master.kelas.index', pattern: 'master.kelas.*', icon: 'kelas' },
            { label: 'Kelola Siswa', route: 'master.siswa.index', pattern: 'master.siswa.*', icon: 'siswa' },
            { label: 'Hari Libur', route: 'master.libur.index', pattern: 'master.libur.*', icon: 'libur' },
        ],
    },
    {
        label: 'Administrasi',
        only: ['admin'],
        items: [{ label: 'Pengguna', route: 'pengguna.index', pattern: 'pengguna.*', icon: 'pengguna' }],
    },
];

const menu = computed(() =>
    groups
        .filter((g) => !g.only || g.only.includes(role.value))
        .map((g) => ({ ...g, items: g.items.filter((i) => !(i.hideFor ?? []).includes(role.value)) }))
        .filter((g) => g.items.length),
);

function isActive(pattern) {
    try {
        return route().current(pattern);
    } catch (e) {
        return false;
    }
}
</script>

<template>
    <div class="min-h-screen bg-gray-50 text-gray-900">
        <!-- latar gelap untuk menu seluler -->
        <div v-if="open" class="fixed inset-0 z-30 bg-gray-900/40 lg:hidden" @click="open = false"></div>

        <aside
            :class="open ? 'translate-x-0' : '-translate-x-full lg:translate-x-0'"
            class="fixed inset-y-0 left-0 z-40 flex w-64 flex-col border-r border-gray-200 bg-white transition-transform duration-200"
            aria-label="Menu utama"
        >
            <div class="flex h-16 shrink-0 items-center gap-3 border-b border-gray-100 px-5">
                <span class="flex h-9 w-9 items-center justify-center rounded-lg bg-indigo-600 text-white">
                    <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="M12 3l8 3v6c0 4.5-3.2 8-8 9-4.8-1-8-4.5-8-9V6l8-3z" /><path d="M9 12l2 2 4-4" />
                    </svg>
                </span>
                <div class="leading-tight">
                    <div class="text-sm font-semibold text-gray-900">EWS Kehadiran</div>
                    <div class="text-xs text-gray-500">SMK Negeri 6 Manado</div>
                </div>
            </div>

            <nav class="flex-1 space-y-5 overflow-y-auto px-3 py-4">
                <div v-for="g in menu" :key="g.label">
                    <div class="px-3 pb-1 text-xs font-semibold uppercase tracking-wide text-gray-400">{{ g.label }}</div>
                    <ul class="space-y-0.5">
                        <li v-for="i in g.items" :key="i.route">
                            <Link
                                :href="route(i.route)"
                                :aria-current="isActive(i.pattern) ? 'page' : undefined"
                                :class="isActive(i.pattern) ? 'bg-indigo-50 text-indigo-700' : 'text-gray-600 hover:bg-gray-50 hover:text-gray-900'"
                                class="flex items-center gap-3 rounded-md px-3 py-2 text-sm font-medium"
                                @click="open = false"
                            >
                                <NavIcon :name="i.icon" />
                                <span class="flex-1">{{ i.label }}</span>
                                <span
                                    v-if="i.badge && unread"
                                    class="rounded-full bg-red-500 px-2 py-0.5 text-xs font-semibold leading-4 text-white"
                                >{{ unread }}</span>
                            </Link>
                        </li>
                    </ul>
                </div>
            </nav>

            <div class="shrink-0 border-t border-gray-100 p-3">
                <div class="px-3 py-2">
                    <div class="truncate text-sm font-medium text-gray-900">{{ user.name }}</div>
                    <div class="text-xs text-gray-500">{{ roleLabel }}</div>
                </div>
                <div class="mt-1 flex gap-2 px-1">
                    <Link :href="route('profile.edit')" class="flex-1 rounded-md px-3 py-1.5 text-center text-sm text-gray-600 hover:bg-gray-50">Profil</Link>
                    <Link
                        :href="route('logout')"
                        method="post"
                        as="button"
                        class="flex-1 rounded-md px-3 py-1.5 text-center text-sm text-gray-600 hover:bg-gray-50"
                    >Keluar</Link>
                </div>
            </div>
        </aside>

        <div class="lg:pl-64">
            <!-- bilah atas seluler -->
            <div class="sticky top-0 z-20 flex h-14 items-center gap-3 border-b border-gray-200 bg-white px-4 lg:hidden">
                <button type="button" class="rounded-md p-2 text-gray-600 hover:bg-gray-100" aria-label="Buka menu" @click="open = true">
                    <svg class="h-6 w-6" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true">
                        <path d="M4 6h16M4 12h16M4 18h16" />
                    </svg>
                </button>
                <span class="text-sm font-semibold text-gray-900">EWS Kehadiran</span>
            </div>

            <main class="mx-auto max-w-6xl px-4 py-6 sm:px-6 lg:px-8 lg:py-8">
                <header v-if="title || $slots.actions || $slots.header" class="mb-6 flex flex-wrap items-start justify-between gap-3">
                    <div class="min-w-0">
                        <template v-if="title">
                            <h1 class="text-xl font-semibold text-gray-900">{{ title }}</h1>
                            <p v-if="subtitle" class="mt-1 text-sm text-gray-500">{{ subtitle }}</p>
                        </template>
                        <slot v-else name="header" />
                    </div>
                    <div v-if="$slots.actions" class="flex flex-wrap items-center gap-2"><slot name="actions" /></div>
                </header>

                <div v-if="flash || error" class="mb-4 space-y-2">
                    <AlertBox v-if="flash" type="success">{{ flash }}</AlertBox>
                    <AlertBox v-if="error" type="error">{{ error }}</AlertBox>
                </div>

                <div class="space-y-6"><slot /></div>
            </main>
        </div>
    </div>
</template>
