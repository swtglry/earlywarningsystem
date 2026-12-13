<script setup>
import { ref, watch } from 'vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import PageCard from '@/Components/ui/PageCard.vue';
import Btn from '@/Components/ui/Btn.vue';
import Field from '@/Components/ui/Field.vue';
import RiskBadge from '@/Components/ui/RiskBadge.vue';
import TableWrap from '@/Components/ui/TableWrap.vue';
import Pagination from '@/Components/ui/Pagination.vue';

const props = defineProps({
    predictions: Object,
    summary: Object,
    dates: Array,
    tanggal: String,
    classes: Array,
    filters: Object,
    last_run: Object,
    can_run: Boolean,
    default_date: String,
    flash: String,
    error: String,
});

const tanggalSel = ref(props.tanggal ?? '');
const risiko = ref(props.filters.risiko ?? '');
const kelas = ref(props.filters.kelas ?? '');
const q = ref(props.filters.q ?? '');
let timer = null;

const runForm = useForm({ tanggal: props.default_date ?? '', notify: true });

const tile = {
    Rendah: 'border-green-200 bg-green-50 text-green-800',
    Sedang: 'border-amber-200 bg-amber-50 text-amber-800',
    Tinggi: 'border-red-200 bg-red-50 text-red-800',
};
const bar = { Rendah: 'bg-green-500', Sedang: 'bg-amber-500', Tinggi: 'bg-red-500' };

function apply() {
    router.get(
        route('risiko.index'),
        { tanggal: tanggalSel.value || undefined, risiko: risiko.value || undefined, kelas: kelas.value || undefined, q: q.value || undefined },
        { preserveState: true, preserveScroll: true, replace: true },
    );
}
watch([tanggalSel, risiko, kelas], apply);
watch(q, () => {
    clearTimeout(timer);
    timer = setTimeout(apply, 350);
});

const filterLevel = (level) => (risiko.value = risiko.value === level ? '' : level);
const runNow = () => runForm.post(route('risiko.run'), { preserveScroll: true });

const input = 'block w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500';
const pct = (v) => (v == null ? '-' : Math.round(v * 100) + '%');
</script>

<template>
    <Head title="Risiko Siswa" />

    <AuthenticatedLayout title="Risiko Siswa" subtitle="Prediksi risiko ≥2 kali tidak hadir dalam 5 hari sekolah ke depan (Random Forest).">
        <PageCard v-if="can_run" title="Jalankan prediksi" description="Hitung ulang risiko seluruh siswa untuk tanggal acuan tertentu.">
            <form class="flex flex-wrap items-end gap-4" @submit.prevent="runNow">
                <Field label="Tanggal acuan" for="run-tanggal">
                    <input id="run-tanggal" v-model="runForm.tanggal" type="date" :class="input" />
                </Field>
                <label class="flex items-center gap-2 pb-2 text-sm text-gray-700">
                    <input v-model="runForm.notify" type="checkbox" class="rounded border-gray-300 text-indigo-600 focus:ring-indigo-500" />
                    Kirim notifikasi (in-app, email, Telegram)
                </label>
                <Btn type="submit" :disabled="runForm.processing">{{ runForm.processing ? 'Memproses...' : 'Jalankan Prediksi' }}</Btn>
            </form>
            <p v-if="runForm.errors.tanggal" class="mt-2 text-sm text-red-600">{{ runForm.errors.tanggal }}</p>
            <p v-if="last_run" class="mt-3 text-sm text-gray-500">
                Eksekusi terakhir: {{ last_run.status }}, acuan {{ last_run.tanggal_ref ?? '-' }}, {{ last_run.jumlah_siswa }} siswa
                <span v-if="last_run.notifikasi">· notifikasi: {{ last_run.notifikasi }}</span>
                <span v-if="last_run.pesan" class="text-amber-700"> · {{ last_run.pesan }}</span>
            </p>
        </PageCard>

        <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
            <button
                v-for="(n, level) in summary"
                :key="level"
                type="button"
                :aria-pressed="risiko === level"
                :class="[tile[level], risiko === level ? 'ring-2 ring-indigo-500 ring-offset-2' : '']"
                class="rounded-lg border p-4 text-left transition hover:shadow"
                @click="filterLevel(level)"
            >
                <div class="text-sm">Risiko {{ level }}</div>
                <div class="mt-1 text-3xl font-semibold">{{ n }}</div>
                <div class="text-sm opacity-80">{{ risiko === level ? 'Filter aktif · klik untuk lepas' : 'Klik untuk memfilter' }}</div>
            </button>
        </div>

        <PageCard flush>
            <div class="flex flex-wrap items-end gap-4 border-b border-gray-100 px-5 py-4">
                <Field label="Tanggal prediksi" for="tgl">
                    <select id="tgl" v-model="tanggalSel" :class="input">
                        <option v-for="d in dates" :key="d" :value="d">{{ d }}</option>
                    </select>
                </Field>
                <Field label="Kelas" for="kls">
                    <select id="kls" v-model="kelas" :class="input">
                        <option value="">Semua kelas</option>
                        <option v-for="c in classes" :key="c.id" :value="c.id">{{ c.nama_kelas }}</option>
                    </select>
                </Field>
                <Field label="Cari nama" for="cari">
                    <input id="cari" v-model="q" type="text" :class="input" />
                </Field>
                <p class="ml-auto pb-2 text-sm text-gray-500">{{ predictions.total }} siswa</p>
            </div>

            <TableWrap class="rounded-none border-0">
                <thead>
                    <tr>
                        <th>Siswa</th>
                        <th>Kelas</th>
                        <th>Probabilitas</th>
                        <th>Risiko</th>
                        <th>Indikator</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="p in predictions.data" :key="p.id">
                        <td>
                            <Link v-if="p.student" :href="route('siswa.show', p.student.id)" class="font-medium text-indigo-600 hover:underline">{{ p.student.nama }}</Link>
                        </td>
                        <td class="text-gray-500">{{ p.student?.school_class?.nama_kelas }}</td>
                        <td>
                            <div class="flex items-center gap-2">
                                <div class="h-2 w-24 rounded-full bg-gray-100">
                                    <div :class="bar[p.risiko]" class="h-2 rounded-full" :style="{ width: Math.round(p.probabilitas * 100) + '%' }"></div>
                                </div>
                                <span class="text-gray-700">{{ Math.round(p.probabilitas * 100) }}%</span>
                            </div>
                        </td>
                        <td><RiskBadge :level="p.risiko" /></td>
                        <td class="text-gray-500">
                            Absen 7h: {{ p.fitur?.absen_7h ?? '-' }} · 30h: {{ p.fitur?.absen_30h ?? '-' }} · berturut:
                            {{ p.fitur?.streak_absen_kini ?? '-' }} · hadir semester: {{ pct(p.fitur?.persen_hadir_semester) }}
                        </td>
                    </tr>
                    <tr v-if="predictions.data.length === 0">
                        <td colspan="5" class="!py-8 text-center text-gray-500">Belum ada hasil prediksi untuk filter ini.</td>
                    </tr>
                </tbody>
            </TableWrap>
            <div v-if="predictions.last_page > 1" class="border-t border-gray-100 px-5 py-3">
                <Pagination :links="predictions.links" />
            </div>
        </PageCard>
    </AuthenticatedLayout>
</template>
