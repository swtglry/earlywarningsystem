<script setup>
import { ref, watch } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import PageCard from '@/Components/ui/PageCard.vue';
import Field from '@/Components/ui/Field.vue';
import TableWrap from '@/Components/ui/TableWrap.vue';
import Pagination from '@/Components/ui/Pagination.vue';

const props = defineProps({ students: Object, classes: Array, filters: Object, latest_date: String });

const q = ref(props.filters.q ?? '');
const kelas = ref(props.filters.kelas ?? '');
let timer = null;

function apply() {
    router.get(route('siswa.index'), { q: q.value || undefined, kelas: kelas.value || undefined }, { preserveState: true, preserveScroll: true, replace: true });
}
watch(q, () => {
    clearTimeout(timer);
    timer = setTimeout(apply, 350);
});
watch(kelas, apply);

const input = 'block w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500';
</script>

<template>
    <Head title="Data Siswa" />

    <AuthenticatedLayout title="Data Siswa" subtitle="Daftar siswa beserta jumlah ketidakhadiran 30 hari terakhir.">
        <PageCard>
            <div class="flex flex-wrap items-end gap-4">
                <Field label="Cari nama / NIS" for="q">
                    <input id="q" v-model="q" type="text" placeholder="mis. Chelsea" :class="input" />
                </Field>
                <Field label="Kelas" for="kelas">
                    <select id="kelas" v-model="kelas" :class="input">
                        <option value="">Semua kelas</option>
                        <option v-for="c in classes" :key="c.id" :value="c.id">{{ c.nama_kelas }}</option>
                    </select>
                </Field>
                <p class="ml-auto pb-2 text-sm text-gray-500">{{ students.total }} siswa</p>
            </div>
        </PageCard>

        <PageCard flush>
            <TableWrap class="rounded-none border-0">
                <thead>
                    <tr>
                        <th>NIS</th>
                        <th>Nama</th>
                        <th>JK</th>
                        <th>Kelas</th>
                        <th class="!text-right">Absen 30 hari</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="s in students.data" :key="s.id">
                        <td class="text-gray-500">{{ s.nis }}</td>
                        <td>
                            <Link :href="route('siswa.show', s.id)" class="font-medium text-indigo-600 hover:underline">{{ s.nama }}</Link>
                        </td>
                        <td class="text-gray-500">{{ s.jenis_kelamin }}</td>
                        <td class="text-gray-500">{{ s.school_class?.nama_kelas }}</td>
                        <td class="text-right">
                            <span
                                :class="s.absen_30h >= 3 ? 'bg-red-50 text-red-800 ring-red-600/20' : 'bg-gray-50 text-gray-700 ring-gray-500/20'"
                                class="inline-block min-w-[2rem] rounded-full px-2.5 py-0.5 text-center text-sm font-medium ring-1 ring-inset"
                            >{{ s.absen_30h }}</span>
                        </td>
                    </tr>
                    <tr v-if="students.data.length === 0">
                        <td colspan="5" class="!py-8 text-center text-gray-500">Tidak ada data.</td>
                    </tr>
                </tbody>
            </TableWrap>
            <div class="flex flex-wrap items-center justify-between gap-3 border-t border-gray-100 px-5 py-3">
                <p class="text-sm text-gray-500">Dihitung dari catatan terakhir ({{ latest_date ?? '-' }}). Merah bila 3 kali atau lebih.</p>
                <Pagination :links="students.links" />
            </div>
        </PageCard>
    </AuthenticatedLayout>
</template>
