<template>
    <dialog ref="panel" aria-label="Article reader" class="reading-panel bg-white text-gray-900 dark:bg-gray-900 dark:text-gray-100"
            @cancel.prevent="close" @keydown="shortcut">
        <template v-if="article">
            <header class="flex items-center flex-wrap gap-1 px-3 py-2 border-b dark:border-gray-700">
                <button aria-label="Previous article" title="Previous article (K)" :disabled="!canMove(-1)" @click="move(-1)">←</button>
                <button aria-label="Next article" title="Next article (J)" :disabled="!canMove(1)" @click="move(1)">→</button>
                <button class="ml-auto" aria-label="Reading appearance" :aria-expanded="options" @click="options = !options">Aa</button>
                <button aria-label="Keyboard shortcuts" @click="help.showModal()">?</button>
                <button v-if="!small" :aria-label="expanded ? 'Dock reader' : 'Expand reader'" @click="resize(!expanded)">
                    {{ expanded ? '↙' : '↗' }}
                </button>
                <button aria-label="Close reader" @click="close">×</button>
            </header>
            <div v-if="options" class="flex flex-wrap gap-3 border-b p-4 text-sm dark:border-gray-700">
                <label v-for="(field, key) in fields" :key="key">{{ field.label }}
                    <select class="block bg-white dark:bg-gray-800 rounded border border-gray-400 min-h-10 px-1"
                            :value="settings[key]" @change="change(key, $event.target.value)">
                        <option v-for="value in field.values" :key="value" :value="value">{{ value }}</option>
                    </select>
                </label>
            </div>
            <div ref="scroller" tabindex="0" role="region" aria-label="Article text" class="overflow-auto min-h-0 flex-1">
                <article class="mx-auto px-5 py-6 sm:px-8 wrap-anywhere" :class="[settings.readingWidth, settings.readingFont, settings.size]">
                    <p class="text-sm font-medium text-teal-800 dark:text-teal-200">{{ article.feed.name }}</p>
                    <h2 ref="title" tabindex="-1" class="font-semibold tracking-tight leading-tight my-3">{{ article.title }}</h2>
                    <p class="text-sm text-gray-600 dark:text-gray-300">
                        {{ article.published_at_is_estimated ? 'First seen' : 'Published' }} {{ date }}
                    </p>
                    <ArticleActions v-if="actions && !removed" :post="article"/>
                    <p v-if="actions" role="status" class="text-sm">{{ actions.notice.value }}</p>
                    <p role="status" class="mt-4 mb-2 text-xs uppercase tracking-wider text-gray-600 dark:text-gray-300">{{ label }}</p>
                    <div class="body-text whitespace-pre-line leading-relaxed">{{ body?.text || article.description || 'No excerpt available.' }}</div>
                    <p v-if="body?.truncated" class="mt-4 text-sm">The stored text ends here.</p>
                    <a v-if="publisher" :href="publisher" target="_blank" rel="noopener noreferrer" referrerpolicy="no-referrer"
                       class="inline-block my-6 py-2 text-base underline underline-offset-4 text-teal-800 dark:text-teal-200">Open original at publisher ↗</a>
                    <p v-if="error" role="alert" class="text-sm">{{ error }}</p>
                </article>
            </div>
            <dialog ref="help" aria-labelledby="keys-title" class="m-auto p-6 rounded-xl w-[min(24rem,92vw)] bg-white text-gray-900 dark:bg-gray-800 dark:text-white backdrop:bg-black/50">
                <h2 id="keys-title" class="font-bold text-lg">Keyboard shortcuts</h2>
                <p class="my-3 text-sm">Use while the reader has focus. Letter keys pause in text fields and menus.</p>
                <dl class="grid grid-cols-[auto_1fr] gap-2 mb-4">
                    <template v-for="(name, key) in shortcuts" :key="key">
                        <dt class="font-mono font-bold">{{ key }}</dt><dd>{{ name }}</dd>
                    </template>
                </dl>
                <label class="flex gap-2 text-sm"><input type="checkbox" :checked="settings.shortcuts"
                    @change="change('shortcuts', $event.target.checked)">Enable letter shortcuts</label>
                <button class="mt-4" @click="help.close()">Done</button>
            </dialog>
        </template>
    </dialog>
