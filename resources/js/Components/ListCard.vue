<script setup>
import {computed} from 'vue';
import {Link} from '@inertiajs/vue3';
import ProgressBar from '@/Components/ProgressBar.vue';
import {listProgress} from '@/Composables/listProgress.js';

const props = defineProps({
    list: {type: Object, required: true},
    watchedIds: {type: Set, required: true},
    // Until the library has loaded, no count is shown rather than a wrong "0 seen".
    isLibraryLoaded: {type: Boolean, default: false},
    headingLevel: {type: String, default: 'h2'},
});

const progress = computed(() => listProgress(props.list.imdbIds, props.watchedIds));
const status = computed(() => {
    if (!props.isLibraryLoaded || !progress.value.isStarted) {
        return `${props.list.count} picks`;
    }

    return progress.value.isComplete
        ? `All ${progress.value.total} seen`
        : `${progress.value.seen} of ${progress.value.total} seen`;
});
</script>

<template>
    <Link
        :href="route('lists.show', list.slug)"
        class="group flex h-full flex-col rounded-2xl bg-white p-4 shadow-sm ring-1 ring-gray-900/5 transition duration-200 hover:shadow-md motion-safe:hover:-translate-y-0.5 dark:bg-gray-900 dark:ring-white/10"
        prefetch
    >
        <div class="flex -space-x-6">
            <img v-for="(poster, index) in list.posters" :key="index" :src="poster" alt=""
                 class="aspect-2/3 w-16 rounded-lg bg-gray-100 object-cover shadow-md ring-2 ring-white dark:bg-gray-800 dark:ring-gray-900"
                 decoding="async" height="96" loading="lazy" width="64"/>
        </div>
        <component :is="headingLevel" class="mt-4 font-semibold text-gray-900 group-hover:text-primary-600 dark:text-white dark:group-hover:text-primary-400">
            {{ list.title }}
        </component>
        <p class="mt-1 line-clamp-2 text-sm text-gray-600 dark:text-gray-300">{{ list.intro }}</p>
        <div class="mt-auto pt-3">
            <p class="text-xs tabular-nums text-gray-500 dark:text-gray-400">
                <span :class="progress.isComplete && isLibraryLoaded ? 'font-medium text-emerald-600 dark:text-emerald-400' : ''">{{ status }}</span>
                <template v-if="list.platform"><span aria-hidden="true"> · </span>on {{ list.platform }}</template>
                <span aria-hidden="true"> · </span>Updated {{ list.updatedOn }}
            </p>
            <ProgressBar :is-complete="progress.isComplete" :percent="isLibraryLoaded ? progress.percent : 0" class="mt-2"/>
        </div>
    </Link>
</template>
