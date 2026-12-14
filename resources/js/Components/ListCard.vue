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
        class="group flex h-full flex-col overflow-hidden rounded-2xl bg-white shadow-sm ring-1 ring-gray-900/5 transition duration-200 hover:shadow-lg motion-safe:hover:-translate-y-1 dark:bg-gray-900 dark:ring-white/10"
        prefetch
    >
        <div class="grid grid-cols-4 gap-px bg-gray-100 dark:bg-gray-800">
            <img v-for="(poster, index) in list.posters" :key="index" :src="poster" alt=""
                 class="aspect-2/3 h-full w-full object-cover" decoding="async" height="96" loading="lazy" width="64"/>
        </div>
        <div class="flex grow flex-col p-4">
            <component :is="headingLevel" class="font-semibold leading-snug text-balance text-gray-900 group-hover:text-primary-600 dark:text-white dark:group-hover:text-primary-400">
                {{ list.title }}
            </component>
            <p v-if="list.platform" class="mt-1 text-xs text-gray-500 dark:text-gray-400">On {{ list.platform }}</p>
            <div class="mt-auto pt-4">
                <p :class="progress.isComplete && isLibraryLoaded ? 'text-emerald-600 dark:text-emerald-400' : 'text-gray-500 dark:text-gray-400'"
                   class="mb-1.5 text-xs font-medium tabular-nums">{{ status }}</p>
                <ProgressBar :is-complete="progress.isComplete" :percent="isLibraryLoaded ? progress.percent : 0"/>
            </div>
        </div>
    </Link>
</template>
