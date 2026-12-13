<script setup>
import { computed, ref, watch } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import PageCard from '@/Components/ui/PageCard.vue';
import AlertBox from '@/Components/ui/AlertBox.vue';
import Btn from '@/Components/ui/Btn.vue';
import Field from '@/Components/ui/Field.vue';
import EmptyState from '@/Components/ui/EmptyState.vue';

const props = defineProps({
    classes: Array,
    kelas: Number,
    tanggal: String,
    students: Array,
    statuses: Array,
    warning: String,
    flash: String,
});

const kelasSel = ref(props.kelas);
const tanggalSel = ref(props.tanggal);

function buildRecords() {
    return props.students.map((s) => ({
        student_id: s.id,
        nis: s.nis,
        nama: s.nama,
        status: s.status,
        jam_masuk: s.jam_masuk ?? '',
        keterangan: s.keterangan ?? '',
        tercatat: s.tercatat,
    }));
}

const form = useForm({ kelas: props.kelas, tanggal: props.tanggal, records: buildRecords() });

watch(
    () => props.students,
    () => {
        kelasSel.value = props.kelas;
        tanggalSel.value = props.tanggal;
        form.kelas = props.kelas;
        form.tanggal = props.tanggal;
        form.records = buildRecords();
        form.defaults();
        form.clearErrors();
    },
);

function applyFilter() {
    router.get(route('absensi.index'), { kelas: kelasSel.value, tanggal: tanggalSel.value }, { preserveState: true, preserveScroll: true, replace: true });
}

const setAll = (status) => form.records.forEach((r) => (r.status = status));
const submit = () => form.post(route('absensi.store'), { preserveScroll: true });

const counts = computed(() => {
    const c = Object.fromEntries(props.statuses.map((s) => [s, 0]));
    form.records.forEach((r) => (c[r.status] = (c[r.status] ?? 0) + 1));
    return c;
});
const errorList = computed(() => Object.values(form.errors));

// Kelas penuh ditulis agar Tailwind mendeteksinya.
const chip = {
    Hadir: 'bg-green-50 text-green-800 ring-green-600/20',
    Terlambat: 'bg-amber-50 text-amber-800 ring-amber-600/20',
    Sakit: 'bg-blue-50 text-blue-800 ring-blue-600/20',
    Izin: 'bg-sky-50 text-sky-800 ring-sky-600/20',
    Alpa: 'bg-red-50 text-red-800 ring-red-600/20',
};
const pill = {
    Hadir: 'peer-checked:border-green-600 peer-checked:bg-green-600 peer-checked:text-white',
    Terlambat: 'peer-checked:border-amber-500 peer-checked:bg-amber-500 peer-checked:text-white',
    Sakit: 'peer-checked:border-blue-600 peer-checked:bg-blue-600 peer-checked:text-white',
    Izin: 'peer-checked:border-sky-500 peer-checked:bg-sky-500 peer-checked:text-white',
    Alpa: 'peer-checked:border-red-600 peer-checked:bg-red-600 peer-checked:text-white',
};