</template>

<script setup>
import { computed, inject, nextTick, onUnmounted, ref, watch } from 'vue';
import { usePage } from '@inertiajs/vue3';
import { publisherLink } from '../util';
import ArticleActions from './ArticleActions.vue';

const props = defineProps({posts: Array, preferences: Object});
const emit = defineEmits(['restore']);
const actions = inject('libraryActions', null);
const page = usePage();
const panel = ref(), title = ref(), scroller = ref(), help = ref();
const article = ref(), body = ref(), error = ref('');
const loading = ref(false), paging = ref(false), expanded = ref(false), options = ref(false);
const media = matchMedia('(max-width: 1099px)');
const small = ref(media.matches);
const local = ref({size: 'normal', readingWidth: 'standard', readingFont: 'sans', shortcuts: true});
const settings = computed(() => props.preferences || local.value);
const fields = {
    size: {label: 'Text size', values: ['small', 'normal', 'large']},
    readingWidth: {label: 'Reading width', values: ['narrow', 'standard', 'wide']},
    readingFont: {label: 'Reading font', values: ['sans', 'serif']},
};
const shortcuts = {J: 'Next article', K: 'Previous article',
    ...(actions && {R: 'Read or unread', B: 'Bookmark', L: 'Read Later'}), '?': 'Shortcut help', Esc: 'Close'};
const removed = computed(() => article.value?.savedCopy && !article.value.state.saveId);
const date = computed(() => new Date(article.value.published_at * 1000).toLocaleDateString(undefined,
    {dateStyle: 'long', timeZone: settings.value.timezone}));
const publisher = computed(() => publisherLink(article.value.url));
const label = computed(() => {
    if (loading.value || paging.value) return 'Loading article…';
    if (body.value?.source === 'snapshot') return 'Saved excerpt';
    if (!body.value || body.value.source === 'excerpt') return 'Excerpt';
    return article.value.savedCopy ? 'Current feed text · not part of the saved copy' : 'From the feed';
});

const group = ref([]);
const index = ref(0);
const edges = ref({});
let opener, generation = 0, pageRequest, bodyRequest, scrollTop, anchor;
function change(key, value) {
    if (actions) actions.organize('preferences', {[key]: value});
    else local.value[key] = value;
}

// Freeze navigation order while reading, even if marking an article
// removes it from the current Unread page.
watch(() => props.posts, posts => {
    if (!article.value || !actions) return;
    const updates = new Map(posts.map(post => [post.id, post]));
    for (const post of group.value) {
        const latest = updates.get(post.id);
        if (latest) Object.assign(post, latest);
    }
});

function resize(full) {
    expanded.value = full;
    const top = scroller.value?.scrollTop;
    panel.value.close();
    if (small.value || full) panel.value.showModal();
    else panel.value.show();
    title.value.focus({preventScroll: true});
    scroller.value.scrollTop = top || 0;
}

function mediaChanged() {
    small.value = media.matches;
    if (article.value) resize(expanded.value);
}
media.addEventListener('change', mediaChanged);
onUnmounted(() => {
    ++generation;
    pageRequest?.abort();
    bodyRequest?.abort();
    media.removeEventListener('change', mediaChanged);
});

function open(post, trigger) {
    opener = trigger;
    anchor = trigger.closest('[scroll-region]');
    scrollTop = anchor?.scrollTop;
    group.value = [...props.posts];
    edges.value = {previous: page.props.previous, next: page.props.next, page: page.props.page};
    show(group.value.indexOf(post));
}

async function show(position) {
    bodyRequest?.abort();
    const current = ++generation;
    index.value = position;
    const post = article.value = group.value[position];
    body.value = null;
    error.value = '';
    loading.value = !!actions;
    await nextTick();
    if (current !== generation) return;
    if (!panel.value.open) resize(false);
    scroller.value.scrollTop = 0;
    title.value.focus({preventScroll: true});
    if (!actions) return;
    try {
        bodyRequest = new AbortController();
        const path = 'article/' + (post.savedCopy ? 'saves/' : 'posts/') + post.id;
        const result = await actions.request(path, 'GET', undefined, bodyRequest.signal);
        if (current !== generation) return;
        body.value = result;
        loading.value = false;
        await nextTick();
        if (current === generation && settings.value.markOnOpen && !post.archived &&
            !post.state.read && result.text && !removed.value) {
            actions.toggle(post, 'read');
        }
    } catch {
        if (current === generation) {
            loading.value = false;
            error.value = 'Feed text unavailable. Showing the excerpt.';
        }
    }
}

