<template>
    <div class="library w-full shrink-0 text-sm mb-5 wrap-anywhere">
        <nav aria-label="Personal library">
            <h2 class="flex justify-between px-2"><span>Library</span><span aria-hidden="true">Unread count</span></h2>
            <Link v-for="(label, key) in views" :key="key" :href="path"
                  :data="{ ...query, ...(key !== 'all' && {view: key}) }"
                  :aria-current="library.view === key ? 'page' : undefined">
                <span>{{ label }}</span><UnreadCount :count="navigation.counts[key]"/>
            </Link>
        </nav>
        <section aria-label="Reader settings">
            <h2>Settings</h2>
            <button class="edit" @click="editor.settings()">Appearance &amp; timezone</button>
        </section>
        <nav aria-label="Folders">
            <div class="flex justify-between items-center mt-3">
                <h2 class="mt-0!">Folders</h2>
                <button class="edit" @click="editor.folder()">+ New folder</button>
            </div>
            <div v-for="folder in navigation.folders" :key="folder.id">
                <div class="flex items-center">
                    <button class="square" :aria-label="(folder.collapsed ? 'Expand ' : 'Collapse ') + folder.name"
                            :aria-expanded="!folder.collapsed" @click="change(folder, {collapsed: !folder.collapsed})">
                        {{ folder.collapsed ? '▸' : '▾' }}
                    </button>
                    <Link :href="'reader/folder/' + folder.id" :data="query" class="flex-1 min-w-0"
                          :aria-current="Number($page.props.folder) === folder.id ? 'location' : undefined">
                        <span>{{ folder.name }}</span><UnreadCount :count="folder.count"/>
                    </Link>
                    <button class="square" :aria-label="'Edit ' + folder.name" @click="editor.folder(folder)">•••</button>
                </div>
                <div v-if="!folder.collapsed" class="ml-4 border-l pl-1 dark:border-gray-600">
                    <Link v-for="id in folder.feeds" :key="id" :href="'reader/f/' + id" :data="query">
                        <span>{{ byId.get(id).name }}</span><UnreadCount :count="byId.get(id).count"/>
                    </Link>
                </div>
            </div>
            <Link href="reader/folder/unfiled" :data="query" :aria-current="$page.props.folder === 'unfiled' ? 'location' : undefined">
                <span>Unfiled</span><UnreadCount :count="navigation.unfiled"/>
            </Link>
        </nav>
        <nav aria-label="Feeds">
            <h2>Feeds</h2>
            <input v-if="navigation.catalog.length > 10" v-model="filter" type="search" aria-label="Find a feed" placeholder="Find a feed">
            <div class="max-h-60 overflow-auto p-1">
                <Link v-for="feed in matches" :key="feed.id" :href="'reader/f/' + feed.id" :data="query"
                      :aria-current="Number($page.props.feed) === feed.id ? 'location' : undefined">
                    <span>{{ feed.name }}<small v-if="feed.hidden"> · Hidden</small></span><UnreadCount :count="feed.count"/>
                </Link>
            </div>
        </nav>
        <ReaderEditor ref="editor" :navigation="navigation"/>
    </div>
</template>

<script setup>
import { computed, h, inject, ref } from 'vue';
import { views } from './useLibrary';
import ReaderEditor from './ReaderEditor.vue';

const props = defineProps({ navigation: Object, library: Object, path: String, search: String });
const { organize } = inject('libraryActions');
const editor = ref();
const filter = ref('');
const query = computed(() => props.search ? {query: props.search} : {});
const byId = computed(() => new Map(props.navigation.catalog.map(feed => [feed.id, feed])));
const matches = computed(() => props.navigation.catalog.filter(f => f.name.toLowerCase().includes(filter.value.toLowerCase())));
const change = (folder, data) => organize('folders/' + folder.id, data);
const UnreadCount = ({count}) => h('span', {class: 'tabular-nums text-xs font-semibold'}, [
    String(count), h('span', {class: 'sr-only'}, ' unread'),
]);
</script>

<style>
@reference "../../css/app.css";
.library h2 { @apply mt-5 mb-1 text-xs uppercase tracking-wider font-semibold text-gray-600 dark:text-gray-300; }
.library nav a { @apply flex justify-between items-center gap-2 rounded-lg min-h-10 px-2 hover:bg-gray-200 dark:hover:bg-gray-700; }
.library nav a[aria-current] { @apply bg-teal-800 text-white dark:bg-teal-300 dark:text-gray-950; }
.library .edit { @apply text-teal-800 dark:text-teal-200 font-medium min-h-10; }
.library .square { @apply w-9 h-10 shrink-0 rounded-lg hover:bg-gray-200 dark:hover:bg-gray-700; }
.library :is(select,input:not([type=checkbox])) { @apply block w-full min-w-0 border border-gray-400 bg-white dark:bg-gray-900 rounded-md px-2 min-h-10; }
</style>
