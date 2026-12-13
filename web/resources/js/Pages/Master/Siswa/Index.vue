<script setup>
import { ref, watch } from 'vue';
import { Head, Link, router, useForm } from '@inertiajs/vue3';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import PageCard from '@/Components/ui/PageCard.vue';
import Btn from '@/Components/ui/Btn.vue';
import Field from '@/Components/ui/Field.vue';
import AlertBox from '@/Components/ui/AlertBox.vue';
import TableWrap from '@/Components/ui/TableWrap.vue';
import Pagination from '@/Components/ui/Pagination.vue';

const props = defineProps({ students: Object, classes: Array, filters: Object, import_errors: Array });

const q = ref(props.filters.q ?? '');
const kelas = ref(props.filters.kelas ?? '');
let timer = null;

function apply() {
    router.get(route('master.siswa.index'), { q: q.value || undefined, kelas: kelas.value || undefined }, { preserveState: true, preserveScroll: true, replace: true });
}
watch(q, () => {
    clearTimeout(timer);
    timer = setTimeout(apply, 350);
});
watch(kelas, apply);

const imp = useForm({ file: null });
const fileKey = ref(0);
function upload() {
    imp.post(route('master.siswa.import'), { forceFormData: true, preserveScroll: true, onSuccess: () => { imp.reset(); fileKey.value++; } });
}
function remove(s) {
    if (confirm(`Hapus siswa ${s.nama}?`)) router.delete(route('master.siswa.destroy', s.id), { preserveScroll: true });
}

const input = 'block w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500';
</script>

<template>
    <Head title="Kelola Siswa" />

    <AuthenticatedLayout title="Kelola Siswa" subtitle="Tambah, ubah, hapus, atau impor data siswa dari CSV.">
        <template #actions><Btn :href="route('master.siswa.create')">Tambah Siswa</Btn></template>

        <AlertBox v-if="import_errors && import_errors.length" type="error">
            <div class="font-semibold">Impor dibatalkan, tidak ada data yang tersimpan:</div>
            <ul class="mt-1 list-disc pl-5"><li v-for="(e, i) in import_errors" :key="i">{{ e }}</li></ul>
        </AlertBox>

        <PageCard title="Impor dari CSV" description="Kolom: nis, nama, jenis_kelamin (L/P), kelas (nama kelas persis seperti di menu Kelas). Siswa dengan NIS yang sudah ada akan diperbarui.">
            <template #actions><a :href="route('master.siswa.template')" class="inline-flex items-center rounded-md border border-gray-300 bg-white px-3 py-1.5 text-sm font-semibold text-gray-700 hover:bg-gray-50">Unduh template</a></template>
            <form class="flex flex-wrap items-end gap-3" @submit.prevent="upload">
                <div>
                    <input :key="fileKey" type="file" accept=".csv,.txt" class="block text-sm text-gray-700 file:mr-3 file:rounded-md file:border-0 file:bg-indigo-50 file:px-3 file:py-2 file:text-sm file:font-semibold file:text-indigo-700 hover:file:bg-indigo-100" @change="imp.file = $event.target.files[0]" />
                    <p v-if="imp.errors.file" class="mt-1 text-sm text-red-600">{{ imp.errors.file }}</p>
                </div>
                <Btn type="submit" :disabled="!imp.file || imp.processing">{{ imp.processing ? 'Mengimpor...' : 'Impor' }}</Btn>
            </form>
        </PageCard>

        <PageCard flush>
            <div class="flex flex-wrap items-end gap-4 border-b border-gray-100 px-5 py-4">
                <Field label="Cari nama / NIS" for="q"><input id="q" v-model="q" type="text" :class="input" /></Field>
                <Field label="Kelas" for="kls">
                    <select id="kls" v-model="kelas" :class="input">
                        <option value="">Semua kelas</option>
                        <option v-for="c in classes" :key="c.id" :value="c.id">{{ c.nama_kelas }}</option>
                    </select>
                </Field>
                <p class="ml-auto pb-2 text-sm text-gray-500">{{ students.total }} siswa</p>
            </div>
            <TableWrap class="rounded-none border-0">
                <thead><tr><th>NIS</th><th>Nama</th><th>JK</th><th>Kelas</th><th class="!text-right">Aksi</th></tr></thead>
                <tbody>
                    <tr v-for="s in students.data" :key="s.id">
                        <td class="text-gray-500">{{ s.nis }}</td>
                        <td class="font-medium text-gray-900">{{ s.nama }}</td>
                        <td class="text-gray-500">{{ s.jenis_kelamin }}</td>
                        <td class="text-gray-500">{{ s.kelas }}</td>
                        <td class="whitespace-nowrap text-right">
                            <Link :href="route('master.siswa.edit', s.id)" class="text-sm font-medium text-indigo-600 hover:underline">Ubah</Link>
                            <button type="button" class="ml-4 text-sm font-medium text-red-600 hover:underline" @click="remove(s)">Hapus</button>
                        </td>
                    </tr>
                    <tr v-if="!students.data.length"><td colspan="5" class="!py-8 text-center text-gray-500">Tidak ada data.</td></tr>
                </tbody>
            </TableWrap>
            <div v-if="students.last_page > 1" class="border-t border-gray-100 px-5 py-3"><Pagination :links="students.links" /></div>
        </PageCard>
    </AuthenticatedLayout>
</template>
