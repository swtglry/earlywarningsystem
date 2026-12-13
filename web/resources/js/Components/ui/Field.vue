<script setup>
defineProps({
    label: String,
    for: { type: String, default: null },
    error: { type: String, default: null },
    hint: { type: String, default: null },
});
</script>

<template>
    <div>
        <label :for="$props.for" class="block text-sm font-medium text-gray-700">{{ label }}</label>
        <div class="mt-1"><slot /></div>
        <p v-if="hint && !error" class="mt-1 text-sm text-gray-500">{{ hint }}</p>
        <p v-if="error" class="mt-1 text-sm text-red-600" role="alert">{{ error }}</p>
    </div>
</template>
