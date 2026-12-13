<script setup>
import { Head, useForm } from '@inertiajs/vue3';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import PageCard from '@/Components/ui/PageCard.vue';
import Btn from '@/Components/ui/Btn.vue';
import Field from '@/Components/ui/Field.vue';

const props = defineProps({ profil: Object });

const roleLabel = { admin: 'Admin', guru_bk: 'Guru BK / Kesiswaan', wali_kelas: 'Wali Kelas' };

const nameForm = useForm({ name: props.profil.name });
const pwForm = useForm({ current_password: '', password: '', password_confirmation: '' });

const saveName = () => nameForm.patch(route('profile.update'), { preserveScroll: true });
const savePw = () => pwForm.put(route('profile.password'), { preserveScroll: true, onSuccess: () => pwForm.reset(), onError: () => pwForm.reset('password', 'password_confirmation') });

const input = 'block w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500';
</script>

<template>
    <Head title="Profil" />

    <AuthenticatedLayout title="Profil" subtitle="Kelola nama dan kata sandi akun Anda.">
        <PageCard title="Informasi akun" description="Email dan peran hanya dapat diubah oleh admin.">
            <form class="max-w-md space-y-4" @submit.prevent="saveName">
                <Field label="Nama" for="name" :error="nameForm.errors.name"><input id="name" v-model="nameForm.name" type="text" required :class="input" /></Field>
                <Field label="Email" for="email"><input id="email" :value="profil.email" type="email" disabled :class="[input, 'bg-gray-50 text-gray-500']" /></Field>
                <Field label="Peran" for="role"><input id="role" :value="roleLabel[profil.role] ?? profil.role" type="text" disabled :class="[input, 'bg-gray-50 text-gray-500']" /></Field>
                <Btn type="submit" :disabled="nameForm.processing">Simpan nama</Btn>
            </form>
        </PageCard>

        <PageCard title="Ganti kata sandi" description="Gunakan minimal 8 karakter.">
            <form class="max-w-md space-y-4" @submit.prevent="savePw">
                <Field label="Kata sandi saat ini" for="cur" :error="pwForm.errors.current_password"><input id="cur" v-model="pwForm.current_password" type="password" autocomplete="current-password" required :class="input" /></Field>
                <Field label="Kata sandi baru" for="new" :error="pwForm.errors.password"><input id="new" v-model="pwForm.password" type="password" autocomplete="new-password" required :class="input" /></Field>
                <Field label="Ulangi kata sandi baru" for="conf" :error="pwForm.errors.password_confirmation"><input id="conf" v-model="pwForm.password_confirmation" type="password" autocomplete="new-password" required :class="input" /></Field>
                <Btn type="submit" :disabled="pwForm.processing">Ganti kata sandi</Btn>
            </form>
        </PageCard>
    </AuthenticatedLayout>
</template>
