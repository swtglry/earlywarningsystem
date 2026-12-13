<script setup>
import { Link } from '@inertiajs/vue3';

defineProps({ links: { type: Array, default: () => [] } });

function labelOf(link) {
    return link.label.replace('&laquo; Previous', '« Sebelumnya').replace('Next &raquo;', 'Berikutnya »');
}
</script>

<template>
    <nav v-if="links.length > 3" class="flex flex-wrap items-center gap-1" aria-label="Halaman">
        <template v-for="(link, i) in links" :key="i">
            <Link
                v-if="link.url"
                :href="link.url"
                preserve-scroll
                :aria-current="link.active ? 'page' : undefined"
                :class="link.active ? 'border-indigo-600 bg-indigo-600 text-white' : 'border-gray-200 bg-white text-gray-700 hover:bg-gray-50'"
                class="rounded-md border px-3 py-1.5 text-sm"
                v-html="labelOf(link)"
            />
            <span v-else class="rounded-md border border-gray-100 px-3 py-1.5 text-sm text-gray-300" v-html="labelOf(link)" />
        </template>
    </nav>
</template>
