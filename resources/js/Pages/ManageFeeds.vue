<script setup>
import OpmlTransfer from '../Parts/OpmlTransfer.vue';
import { computed, onUnmounted, reactive, ref, watch } from 'vue';
import { useForm } from '@inertiajs/vue3';

const props = defineProps({
    feeds: { type: Array, default: () => [] },
});

const endpoint = window.location.pathname;
const search = ref('');
const urlInput = ref(null);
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

const feeds = ref(props.feeds);
const sending = reactive(new Set());
const errors = reactive(new Map());
const statusError = ref('');
let timer;
let poll;

function schedulePoll(delay = 4000) {
    clearTimeout(timer);
    if (feeds.value.some(feed => feed.refresh_state)) {
        timer = setTimeout(checkStatus, delay);
    }
}

async function checkStatus() {
    if (document.hidden) return schedulePoll();
    poll?.abort();
    poll = new AbortController();
    const { signal } = poll;

    try {
        const response = await fetch(endpoint, {
            headers: { Accept: 'application/json' },
            cache: 'no-store',
            signal,
        });
        if (!response.ok) throw new Error();
        const data = await response.json();
        if (signal.aborted) return;
        feeds.value = data.feeds;
        statusError.value = '';
        schedulePoll();
    } catch {
        if (signal.aborted) return;
        statusError.value = 'Refresh status unavailable. Showing the last known status.';
        schedulePoll(30000);
    }
}

watch(() => props.feeds, updated => {
    poll?.abort();
    feeds.value = updated;
    statusError.value = '';
    schedulePoll();
}, { immediate: true });

onUnmounted(() => {
    clearTimeout(timer);
    poll?.abort();
});

async function refreshFeed(url) {
    if (sending.has(url)) return;
    sending.add(url);
    errors.delete(url);
    try {
        const token = document.cookie.split('; ').find(cookie => cookie.startsWith('XSRF-TOKEN='));
        const response = await fetch(endpoint + '/refresh', {
            method: 'POST',
            headers: {
                Accept: 'application/json',
                'Content-Type': 'application/json',
                'X-XSRF-TOKEN': decodeURIComponent(token?.slice('XSRF-TOKEN='.length) ?? ''),
            },
            body: JSON.stringify({ url }),
        });
        if (response.status === 429) {
            errors.set(url, 'Too many requests. Wait a moment before trying again.');
            return;
        }
        if (!response.ok && response.status !== 409) throw new Error();
        const { state } = await response.json();
        poll?.abort();
        feeds.value = feeds.value.map(feed => feed.url === url ? { ...feed, refresh_state: state } : feed);
        if (state) schedulePoll();
        else await checkStatus();
    } catch {
        errors.set(url, 'Could not confirm the refresh. Reload the page to check its status.');
    } finally {
        sending.delete(url);
    }
}