const dayName = computed(() =>
    new Date(props.tanggal + 'T00:00:00').toLocaleDateString('id-ID', { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' }),
);
const input = 'block w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500';
</script>

<template>
    <Head title="Input Absensi" />

    <AuthenticatedLayout title="Input Absensi" subtitle="Catat kehadiran siswa per kelas dan per tanggal.">
        <AlertBox v-if="classes.length === 0" type="warning">Akun Anda belum terhubung ke kelas. Hubungi admin.</AlertBox>

        <template v-else>
            <PageCard>
                <div class="flex flex-wrap items-end gap-4">
                    <Field label="Kelas" for="kelas">
                        <select id="kelas" v-model="kelasSel" :class="input" @change="applyFilter">
                            <option v-for="c in classes" :key="c.id" :value="c.id">{{ c.nama_kelas }}</option>
                        </select>
                    </Field>
                    <Field label="Tanggal" for="tanggal">
                        <input id="tanggal" v-model="tanggalSel" type="date" :class="input" @change="applyFilter" />
                    </Field>
                    <p class="pb-2 text-sm text-gray-500">{{ dayName }}</p>
                </div>
            </PageCard>

            <AlertBox v-if="warning" type="warning">{{ warning }}</AlertBox>
            <AlertBox v-if="errorList.length" type="error">
                <div v-for="(e, i) in errorList" :key="i">{{ e }}</div>
            </AlertBox>

            <form @submit.prevent="submit">
                <PageCard flush>
                    <div class="flex flex-wrap items-center gap-2 border-b border-gray-100 px-5 py-3">
                        <span
                            v-for="st in statuses"
                            :key="st"
                            :class="chip[st]"
                            class="rounded-full px-3 py-1 text-sm font-medium ring-1 ring-inset"
                        >{{ st }}: {{ counts[st] }}</span>
                        <Btn class="ml-auto" variant="secondary" size="sm" @click="setAll('Hadir')">Semua Hadir</Btn>
                    </div>

                    <div class="overflow-x-auto">
                        <table class="min-w-full text-sm">
                            <thead class="bg-gray-50 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">
                                <tr>
                                    <th class="hidden px-4 py-2.5 sm:table-cell">No</th>
                                    <th class="px-4 py-2.5">Siswa</th>
                                    <th class="px-4 py-2.5">Status</th>
                                    <th class="hidden px-4 py-2.5 sm:table-cell">Keterangan</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100">
                                <tr v-for="(r, i) in form.records" :key="r.student_id" class="align-top">
                                    <td class="hidden px-4 py-3 text-gray-500 sm:table-cell">{{ i + 1 }}</td>
                                    <td class="px-4 py-3">
                                        <div class="font-medium text-gray-900">{{ r.nama }}</div>
                                        <div class="text-gray-500">
                                            {{ r.nis }}<span v-if="!r.tercatat" class="ml-2 text-amber-700">· belum tercatat</span>
                                        </div>
                                    </td>
                                    <td class="px-4 py-3">
                                        <div class="flex flex-wrap gap-1.5" role="radiogroup" :aria-label="'Status ' + r.nama">
                                            <label v-for="st in statuses" :key="st" class="cursor-pointer">
                                                <input
                                                    v-model="r.status"
                                                    type="radio"
                                                    :name="'status-' + r.student_id"
                                                    :value="st"
                                                    class="peer sr-only"
                                                />
                                                <span
                                                    :class="pill[st]"
                                                    class="inline-block rounded-full border border-gray-300 bg-white px-3 py-1 text-sm text-gray-600 hover:bg-gray-50 peer-focus-visible:ring-2 peer-focus-visible:ring-indigo-500 peer-focus-visible:ring-offset-1"
                                                >{{ st }}</span>
                                            </label>
                                        </div>
                                        <div v-if="r.status === 'Terlambat'" class="mt-2 flex items-center gap-2 text-gray-600">
                                            <span>Jam masuk</span>
                                            <input v-model="r.jam_masuk" type="time" class="rounded-md border-gray-300 text-sm" />
                                        </div>
                                        <input
                                            v-model="r.keterangan"
                                            type="text"
                                            maxlength="100"
                                            placeholder="Keterangan (opsional)"
                                            class="mt-2 w-full rounded-md border-gray-300 text-sm sm:hidden"
                                        />
                                    </td>
                                    <td class="hidden px-4 py-3 sm:table-cell">
                                        <input
                                            v-model="r.keterangan"
                                            type="text"
                                            maxlength="100"
                                            placeholder="Opsional"
                                            class="w-full min-w-[10rem] rounded-md border-gray-300 text-sm"
                                        />
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    <EmptyState v-if="form.records.length === 0" class="m-5">Tidak ada siswa di kelas ini.</EmptyState>

                    <div class="sticky bottom-0 flex flex-wrap items-center gap-3 rounded-b-lg border-t border-gray-200 bg-white/95 px-5 py-3 backdrop-blur">
                        <Btn type="submit" :disabled="form.processing || !!warning || form.records.length === 0">
                            {{ form.processing ? 'Menyimpan...' : 'Simpan Kehadiran' }}
                        </Btn>
                        <span v-if="form.isDirty && !form.processing" class="text-sm text-amber-700">Ada perubahan yang belum disimpan.</span>
                    </div>
                </PageCard>
            </form>
        </template>
    </AuthenticatedLayout>
</template>
