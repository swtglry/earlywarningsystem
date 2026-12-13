<script setup>
import { computed, ref, watch } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import Btn from '@/Components/ui/Btn.vue';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import PageCard from '@/Components/ui/PageCard.vue';
import Field from '@/Components/ui/Field.vue';
import AlertBox from '@/Components/ui/AlertBox.vue';
import TableWrap from '@/Components/ui/TableWrap.vue';
import Pagination from '@/Components/ui/Pagination.vue';
import EmptyState from '@/Components/ui/EmptyState.vue';

const props = defineProps({
    logs: Object,
    summary: Object,
    dates: Array,
    tanggal: String,
    filters: Object,
    kesiapan: Object,
    role: String,
    dapat_diulang: { type: Number, default: 0 },
});

const tanggalSel = ref(props.tanggal ?? '');
const kanal = ref(props.filters.kanal ?? '');
const status = ref(props.filters.status ?? '');

watch([tanggalSel, kanal, status], () => {
    router.get(
        route('pengiriman.index'),
        { tanggal: tanggalSel.value || undefined, kanal: kanal.value || undefined, status: status.value || undefined },
        { preserveState: true, preserveScroll: true, replace: true },
    );
});

const channelLabel = { database: 'In-app', email: 'Email', telegram: 'Telegram' };
const channelNote = {
    database: 'Tersimpan di halaman Notifikasi.',
    email: 'Diserahkan ke server email.',
    telegram: 'Diterima server Telegram.',
};
const roleLabel = { admin: 'Admin', guru_bk: 'Guru BK', wali_kelas: 'Wali Kelas' };
const statusCls = {
    terkirim: 'bg-green-50 text-green-800 ring-green-600/20',
    gagal: 'bg-red-50 text-red-800 ring-red-600/20',
    dilewati: 'bg-gray-50 text-gray-700 ring-gray-500/20',
};
const statusLabel = { terkirim: 'Terkirim', gagal: 'Gagal', dilewati: 'Dilewati' };

const input = 'block w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500';
const isWali = computed(() => props.role === 'wali_kelas');
const busy = ref(false);

function uji(kanal) {
    router.post(route('pengiriman.test'), { kanal }, { preserveScroll: true, onStart: () => (busy.value = true), onFinish: () => (busy.value = false) });
}
function kirimUlang() {
    if (!confirm('Kirim ulang pengiriman yang gagal untuk tanggal ' + props.tanggal + '?')) return;
    router.post(route('pengiriman.retry'), { tanggal: props.tanggal }, { preserveScroll: true, onStart: () => (busy.value = true), onFinish: () => (busy.value = false) });
}
</script>

