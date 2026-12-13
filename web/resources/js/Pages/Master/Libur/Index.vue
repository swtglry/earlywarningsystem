<script setup>
import { computed, ref, watch } from 'vue';
import { Head, router, useForm } from '@inertiajs/vue3';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import PageCard from '@/Components/ui/PageCard.vue';
import Btn from '@/Components/ui/Btn.vue';
import Field from '@/Components/ui/Field.vue';
import TableWrap from '@/Components/ui/TableWrap.vue';

const props = defineProps({ holidays: Array, years: Array, tahun: Number });

const editingId = ref(null);
const form = useForm({ tanggal: '', keterangan: '' });
const tahunSel = ref(props.tahun ?? '');
const title = computed(() => (editingId.value ? 'Ubah hari libur' : 'Tambah hari libur'));

watch(tahunSel, () => router.get(route('master.libur.index'), { tahun: tahunSel.value || undefined }, { preserveState: true, replace: true }));

function startEdit(h) {
    editingId.value = h.id;
    form.clearErrors();
    form.tanggal = h.tanggal;
    form.keterangan = h.keterangan;
    window.scrollTo({ top: 0, behavior: 'smooth' });
}
function reset() {
    editingId.value = null;
    form.reset();
    form.clearErrors();
}
function submit() {
    const opt = { preserveScroll: true, onSuccess: reset };
    if (editingId.value) form.put(route('master.libur.update', editingId.value), opt);
    else form.post(route('master.libur.store'), opt);
}
function remove(h) {
    if (confirm(`Hapus hari libur ${h.tanggal}?`)) router.delete(route('master.libur.destroy', h.id), { preserveScroll: true });
}
const hari = (d) => new Date(d + 'T00:00:00').toLocaleDateString('id-ID', { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' });

const input = 'block w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500';
</script>

<template>
    <Head title="Hari Libur" />

    <AuthenticatedLayout title="Hari Libur" subtitle="Tanggal libur dipakai untuk menolak input absensi pada hari tidak efektif.">
        <PageCard :title="title">
            <form class="flex flex-wrap items-start gap-4" @submit.prevent="submit">
                <Field label="Tanggal" for="tg" :error="form.errors.tanggal"><input id="tg" v-model="form.tanggal" type="date" required :class="input" /></Field>
                <Field label="Keterangan" for="ket" :error="form.errors.keterangan"><input id="ket" v-model="form.keterangan" type="text" required maxlength="100" placeholder="Libur semester" :class="[input, 'sm:w-72']" /></Field>
                <div class="flex gap-2 pt-6">
                    <Btn type="submit" :disabled="form.processing">{{ editingId ? 'Simpan' : 'Tambah' }}</Btn>
                    <Btn v-if="editingId" variant="secondary" @click="reset">Batal</Btn>
                </div>
            </form>
        </PageCard>

        <PageCard flush>
            <div class="flex flex-wrap items-end gap-4 border-b border-gray-100 px-5 py-4">
                <Field label="Tahun" for="th">
                    <select id="th" v-model="tahunSel" :class="input">
                        <option value="">Semua tahun</option>
                        <option v-for="y in years" :key="y" :value="y">{{ y }}</option>
                    </select>
                </Field>
                <p class="ml-auto pb-2 text-sm text-gray-500">{{ holidays.length }} hari</p>
            </div>
            <TableWrap class="rounded-none border-0">
                <thead><tr><th>Tanggal</th><th>Keterangan</th><th class="!text-right">Aksi</th></tr></thead>
                <tbody>
                    <tr v-for="h in holidays" :key="h.id">
                        <td class="whitespace-nowrap">{{ hari(h.tanggal) }}</td>
                        <td class="text-gray-700">{{ h.keterangan }}</td>
                        <td class="whitespace-nowrap text-right">
                            <button type="button" class="text-sm font-medium text-indigo-600 hover:underline" @click="startEdit(h)">Ubah</button>
                            <button type="button" class="ml-4 text-sm font-medium text-red-600 hover:underline" @click="remove(h)">Hapus</button>
                        </td>
                    </tr>
                    <tr v-if="!holidays.length"><td colspan="3" class="!py-8 text-center text-gray-500">Belum ada hari libur.</td></tr>
                </tbody>
            </TableWrap>
        </PageCard>
    </AuthenticatedLayout>
</template>
