<script setup>
import { ref, watch } from 'vue';
import { Head, Link, router } from '@inertiajs/vue3';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import PageCard from '@/Components/ui/PageCard.vue';
import Btn from '@/Components/ui/Btn.vue';
import Field from '@/Components/ui/Field.vue';
import AlertBox from '@/Components/ui/AlertBox.vue';
import TableWrap from '@/Components/ui/TableWrap.vue';
import Pagination from '@/Components/ui/Pagination.vue';

const props = defineProps({ users: Object, filters: Object, sandi_bawaan_total: Number, me: Number });

const q = ref(props.filters.q ?? '');
const role = ref(props.filters.role ?? '');
let timer = null;

function apply() {
    router.get(route('pengguna.index'), { q: q.value || undefined, role: role.value || undefined }, { preserveState: true, preserveScroll: true, replace: true });
}
watch(q, () => {
    clearTimeout(timer);
    timer = setTimeout(apply, 350);
});
watch(role, apply);

const roleLabel = { admin: 'Admin', guru_bk: 'Guru BK', wali_kelas: 'Wali Kelas' };
const input = 'block w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500';

function toggle(u) {
    const aksi = u.is_active ? 'menonaktifkan' : 'mengaktifkan kembali';
    if (confirm(`Yakin ingin ${aksi} akun ${u.name}?`)) {
        router.post(route('pengguna.toggle', u.id), {}, { preserveScroll: true });
    }
}
function ujiTelegram(u) {
    router.post(route('pengguna.telegram', u.id), {}, { preserveScroll: true });
}
</script>

<template>
    <Head title="Pengguna" />

    <AuthenticatedLayout title="Pengguna" subtitle="Kelola akun admin, guru BK, dan wali kelas.">
        <template #actions>
            <Btn :href="route('pengguna.create')">Tambah Pengguna</Btn>
        </template>

        <AlertBox v-if="sandi_bawaan_total" type="warning">
            <strong>{{ sandi_bawaan_total }} akun masih memakai kata sandi bawaan ("password").</strong>
            Segera ganti lewat tombol Ubah, atau jalankan <code>php artisan ews:sandi-baru</code>, sebelum web dibuka di internet.
        </AlertBox>

        <PageCard flush>
            <div class="flex flex-wrap items-end gap-4 border-b border-gray-100 px-5 py-4">
                <Field label="Cari nama / email" for="q"><input id="q" v-model="q" type="text" :class="input" /></Field>
                <Field label="Peran" for="role">
                    <select id="role" v-model="role" :class="input">
                        <option value="">Semua peran</option>
                        <option v-for="(l, k) in roleLabel" :key="k" :value="k">{{ l }}</option>
                    </select>
                </Field>
                <p class="ml-auto pb-2 text-sm text-gray-500">{{ users.total }} akun</p>
            </div>

            <TableWrap class="rounded-none border-0">
                <thead>
                    <tr><th>Nama</th><th>Peran</th><th>Telegram</th><th>Status</th><th class="!text-right">Aksi</th></tr>
                </thead>
                <tbody>
                    <tr v-for="u in users.data" :key="u.id" class="align-top">
                        <td>
                            <div class="font-medium text-gray-900">{{ u.name }}<span v-if="u.id === me" class="ml-2 text-sm font-normal text-gray-500">(Anda)</span></div>
                            <div class="text-gray-500">{{ u.email }}</div>
                            <div v-if="u.sandi_bawaan" class="text-sm text-amber-700">Sandi masih bawaan</div>
                        </td>
                        <td>{{ roleLabel[u.role] ?? u.role }}<span v-if="u.kelas" class="text-gray-500"> · {{ u.kelas }}</span></td>
                        <td>
                            <span :class="u.telegram ? 'text-green-700' : 'text-gray-400'">{{ u.telegram ? 'Terhubung' : 'Belum' }}</span>
                            <button v-if="u.telegram" type="button" class="ml-2 text-sm text-indigo-600 hover:underline" @click="ujiTelegram(u)">Kirim uji</button>
                        </td>
                        <td>
                            <span
                                :class="u.is_active ? 'bg-green-50 text-green-800 ring-green-600/20' : 'bg-gray-100 text-gray-700 ring-gray-500/20'"
                                class="inline-block rounded-full px-2.5 py-0.5 text-sm font-medium ring-1 ring-inset"
                            >{{ u.is_active ? 'Aktif' : 'Nonaktif' }}</span>
                        </td>
                        <td class="whitespace-nowrap text-right">
                            <Link :href="route('pengguna.edit', u.id)" class="text-sm font-medium text-indigo-600 hover:underline">Ubah</Link>
                            <button v-if="u.id !== me" type="button" class="ml-4 text-sm font-medium text-gray-600 hover:underline" @click="toggle(u)">
                                {{ u.is_active ? 'Nonaktifkan' : 'Aktifkan' }}
                            </button>
                        </td>
                    </tr>
                </tbody>
            </TableWrap>
            <div v-if="users.last_page > 1" class="border-t border-gray-100 px-5 py-3"><Pagination :links="users.links" /></div>
        </PageCard>
    </AuthenticatedLayout>
</template>
