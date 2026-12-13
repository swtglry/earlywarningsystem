<script setup>
import { Head, useForm } from '@inertiajs/vue3';
import GuestLayout from '@/Layouts/GuestLayout.vue';
import Btn from '@/Components/ui/Btn.vue';

const props = defineProps({ email: { type: String, required: true }, token: { type: String, required: true } });

const form = useForm({ token: props.token, email: props.email, password: '', password_confirmation: '' });
const submit = () => form.post(route('password.store'), { onFinish: () => form.reset('password', 'password_confirmation') });
const input = 'mt-1 block w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500';
</script>

<template>
    <Head title="Atur Ulang Kata Sandi" />

    <GuestLayout title="Atur ulang kata sandi">
        <form class="space-y-4" @submit.prevent="submit">
            <div>
                <label for="email" class="block text-sm font-medium text-gray-700">Email</label>
                <input id="email" v-model="form.email" type="email" required autocomplete="username" :class="input" />
                <p v-if="form.errors.email" class="mt-1 text-sm text-red-600" role="alert">{{ form.errors.email }}</p>
            </div>
            <div>
                <label for="password" class="block text-sm font-medium text-gray-700">Kata sandi baru</label>
                <input id="password" v-model="form.password" type="password" required autofocus autocomplete="new-password" :class="input" />
                <p v-if="form.errors.password" class="mt-1 text-sm text-red-600" role="alert">{{ form.errors.password }}</p>
            </div>
            <div>
                <label for="pc" class="block text-sm font-medium text-gray-700">Ulangi kata sandi baru</label>
                <input id="pc" v-model="form.password_confirmation" type="password" required autocomplete="new-password" :class="input" />
                <p v-if="form.errors.password_confirmation" class="mt-1 text-sm text-red-600" role="alert">{{ form.errors.password_confirmation }}</p>
            </div>
            <Btn type="submit" class="w-full" :disabled="form.processing">Atur ulang kata sandi</Btn>
        </form>
    </GuestLayout>
</template>
