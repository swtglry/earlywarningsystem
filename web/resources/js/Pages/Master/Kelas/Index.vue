<script setup>
import { computed, ref } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import PageCard from '@/Components/ui/PageCard.vue';
import Btn from '@/Components/ui/Btn.vue';
import Field from '@/Components/ui/Field.vue';
import TableWrap from '@/Components/ui/TableWrap.vue';

const props = defineProps({ classes: Array });

const editingId = ref(null);
const form = useForm({ nama_kelas: '', tingkat: 'X', jurusan: '' });
const title = computed(() => (editingId.value ? 'Ubah kelas' : 'Tambah kelas'));

function startEdit(k) {
    editingId.value = k.id;
    form.clearErrors();
    form.nama_kelas = k.nama_kelas;
    form.tingkat = k.tingkat;
    form.jurusan = k.jurusan;
    window.scrollTo({ top: 0, behavior: 'smooth' });
}
function reset() {
    editingId.value = null;
    form.reset();
    form.clearErrors();
}
function submit() {
    const opt = { preserveScroll: true, onSuccess: reset };
    if (editingId.value) form.put(route('master.kelas.update', editingId.value), opt);
    else form.post(route('master.kelas.store'), opt);
}
function remove(k) {
    if (confirm(`Hapus kelas ${k.nama_kelas}?`)) router.delete(route('master.kelas.destroy', k.id), { preserveScroll: true });
}

const input = 'block w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500';
</script>

<template>
    <Head title="Kelas" />

    <AuthenticatedLayout title="Kelas" subtitle="Daftar kelas yang dipakai pada absensi, laporan, dan peringatan dini.">
        <PageCard :title="title" description="Nama kelas harus unik, misalnya X TKJ.">
            <form class="flex flex-wrap items-start gap-4" @submit.prevent="submit">
                <Field label="Nama kelas" for="nk" :error="form.errors.nama_kelas"><input id="nk" v-model="form.nama_kelas" type="text" required placeholder="X TKJ" :class="input" /></Field>
                <Field label="Tingkat" for="tk" :error="form.errors.tingkat">
                    <select id="tk" v-model="form.tingkat" :class="input"><option>X</option><option>XI</option><option>XII</option></select>
                </Field>
                <Field label="Jurusan" for="jr" :error="form.errors.jurusan"><input id="jr" v-model="form.jurusan" type="text" required placeholder="TKJ" :class="input" /></Field>
                <div class="flex gap-2 pt-6">
                    <Btn type="submit" :disabled="form.processing">{{ editingId ? 'Simpan' : 'Tambah' }}</Btn>
                    <Btn v-if="editingId" variant="secondary" @click="reset">Batal</Btn>
                </div>
            </form>
        </PageCard>

        <PageCard flush>
            <TableWrap class="rounded-none border-0">
                <thead><tr><th>Kelas</th><th>Tingkat</th><th>Jurusan</th><th>Wali kelas</th><th class="!text-right">Siswa</th><th class="!text-right">Aksi</th></tr></thead>
                <tbody>
                    <tr v-for="k in classes" :key="k.id">
                        <td class="font-medium text-gray-900">{{ k.nama_kelas }}</td>
                        <td>{{ k.tingkat }}</td>
                        <td>{{ k.jurusan }}</td>
                        <td class="text-gray-600">{{ k.wali.length ? k.wali.join(', ') : '-' }}</td>
                        <td class="text-right">{{ k.siswa }}</td>
                        <td class="whitespace-nowrap text-right">
                            <button type="button" class="text-sm font-medium text-indigo-600 hover:underline" @click="startEdit(k)">Ubah</button>
                            <button type="button" class="ml-4 text-sm font-medium text-red-600 hover:underline" @click="remove(k)">Hapus</button>
                        </td>
                    </tr>
                    <tr v-if="!classes.length"><td colspan="6" class="!py-8 text-center text-gray-500">Belum ada kelas.</td></tr>
                </tbody>
            </TableWrap>
        </PageCard>
    </AuthenticatedLayout>
</template>
