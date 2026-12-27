<template>
    <dialog ref="dialog" aria-labelledby="editor-title"
            class="m-auto w-[min(28rem,94vw)] max-h-[90dvh] rounded-xl bg-white text-gray-900 shadow-xl backdrop:bg-black/50 dark:bg-gray-800 dark:text-gray-100">
        <form @submit.prevent="save" class="grid gap-4 p-5 min-w-0">
            <div class="flex items-center justify-between gap-2">
                <h3 id="editor-title" class="text-lg font-bold">{{ editing ? (draft.id ? 'Edit folder' : 'New folder') : 'Reader settings' }}</h3>
                <button type="button" class="min-h-10" @click="dialog.close()">Cancel</button>
            </div>
            <template v-if="editing">
                <label>Folder name<input v-model.trim="draft.name" required maxlength="80" autofocus></label>
                <div v-if="draft.id && navigation.folders.length > 1" class="flex gap-4">
                    <button type="button" class="edit" :disabled="index === 0" @click="move('up')">Move up</button>
                    <button type="button" class="edit" :disabled="index === navigation.folders.length-1" @click="move('down')">Move down</button>
                </div>
                <label>Folder layout<select v-model="draft.layout">
                    <option :value="null">Use global layout</option>
                    <option v-for="layout in layouts" :key="layout" :value="layout">{{ title(layout) }}</option>
                </select></label>
                <fieldset class="min-w-0">
                    <legend class="font-semibold mb-1">Include feeds</legend>
                    <input v-model="filter" type="search" aria-label="Filter subscriptions" placeholder="Filter subscriptions">
                    <div class="max-h-48 overflow-auto py-1">
                        <label v-for="feed in matches" :key="feed.id" class="flex gap-3 items-center min-h-10 px-1">
                            <input type="checkbox" v-model="draft.feeds" :value="feed.id">{{ feed.name }}
                        </label>
                    </div>
                </fieldset>
                <button v-if="draft.id" type="button" class="min-h-10 text-red-800 dark:text-red-300" @click="remove">Delete folder</button>
            </template>
            <template v-else>
                <label v-for="(items, key) in options" :key="key">{{ names[key] }}
                    <select v-model="draft[key]">
                        <option v-for="item in items" :key="item" :value="item">{{ title(item) }}</option>
                    </select>
                </label>
                <label v-if="$page.props.feed">This feed’s layout
                    <select v-model="draft.override">
                        <option :value="null">Use global layout</option>
                        <option v-for="item in layouts" :key="item" :value="item">{{ title(item) }}</option>
                    </select>
                </label>
                <label>Time zone (IANA)
                    <input required v-model.trim="draft.timezone" list="zones" placeholder="America/Toronto">
                    <datalist id="zones"><option v-for="zone in zones" :key="zone">{{ zone }}</option></datalist>
                </label>
                <label class="flex items-center gap-2"><input type="checkbox" v-model="draft.thumbnails"> Show thumbnails</label>
                <label class="flex items-center gap-2"><input type="checkbox" v-model="draft.sidebar"> Show desktop sidebar</label>
                <label class="flex items-center gap-2"><input type="checkbox" v-model="draft.markOnOpen"> Mark as read when the panel opens</label>
                <label class="flex items-center gap-2"><input type="checkbox" v-model="draft.shortcuts"> Enable reading shortcuts</label>
            </template>
            <p v-if="error" role="alert">{{ error }}</p>
            <button :disabled="busy" class="bg-teal-800 text-white font-medium rounded-md min-h-11">{{ editing ? 'Save folder' : 'Save settings' }}</button>
        </form>
    </dialog>
</template>

<script setup>
import { computed, inject, nextTick, ref } from 'vue';
import { browserLayout } from './readerLinks';
import { usePage } from '@inertiajs/vue3';

const props = defineProps({navigation: Object});
const page = usePage();
const { organize, notice } = inject('libraryActions');
const dialog = ref();
const filter = ref('');
const draft = ref({});
const editing = ref(false);
const error = ref('');
const busy = ref(false);
const index = computed(() => props.navigation.folders.findIndex(f => f.id === draft.value.id));
const matches = computed(() => props.navigation.catalog.filter(f => f.name.toLowerCase().includes(filter.value.toLowerCase())));
const layouts = ['card', 'grid', 'list', 'compact'];
const names = {layout: 'Global layout', theme: 'Theme', size: 'Text size', density: 'Display density', order: 'Article order', readingWidth: 'Reading width', readingFont: 'Reading font'};
const options = {layout: layouts, theme: ['system','light','dark'], size: ['small','normal','large'],
    density: ['comfortable','dense'], order: ['newest','oldest'], readingWidth: ['narrow','standard','wide'], readingFont: ['sans','serif']};
const zones = ['UTC', ...(Intl.supportedValuesOf?.('timeZone') || [])];
const title = value => value[0].toUpperCase() + value.slice(1);

async function show(isFolder, data) {
    filter.value = error.value = '';
    editing.value = isFolder;
    draft.value = data;
    await nextTick();
    dialog.value.showModal();
}

function settings() {
    const {layouts, ...prefs} = props.navigation.preferences;
    const feed = Number(page.props.feed);
    if (feed) Object.assign(prefs, {feed, override: layouts?.[feed] || null});
    show(false, {layout: browserLayout(), ...prefs});
}

function folder(item) {
    show(true, {id: item?.id, name: item?.name || '', feeds: [...(item?.feeds || [])], layout: item?.layout || null});
}

async function commit(path, data, method) {
    if (busy.value) return;
    busy.value = true;
    const result = await organize(path, data, method);
    busy.value = false;
    if (result) dialog.value.close();
    else error.value = notice.value;
}

function save() {
    const {id, ...data} = draft.value;
    if (!editing.value) return commit('preferences', data);
    return id ? commit('folders/' + id, data) : commit('folders', data, 'POST');
}

function move(direction) {
    const {id, ...fields} = draft.value;
    commit('folders/' + id, {...fields, move: direction});
}

function remove() {
    if (window.confirm('Delete this folder? Your feeds and articles will stay in the library.')) {
        commit('folders/' + draft.value.id, {}, 'DELETE');
    }
}
defineExpose({settings, folder});
</script>

<style scoped>
form { grid-template-columns: minmax(0,1fr); }
button:disabled { opacity: .5; }
input[type=checkbox] { width: 1.1rem; height: 1.1rem; accent-color: teal; }
</style>
