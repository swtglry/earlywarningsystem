<script setup>
import { computed } from 'vue';
import { Head, Link } from '@inertiajs/vue3';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import PageCard from '@/Components/ui/PageCard.vue';
import StatCard from '@/Components/ui/StatCard.vue';
import Btn from '@/Components/ui/Btn.vue';
import EmptyState from '@/Components/ui/EmptyState.vue';

const props = defineProps({
    stats: Object,
    latest_date: String,
    recap: Object,
    risk: Object,
    unread: Number,
    role: String,
});

const canRun = computed(() => props.role !== 'wali_kelas');

const barColor = { Hadir: 'bg-green-500', Terlambat: 'bg-amber-500', Sakit: 'bg-blue-500', Izin: 'bg-sky-400', Alpa: 'bg-red-500' };
const tile = {
    Rendah: 'border-green-200 bg-green-50 text-green-800',
    Sedang: 'border-amber-200 bg-amber-50 text-amber-800',
    Tinggi: 'border-red-200 bg-red-50 text-red-800',
};

const total = computed(() => Object.values(props.recap ?? {}).reduce((a, b) => a + b, 0));
const riskTotal = computed(() => Object.values(props.risk?.counts ?? {}).reduce((a, b) => a + b, 0));
const tinggi = computed(() => props.risk?.counts?.Tinggi ?? 0);

const pct = (n) => (total.value ? Math.round((n / total.value) * 100) : 0);

function fmt(d) {
    if (!d) return '-';
    return new Date(d + 'T00:00:00').toLocaleDateString('id-ID', { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' });
}
</script>

<template>
    <Head title="Dashboard" />

    <AuthenticatedLayout title="Dashboard" subtitle="Ringkasan kehadiran dan risiko ketidakhadiran siswa.">
        <template #actions>
            <Btn :href="route('absensi.index')">Input Absensi</Btn>
            <Btn v-if="canRun" variant="secondary" :href="route('risiko.index')">Jalankan prediksi</Btn>
        </template>

        <div class="grid grid-cols-2 gap-4 lg:grid-cols-4">
            <StatCard label="Jumlah siswa" :value="stats.siswa" />
            <StatCard label="Jumlah kelas" :value="stats.kelas" />
            <StatCard
                label="Risiko Tinggi"
                :value="tinggi"
                :tone="tinggi ? 'danger' : 'default'"
                hint="Lihat daftar"
                :href="route('risiko.index', { risiko: 'Tinggi' })"
            />
            <StatCard
                label="Notifikasi belum dibaca"
                :value="unread ?? 0"
                :tone="unread ? 'warning' : 'default'"
                hint="Buka notifikasi"
                :href="route('notifikasi.index')"
            />
        </div>

        <PageCard
            title="Risiko ketidakhadiran 5 hari sekolah ke depan"
            :description="risk?.tanggal ? 'Acuan: ' + fmt(risk.tanggal) : null"
        >
            <template #actions>
                <Btn variant="ghost" size="sm" :href="route('risiko.index')">Lihat semua</Btn>
            </template>
            <div v-if="riskTotal" class="grid grid-cols-1 gap-3 sm:grid-cols-3">
                <Link
                    v-for="(n, level) in risk.counts"
                    :key="level"
                    :href="route('risiko.index', { risiko: level })"
                    :class="tile[level]"
                    class="rounded-lg border p-4 transition hover:shadow"
                >
                    <div class="text-sm">Risiko {{ level }}</div>
                    <div class="mt-1 text-3xl font-semibold">{{ n }}</div>
                    <div class="text-sm opacity-80">{{ Math.round((n / riskTotal) * 100) }}% siswa</div>
                </Link>
            </div>
            <EmptyState v-else>
                Belum ada prediksi.
                <span v-if="canRun">Jalankan prediksi dari halaman <Link :href="route('risiko.index')" class="text-indigo-600 hover:underline">Risiko Siswa</Link>.</span>
                <span v-else>Hubungi admin atau guru BK untuk menjalankan prediksi.</span>
            </EmptyState>
        </PageCard>

        <PageCard title="Rekap kehadiran terakhir" :description="fmt(latest_date)">
            <div v-if="total" class="space-y-3">
                <div v-for="(n, status) in recap" :key="status" class="flex items-center gap-3 text-sm">
                    <span class="w-20 shrink-0 text-gray-600">{{ status }}</span>
                    <div class="h-3 flex-1 overflow-hidden rounded-full bg-gray-100">
                        <div :class="barColor[status]" class="h-3 rounded-full" :style="{ width: pct(n) + '%' }"></div>
                    </div>
                    <span class="w-20 shrink-0 text-right text-gray-700">{{ n }} ({{ pct(n) }}%)</span>
                </div>
            </div>
            <EmptyState v-else>Belum ada data kehadiran.</EmptyState>
        </PageCard>
    </AuthenticatedLayout>
</template>
