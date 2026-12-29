<template>
    <Head title="Sign in · RSS+"/>
    <main class="min-h-dvh grid place-items-center px-5 py-10 bg-stone-50 text-stone-900 dark:bg-gray-900 dark:text-stone-100">
        <section aria-labelledby="login-title" class="w-full max-w-sm">
            <div class="flex items-center gap-3 mb-9">
                <svg aria-hidden="true" viewBox="0 0 40 40" class="size-10 text-teal-700 dark:text-teal-300" fill="none" stroke="currentColor" stroke-width="3.5" stroke-linecap="round">
                    <circle cx="7" cy="33" r="2" fill="currentColor"/>
                    <path d="M6 20a14 14 0 0 1 14 14M6 7a27 27 0 0 1 27 27"/>
                    <path d="M31 3v10M26 8h10"/>
                </svg>
                <span class="font-semibold text-2xl tracking-tight">RSS+</span>
            </div>
            <h1 id="login-title" class="text-3xl font-semibold tracking-tight">Sign in to your reader</h1>
            <form action="reader/login" method="post" class="mt-7 space-y-5">
                <input type="hidden" name="_token" :value="csrf">
                <p v-if="error" role="alert" class="text-sm font-medium text-red-800 dark:text-red-300">{{ error }}</p>
                <label class="block font-medium">Username
                    <input class="entry" name="username" required maxlength="64" autocomplete="username" autocapitalize="none" spellcheck="false">
                </label>
                <label class="block font-medium">Password
                    <input class="entry" type="password" name="password" required autocomplete="current-password">
                </label>
                <button class="w-full min-h-12 rounded-lg bg-teal-800 hover:bg-teal-900 text-white font-semibold dark:bg-teal-300 dark:hover:bg-teal-200 dark:text-gray-950">Sign in</button>
            </form>
            <a v-if="publicReader" href="./" class="inline-block mt-6 py-2 text-teal-800 dark:text-teal-300 underline underline-offset-4">Continue to the public reader</a>
        </section>
    </main>
</template>

<script setup>
import { Head } from '@inertiajs/vue3';
import { onMounted } from 'vue';

const props = defineProps({ csrf: String, publicReader: Boolean, error: String, signedOut: Boolean });
onMounted(() => {
    try {
        window.sessionStorage.removeItem('rssplus-reader-format');
        if (props.signedOut) window.localStorage.setItem('rssplus-signout', String(Date.now()));
    } catch {
        // Server-side logout also works with browser storage disabled.
    }
});
</script>

<style scoped>
@reference "../../css/app.css";
.entry {
    @apply block mt-2 w-full rounded-lg border border-stone-500 bg-white p-3 font-normal dark:border-gray-400 dark:bg-gray-800;
}
:focus-visible {
    @apply outline-2 outline-offset-4 outline-teal-700 dark:outline-teal-300;
}
</style>
