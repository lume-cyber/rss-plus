<template>
    <div class="flex text-sm text-gray-600 dark:text-gray-400 items-center flex-wrap">
        <span v-if="post.archived" class="text-xs font-bold">{{ post.feed.name }} · Archived copy</span>
        <Link v-else :data="readerLinks.params(search)" :href="readerLinks.feed(post.feed.url)" :style="post.state ? {borderLeftColor: post.feed.color} : {color: post.feed.color}"
              :class="post.state && 'border-l-4 pl-1.5 text-teal-800 dark:text-teal-200'" class="font-bold text-xs block">{{ post.feed.name }}</Link>
        <span v-if="post.savedCopy && !post.archived" class="ml-2 text-xs">Saved copy</span>
        <div class="px-2">&bull;</div>
        <div class="italic" :title="new Date(post.published_at * 1000).toISOString()">{{ post.published_at_is_estimated ? 'First seen' : 'About' }} {{ timestampToRelativeTime(post.published_at) }} ago</div>
        <div class="px-2 hidden md:block">&bull;</div>
        <div class="flex flex-wrap gap-2 basis-full md:basis-auto">
            <Tag v-for="tag in post.feed.tags" :key="tag" :tag="tag" :search="search"/>
        </div>
    </div>
</template>

<script setup>
import { inject } from 'vue';
import Tag from './Tag.vue';
import { timestampToRelativeTime } from '../util';

const readerLinks = inject('readerLinks');
defineProps({ post: Object, search: String });
</script>
