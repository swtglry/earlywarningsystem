<script setup>
import { Head, Link, useForm } from '@inertiajs/vue3';
import GuestLayout from '@/Layouts/GuestLayout.vue';
import Btn from '@/Components/ui/Btn.vue';

defineProps({ status: { type: String } });

const form = useForm({ email: '' });
const submit = () => form.post(route('password.email'));
const input = 'mt-1 block w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500';
</script>

<template>
    <Head title="Lupa Kata Sandi" />

    <GuestLayout title="Lupa kata sandi">
        <p class="mb-4 text-sm text-gray-600">Masukkan email akun Anda. Kami akan mengirim tautan untuk mengatur ulang kata sandi.</p>

        <div v-if="status" class="mb-4 rounded-md border border-green-200 bg-green-50 px-4 py-3 text-sm text-green-800">{{ status }}</div>

        <form class="space-y-4" @submit.prevent="submit">
            <div>
                <label for="email" class="block text-sm font-medium text-gray-700">Email</label>
                <input id="email" v-model="form.email" type="email" required autofocus autocomplete="username" :class="input" />
                <p v-if="form.errors.email" class="mt-1 text-sm text-red-600" role="alert">{{ form.errors.email }}</p>
            </div>
            <Btn type="submit" class="w-full" :disabled="form.processing">{{ form.processing ? 'Mengirim...' : 'Kirim tautan atur ulang' }}</Btn>
            <p class="text-center text-sm"><Link :href="route('login')" class="text-indigo-600 hover:underline">Kembali ke halaman masuk</Link></p>
        </form>
    </GuestLayout>
</template>
