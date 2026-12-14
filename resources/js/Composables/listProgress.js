/**
 * How far someone is through a curated list, counted from their watched titles. Pure functions only, so they can be
 * tested with Node.
 */

export function listProgress(imdbIds, watchedIds) {
    const total = imdbIds.length;
    const seen = imdbIds.filter((imdbId) => watchedIds.has(imdbId)).length;

    return {
        seen,
        total,
        percent: total === 0 ? 0 : Math.round((seen / total) * 100),
        isStarted: seen > 0,
        isComplete: total > 0 && seen === total,
    };
}

export function nextUnwatched(titles, watchedIds) {
    return titles.find((title) => !watchedIds.has(title.imdb_id)) ?? null;
}

/** The same items starting somewhere else, so the homepage row opens on different lists each day. */
export function rotate(items, offset) {
    const start = items.length === 0 ? 0 : offset % items.length;

    return [...items.slice(start), ...items.slice(0, start)];
}

/** Lists in progress first (closest to done leading), then untouched ones as given, then finished ones. */
export function orderByProgress(lists, watchedIds) {
    const rank = (progress) => {
        if (progress.isComplete) {
            return 2;
        }

        return progress.isStarted ? 0 : 1;
    };

    return lists
        .map((list) => ({list, progress: listProgress(list.imdbIds, watchedIds)}))
        .sort((a, b) => rank(a.progress) - rank(b.progress) || b.progress.percent - a.progress.percent)
        .map(({list}) => list);
}

export function scoreText(title, {seen, total, isComplete}) {
    if (seen === 0) {
        return `How many of "${title}" have you seen?`;
    }

    return isComplete
        ? `I've seen all ${total} on "${title}". Can you?`
        : `I've seen ${seen} of ${total} on "${title}". How many have you?`;
}
