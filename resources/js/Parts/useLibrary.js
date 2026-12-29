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
                router.reload({ only: ['posts', 'library', 'navigation', 'feeds', 'reader', 'previous', 'next'] });
            }
        }, 70);
    }

    async function request(path, method = 'GET', data, signal = lifetime.signal) {
        const response = await fetch(new URL('reader/' + path, document.baseURI), {
            method, signal, cache: 'no-store',
            headers: { Accept: 'application/json', 'Content-Type': 'application/json',
                'X-CSRF-TOKEN': page.props.reader.csrf },
            body: data && JSON.stringify(data),
        });
        if ([401, 419].includes(response.status)) {
            window.location.replace(new URL('reader/login', document.baseURI));
        }
        if (response.status === 409) throw new Error('Selection changed or expired. Review the refreshed list and try again.');
        if (response.status === 422) {
            const result = await response.json();
            throw new Error(result.message || 'Check your settings.');
        }
        if (!response.ok) throw new Error('Could not save this change. Refresh and try again.');
        return response.json();
    }

    async function sync() {
        if (checking || document.hidden || pending.value.size || !page.props.reader) return;
        checking = true;
        try {
            const { version, day } = await request('library/version');
            if (version !== page.props.library.version || day !== page.props.navigation.day) reload();
        } catch {
            // Retry on focus or the next visible interval.
        } finally {
            checking = false;
        }
    }

    async function apply(key, path, data, message, post) {
        if (pending.value.has(key) || pending.value.has('bulk')) return;
        pending.value.add(key);
        try {
            const result = await request(path, key === 'bulk' ? 'POST' : 'PATCH', data);
            clearTimeout(dismiss);
            if (post) Object.assign(post.state, result);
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

    async function organize(path, data, method = 'PATCH') {
        try {
            const result = await request(path, method, data);
            channel?.postMessage('changed');
            if (method === 'DELETE' && path === 'folders/' + page.props.folder) {
                router.visit(new URL('reader', document.baseURI).href);
            } else {
                reload();
            }
            return result;
        } catch (error) {
            notice.value = error.message;
            clearTimeout(dismiss);
            dismiss = setTimeout(() => notice.value = '', 8000);
            return null;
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
        return apply(post.id, path, { [flag]: value }, messages[flag], post);
    }

    function markAll() {
        const { library, feed, feeds, tag, search } = page.props;
        const folder = page.props.folder;
        const scope = folder === 'unfiled' ? 'Unfiled' : page.props.navigation.folders.find(f => f.id === Number(folder))?.name;
        const label = [views[library.view], scope, feed && feeds[0]?.name, tag && '#' + tag,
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
    return { pending, notice, toggle, markAll, organize, request };
}
