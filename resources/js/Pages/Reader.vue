<template>
    <Posts v-bind="$attrs" :reader="reader"/>
</template>

<script setup>
import { onMounted, onUnmounted } from 'vue';
import Posts from './Posts.vue';

defineOptions({ inheritAttrs: false });
defineProps({ reader: { type: Object, required: true } });

function restore(event) {
    if (event.persisted) window.location.reload();
}

function signedOut(event) {
    if (event.key === 'rssplus-signout') window.location.replace(new URL('reader/login', document.baseURI));
}

onMounted(() => {
    window.addEventListener('pageshow', restore);
    window.addEventListener('storage', signedOut);
});
onUnmounted(() => {
    window.removeEventListener('pageshow', restore);
    window.removeEventListener('storage', signedOut);
});
</script>
