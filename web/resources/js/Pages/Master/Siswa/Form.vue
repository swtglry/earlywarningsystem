<script setup>
import { computed } from 'vue';
import { Head, useForm } from '@inertiajs/vue3';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import PageCard from '@/Components/ui/PageCard.vue';
import Btn from '@/Components/ui/Btn.vue';
import Field from '@/Components/ui/Field.vue';

const props = defineProps({ student: Object, classes: Array });
const edit = computed(() => !!props.student);

const form = useForm({
    nis: props.student?.nis ?? '',
    nama: props.student?.nama ?? '',
    jenis_kelamin: props.student?.jenis_kelamin ?? 'L',
    class_id: props.student?.class_id ?? '',
});

function submit() {
    if (edit.value) form.put(route('master.siswa.update', props.student.id));
    else form.post(route('master.siswa.store'));
}
const input = 'block w-full rounded-md border-gray-300 text-sm shadow-sm focus:border-indigo-500 focus:ring-indigo-500';
</script>

<template>
    <Head :title="edit ? 'Ubah Siswa' : 'Tambah Siswa'" />

    <AuthenticatedLayout :title="edit ? 'Ubah Siswa' : 'Tambah Siswa'">
        <template #actions><Btn variant="secondary" :href="route('master.siswa.index')">Kembali</Btn></template>
        <PageCard>
            <form class="grid max-w-2xl grid-cols-1 gap-5 sm:grid-cols-2" @submit.prevent="submit">
                <Field label="NIS" for="nis" :error="form.errors.nis"><input id="nis" v-model="form.nis" type="text" required maxlength="20" :class="input" /></Field>
                <Field label="Jenis kelamin" for="jk" :error="form.errors.jenis_kelamin">
                    <select id="jk" v-model="form.jenis_kelamin" :class="input"><option value="L">Laki-laki</option><option value="P">Perempuan</option></select>
                </Field>
                <Field class="sm:col-span-2" label="Nama lengkap" for="nama" :error="form.errors.nama"><input id="nama" v-model="form.nama" type="text" required maxlength="100" :class="input" /></Field>
                <Field class="sm:col-span-2" label="Kelas" for="kelas" :error="form.errors.class_id">
                    <select id="kelas" v-model="form.class_id" required :class="input">
                        <option value="" disabled>Pilih kelas</option>
                        <option v-for="c in classes" :key="c.id" :value="c.id">{{ c.nama_kelas }}</option>
                    </select>
                </Field>
                <div class="flex gap-3 sm:col-span-2">
                    <Btn type="submit" :disabled="form.processing">{{ form.processing ? 'Menyimpan...' : 'Simpan' }}</Btn>
                    <Btn variant="secondary" :href="route('master.siswa.index')">Batal</Btn>
                </div>
            </form>
        </PageCard>
    </AuthenticatedLayout>
</template>
