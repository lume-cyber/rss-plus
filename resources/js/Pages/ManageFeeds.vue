<script setup>
import { computed, ref } from 'vue';
import { useForm } from '@inertiajs/vue3';

const props = defineProps({
    feeds: { type: Array, default: () => [] },
});

const endpoint = window.location.pathname;
const search = ref('');
const tagText = ref('');

const form = useForm({
    original_url: null,
    url: '',
    name: '',
    tags: [],
    color: '',
    hidden: false,
});

const removal = useForm({ url: '' });

const filteredFeeds = computed(() => {
    const query = search.value.toLowerCase().trim();

    return props.feeds.filter(feed =>
        [feed.name, feed.url, ...feed.tags]
            .join(' ')
            .toLowerCase()
            .includes(query)
    );
});

function resetForm() {
    form.reset();
    form.clearErrors();
    tagText.value = '';
}

function editFeed(feed) {
    form.clearErrors();
    form.original_url = feed.url;
    form.url = feed.url;
    form.name = feed.name;
    form.color = feed.color || '';
    form.hidden = feed.hidden;
    tagText.value = feed.tags.join(' ');
    window.scrollTo({ top: 0, behavior: 'smooth' });
}

function saveFeed() {
    form.tags = tagText.value
        .split(/[\s,]+/)
        .filter(Boolean)
        .map(tag => tag.startsWith('#') ? tag : '#' + tag);

    form.post(endpoint, {
        preserveScroll: true,
        onSuccess: resetForm,
    });
}

function removeFeed(feed) {
    if (!window.confirm(`Remove "${feed.name}" from your subscriptions?`)) {
        return;
    }

    removal.clearErrors();
    removal.url = feed.url;
    removal.delete(endpoint, {
        preserveScroll: true,
        onSuccess: () => {
            if (form.original_url === feed.url) resetForm();
        },
    });
}

function lastFetched(timestamp) {
    return timestamp
        ? new Date(timestamp * 1000).toLocaleString()
        : 'Never fetched';
}
</script>

<template>
    <main class="max-w-6xl mx-auto px-4 md:px-8 py-8 text-gray-900 dark:text-gray-200">
        <header class="flex items-center justify-between gap-4 mb-8">
            <div>
                <h1 class="text-3xl font-bold">Manage feeds</h1>
                <p class="text-gray-500 mt-1">{{ feeds.length }} subscriptions</p>
            </div>
            <a href="./" class="border rounded-lg px-4 py-2">
                Back to reader
            </a>
        </header>

        <section class="border border-gray-300 dark:border-gray-700 rounded-xl p-5 mb-8">
            <h2 class="text-xl font-semibold mb-4">
                {{ form.original_url ? 'Edit feed' : 'Add feed' }}
            </h2>

            <form @submit.prevent="saveFeed" class="grid gap-4">
                <label class="grid gap-1">
                    Feed URL
                    <input v-model="form.url" type="url" required
                           maxlength="2048" placeholder="https://example.com/rss"
                           class="border rounded-lg p-2 bg-transparent">
                </label>

                <div class="grid md:grid-cols-2 gap-4">
                    <label class="grid gap-1">
                        Display name
                        <input v-model="form.name" required maxlength="200"
                               placeholder="Example News"
                               class="border rounded-lg p-2 bg-transparent">
                    </label>

                    <label class="grid gap-1">
                        Tags
                        <input v-model="tagText" placeholder="News Technology"
                               class="border rounded-lg p-2 bg-transparent">
                    </label>
                </div>

                <label class="grid gap-1">
                    Color (optional)
                    <input v-model="form.color" placeholder="#2563eb"
                           maxlength="7"
                           class="border rounded-lg p-2 bg-transparent">
                </label>

                <label class="flex items-center gap-2">
                    <input v-model="form.hidden" type="checkbox">
                    Hide from the main timeline
                </label>

                <p v-for="(error, key) in form.errors" :key="key"
                   class="text-red-600">{{ error }}</p>

                <div class="flex gap-3">
                    <button type="submit"
                            :disabled="form.processing || removal.processing"
                            class="bg-blue-600 text-white rounded-lg px-5 py-2 disabled:opacity-50">
                        {{ form.processing ? 'Saving…' : 'Save feed' }}
                    </button>

                    <button type="button" @click="resetForm"
                            :disabled="form.processing"
                            class="border rounded-lg px-4 py-2">
                        Clear
                    </button>
                </div>
            </form>
        </section>

        <section>
            <div class="flex flex-wrap justify-between items-center gap-4 mb-4">
                <h2 class="text-xl font-semibold">Subscriptions</h2>
                <input v-model="search" placeholder="Search feeds…"
                       class="border rounded-lg p-2 bg-transparent">
            </div>

            <p v-for="(error, key) in removal.errors" :key="key"
               class="text-red-600 mb-3">{{ error }}</p>

            <p v-if="filteredFeeds.length === 0" class="text-gray-500 py-6">
                No matching feeds.
            </p>

            <article v-for="feed in filteredFeeds" :key="feed.url"
                     class="border-b border-gray-200 dark:border-gray-700 py-4">
                <div class="flex flex-wrap justify-between items-start gap-4">
                    <div class="min-w-0 flex-1">
                        <h3 class="font-semibold" :style="{ color: feed.color }">
                            {{ feed.name }}
                        </h3>

                        <p class="text-sm text-gray-500 break-all">{{ feed.url }}</p>

                        <div class="flex flex-wrap gap-2 my-2">
                            <span v-for="tag in feed.tags" :key="tag"
                                  class="text-xs border rounded-full px-2 py-1">
                                {{ tag }}
                            </span>
                        </div>

                        <p class="text-sm text-gray-500">
                            Last successful fetch: {{ lastFetched(feed.last_fetched_at) }}
                            <span v-if="feed.hidden"> · Hidden</span>
                        </p>
                        <p v-if="feed.last_fetch_status === 'failed'" class="mt-1 text-sm text-amber-700">
                            {{ feed.last_fetch_error }} · Consecutive failures {{ feed.consecutive_failures }}
                            <span v-if="feed.next_retry_at"> · Retry eligible {{ lastFetched(feed.next_retry_at) }}</span>
                        </p>
                        <p v-else-if="feed.last_fetch_status === 'success'" class="text-sm text-green-700">
                            Latest fetch succeeded
                        </p>
                    </div>

                    <div class="flex gap-2">
                        <button @click="editFeed(feed)"
                                :disabled="form.processing || removal.processing"
                                class="border rounded-lg px-3 py-1">
                            Edit
                        </button>

                        <button @click="removeFeed(feed)"
                                :disabled="form.processing || removal.processing"
                                class="border border-red-400 text-red-600 rounded-lg px-3 py-1">
                            Remove
                        </button>
                    </div>
                </div>
            </article>
        </section>
    </main>
</template>
