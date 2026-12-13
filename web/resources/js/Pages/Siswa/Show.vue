<script setup>
import { computed } from 'vue';
import { Head } from '@inertiajs/vue3';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import PageCard from '@/Components/ui/PageCard.vue';
import RiskBadge from '@/Components/ui/RiskBadge.vue';
import Btn from '@/Components/ui/Btn.vue';
import EmptyState from '@/Components/ui/EmptyState.vue';
import LineChart from '@/Components/LineChart.vue';

const props = defineProps({
    student: Object,
    kehadiran: Array,
    ringkas: Object,
    riwayat: Array,
    terbaru: Object,
    penjelasan: Array,
    fitur: Array,
});

const cell = { Hadir: 'bg-green-400', Terlambat: 'bg-amber-400', Sakit: 'bg-blue-500', Izin: 'bg-sky-400', Alpa: 'bg-red-500' };
const riwayatPts = computed(() => props.riwayat.map((r) => ({ label: r.tanggal.slice(5), value: Math.round(r.probabilitas * 1000) / 10 })));
</script>

<template>
    <Head :title="student.nama" />

    <AuthenticatedLayout :title="student.nama" :subtitle="`NIS ${student.nis} · ${student.kelas}`">
        <template #actions>
            <Btn variant="secondary" :href="route('siswa.index')">Kembali ke Data Siswa</Btn>
        </template>

        <PageCard title="Risiko ketidakhadiran 5 hari sekolah ke depan">
            <div v-if="terbaru" class="flex flex-wrap items-center gap-4">
                <RiskBadge :level="terbaru.risiko" />
                <span class="text-3xl font-semibold text-gray-900">{{ (terbaru.probabilitas * 100).toFixed(1) }}%</span>
                <span class="text-sm text-gray-500">Acuan {{ terbaru.tanggal }} · model {{ terbaru.model_version ?? '-' }}</span>
            </div>
            <EmptyState v-else>Siswa ini belum punya prediksi.</EmptyState>
        </PageCard>

        <PageCard
            v-if="terbaru"
            title="Faktor yang menonjol"
            description="Nilai siswa dibandingkan dengan seluruh siswa pada tanggal acuan yang sama. Ini penjelasan deskriptif untuk membantu tindak lanjut, bukan bukti sebab-akibat."
        >
            <ul v-if="penjelasan.length" class="space-y-3">
                <li v-for="p in penjelasan" :key="p.fitur" class="rounded-md border border-gray-100 p-4">
                    <div class="text-sm font-medium text-gray-900">{{ p.label }}</div>
                    <div class="mt-0.5 text-sm text-gray-600">
                        Nilai {{ p.nilai }} (median siswa lain {{ p.median }}) · lebih berisiko dari {{ p.persentil }}% siswa lain
                    </div>
                    <div class="mt-2 h-2 rounded-full bg-gray-100">
                        <div class="h-2 rounded-full bg-red-400" :style="{ width: p.persentil + '%' }"></div>
                    </div>
                </li>
            </ul>
            <EmptyState v-else>Tidak ada faktor yang menonjol dibanding siswa lain.</EmptyState>
        </PageCard>

        <PageCard title="Riwayat probabilitas risiko" description="Maksimal 12 prediksi terakhir (satuan %).">
            <LineChart v-if="riwayatPts.length" :points="riwayatPts" unit="%" :y-max="100" color="#dc2626" />
            <EmptyState v-else>Belum ada riwayat.</EmptyState>
        </PageCard>

        <PageCard title="Kehadiran 60 hari terakhir" description="Arahkan kursor ke kotak untuk melihat tanggal dan status.">
            <div class="flex flex-wrap gap-1">
                <span
                    v-for="k in kehadiran"
                    :key="k.tanggal"
                    :class="cell[k.status]"
                    :title="`${k.tanggal}: ${k.status}`"
                    class="inline-block h-5 w-5 rounded-sm"
                ></span>
            </div>
            <div class="mt-4 flex flex-wrap gap-x-5 gap-y-2 text-sm text-gray-600">
                <span v-for="(c, s) in cell" :key="s" class="flex items-center gap-1.5">
                    <span :class="c" class="inline-block h-3 w-3 rounded-sm"></span>{{ s }}: {{ ringkas[s] }}
                </span>
                <span class="text-gray-400">(jumlah dalam 30 hari terakhir)</span>
            </div>
        </PageCard>

        <details v-if="fitur.length" class="rounded-lg border border-gray-200 bg-white p-5 shadow-sm">
            <summary class="cursor-pointer text-base font-semibold text-gray-900">Seluruh nilai fitur ({{ fitur.length }} fitur)</summary>
            <table class="mt-3 min-w-full text-sm">
                <tbody class="divide-y divide-gray-100">
                    <tr v-for="f in fitur" :key="f.fitur">
                        <td class="py-2 text-gray-600">{{ f.label }}</td>
                        <td class="py-2 text-right text-gray-900">{{ f.nilai ?? '-' }}</td>
                    </tr>
                </tbody>
            </table>
        </details>
    </AuthenticatedLayout>
</template>