<template>
    <Head title="Status Pengiriman" />

    <AuthenticatedLayout
        title="Status Pengiriman"
        :subtitle="isWali ? 'Riwayat peringatan dini yang dikirim kepada Anda.' : 'Cross-check pengiriman peringatan dini lewat in-app, email, dan Telegram.'"
    >
        <AlertBox type="info">
            <strong>Terkirim</strong> berarti sistem berhasil menyerahkan pesan ke layanan pengiriman (server email atau Telegram), bukan bukti pesan sudah dibaca.
            <strong>Dilewati</strong> berarti tidak dikirim, misalnya karena Telegram belum diatur atau pesan sudah pernah terkirim untuk tanggal itu.
        </AlertBox>

        <PageCard v-if="kesiapan" title="Kesiapan kanal" description="Penyebab paling umum pesan berstatus Dilewati atau tidak sampai.">
            <ul class="space-y-3 text-sm">
                <li class="flex flex-wrap items-center gap-2">
                    <span class="w-24 font-medium text-gray-900">Email</span>
                    <span
                        :class="kesiapan.email_nyata ? 'bg-green-50 text-green-800 ring-green-600/20' : 'bg-amber-50 text-amber-800 ring-amber-600/20'"
                        class="rounded-full px-2.5 py-0.5 font-medium ring-1 ring-inset"
                    >{{ kesiapan.email_nyata ? 'SMTP aktif' : 'Mode uji (log)' }}</span>
                    <span class="text-gray-500">
                        Driver: <code>{{ kesiapan.mailer }}</code>.
                        <template v-if="!kesiapan.email_nyata">Email hanya ditulis ke <code>storage/logs/laravel.log</code> dan tidak masuk ke kotak surat. Atur Mailtrap/SMTP di <code>.env</code> bila ingin mengirim sungguhan.</template>
                    </span>
                </li>
                <li class="flex flex-wrap items-center gap-2">
                    <span class="w-24 font-medium text-gray-900">Telegram</span>
                    <span
                        :class="kesiapan.telegram_token ? 'bg-green-50 text-green-800 ring-green-600/20' : 'bg-red-50 text-red-800 ring-red-600/20'"
                        class="rounded-full px-2.5 py-0.5 font-medium ring-1 ring-inset"
                    >{{ kesiapan.telegram_token ? 'Token terisi' : 'Token belum diisi' }}</span>
                    <span class="text-gray-500">
                        {{ kesiapan.penerima_total - kesiapan.tanpa_chat_id.length }} dari {{ kesiapan.penerima_total }} penerima punya chat ID.
                    </span>
                </li>
            </ul>
            <div class="mt-4 flex flex-wrap items-center gap-2 border-t border-gray-100 pt-4">
                <span class="mr-1 text-sm text-gray-600">Uji ke akun saya:</span>
                <Btn variant="secondary" size="sm" :disabled="busy" @click="uji('email')">Kirim email uji</Btn>
                <Btn variant="secondary" size="sm" :disabled="busy" @click="uji('telegram')">Kirim Telegram uji</Btn>
            </div>
            <div v-if="kesiapan.tanpa_chat_id.length" class="mt-4">
                <p class="text-sm font-medium text-gray-900">Belum punya chat ID Telegram ({{ kesiapan.tanpa_chat_id.length }})</p>
                <p class="mt-0.5 text-sm text-gray-500">
                    Daftarkan dengan <code>php artisan ews:telegram email@pengguna</code>. Pengguna perlu menekan Start pada bot terlebih dahulu.
                </p>
                <p class="mt-2 text-sm text-gray-700">
                    <template v-for="(u, i) in kesiapan.tanpa_chat_id.slice(0, 12)" :key="u.id">{{ u.name }}<template v-if="i < Math.min(kesiapan.tanpa_chat_id.length, 12) - 1">, </template></template>
                    <span v-if="kesiapan.tanpa_chat_id.length > 12" class="text-gray-500"> dan {{ kesiapan.tanpa_chat_id.length - 12 }} lainnya</span>
                </p>
            </div>
        </PageCard>

        <div v-if="tanggal" class="grid grid-cols-1 gap-3 sm:grid-cols-3">
            <div v-for="(row, c) in summary" :key="c" class="rounded-lg border border-gray-200 bg-white p-5 shadow-sm">
                <div class="text-sm font-medium text-gray-900">{{ channelLabel[c] }}</div>
                <div class="text-sm text-gray-500">{{ channelNote[c] }}</div>
                <div class="mt-3 flex gap-4 text-sm">
                    <span class="text-green-700"><span class="text-2xl font-semibold">{{ row.terkirim }}</span> terkirim</span>
                    <span :class="row.gagal ? 'text-red-700' : 'text-gray-500'"><span class="text-2xl font-semibold">{{ row.gagal }}</span> gagal</span>
                    <span class="text-gray-500"><span class="text-2xl font-semibold">{{ row.dilewati }}</span> dilewati</span>
                </div>
            </div>
        </div>

        <PageCard flush>
            <div class="flex flex-wrap items-end gap-4 border-b border-gray-100 px-5 py-4">
                <Field label="Tanggal acuan" for="tgl">
                    <select id="tgl" v-model="tanggalSel" :class="input" :disabled="!dates.length">
                        <option v-for="d in dates" :key="d" :value="d">{{ d }}</option>
                    </select>
                </Field>
                <Field label="Kanal" for="kanal">
                    <select id="kanal" v-model="kanal" :class="input">
                        <option value="">Semua kanal</option>
                        <option v-for="(l, k) in channelLabel" :key="k" :value="k">{{ l }}</option>
                    </select>
                </Field>
                <Field label="Status" for="status">
                    <select id="status" v-model="status" :class="input">
                        <option value="">Semua status</option>
                        <option v-for="(l, k) in statusLabel" :key="k" :value="k">{{ l }}</option>
                    </select>
                </Field>
                <div class="ml-auto flex items-center gap-3 pb-1">
                    <Btn v-if="!isWali && dapat_diulang" variant="secondary" size="sm" :disabled="busy" @click="kirimUlang">Kirim ulang yang gagal ({{ dapat_diulang }})</Btn>
                    <p class="text-sm text-gray-500">{{ logs.total }} catatan</p>
                </div>
            </div>

            <TableWrap v-if="logs.data.length" class="rounded-none border-0">
                <thead>
                    <tr>
                        <th>Waktu</th>
                        <th v-if="!isWali">Penerima</th>
                        <th>Kanal</th>
                        <th>Status</th>
                        <th class="!text-right">Siswa</th>
                        <th>Catatan</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="l in logs.data" :key="l.id" class="align-top">
                        <td class="whitespace-nowrap text-gray-500">{{ l.waktu }}</td>
                        <td v-if="!isWali">
                            <div class="font-medium text-gray-900">{{ l.penerima }}</div>
                            <div class="text-gray-500">{{ roleLabel[l.role] ?? l.role }}<template v-if="l.kelas"> · {{ l.kelas }}</template></div>
                        </td>
                        <td>{{ channelLabel[l.channel] ?? l.channel }}</td>
                        <td>
                            <span :class="statusCls[l.status]" class="inline-block rounded-full px-2.5 py-0.5 text-sm font-medium ring-1 ring-inset">{{ statusLabel[l.status] ?? l.status }}</span>
                        </td>
                        <td class="text-right">{{ l.jumlah_siswa }}</td>
                        <td class="text-gray-500">{{ l.pesan ?? '-' }}</td>
                    </tr>
                </tbody>
            </TableWrap>
            <EmptyState v-else class="m-5">
                {{ dates.length ? 'Tidak ada catatan untuk filter ini.' : 'Belum ada pengiriman. Catatan muncul setelah prediksi dijalankan dan ada siswa berisiko Tinggi.' }}
            </EmptyState>
            <div v-if="logs.last_page > 1" class="border-t border-gray-100 px-5 py-3">
                <Pagination :links="logs.links" />
            </div>
        </PageCard>
    </AuthenticatedLayout>
</template>
