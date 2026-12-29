<template>
    <div class="-mx-4" :class="{ 'flex flex-wrap': format === 'grid' }">
        <template v-for="post in posts" :key="post.id">
            <Post :post="post" :format="format" :search="search"
                  :class="{'flex-1 min-w-[min(100%,24rem)] w-md max-w-lg': format === 'grid'}">
                <template #actions><slot name="actions" :post="post"/></template>
            </Post>
            <div v-if="format !== 'grid'" class="px-4">
                <hr class="dark:border-gray-700">
            </div>
        </template>
    </div>
</template>

<script setup>
import Post from './Post.vue';

defineProps({ posts: Array, format: String, search: String });
</script>
