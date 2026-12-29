<template>
    <div
        :class="{'py-2': formatCompact}"
        class="rss-post wrap-anywhere p-4 block border border-transparent hover:border-gray-200 hover:bg-gray-100
        dark:hover:border-gray-700 dark:hover:bg-gray-800 rounded hover:relative hover:z-20 -my-px">

        <ArticleMeta :post="post" :search="search"/>

        <div :class="{'flex items-center gap-5': showImages && formatList && post.thumbnail}">
            <div v-if="publisher && showImages && post.thumbnail && !formatCompact" :class="{'w-32': formatList}">
                <a :href="publisher" target="_blank" rel="noopener noreferrer" class="block overflow-hidden rounded-sm my-2 border dark:border-black">
                    <img :src="`storage/${post.thumbnail}`"
                         loading="lazy"
                         class="w-full object-cover saturate-50"
                         :class="{'h-16 md:h-16 lg:h-16': formatList, 'h-32 md:h-48 lg:h-64': !formatList}"
                         :alt="post.title">
                </a>
            </div>
            <div v-if="showImages && formatGrid && !post.thumbnail && publisher">
              <a :href="publisher" target="_blank" rel="noopener noreferrer"
                 :title="post.title"
                 class="block overflow-hidden rounded-sm my-2 border dark:border-black">
                <div :style="{backgroundColor: post.feed.color}"
                    class="w-full object-cover saturate-80 text-white/50
                     flex items-center p-5 opacity-60
                     text-5xl font-bold h-32 md:h-48 lg:h-64">
                  {{ post.title }}
                </div>
              </a>
            </div>

            <div :class="{'whitespace-nowrap text-ellipsis overflow-hidden': formatCompact, 'flex-1 min-w-0': formatList}">
                <h3 class="font-bold text-black dark:text-gray-300" :class="{'text-lg': formatCard, 'text-md': formatList, 'inline': formatCompact}">
                    <a v-if="publisher" :href="publisher" target="_blank" rel="noopener noreferrer" class="hover:underline">{{ post.title }}</a>
                    <span v-else>{{ post.title }}</span>
                </h3>

                <p class="text-gray-600 dark:text-gray-400" :class="{'inline ml-2 text-sm': formatCompact}">
                    {{ post.description}}
                </p>
            </div>
        </div>
        <slot name="actions"/>
    </div>
</template>
<script>
import { publisherLink } from '../util';
import ArticleMeta from "./ArticleMeta.vue";

export default {
    components: {ArticleMeta},
    props: {
        post: Object,
        search: String,
        format: {
            type: String,
            default: 'list',
        }
    },
    computed: {
        publisher() {
            return publisherLink(this.post.url);
        },
        showImages() {
            return this.$page.props.navigation?.preferences.thumbnails ?? true;
        },
        formatCard() {
            return this.format === 'card' || this.format === 'grid';
        },
        formatGrid() {
          return this.format === 'grid';
        },
        formatList() {
            return this.format === 'list';
        },
        formatCompact() {
            return this.format === 'compact';
        }
    }
}
</script>
