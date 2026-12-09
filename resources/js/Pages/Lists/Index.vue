<script setup>
import {Head, Link} from '@inertiajs/vue3';
import BaseLayout from '@/Layouts/BaseLayout.vue';

defineOptions({layout: BaseLayout});

defineProps({
    lists: {type: Array, default: () => []},
    meta: {type: Object, required: true},
});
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

    <div class="mx-auto max-w-7xl px-4 py-10 sm:py-14">
        <header class="mb-10 text-center">
            <h1 class="text-3xl font-bold tracking-tight text-gray-900 sm:text-4xl dark:text-white">Hand-picked lists</h1>
            <p class="mt-2 text-gray-500 dark:text-gray-400">Ranked picks worth your time, each with a reason.</p>
        </header>

        <div v-if="lists.length" class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            <Link
                v-for="list in lists"
                :key="list.slug"
                :href="route('lists.show', list.slug)"
                class="group scroll-reveal flex flex-col rounded-2xl bg-white p-4 shadow-sm ring-1 ring-gray-900/5 transition duration-200 motion-safe:hover:-translate-y-0.5 hover:shadow-md dark:bg-gray-900 dark:ring-white/10"
                prefetch
            >
                <div class="flex -space-x-6">
                    <img v-for="(poster, index) in list.posters" :key="index" :src="poster" alt=""
                         class="aspect-2/3 w-16 rounded-lg bg-gray-100 object-cover shadow-md ring-2 ring-white dark:bg-gray-800 dark:ring-gray-900"
                         decoding="async" height="96" loading="lazy" width="64"/>
                </div>
                <h2 class="mt-4 font-semibold text-gray-900 group-hover:text-primary-600 dark:text-white dark:group-hover:text-primary-400">
                    {{ list.title }}
                </h2>
                <p class="mt-1 line-clamp-2 text-sm text-gray-600 dark:text-gray-300">{{ list.intro }}</p>
                <p class="mt-auto pt-3 text-xs text-gray-500 dark:text-gray-400">
                    {{ list.count }} picks<template v-if="list.platform"><span aria-hidden="true"> · </span>on {{ list.platform }}</template>
                    <span aria-hidden="true"> · </span>Updated {{ list.updatedOn }}
                </p>
            </Link>
        </div>

        <p v-else class="py-16 text-center text-gray-500 dark:text-gray-400">Lists are on their way. Check back soon.</p>
    </div>
</template>
