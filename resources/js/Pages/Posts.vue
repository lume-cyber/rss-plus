<template>
    <div class="md:flex h-full min-h-0" :class="reader && [navigation.preferences.size, navigation.preferences.density, 'workspace']">
        <button v-if="reader" type="button" class="md:hidden min-h-11 w-full text-left px-6 font-medium text-teal-800 dark:text-teal-200"
                aria-controls="sidebar" :aria-expanded="mobileShowOptions" @click="mobileShowOptions = !mobileShowOptions">
            ☰ &nbsp; RSS+ · {{ mobileShowOptions ? 'Close navigation' : 'Library & settings' }}
        </button>
        <div id="sidebar" :class="reader && {'hidden': !mobileShowOptions, 'md:hidden!': !navigation.preferences.sidebar}"
             class="md:w-1/3 xl:w-1/4 md:flex md:flex-col md:items-end md:border-r dark:border-black px-6 bg-gray-50 dark:bg-gray-800 md:px-12 md:overflow-auto py-3">
            <div v-if="reader || loginEnabled" class="mb-3 flex flex-wrap items-center gap-x-3 border-b dark:border-gray-600 md:max-w-xs">
                <template v-if="reader">
                    <h1 class="font-semibold text-teal-800 dark:text-teal-300">RSS+</h1>
                    <span class="text-sm wrap-anywhere dark:text-gray-200" aria-label="Reader account">{{ reader.username }}</span>
                    <form action="reader/logout" method="post">
                        <input type="hidden" name="_token" :value="reader.csrf">
                        <button class="min-h-11 font-medium text-sm text-teal-800 dark:text-teal-300 underline underline-offset-4">Sign out</button>
                    </form>
                </template>
                <a v-else href="reader/login" class="py-3 font-medium text-teal-800 dark:text-teal-300 underline">Sign in</a>
            </div>
            <slot name="navigation"/>
            <div v-if="!reader" class="md:hidden mb-2">
                <button type="button" aria-controls="reader-filters" :aria-expanded="mobileShowOptions" @click="mobileShowOptions = !mobileShowOptions"
                        class="min-h-11 w-full rounded-sm py-1 px-3 hover:bg-gray-100 dark:hover:bg-gray-700 border-2 text-gray-700 dark:text-gray-200 dark:border-gray-400 gap-3 font-bold flex items-center">
                    <svg :class="{'rotate-90': mobileShowOptions}" xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" class="bi bi-caret-right-fill" viewBox="0 0 16 16">
                        <path d="m12.14 8.753-5.482 4.796c-.646.566-1.658.106-1.658-.753V3.204a1 1 0 0 1 1.659-.753l5.48 4.796a1 1 0 0 1 0 1.506z"/>
                    </svg>
                    Toggle filters & options
                </button>
            </div>
            <div id="reader-filters" class="md:shrink-0 md:max-w-xs min-w-0 wrap-anywhere w-full hidden md:block" :class="{'block!': mobileShowOptions}">

                <div v-if="!reader && (search || tag || feed || page !== 1)" class="mb-8">
                    <Link href="./" class="font-bold text-black dark:text-gray-400">&laquo; Back to home</Link>
                </div>

                <div class="mb-8">
                    <h2 class="font-bold mb-2 dark:text-gray-400">Search</h2>
                    <form @submit.prevent="submitSearch">
                        <input type="search" aria-label="Search articles"
                               v-model="searchInputVal"
                               placeholder="Post name or description"
                               class="w-full min-w-0 border border-gray-500 dark:border-gray-400 rounded-sm px-2 py-1 bg-white dark:bg-gray-900 text-gray-900 dark:text-gray-100 placeholder:text-gray-600 dark:placeholder:text-gray-400 min-h-10">
                        <button type="submit" class="mt-1 px-2 py-1 text-sm rounded-sm border dark:text-gray-300">Search</button>
                    </form>
                </div>

                <div v-if="tags.length > 0" class="mb-8">
                    <h2 class="font-bold mb-2 dark:text-gray-400">Tags</h2>
                    <template v-for="tag in tags" :key="tag">
                        <Tag :tag="tag" :search="search" class="mr-3 font-bold text-gray-600 dark:text-gray-300"/>
                    </template>
                </div>

                <component :is="reader ? 'details' : 'div'" class="mb-8">
                    <summary v-if="reader" class="cursor-pointer font-medium">Feed details &amp; status</summary>
                    <h2 v-else class="font-bold dark:text-gray-400">Feeds</h2>
                    <a v-if="manageFeedsEnabled && !reader" href="manage/feeds" class="block text-teal-800 dark:text-teal-200 font-medium py-2">Manage feeds</a>
                    <template v-for="feed in feeds" :key="feed.url">
                        <Feed :feed="feed" :search="search" :personal="!!reader"/>
                        <hr class="last:hidden dark:border-gray-700">
                    </template>
                </component>

            </div>
        </div>
        <div ref="timeline" tabindex="-1" scroll-region :class="reader && 'md:flex-1'" class="min-w-0 md:w-2/3 xl:w-3/4 px-6 md:px-12 md:overflow-auto md:h-full py-2">
            <button v-if="reader" class="hidden md:inline-flex items-center min-h-10 text-sm font-medium text-teal-800 dark:text-teal-200"
                    aria-controls="sidebar" :aria-expanded="!!navigation.preferences.sidebar"
                    @click="actions.organize('preferences', {sidebar: !navigation.preferences.sidebar})">
                ☰ &nbsp; {{ navigation.preferences.sidebar ? 'Hide sidebar' : 'Show sidebar' }}
            </button>
            <div :class="{'max-w-lg': postFormat === 'card', 'max-w-2xl': postFormat === 'list', 'w-full': postFormat === 'compact' || postFormat === 'grid'}">

                <div class="flex items-center flex-wrap gap-2 wrap-anywhere justify-between mb-2">
                    <h2 class="font-bold text-black dark:text-gray-400">
                        <Link :href="reader ? 'reader' : './'">{{ library ? views[library.view] : 'Posts' }}</Link>
                        <span v-if="folder"> / {{ folder === 'unfiled' ? 'Unfiled' : navigation.folders.find(f => f.id === Number(folder))?.name }}</span>
                        <span v-if="tag"> / #{{ tag }}</span>
                        <span v-if="feed && feeds.length === 1"> / <span class="text-teal-800 dark:text-teal-200">{{ feeds[0].name }}</span></span>
                        <span v-if="search"> ?= {{ search }}</span>
                    </h2>

                    <div>
                        <span v-if="reader" class="block mb-1 text-xs text-gray-600 dark:text-gray-300">
                            {{ feed ? 'Feed layout' : Number(folder) ? 'Folder layout' : 'Global layout' }}
                        </span>
                        <FormatSelector :format="postFormat" @change="updateFormat($event)" />
                    </div>
                </div>

                <slot name="toolbar"/>
                <ArticleList :posts="posts" :format="postFormat" :search="search">
                    <template #actions="{post}">
                        <button type="button" class="inline-flex items-center gap-2 text-sm font-semibold min-h-10 text-teal-800 dark:text-teal-200 hover:underline"
                                aria-haspopup="dialog" :aria-label="'Read here · ' + post.title"
                                @click="$refs.panel.open(post, $event.currentTarget)">
                            <svg aria-hidden="true" width="16" height="16" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.6">
                                <path d="M10 5Q6 2 2 4v12q4-2 8 1 4-3 8-1V4q-4-2-8 1v12"/>
                            </svg>Read here
                        </button>
                        <slot name="actions" :post="post"/>
                    </template>
                </ArticleList>
                <ArticlePagination :view="library?.view" :path="pagePath" :page="page" :search="search" :previous="previous" :next="next"/>

            </div>
        </div>
        <ReadingPanel ref="panel" :posts="posts" :preferences="navigation?.preferences"
                      @restore="$refs.timeline.focus({preventScroll:true})"/>
    </div>

