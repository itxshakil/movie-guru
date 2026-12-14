<script setup>
import {computed} from 'vue';
import {Head, Link} from '@inertiajs/vue3';
import ProgressBar from '@/Components/ProgressBar.vue';
import UiButton from '@/Components/Ui/UiButton.vue';
import WatchedButton from '@/Components/WatchedButton.vue';
import {listProgress, nextUnwatched, scoreText} from '@/Composables/listProgress.js';
import {shareTitle} from '@/Composables/shareTitle.js';
import {useWatchedIds} from '@/Composables/useWatchedIds.js';
import BaseLayout from '@/Layouts/BaseLayout.vue';

defineOptions({layout: BaseLayout});

const props = defineProps({
    list: {type: Object, required: true},
    titles: {type: Array, default: () => []},
    meta: {type: Object, required: true},
});

const {watchedIds, isLibraryLoaded} = useWatchedIds();

const progress = computed(() => listProgress(props.titles.map((title) => title.imdb_id), watchedIds.value));
const next = computed(() => nextUnwatched(props.titles, watchedIds.value));

const goToNext = () => {
    const link = document.getElementById(`title-${next.value.imdb_id}`);
    const isMotionReduced = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    link?.focus({preventScroll: true});
    link?.scrollIntoView({block: 'center', behavior: isMotionReduced ? 'auto' : 'smooth'});
};

const shareScore = () => shareTitle({
    title: props.list.title,
    url: props.meta.canonical,
    text: scoreText(props.list.title, progress.value),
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

        <section aria-label="Your progress" class="mb-8 rounded-2xl bg-white p-4 shadow-sm ring-1 ring-gray-900/5 sm:p-5 dark:bg-gray-900 dark:ring-white/10">
            <div class="flex items-baseline justify-between gap-3">
                <p aria-live="polite" class="font-semibold tabular-nums text-gray-900 dark:text-white">
                    <template v-if="!isLibraryLoaded">{{ titles.length }} picks</template>
                    <template v-else-if="progress.isComplete">You have seen all {{ progress.total }} 🎉</template>
                    <template v-else>You have seen {{ progress.seen }} of {{ progress.total }}</template>
                </p>
                <p v-if="isLibraryLoaded" class="text-sm tabular-nums text-gray-500 dark:text-gray-400">{{ progress.percent }}%</p>
            </div>
            <ProgressBar :is-complete="progress.isComplete" :percent="isLibraryLoaded ? progress.percent : 0" class="mt-3"/>
            <div class="mt-4 flex flex-wrap gap-2">
                <UiButton v-if="isLibraryLoaded && next" size="sm" @click="goToNext">
                    {{ progress.isStarted ? 'Jump to next' : 'Start with #1' }}
                </UiButton>
                <UiButton size="sm" variant="secondary" @click="shareScore">
                    {{ progress.isStarted ? 'Share my score' : 'Challenge a friend' }}
                </UiButton>
            </div>
        </section>

        <ol class="space-y-3">
            <li
                v-for="title in titles"
                :key="title.imdb_id"
                :class="watchedIds.has(title.imdb_id) ? 'ring-emerald-500/50' : 'ring-gray-900/5 dark:ring-white/10'"
                class="scroll-reveal relative rounded-2xl bg-white shadow-sm ring-1 transition duration-200 hover:shadow-md dark:bg-gray-900"
            >
                <Link
                    :id="`title-${title.imdb_id}`"
                    :href="route('movie.detail.full', {imdbID: title.imdb_id})"
                    class="group flex items-start gap-3 rounded-2xl p-3 pr-14 sm:gap-4 sm:pr-16"
                    prefetch="click"
                >
                    <span aria-hidden="true" class="w-6 shrink-0 pt-1 text-center text-xl font-black tabular-nums text-gray-500 group-hover:text-primary-600 sm:w-8 sm:text-2xl dark:text-gray-400 dark:group-hover:text-primary-400">
                        {{ title.rank }}
                    </span>
                    <img alt="" :src="title.poster" class="aspect-2/3 w-16 shrink-0 rounded-lg bg-gray-100 object-cover sm:w-18 dark:bg-gray-800"
                         decoding="async" height="108" loading="lazy" width="72"/>
                    <div class="min-w-0 py-1">
                        <p v-if="progress.isStarted && next?.imdb_id === title.imdb_id" class="mb-1 inline-block rounded-full bg-primary-600 px-2 py-0.5 text-[11px] font-semibold text-white">
                            Up next
                        </p>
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
                <WatchedButton :movie="title" class="absolute! top-3 right-3" variant="icon"/>
            </li>
        </ol>
    </div>
</template>
