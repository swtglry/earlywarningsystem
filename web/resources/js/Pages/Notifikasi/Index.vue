<script setup>
import { Head, router } from '@inertiajs/vue3';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import Btn from '@/Components/ui/Btn.vue';
import EmptyState from '@/Components/ui/EmptyState.vue';
import Pagination from '@/Components/ui/Pagination.vue';

defineProps({ notifications: Object, unread: Number, flash: String });

const readAll = () => router.post(route('notifikasi.read'), {}, { preserveScroll: true });

const isOperasional = (n) => n.data.tipe === 'operasional';
</script>

<template>
    <Head title="Notifikasi" />

    <AuthenticatedLayout title="Notifikasi" :subtitle="unread ? `${unread} belum dibaca` : 'Semua sudah dibaca'">
        <template #actions>
            <Btn v-if="unread" variant="secondary" @click="readAll">Tandai semua dibaca</Btn>
        </template>

        <ul v-if="notifications.data.length" class="space-y-3">
            <li
                v-for="n in notifications.data"
                :key="n.id"
                :class="n.read ? 'border-gray-200 bg-white' : (isOperasional(n) ? 'border-amber-200 bg-amber-50' : 'border-red-200 bg-red-50')"
                class="rounded-lg border p-5 shadow-sm"
            >
                <!-- Notifikasi operasional (Admin): proses prediksi gagal dijalankan, tanpa data siswa -->
                <template v-if="isOperasional(n)">
                    <div class="flex flex-wrap items-baseline justify-between gap-2">
                        <h2 class="text-base font-semibold text-amber-800">
                            Prediksi risiko gagal dijalankan
                            <span class="text-sm font-normal text-gray-500">· acuan {{ n.data.tanggal_ref }}</span>
                        </h2>
                        <span class="text-sm text-gray-500">{{ n.created_at }}</span>
                    </div>
                    <p class="mt-2 text-sm text-gray-700">{{ n.data.pesan || 'Penyebab tidak tercatat.' }}</p>
                    <p class="mt-2 text-sm text-gray-500">
                        Periksa status layanan Flask, lalu jalankan ulang prediksi dari menu
                        <span class="font-medium">Risiko</span>.
                    </p>
                </template>

                <!-- Notifikasi ringkasan risiko (Guru BK / Wali Kelas) -->
                <template v-else>
                    <div class="flex flex-wrap items-baseline justify-between gap-2">
                        <h2 class="text-base font-semibold text-gray-900">
                            {{ n.data.jumlah }} siswa berisiko tinggi
                            <span class="text-sm font-normal text-gray-500">· acuan {{ n.data.tanggal_ref }}</span>
                        </h2>
                        <span class="text-sm text-gray-500">{{ n.created_at }}</span>
                    </div>

                    <p v-if="n.data.tren" class="mt-1 text-sm text-gray-500">
                        <span v-if="n.data.tren.arah === 'naik'">↑ naik {{ n.data.tren.selisih }} dari minggu lalu</span>
                        <span v-else-if="n.data.tren.arah === 'turun'">↓ turun {{ Math.abs(n.data.tren.selisih) }} dari minggu lalu</span>
                        <span v-else>sama dengan minggu lalu</span>
                    </p>

                    <ul v-if="n.data.per_kelas && n.data.per_kelas.length" class="mt-2 flex flex-wrap gap-2 text-xs">
                        <li v-for="k in n.data.per_kelas" :key="k.kelas" class="rounded-full bg-gray-100 px-2.5 py-1 text-gray-700">
                            {{ k.kelas }}: {{ k.jumlah }}
                        </li>
                    </ul>

                    <ul class="mt-3 divide-y divide-gray-100 text-sm">
                        <li v-for="s in n.data.siswa" :key="s.id" class="py-1.5">
                            <div class="flex justify-between gap-3">
                                <span class="text-gray-800">{{ s.nama }} <span class="text-gray-500">({{ s.kelas }})</span></span>
                                <span class="font-medium text-red-700">{{ s.probabilitas }}%</span>
                            </div>
                            <ul v-if="s.alasan && s.alasan.length" class="mt-0.5 list-inside list-disc text-xs text-gray-500">
                                <li v-for="(a, idx) in s.alasan" :key="idx">{{ a }}</li>
                            </ul>
                        </li>
                    </ul>
                    <p v-if="n.data.lainnya > 0" class="mt-2 text-sm text-gray-500">dan {{ n.data.lainnya }} siswa lainnya.</p>
                </template>
            </li>
        </ul>
        <EmptyState v-else>Belum ada notifikasi.</EmptyState>

        <Pagination v-if="notifications.last_page > 1" :links="notifications.links" />
    </AuthenticatedLayout>
</template>
