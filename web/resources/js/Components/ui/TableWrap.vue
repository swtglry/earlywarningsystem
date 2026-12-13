<template>
    <div class="overflow-x-auto rounded-lg border border-gray-200">
        <table
            class="min-w-full divide-y divide-gray-200 text-sm [&_tbody]:divide-y [&_tbody]:divide-gray-100 [&_td]:px-4 [&_td]:py-2.5 [&_th]:px-4 [&_th]:py-2.5 [&_th]:text-left [&_th]:text-xs [&_th]:font-semibold [&_th]:uppercase [&_th]:tracking-wide [&_th]:text-gray-500 [&_thead]:bg-gray-50"
        >
            <slot />
        </table>
    </div>
</template>
