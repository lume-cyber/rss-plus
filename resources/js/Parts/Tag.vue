<template>
    <Link :data="search ? {query: search} : {}" :href="`t/${urlTag}`"
          class="inline-block">{{ tag }}</Link>
</template>

<script>
export default {
    props: {
        search: String,
        tag: String,
    },
    computed: {
        urlTag() {
            return encodeURIComponent(this.tag.slice(1));
        },
    }
}
</script>
