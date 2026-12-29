import { computed } from 'vue';
import { usePage } from '@inertiajs/vue3';

// Bind private navigation to the configured feed IDs. Public bookmarks retain
// the legacy double-encoded URL format.
export function readerLinks() {
    const page = usePage();
    const ids = computed(() => {
        const { reader, feeds } = page.props;
        return reader && new Map(feeds.map((feed, index) => [feed.url, reader.feedIds[index]]));
    });
    return {
        params: search => {
            const view = page.props.library?.view;
            return { ...(view && view !== 'all' && {view}), ...(search && {query: search}) };
        },
        feed: url => ids.value ? `reader/f/${ids.value.get(url)}` : `f/${encodeURIComponent(encodeURIComponent(url))}`,
        status: url => ids.value ? `reader/feed/${ids.value.get(url)}` : `feed?url=${encodeURIComponent(url)}`,
        tag: tag => `${ids.value ? 'reader/' : ''}t/${encodeURIComponent(tag.slice(1))}`,
    };
}

export function browserLayout(personal = true) {
    try {
        const value = (personal && window.sessionStorage.getItem('rssplus-reader-format')) ||
            window.localStorage.getItem('post-format');
        if (['card', 'grid', 'list', 'compact'].includes(value)) return value;
    } catch {
        // Reading remains available with browser storage disabled.
    }
    return 'card';
}
