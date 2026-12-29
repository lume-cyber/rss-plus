<template>
    <nav aria-label="Article pages" class="py-2 flex flex-wrap gap-2">
        <Link v-if="page > 1" :href="path" :data="params(page - 1, previous)"
              class="cursor-pointer text-gray-600 dark:text-gray-400 dark:hover:text-gray-300 font-bold py-2 hover:text-black">
            &laquo; Previous Page
        </Link>
        <Link v-if="next" :href="path" :data="params(page + 1, next)"
              class="ml-auto cursor-pointer text-gray-600 dark:text-gray-400 dark:hover:text-gray-300 font-bold py-2 hover:text-black">
            Next Page &raquo;
        </Link>
    </nav>
</template>

<script setup>
const props = defineProps({ path: String, view: String, search: String, page: Number, previous: String, next: String });

function params(page, cursor) {
    return { page, ...(props.view && props.view !== 'all' && { view: props.view }), ...(props.search && { query: props.search }), ...(cursor && { cursor }) };
}
</script>