const filteredFeeds = computed(() => {
    const query = search.value.toLowerCase().trim();

    return feeds.value.filter(feed =>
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
    urlInput.value.focus();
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
    <main class="mx-auto max-w-6xl px-4 py-6 text-gray-950 sm:px-8 sm:py-10 dark:text-gray-100">
        <header class="mb-6 flex flex-wrap items-center justify-between gap-x-4 gap-y-1 border-b border-gray-200 pb-5 dark:border-gray-700">
            <div>
                <h1 class="text-2xl font-bold tracking-tight sm:text-3xl">Manage feeds</h1>
                <p class="muted mt-1 text-sm">{{ feeds.length }} subscriptions</p>
            </div>
            <a href="./" class="inline-flex min-h-11 items-center gap-2 text-sm font-semibold text-blue-800 hover:underline dark:text-blue-300">
                <span aria-hidden="true">←</span> Back to reader
            </a>
        </header>

        <OpmlTransfer :endpoint="endpoint + '/opml'" @imported="checkStatus" />

        <div class="grid items-start gap-8 lg:grid-cols-[21rem_minmax(0,1fr)] lg:gap-10">
            <section class="rounded-xl border border-gray-200 bg-gray-50 p-4 sm:p-5 dark:border-gray-700 dark:bg-gray-800">
                <h2 class="mb-4 text-xl font-semibold">{{ form.original_url ? 'Edit feed' : 'Add feed' }}</h2>
                <form @submit.prevent="saveFeed" class="grid grid-cols-1 gap-4 text-sm font-medium sm:grid-cols-2 lg:grid-cols-1">
                    <label class="grid gap-1.5">
                        Feed URL
                        <input ref="urlInput" v-model="form.url" type="url" required maxlength="2048" placeholder="https://example.com/rss">
                    </label>
                    <label class="grid gap-1.5">
                        Display name
                        <input v-model="form.name" required maxlength="200" placeholder="Example News">
                    </label>
                    <label class="grid gap-1.5">
                        Tags
                        <input v-model="tagText" placeholder="News Technology">
                    </label>
                    <label class="grid gap-1.5">
                        Color (optional)
                        <input v-model="form.color" placeholder="#2563eb" maxlength="7">
                    </label>
                    <label class="col-span-full flex items-center gap-2">
                        <input v-model="form.hidden" type="checkbox" class="size-4 shrink-0 accent-blue-700">
                        Hide from the main timeline
                    </label>
                    <p v-for="(error, key) in form.errors" :key="key" role="alert" class="danger col-span-full">{{ error }}</p>
                    <div class="col-span-full flex gap-3">
                        <button type="submit" :disabled="form.processing || removal.processing"
                                class="flex-1 border-blue-700 bg-blue-700 text-white hover:bg-blue-800 sm:flex-none lg:flex-1">
                            {{ form.processing ? 'Saving…' : 'Save feed' }}
                        </button>
                        <button type="button" @click="resetForm" :disabled="form.processing" class="secondary">Clear</button>
                    </div>
                </form>
            </section>

            <section class="min-w-0">
                <div class="flex flex-col gap-3 pb-4 sm:flex-row sm:items-center sm:justify-between">
                    <h2 class="text-xl font-semibold">Subscriptions</h2>
                    <input v-model="search" type="search" aria-label="Search feeds" placeholder="Search feeds…" class="sm:max-w-60">
                </div>
                <p v-if="statusError" role="alert" class="danger mb-3">{{ statusError }}</p>
                <p v-for="(error, key) in removal.errors" :key="key" role="alert" class="danger mb-3">{{ error }}</p>
                <p v-if="filteredFeeds.length === 0" role="status" class="muted py-6">No matching feeds.</p>

                <article v-for="feed in filteredFeeds" :key="feed.url"
                         class="grid grid-cols-1 items-start gap-x-5 gap-y-4 border-t border-gray-200 py-5 text-sm wrap-anywhere sm:grid-cols-[minmax(0,1fr)_auto] dark:border-gray-700">
                    <div class="space-y-2">
                        <div class="flex flex-wrap items-center gap-2">
                            <span v-if="feed.color" aria-hidden="true" class="size-3 rounded-full ring-1 ring-gray-500"
                                  :style="{ backgroundColor: feed.color }"></span>
                            <h3 class="text-base font-semibold">{{ feed.name }}</h3>
                            <span v-if="feed.hidden" class="muted text-xs font-medium">Hidden</span>
                        </div>
                        <p class="muted">{{ feed.url }}</p>
                        <div v-if="feed.tags.length" class="flex flex-wrap gap-2">
                            <span v-for="tag in feed.tags" :key="tag" class="rounded bg-gray-100 px-2 py-1 text-xs font-medium dark:bg-gray-800">
                                {{ tag }}
                            </span>
                        </div>
                        <p role="status" class="font-semibold text-blue-800 empty:hidden dark:text-blue-300">
                            <template v-if="sending.has(feed.url)">Requesting refresh…</template>
                            <template v-else-if="feed.refresh_state === 'queued'">Queued</template>
                            <template v-else-if="feed.refresh_state === 'processing'">Processing…</template>
                        </p>
                        <p v-if="errors.has(feed.url)" role="alert" class="danger">{{ errors.get(feed.url) }}</p>
                        <p v-if="feed.last_fetch_status === 'success'" class="font-semibold text-emerald-800 dark:text-emerald-300">
                            Latest fetch succeeded
                        </p>
                        <p v-if="feed.last_fetch_status === 'failed'" class="font-semibold text-amber-900 dark:text-amber-300">
                            {{ feed.last_fetch_error }}
                        </p>
                        <div class="muted space-y-1">
                            <p>Last successful fetch: <span class="inline-block">{{ lastFetched(feed.last_fetched_at) }}</span></p>
                            <template v-if="feed.last_fetch_status === 'failed'">
                                <p>Consecutive failures {{ feed.consecutive_failures }}</p>
                                <p v-if="feed.next_retry_at">Retry eligible <span class="inline-block">{{ lastFetched(feed.next_retry_at) }}</span></p>
                            </template>
                        </div>
                    </div>
                    <div role="group" :aria-label="feed.name" class="grid grid-cols-2 gap-2">
                        <button @click="refreshFeed(feed.url)"
                                :disabled="!!feed.refresh_state || sending.has(feed.url) || form.processing || removal.processing"
                                class="col-span-full border-blue-700 bg-blue-700 text-white enabled:hover:bg-blue-800 disabled:border-gray-600 disabled:bg-gray-600">
                            {{ feed.last_fetch_status === 'failed' ? 'Retry' : 'Refresh' }}
                        </button>
                        <button @click="editFeed(feed)" :disabled="form.processing || removal.processing" class="secondary">Edit</button>
                        <button @click="removeFeed(feed)" :disabled="form.processing || removal.processing" class="secondary danger">Remove</button>
                    </div>
                </article>
            </section>
        </div>
    </main>
</template>

<style scoped>
@reference "tailwindcss";

.muted {
    @apply text-gray-600 dark:text-gray-300;
}

.danger {
    @apply text-red-800 dark:text-red-300;
}

input:not([type="checkbox"]) {
    @apply min-h-11 w-full min-w-0 rounded-lg border border-gray-500 bg-white px-3 py-2 text-base font-normal placeholder:text-gray-600 dark:border-gray-400 dark:bg-gray-900 dark:placeholder:text-gray-300;
}

button {
    @apply min-h-11 cursor-pointer rounded-lg border px-4 py-2 text-sm font-semibold disabled:cursor-wait;
}

.secondary {
    @apply border-gray-500 hover:bg-gray-100 dark:border-gray-400 dark:hover:bg-gray-700;
}

:focus-visible {
    @apply outline-2 outline-offset-2 outline-blue-700 dark:outline-blue-300;
}
</style>
