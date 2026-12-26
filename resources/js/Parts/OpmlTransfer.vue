<script setup>
import { computed, ref } from 'vue';

const props = defineProps({ endpoint: { type: String, required: true } });
const emit = defineEmits(['imported']);
const open = ref(false);
const file = ref(null);
const rows = ref([]);
const selected = ref([]);
const token = ref('');
const busy = ref(false);
const done = ref(false);
const error = ref('');
const labels = { existing: 'Already subscribed', duplicate: 'Duplicate in file', invalid: 'Invalid',
    imported: 'Imported', skipped: 'Skipped' };
const ready = computed(() => rows.value.filter(row => row.status === 'ready').map(row => row.id));
const summary = computed(() => {
    const invalid = rows.value.filter(row => row.status === 'invalid').length;
    const count = done.value ? rows.value.filter(row => row.status === 'imported').length : selected.value.length;
    return count + (done.value ? ' imported' : ' selected') + ' · ' +
        (rows.value.length - invalid - count) + ' skipped · ' + invalid + ' invalid';
});

function reset() {
    file.value = null;
    rows.value = [];
    selected.value = [];
    token.value = '';
    done.value = false;
    error.value = '';
}

function choose(event) {
    reset();
    file.value = event.target.files[0];
    if (file.value?.size > 1048576) {
        error.value = 'Choose an OPML file up to 1 MiB.';
        file.value = null;
    }
}

async function submit() {
    if (!file.value || busy.value) return;
    busy.value = true;
    error.value = '';
    const save = !!token.value;
    try {
        const data = new FormData();
        data.append('file', file.value);
        if (save) {
            data.append('token', token.value);
            selected.value.forEach(id => data.append('selected[]', id));
        }
        const cookie = document.cookie.split('; ').find(value => value.startsWith('XSRF-TOKEN='));
        const response = await fetch(props.endpoint + (save ? '/import' : '/preview'), {
            method: 'POST', body: data,
            headers: { Accept: 'application/json', 'X-XSRF-TOKEN': decodeURIComponent(cookie?.slice('XSRF-TOKEN='.length) ?? '') },
        });
        if (response.status === 422) {
            error.value = (await response.json()).message;
            return;
        }
        if (!response.ok) throw new Error();
        const result = await response.json();
        rows.value = result.rows;
        token.value = result.token ?? '';
        selected.value = [...ready.value];
        done.value = save;
        if (save) emit('imported');
    } catch {
        error.value = save ? 'Could not confirm the import. Reload to check your subscriptions.'
            : 'Preview unavailable. Check the file and try again.';
    } finally {
        busy.value = false;
    }
}
</script>

<template>
    <section aria-label="Subscription transfer" class="mb-6 text-sm">
        <div class="flex flex-wrap gap-2">
            <button :aria-expanded="open" :aria-controls="open ? 'opml-panel' : undefined" :disabled="busy" @click="reset(); open = !open">
                {{ open ? 'Close import' : 'Import OPML' }}
            </button>
            <a :href="endpoint" download="rss-plus.opml">Export OPML</a>
        </div>
        <form v-if="open" id="opml-panel" class="mt-3 rounded-xl border border-gray-200 bg-gray-50 p-4 dark:border-gray-700 dark:bg-gray-800"
              @submit.prevent="submit">
            <h2 class="text-lg font-semibold">{{ done ? 'Import results' : 'Import subscriptions' }}</h2>
            <template v-if="!done">
                <p class="muted mt-1">OPML 1.0 or 2.0 · Up to 1 MiB and 500 feeds. Folders become tags. Existing feeds stay unchanged.</p>
                <label class="mt-3 block font-semibold">OPML file
                    <input type="file" accept=".xml,.opml" :disabled="busy" @change="choose"
                           class="mt-1 block min-h-11 w-full min-w-0 font-normal file:mr-3 file:min-h-11 file:cursor-pointer file:rounded-lg file:border file:border-gray-500 file:px-3 dark:file:border-gray-400">
                </label>
            </template>
            <p v-if="error" role="alert" class="mt-3 text-red-800 dark:text-red-300">{{ error }}</p>
            <p role="status" class="mt-3 font-semibold">{{ busy ? (token ? 'Importing…' : 'Reading file…') :
                (token || done) ? (rows.length ? summary : 'No subscriptions found.') : '' }}</p>
            <button v-if="ready.length" class="my-2" type="button" :disabled="busy"
                    @click="selected = selected.length === ready.length ? [] : [...ready]">
                {{ selected.length === ready.length ? 'Deselect all' : 'Select all' }}
            </button>
            <ul v-if="rows.length" tabindex="0" aria-label="Subscriptions in file"
                class="mt-2 max-h-80 overflow-auto rounded-lg border border-gray-300 bg-white px-3 dark:border-gray-600 dark:bg-gray-900">
                <li v-for="row in rows" :key="row.id" class="border-b border-gray-200 last:border-0 dark:border-gray-700">
                    <label class="flex items-start gap-3 py-3" :class="{ 'cursor-pointer': row.status === 'ready' }">
                        <input v-if="row.status === 'ready'" type="checkbox" v-model="selected" :value="row.id"
                               :disabled="busy" class="mt-0.5 size-5 shrink-0 accent-blue-700">
                        <span class="min-w-0 flex-1 [overflow-wrap:anywhere]">
                            <strong><template v-if="row.status === 'invalid'">Entry {{ row.id + 1 }} · </template>{{ row.name }}</strong>
                            <span v-if="row.hidden"> · Hidden</span>
                            <span class="muted block">{{ row.url }}</span>
                            <span class="muted">{{ row.tags.join(' ') }}</span>
                            <span v-if="labels[row.status]" class="block font-semibold text-blue-800 dark:text-blue-300">{{ labels[row.status] }}</span>
                        </span>
                    </label>
                </li>
            </ul>
            <button v-if="!done && (!token || ready.length)" type="submit"
                    :disabled="busy || !file || (!!token && !selected.length)"
                    class="mt-3 border-blue-700 bg-blue-700 text-white enabled:hover:bg-blue-800">
                {{ token ? 'Import selected (' + selected.length + ')' : 'Preview import' }}
            </button>
        </form>
    </section>
</template>

<style scoped>
@reference "tailwindcss";
.muted { @apply text-gray-600 dark:text-gray-300; }
button, a { @apply inline-flex min-h-11 cursor-pointer items-center rounded-lg border px-3 py-2 font-semibold disabled:cursor-not-allowed; }
button[type="button"], button:not([type]), a { @apply border-gray-500 hover:bg-gray-100 dark:border-gray-400 dark:hover:bg-gray-700; }
:focus-visible { @apply outline-2 outline-offset-2 outline-blue-700 dark:outline-blue-300; }
</style>
