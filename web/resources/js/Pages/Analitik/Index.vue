<script setup>
import { computed, ref, watch } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import PageCard from '@/Components/ui/PageCard.vue';
import Field from '@/Components/ui/Field.vue';
import RiskBadge from '@/Components/ui/RiskBadge.vue';
import TableWrap from '@/Components/ui/TableWrap.vue';
import EmptyState from '@/Components/ui/EmptyState.vue';
import AlertBox from '@/Components/ui/AlertBox.vue';
import LineChart from '@/Components/LineChart.vue';

const props = defineProps({
    tren: Array,
    per_kelas: Array,
    total_risiko: Object,
    teratas: Array,
    riwayat: Array,
    importance: Array,
    dates: Array,
    tanggal: String,
    classes: Array,
    filters: Object,
    last_run: Object,
    role: String,
});

const kelas = ref(props.filters.kelas ?? '');
const tanggalSel = ref(props.tanggal ?? '');

watch([kelas, tanggalSel], () => {
    router.get(
        route('analitik.index'),
        { kelas: kelas.value || undefined, tanggal: tanggalSel.value || undefined },
        { preserveState: true, preserveScroll: true, replace: true },
    );
});

const bar = { Rendah: 'bg-green-500', Sedang: 'bg-amber-500', Tinggi: 'bg-red-500' };
const dot = { Rendah: 'bg-green-500', Sedang: 'bg-amber-500', Tinggi: 'bg-red-500' };

const trenPts = computed(() => props.tren.map((t) => ({ label: t.minggu.slice(5), value: t.persen_absen })));
const riwayatPts = computed(() => props.riwayat.map((r) => ({ label: r.tanggal.slice(5), value: r.tinggi })));
const totalSiswa = computed(() => Object.values(props.total_risiko ?? {}).reduce((a, b) => a + b, 0));
const maxGini = computed(() => Math.max(0.0001, ...(props.importance ?? []).map((i) => i.gini)));
const maxPerm = computed(() => Math.max(0.0001, ...(props.importance ?? []).map((i) => Math.max(0, i.permutasi))));
const pct = (n, total) => (total ? (n / total) * 100 : 0);

const input = 'block w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500';
</script>

