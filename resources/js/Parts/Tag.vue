<template>
    <Link :data="search ? {query: search} : {}" :href="readerLinks.tag(tag)"
          class="inline-block">{{ tag }}</Link>
</template>

<script>
export default {
    inject: ['readerLinks'],
    props: {
        search: String,
        tag: String,
    },
}
</script>
