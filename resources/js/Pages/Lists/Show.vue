<script setup>
import {Head, Link} from '@inertiajs/vue3';
import BaseLayout from '@/Layouts/BaseLayout.vue';

defineOptions({layout: BaseLayout});

defineProps({
    list: {type: Object, required: true},
    titles: {type: Array, default: () => []},
    meta: {type: Object, required: true},
});

</script>

<template>
    <Head>
        <title>{{ list.title }}</title>
        <meta :content="meta.description" head-key="description" name="description"/>
        <meta property="og:url" :content="meta.canonical" head-key="og:url">
        <meta property="og:title" :content="meta.title" head-key="og:title">
        <meta property="og:description" :content="meta.description" head-key="og:description">
        <meta property="og:image" :content="meta.image" head-key="og:image">
        <link rel="canonical" :href="meta.canonical" head-key="canonical"/>
    </Head>

    <div class="mx-auto max-w-3xl px-4 py-10 sm:py-14">
        <Link :href="route('lists.index')" class="text-sm font-medium text-primary-600 hover:underline dark:text-primary-400">
            All lists
        </Link>

        <header class="mt-4 mb-10">
            <h1 class="text-3xl font-bold tracking-tight text-gray-900 sm:text-4xl dark:text-white">{{ list.title }}</h1>
            <p class="mt-3 text-lg text-gray-600 dark:text-gray-300">{{ list.intro }}</p>
            <p class="mt-3 text-sm text-gray-500 dark:text-gray-400">
                Updated {{ list.updatedOn }}
                <template v-if="list.checkedOn">
                    <span aria-hidden="true"> · </span>Checked on {{ list.platform }} in India on {{ list.checkedOn }}
                </template>
            </p>
        </header>

        <ol class="space-y-3">
            <li v-for="title in titles" :key="title.imdb_id" class="scroll-reveal">
                <Link
                    :href="route('movie.detail.full', {imdbID: title.imdb_id})"
                    class="group flex items-start gap-3 rounded-2xl bg-white p-3 sm:gap-4 shadow-sm ring-1 ring-gray-900/5 transition duration-200 motion-safe:hover:-translate-y-0.5 hover:shadow-md dark:bg-gray-900 dark:ring-white/10"
                    prefetch="click"
                >
                    <span aria-hidden="true" class="w-6 shrink-0 pt-1 text-center text-xl font-black tabular-nums text-gray-500 group-hover:text-primary-600 sm:w-8 sm:text-2xl dark:text-gray-400 dark:group-hover:text-primary-400">
                        {{ title.rank }}
                    </span>
                    <img alt="" :src="title.poster" class="aspect-2/3 w-16 shrink-0 rounded-lg bg-gray-100 object-cover sm:w-18 dark:bg-gray-800"
                         decoding="async" height="108" loading="lazy" width="72"/>
                    <div class="min-w-0 py-1">
                        <h2 class="font-semibold text-gray-900 group-hover:text-primary-600 dark:text-white dark:group-hover:text-primary-400">
                            {{ title.title }}
                        </h2>
                        <p class="mt-0.5 text-xs text-gray-500 dark:text-gray-400">
                            {{ title.year }}
                            <template v-if="title.imdb_rating"><span aria-hidden="true"> · </span>IMDb {{ title.imdb_rating }}</template>
                        </p>
                        <p class="mt-2 text-sm leading-relaxed text-gray-600 dark:text-gray-300">{{ title.why }}</p>
                    </div>
                </Link>
            </li>
        </ol>
    </div>
</template>
