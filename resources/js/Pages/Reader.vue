<template>
    <Posts v-bind="$attrs" :reader="reader" :navigation="navigation">
        <template #navigation>
            <LibraryNav :navigation="navigation" :path="path" :library="$attrs.library" :search="$attrs.search"/>
        </template>
        <template #toolbar>
            <div class="flex flex-wrap items-center justify-between gap-1 text-sm text-gray-700 dark:text-gray-300">
                <span v-if="$attrs.library.view === 'today'">Published today · {{ navigation.preferences.timezone }}</span>
                <Link v-if="$attrs.search || $attrs.feed || $attrs.tag || $attrs.folder" href="reader" :data="{view: $attrs.library.view}"
                      class="inline-flex min-h-11 items-center underline underline-offset-4">Clear filters</Link>
                <button v-if="$attrs.library.selection" type="button" :disabled="pending.size > 0"
                        class="min-h-11 font-medium text-teal-800 underline underline-offset-4 dark:text-teal-300"
                        @click="markAll">Mark All as Read</button>
                <span v-else-if="!$attrs.posts.length" class="my-6">No matching articles.</span>
            </div>
            <p role="status" class="pointer-events-none fixed bottom-4 left-1/2 z-30 w-max max-w-[90vw] -translate-x-1/2 rounded-lg bg-teal-900 px-4 py-2 text-center text-sm text-white shadow-md empty:hidden dark:bg-teal-200 dark:text-teal-950">{{ notice }}</p>
        </template>
        <template #actions="{post}"><ArticleActions :post="post"/></template>
    </Posts>
</template>

<script setup>
import { onMounted, onUnmounted, provide, watchEffect } from 'vue';
import Posts from './Posts.vue';
import ArticleActions from '../Parts/ArticleActions.vue';
import LibraryNav from '../Parts/LibraryNav.vue';
import { useLibrary } from '../Parts/useLibrary';

const path = window.location.pathname;
const actions = useLibrary();
provide('libraryActions', actions);
const { pending, notice, markAll } = actions;

defineOptions({ inheritAttrs: false });
const props = defineProps({ navigation: Object, reader: { type: Object, required: true } });

watchEffect(() => {
    document.documentElement.dataset.theme = props.navigation.preferences.theme;
});

function restore(event) {
    if (event.persisted) window.location.reload();
}

function signedOut(event) {
    if (event.key === 'rssplus-signout') window.location.replace(new URL('reader/login', document.baseURI));
}

onMounted(() => {
    window.addEventListener('pageshow', restore);
    window.addEventListener('storage', signedOut);
});
onUnmounted(() => {
    delete document.documentElement.dataset.theme;
    window.removeEventListener('pageshow', restore);
    window.removeEventListener('storage', signedOut);
});
</script>
