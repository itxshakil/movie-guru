<script setup>
import {computed} from 'vue';
import {Link} from '@inertiajs/vue3';
import ListCard from '@/Components/ListCard.vue';
import SectionHeading from '@/Components/Ui/SectionHeading.vue';
import {listProgress, orderByProgress, rotate} from '@/Composables/listProgress.js';
import {useWatchedIds} from '@/Composables/useWatchedIds.js';

const props = defineProps({
    lists: {type: Array, required: true},
});

const DAY_MS = 24 * 60 * 60 * 1000;
const today = Math.floor(Date.now() / DAY_MS);

const {watchedIds, isLibraryLoaded} = useWatchedIds();

const orderedLists = computed(() => orderByProgress(rotate(props.lists, today), watchedIds.value));
const hasStarted = computed(() => props.lists.some((list) => {
    const progress = listProgress(list.imdbIds, watchedIds.value);

    return progress.isStarted && !progress.isComplete;
}));
</script>

<template>
    <section>
        <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
            <SectionHeading
                :subtitle="hasStarted ? 'Pick up where you left off.' : 'Tick off what you have watched and find your next one.'"
                :title="hasStarted ? 'Keep going' : 'How many have you seen?'"
            >
                <template #action>
                    <Link :href="route('lists.index')" class="text-sm font-semibold text-primary-600 hover:underline dark:text-primary-400">
                        All {{ lists.length }} lists
                    </Link>
                </template>
            </SectionHeading>
            <ul class="-mx-4 flex snap-x snap-mandatory scroll-px-4 gap-4 overflow-x-auto px-4 pt-1 pb-3 [scrollbar-width:none] sm:-mx-6 sm:scroll-px-6 sm:px-6 lg:mx-0 lg:grid lg:grid-cols-4 lg:overflow-visible lg:px-0">
                <li v-for="(list, index) in orderedLists" :key="list.slug" :class="index >= 4 ? 'lg:hidden' : ''"
                    class="w-64 shrink-0 snap-start lg:w-auto">
                    <ListCard :is-library-loaded="isLibraryLoaded" :list="list" :watched-ids="watchedIds" heading-level="h3"/>
                </li>
            </ul>
        </div>
    </section>
</template>
