<script setup>
import { computed } from 'vue';
import { Head, useForm } from '@inertiajs/vue3';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import PageCard from '@/Components/ui/PageCard.vue';
import Btn from '@/Components/ui/Btn.vue';
import Field from '@/Components/ui/Field.vue';

const props = defineProps({ user: Object, classes: Array });
const edit = computed(() => !!props.user);

const form = useForm({
    name: props.user?.name ?? '',
    email: props.user?.email ?? '',
    role: props.user?.role ?? 'wali_kelas',
    class_id: props.user?.class_id ?? '',
    telegram_chat_id: props.user?.telegram_chat_id ?? '',
    is_active: props.user?.is_active ?? true,
    password: '',
});

function submit() {
    form.transform((d) => ({ ...d, class_id: d.role === 'wali_kelas' && d.class_id !== '' ? d.class_id : null, telegram_chat_id: d.telegram_chat_id || null }));
    if (edit.value) form.put(route('pengguna.update', props.user.id));
    else form.post(route('pengguna.store'));
}

const input = 'block w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500';
</script>

<template>
    <Head :title="edit ? 'Ubah Pengguna' : 'Tambah Pengguna'" />

    <AuthenticatedLayout :title="edit ? 'Ubah Pengguna' : 'Tambah Pengguna'" subtitle="Akun dibuat admin dan langsung dapat dipakai masuk.">
        <template #actions><Btn variant="secondary" :href="route('pengguna.index')">Kembali</Btn></template>

        <PageCard>
            <form class="grid max-w-2xl grid-cols-1 gap-5 sm:grid-cols-2" @submit.prevent="submit">
                <Field class="sm:col-span-2" label="Nama lengkap" for="name" :error="form.errors.name">
                    <input id="name" v-model="form.name" type="text" required :class="input" />
                </Field>
                <Field class="sm:col-span-2" label="Email" for="email" :error="form.errors.email" hint="Dipakai untuk masuk, menerima ringkasan peringatan, dan atur ulang kata sandi.">
                    <input id="email" v-model="form.email" type="email" required :class="input" />
                </Field>
                <Field label="Peran" for="role" :error="form.errors.role">
                    <select id="role" v-model="form.role" :class="input">
                        <option value="wali_kelas">Wali Kelas</option>
                        <option value="guru_bk">Guru BK / Kesiswaan</option>
                        <option value="admin">Admin</option>
                    </select>
                </Field>
                <Field v-if="form.role === 'wali_kelas'" label="Kelas yang diampu" for="class_id" :error="form.errors.class_id">
                    <select id="class_id" v-model="form.class_id" required :class="input">
                        <option value="" disabled>Pilih kelas</option>
                        <option v-for="c in classes" :key="c.id" :value="c.id">{{ c.nama_kelas }}</option>
                    </select>
                </Field>
                <Field class="sm:col-span-2" label="Chat ID Telegram (opsional)" for="tg" :error="form.errors.telegram_chat_id" hint="Pengguna menekan Start pada bot sekolah, lalu admin mengambil chat ID-nya (lihat panduan deploy). Berupa angka.">
                    <input id="tg" v-model="form.telegram_chat_id" type="text" inputmode="numeric" :class="input" />
                </Field>
                <Field class="sm:col-span-2" :label="edit ? 'Kata sandi baru (kosongkan bila tidak diganti)' : 'Kata sandi'" for="pw" :error="form.errors.password" hint="Minimal 8 karakter.">
                    <input id="pw" v-model="form.password" type="password" :required="!edit" autocomplete="new-password" :class="input" />
                </Field>
                <label class="flex items-center gap-2 text-sm text-gray-700 sm:col-span-2">
                    <input v-model="form.is_active" type="checkbox" class="rounded border-gray-300 text-indigo-600 focus:ring-indigo-500" />
                    Akun aktif (dapat masuk dan menerima peringatan)
                </label>
                <div class="flex gap-3 sm:col-span-2">
                    <Btn type="submit" :disabled="form.processing">{{ form.processing ? 'Menyimpan...' : 'Simpan' }}</Btn>
                    <Btn variant="secondary" :href="route('pengguna.index')">Batal</Btn>
                </div>
            </form>
        </PageCard>
    </AuthenticatedLayout>
</template>