function canMove(step) {
    return !paging.value && !!(group.value[index.value + step] || edges.value[step > 0 ? 'next' : 'previous']);
}

async function move(step) {
    if (!canMove(step)) return;
    if (group.value[index.value + step]) return show(index.value + step);
    // Load one adjacent page without changing timeline history or scroll.
    const url = new URL(location.href);
    url.searchParams.set('cursor', edges.value[step > 0 ? 'next' : 'previous']);
    url.searchParams.set('page', edges.value.page + step);
    paging.value = true;
    const current = generation;
    pageRequest = new AbortController();
    try {
        const response = await fetch(url, {signal: pageRequest.signal, redirect: 'error', cache: 'no-store',
            headers: {'X-Inertia': 'true', 'X-Inertia-Partial-Component': page.component,
                'X-Inertia-Partial-Data': 'posts,page,next,previous'}});
        const {props: data} = await response.json();
        if (current !== generation) return;
        if (!data.posts.length) throw new Error();
        group.value = data.posts;
        edges.value = {previous: data.previous, next: data.next, page: data.page};
        show(step > 0 ? 0 : data.posts.length - 1);
    } catch {
        if (current === generation) error.value = 'Could not load another page. Return to the list and refresh.';
    } finally {
        paging.value = false;
    }
}

function close() {
    ++generation;
    pageRequest?.abort();
    bodyRequest?.abort();
    panel.value.close();
    article.value = null;
    options.value = false;
    nextTick(() => {
        if (anchor) anchor.scrollTop = scrollTop;
        if (opener?.isConnected) opener.focus({preventScroll: true});
        else emit('restore');
    });
}

function shortcut(event) {
    if (event.defaultPrevented || event.isComposing || event.altKey || event.metaKey || event.ctrlKey ||
        event.repeat || help.value?.open || event.target.closest('input,textarea,select,[contenteditable],[role=textbox]')) return;
    const key = event.key.toLowerCase();
    if (key === 'escape') {
        event.preventDefault();
        close();
        return;
    }
    if (!settings.value.shortcuts) return;
    if (key === '?') help.value.showModal();
    else if (!event.shiftKey && (key === 'j' || key === 'k')) move(key === 'j' ? 1 : -1);
    else if (!event.shiftKey && actions && !removed.value && ['r','b','l'].includes(key)) {
        if (key === 'r' && article.value.archived) return;
        actions.toggle(article.value, {r: 'read', b: 'bookmarked', l: 'later'}[key]);
    } else return;
    event.preventDefault();
}
defineExpose({open});
</script>

<style scoped>
@reference "../../css/app.css";
.reading-panel[open] {
    @apply flex flex-col min-w-0 h-full max-h-none max-w-none border-l dark:border-gray-700;
    position: static;
    width: 43%;
    flex: none;
    margin: 0;
}
.reading-panel:modal {
    position: fixed;
    inset: 0;
    width: 100%;
    height: 100dvh;
}
:global(html:has(.reading-panel:modal)) { overflow: hidden; }
header button, dialog > button {
    @apply min-h-11 min-w-11 rounded-lg text-xl font-medium text-teal-800 dark:text-teal-200 hover:bg-gray-100 dark:hover:bg-gray-800 disabled:opacity-40;
}
.reading-panel :focus-visible { @apply outline-2 outline-offset-[-2px] outline-teal-700 dark:outline-teal-300; }
article { max-width: 70ch; }
article.narrow { max-width: 54ch; }
article.wide { max-width: 86ch; }
article.serif { font-family: Georgia, serif; }
article h2 { font-size: 1.7rem; }
.body-text { font-size: 1.125rem; line-height: 1.7; }
.small .body-text { font-size: 1rem; }
.large .body-text { font-size: 1.35rem; }
</style>
