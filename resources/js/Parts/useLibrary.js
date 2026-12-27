import { onMounted, onUnmounted, ref } from 'vue';
import { router, usePage } from '@inertiajs/vue3';

export const views = {
    all: 'All Articles', today: 'Today', unread: 'Unread', recent: 'Recently Read',
    bookmarks: 'Bookmarks', later: 'Read Later',
};

export function useLibrary() {
    const page = usePage();
    const pending = ref(new Set());
    const notice = ref('');
    const lifetime = new AbortController();
    let channel, interval, refresh, dismiss, checking = false;

    function reload() {
        clearTimeout(refresh);
        refresh = setTimeout(() => {
            if (!lifetime.signal.aborted && !pending.value.size) {
                router.reload({ only: ['posts', 'library', 'previous', 'next'] });
            }
        }, 70);
    }

    async function request(path, method = 'GET', data) {
        const response = await fetch(new URL('reader/' + path, document.baseURI), {
            method, signal: lifetime.signal, cache: 'no-store',
            headers: { Accept: 'application/json', 'Content-Type': 'application/json',
                'X-CSRF-TOKEN': page.props.reader.csrf },
            body: data && JSON.stringify(data),
        });
        if ([401, 419].includes(response.status)) {
            window.location.replace(new URL('reader/login', document.baseURI));
        }
        if (response.status === 409) throw new Error('Selection changed or expired. Review the refreshed list and try again.');
        if (!response.ok) throw new Error('Could not save this change. Refresh and try again.');
        return response.json();
    }

    async function sync() {
        if (checking || document.hidden || pending.value.size || !page.props.reader) return;
        checking = true;
        try {
            const { version } = await request('library/version');
            if (version !== page.props.library.version) reload();
        } catch {
            // Retry on focus or the next visible interval.
        } finally {
            checking = false;
        }
    }

    async function apply(key, path, data, message) {
        if (pending.value.has(key) || pending.value.has('bulk')) return;
        pending.value.add(key);
        try {
            const result = await request(path, key === 'bulk' ? 'POST' : 'PATCH', data);
            clearTimeout(dismiss);
            notice.value = message || `Marked ${result.marked} articles as read.`;
            dismiss = setTimeout(() => notice.value = '', 3000);
            channel?.postMessage('changed');
        } catch (error) {
            clearTimeout(dismiss);
            notice.value = error.message;
            dismiss = setTimeout(() => notice.value = '', 8000);
        } finally {
            pending.value.delete(key);
            reload();
        }
    }

    function toggle(post, flag) {
        const value = !post.state[flag];
        const lastSave = !value && ((flag === 'bookmarked' && !post.state.later) ||
            (flag === 'later' && !post.state.bookmarked));
        if (lastSave && post.archived && !window.confirm('Remove the last saved copy? This article is no longer in your feeds.')) return;
        const path = post.savedCopy ? 'saves/' + post.id : `posts/${post.id}/state`;
        const messages = {
            read: value ? 'Marked as read.' : 'Marked as unread.',
            bookmarked: value ? 'Bookmark added.' : 'Bookmark removed.',
            later: value ? 'Added to Read Later.' : 'Removed from Read Later.',
        };
        apply(post.id, path, { [flag]: value }, messages[flag]);
    }

    function markAll() {
        const { library, feed, feeds, tag, search } = page.props;
        const label = [views[library.view], feed && feeds[0]?.name, tag && '#' + tag,
            search && `“${search}”`].filter(Boolean).join(' · ');
        if (window.confirm(`Mark all matching articles as read across every page of ${label}? New imports, future dates and archived copies are excluded.`)) {
            apply('bulk', 'mark-read', { confirmed: true, selection: library.selection });
        }
    }

    onMounted(() => {
        if ('BroadcastChannel' in window) {
            channel = new BroadcastChannel('rssplus-library');
            channel.onmessage = sync;
        }
        window.addEventListener('focus', sync);
        window.addEventListener('popstate', sync);
        document.addEventListener('visibilitychange', sync);
        interval = setInterval(sync, 30000);
    });
    onUnmounted(() => {
        lifetime.abort();
        clearTimeout(refresh);
        clearInterval(interval);
        clearTimeout(dismiss);
        channel?.close();
        window.removeEventListener('focus', sync);
        window.removeEventListener('popstate', sync);
        document.removeEventListener('visibilitychange', sync);
    });
    return { pending, notice, toggle, markAll };
}