<template>
    <Head title="Analitik" />

    <AuthenticatedLayout title="Analitik" subtitle="Tren kehadiran, sebaran risiko, dan faktor yang dipelajari model.">
        <PageCard>
            <div class="flex flex-wrap items-end gap-4">
                <Field label="Kelas (grafik tren)" for="kelas">
                    <select id="kelas" v-model="kelas" :class="input">
                        <option value="">{{ role === 'wali_kelas' ? 'Kelas saya' : 'Semua kelas' }}</option>
                        <option v-for="c in classes" :key="c.id" :value="c.id">{{ c.nama_kelas }}</option>
                    </select>
                </Field>
                <Field label="Tanggal acuan prediksi" for="tgl">
                    <select id="tgl" v-model="tanggalSel" :class="input">
                        <option v-for="d in dates" :key="d" :value="d">{{ d }}</option>
                    </select>
                </Field>
                <p v-if="last_run" class="ml-auto pb-2 text-sm text-gray-500">
                    Prediksi terakhir: {{ last_run.created_at?.slice(0, 16).replace('T', ' ') }} ({{ last_run.status }})
                </p>
            </div>
        </PageCard>

        <PageCard
            title="Tren ketidakhadiran per minggu"
            description="Persentase catatan Sakit/Izin/Alpa dari seluruh catatan pada minggu itu. Label = bulan-tanggal Senin."
        >
            <LineChart v-if="trenPts.length" :points="trenPts" unit="%" />
            <EmptyState v-else>Belum ada data kehadiran.</EmptyState>
        </PageCard>

        <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">
            <PageCard title="Sebaran risiko per kelas" :description="`Acuan ${tanggal ?? '-'} · ${totalSiswa} siswa`">
                <div v-if="totalSiswa" class="space-y-3">
                    <div v-for="k in per_kelas" :key="k.id" class="flex items-center gap-3 text-sm">
                        <span class="w-20 shrink-0 text-gray-700">{{ k.nama_kelas }}</span>
                        <div class="flex h-3 flex-1 overflow-hidden rounded-full bg-gray-100">
                            <div
                                v-for="lv in ['Tinggi', 'Sedang', 'Rendah']"
                                :key="lv"
                                :class="bar[lv]"
                                :style="{ width: pct(k[lv], k.Rendah + k.Sedang + k.Tinggi) + '%' }"
                                :title="`${lv}: ${k[lv]}`"
                            ></div>
                        </div>
                        <span class="w-20 shrink-0 text-right text-gray-600">T {{ k.Tinggi }} · S {{ k.Sedang }}</span>
                    </div>
                    <div class="flex flex-wrap gap-x-4 gap-y-1 pt-2 text-sm text-gray-600">
                        <span v-for="(n, lv) in total_risiko" :key="lv" class="flex items-center gap-1.5">
                            <span :class="dot[lv]" class="h-2.5 w-2.5 rounded-full"></span>{{ lv }}: {{ n }}
                        </span>
                    </div>
                </div>
                <EmptyState v-else>Belum ada prediksi.</EmptyState>
            </PageCard>

            <PageCard title="Siswa risiko Tinggi per tanggal acuan" description="Maksimal 12 prediksi terakhir.">
                <LineChart v-if="riwayatPts.length" :points="riwayatPts" :width="360" color="#dc2626" />
                <EmptyState v-else>Belum ada riwayat prediksi.</EmptyState>
            </PageCard>
        </div>

        <PageCard title="10 siswa dengan probabilitas tertinggi" flush>
            <TableWrap v-if="teratas.length" class="rounded-none border-0">
                <thead>
                    <tr><th>Siswa</th><th>Kelas</th><th class="!text-right">Probabilitas</th><th>Risiko</th></tr>
                </thead>
                <tbody>
                    <tr v-for="t in teratas" :key="t.student_id">
                        <td><Link :href="route('siswa.show', t.student_id)" class="font-medium text-indigo-600 hover:underline">{{ t.nama }}</Link></td>
                        <td class="text-gray-500">{{ t.kelas }}</td>
                        <td class="text-right">{{ (t.probabilitas * 100).toFixed(1) }}%</td>
                        <td><RiskBadge :level="t.risiko" /></td>
                    </tr>
                </tbody>
            </TableWrap>
            <EmptyState v-else class="m-5">Belum ada prediksi.</EmptyState>
        </PageCard>

        <PageCard
            title="Faktor paling berpengaruh pada model"
            description="Dibaca dari hasil training (notebook 03). Gini = kontribusi pada pohon keputusan; Permutasi = penurunan PR-AUC pada data validasi bila fitur diacak (lebih dapat diandalkan)."
        >
            <div v-if="importance" class="space-y-4">
                <div class="flex flex-wrap gap-x-5 gap-y-1 text-sm text-gray-600">
                    <span class="flex items-center gap-1.5"><span class="h-2.5 w-2.5 rounded-full bg-indigo-500"></span>Gini</span>
                    <span class="flex items-center gap-1.5"><span class="h-2.5 w-2.5 rounded-full bg-orange-500"></span>Permutasi</span>
                </div>
                <div v-for="i in importance" :key="i.fitur">
                    <div class="mb-1 text-sm font-medium text-gray-800">{{ i.label }}</div>
                    <div class="space-y-1">
                        <div class="flex items-center gap-2">
                            <div class="h-2.5 flex-1 rounded-full bg-gray-100">
                                <div class="h-2.5 rounded-full bg-indigo-500" :style="{ width: (i.gini / maxGini) * 100 + '%' }"></div>
                            </div>
                            <span class="w-14 text-right text-sm text-gray-600">{{ i.gini.toFixed(3) }}</span>
                        </div>
                        <div class="flex items-center gap-2">
                            <div class="h-2.5 flex-1 rounded-full bg-gray-100">
                                <div class="h-2.5 rounded-full bg-orange-500" :style="{ width: (Math.max(0, i.permutasi) / maxPerm) * 100 + '%' }"></div>
                            </div>
                            <span class="w-14 text-right text-sm text-gray-600">{{ i.permutasi.toFixed(3) }}</span>
                        </div>
                    </div>
                </div>
            </div>
            <AlertBox v-else type="warning">
                File feature_importance.csv belum ada. Salin dari hasil training Colab ke <code>web/storage/app/ews/feature_importance.csv</code>.
            </AlertBox>
        </PageCard>
    </AuthenticatedLayout>
</template>