</template>
<script>
    import ReadingPanel from "../Parts/ReadingPanel.vue";
    import { views } from "../Parts/useLibrary";
    import { readerLinks, browserLayout } from "../Parts/readerLinks";
    import ArticleList from "../Parts/ArticleList.vue";
    import ArticlePagination from "../Parts/ArticlePagination.vue";
    import Feed from "../Parts/Feed.vue";
    import Tag from "../Parts/Tag.vue";
    import FormatSelector from "../Parts/FormatSelector.vue";

    export default {
        inject: { actions: { from: 'libraryActions', default: null } },
        provide() {
            return { readerLinks: this.links };
        },
        setup() {
            return { links: readerLinks(), views };
        },
        components: {ReadingPanel, FormatSelector, Tag, Feed, ArticleList, ArticlePagination},
        props: {
            reader: Object,
            navigation: Object,
            folder: String,
            library: Object,
            loginEnabled: Boolean,
            manageFeedsEnabled: Boolean,
            page: Number,
            previous: String,
            next: String,
            feeds: Array,
            posts: Array,
            tag: {
                type: String,
                default: null,
            },
            feed: {
                type: String,
                default: null,
            },
            search: {
                type: String,
                default: null,
            }
        },
        computed: {
            tags() {
                const tags = {};

                for (let i = 0; i < this.feeds.length; i++) {
                    const feed = this.feeds[i];
                    for (const tag of feed.tags) {
                        tags[tag] = true;
                    }
                }

                return Object.keys(tags).sort();
            },
            pagePath() {
                return window.location.pathname;
            }
        },
        data() {
            return {
                searchInputVal: this.search,
                postFormat: this.navigation?.layout || browserLayout(!!this.reader),
                mobileShowOptions: false,
            }
        },
        watch: {
            'navigation.layout'(value) {
                this.postFormat = value || browserLayout(!!this.reader);
            }
        },
        methods: {
            submitSearch() {
                this.$inertia.visit(this.pagePath, {
                    data: this.links.params(this.searchInputVal)
                });
            },
            async updateFormat(postFormat) {
                this.postFormat = postFormat;
                if (!this.reader) {
                    try {
                        window.localStorage.setItem('post-format', postFormat);
                    } catch {
                        // Keep the in-memory choice when storage is disabled.
                    }
                    return;
                }
                let result;
                if (this.feed) {
                    result = await this.actions.organize('preferences', {feed: Number(this.feed), override: postFormat});
                } else if (Number(this.folder)) {
                    result = await this.actions.organize('folders/' + this.folder, {layout: postFormat});
                } else {
                    result = await this.actions.organize('preferences', {layout: postFormat});
                }
                if (!result) this.postFormat = this.navigation.layout || browserLayout();
            }
        }
    }
</script>
