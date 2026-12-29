<template>
    <div role="group" :aria-label="'Actions for ' + post.title" class="actions">
        <button v-if="!post.archived" type="button" :disabled="busy"
                :aria-label="post.state.read ? 'Read. Mark as unread' : 'Unread. Mark as read'"
                :title="post.state.read ? 'Mark as unread' : 'Mark as read'"
                :class="{ unread: !post.state.read }" @click="toggle(post, 'read')">
            <svg viewBox="0 0 20 20" aria-hidden="true">
                <path v-if="post.state.read" d="M3 10l5 5L17 5"/>
                <circle v-else cx="10" cy="10" r="4" fill="currentColor"/>
            </svg>
            {{ post.state.read ? 'Read' : 'Unread' }}
        </button>
        <button type="button" :disabled="busy" :aria-pressed="post.state.bookmarked" @click="toggle(post, 'bookmarked')">
            <svg viewBox="0 0 20 20" aria-hidden="true">
                <path d="M4 3h12v14l-6-4-6 4Z" :fill="post.state.bookmarked ? 'currentColor' : 'none'"/>
            </svg>
            Bookmark
        </button>
        <button type="button" :disabled="busy" :aria-pressed="post.state.later" @click="toggle(post, 'later')">
            <svg viewBox="0 0 20 20" aria-hidden="true">
                <circle cx="10" cy="10" r="8"/>
                <path :d="post.state.later ? 'M6 10l3 3 5-6' : 'M10 5v5l3 2'"/>
            </svg>
            Read Later
        </button>
    </div>
</template>

<script setup>
import { computed, inject } from 'vue';
const props = defineProps({ post: { type: Object, required: true } });
const { pending, toggle } = inject('libraryActions');
const busy = computed(() => pending.value.has(props.post.id) || pending.value.has('bulk'));
</script>

<style scoped>
@reference "../../css/app.css";
.actions { @apply mt-1 flex flex-wrap items-center gap-x-1 text-xs text-gray-700 dark:text-gray-300; }
button {
    @apply inline-flex min-h-11 items-center gap-1 rounded-md px-2 max-[370px]:px-1 hover:bg-gray-200 disabled:opacity-60 dark:hover:bg-gray-700;
}
button[aria-pressed=true], .unread { @apply font-semibold text-teal-800 dark:text-teal-300; }
button[aria-pressed=true] { @apply bg-teal-50 dark:bg-teal-950; }
button:focus-visible { @apply outline-2 outline-offset-1 outline-teal-800 dark:outline-teal-300; }
svg { @apply size-4 shrink-0 fill-none stroke-current; stroke-width: 1.7; stroke-linecap: round; stroke-linejoin: round; }
</style>
