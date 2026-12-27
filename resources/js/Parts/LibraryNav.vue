<template>
    <nav aria-label="Personal library" class="mb-3 grid grid-cols-3 shrink-0 gap-1 md:w-full md:max-w-xs md:grid-cols-1">
        <Link v-for="(label, key) in views" :key="key" :href="path"
              :data="{ ...(key !== 'all' && {view: key}), ...(search && {query: search}) }"
              :aria-current="library.view === key ? 'page' : undefined"
              class="flex min-h-11 items-center justify-center rounded-lg px-1 text-center text-xs font-medium sm:text-sm md:justify-start md:px-3 md:text-left"
              :class="library.view === key
                ? 'bg-teal-800 text-white dark:bg-teal-300 dark:text-gray-950'
                : 'text-gray-700 hover:bg-gray-200 dark:text-gray-200 dark:hover:bg-gray-700'">
            {{ label }}
        </Link>
    </nav>
</template>

<script setup>
import { views } from './useLibrary';
defineProps({ library: Object, path: String, search: String });
</script>
