<script setup>
import { Head, Link, useForm } from '@inertiajs/vue3';
import GuestLayout from '@/Layouts/GuestLayout.vue';
import Btn from '@/Components/ui/Btn.vue';

defineProps({ canResetPassword: { type: Boolean }, status: { type: String } });

const form = useForm({ email: '', password: '', remember: false });
const submit = () => form.post(route('login'), { onFinish: () => form.reset('password') });

const input = 'block w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500';
</script>

<template>
    <Head title="Masuk" />

    <GuestLayout title="Masuk ke akun Anda">
        <div v-if="status" class="mb-4 rounded-md border border-green-200 bg-green-50 px-4 py-3 text-sm text-green-800">{{ status }}</div>

        <form class="space-y-4" @submit.prevent="submit">
            <div>
                <label for="email" class="block text-sm font-medium text-gray-700">Email</label>
                <input id="email" v-model="form.email" type="email" required autofocus autocomplete="username" :class="[input, 'mt-1']" />
                <p v-if="form.errors.email" class="mt-1 text-sm text-red-600" role="alert">{{ form.errors.email }}</p>
            </div>
            <div>
                <label for="password" class="block text-sm font-medium text-gray-700">Kata sandi</label>
                <input id="password" v-model="form.password" type="password" required autocomplete="current-password" :class="[input, 'mt-1']" />
                <p v-if="form.errors.password" class="mt-1 text-sm text-red-600" role="alert">{{ form.errors.password }}</p>
            </div>
            <div class="flex items-center justify-between">
                <label class="flex items-center gap-2 text-sm text-gray-600">
                    <input v-model="form.remember" type="checkbox" class="rounded border-gray-300 text-indigo-600 focus:ring-indigo-500" />
                    Ingat saya
                </label>
                <Link v-if="canResetPassword" :href="route('password.request')" class="text-sm text-indigo-600 hover:underline">Lupa kata sandi?</Link>
            </div>
            <Btn type="submit" class="w-full" :disabled="form.processing">{{ form.processing ? 'Memproses...' : 'Masuk' }}</Btn>
        </form>
    </GuestLayout>
</template>
