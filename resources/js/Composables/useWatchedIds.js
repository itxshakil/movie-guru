import {computed} from 'vue';
import {useLibrary} from '@/Composables/useLibrary.js';

/** The IMDb IDs someone has marked watched, and whether their library has loaded yet. */
export function useWatchedIds() {
    const {watched, isLibraryLoaded} = useLibrary();
    const watchedIds = computed(() => new Set(watched.value.map((item) => item.imdb_id)));

    return {watchedIds, isLibraryLoaded};
}
