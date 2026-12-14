<script setup>
import {computed} from 'vue';
import {Head} from '@inertiajs/vue3';
import ListCard from '@/Components/ListCard.vue';
import {listProgress, orderByProgress} from '@/Composables/listProgress.js';
import {useWatchedIds} from '@/Composables/useWatchedIds.js';
import BaseLayout from '@/Layouts/BaseLayout.vue';

defineOptions({layout: BaseLayout});

const props = defineProps({
    lists: {type: Array, default: () => []},
    meta: {type: Object, required: true},
});

const {watchedIds, isLibraryLoaded} = useWatchedIds();

const orderedLists = computed(() => orderByProgress(props.lists, watchedIds.value));
// A title on several lists counts once.
const overall = computed(() => listProgress([...new Set(props.lists.flatMap((list) => list.imdbIds))], watchedIds.value));
</script>

<template>
    <Head>
        <title>Hand-picked movie and series lists</title>
        <meta :content="meta.description" head-key="description" name="description"/>
        <meta property="og:url" :content="meta.canonical" head-key="og:url">
        <meta property="og:title" :content="meta.title" head-key="og:title">
        <meta property="og:description" :content="meta.description" head-key="og:description">
        <meta property="og:image" :content="meta.image" head-key="og:image">
        <link rel="canonical" :href="meta.canonical" head-key="canonical"/>
    </Head>

    <div class="mx-auto max-w-7xl px-4 py-10 sm:px-6 sm:py-14 lg:px-8">
        <header class="mb-10 text-center">
            <h1 class="text-3xl font-bold tracking-tight text-gray-900 sm:text-4xl dark:text-white">Hand-picked lists</h1>
            <p class="mt-2 text-gray-500 dark:text-gray-400">Ranked picks worth your time, each with a reason.</p>
            <p v-if="isLibraryLoaded && overall.isStarted" class="mt-4 inline-block rounded-full bg-primary-50 px-4 py-1.5 text-sm font-semibold tabular-nums text-primary-700 dark:bg-primary-950 dark:text-primary-100">
                You have seen {{ overall.seen }} of {{ overall.total }} titles
            </p>
        </header>

        <ul v-if="lists.length" class="grid gap-5 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4">
            <li v-for="list in orderedLists" :key="list.slug" class="scroll-reveal">
                <ListCard :is-library-loaded="isLibraryLoaded" :list="list" :watched-ids="watchedIds"/>
            </li>
        </ul>

        <p v-else class="py-16 text-center text-gray-500 dark:text-gray-400">Lists are on their way. Check back soon.</p>
    </div>
</template>
