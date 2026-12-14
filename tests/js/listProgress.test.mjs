import {test} from 'node:test';
import assert from 'node:assert/strict';
import {listProgress, nextUnwatched, orderByProgress, rotate, scoreText} from '../../resources/js/Composables/listProgress.js';

const watched = new Set(['a', 'b']);

test('progress counts the watched titles of a list', () => {
    assert.deepEqual(listProgress(['a', 'b', 'c', 'd'], watched), {seen: 2, total: 4, percent: 50, isStarted: true, isComplete: false});
});

test('a list with every title watched is complete', () => {
    assert.equal(listProgress(['a', 'b'], watched).isComplete, true);
});

test('a list with nothing watched is not started', () => {
    assert.deepEqual(listProgress(['c'], watched), {seen: 0, total: 1, percent: 0, isStarted: false, isComplete: false});
});

test('an empty list is neither started nor complete', () => {
    assert.deepEqual(listProgress([], watched), {seen: 0, total: 0, percent: 0, isStarted: false, isComplete: false});
});

test('the next title is the highest ranked one not yet watched', () => {
    const titles = [{imdb_id: 'a'}, {imdb_id: 'c'}, {imdb_id: 'd'}];

    assert.equal(nextUnwatched(titles, watched).imdb_id, 'c');
    assert.equal(nextUnwatched([{imdb_id: 'a'}], watched), null);
});

test('unfinished lists come first, closest to done leading, and finished lists last', () => {
    const lists = [
        {slug: 'untouched', imdbIds: ['x', 'y']},
        {slug: 'finished', imdbIds: ['a', 'b']},
        {slug: 'quarter', imdbIds: ['a', 'x', 'y', 'z']},
        {slug: 'half', imdbIds: ['a', 'x']},
        {slug: 'untouched-too', imdbIds: ['z']},
    ];

    assert.deepEqual(
        orderByProgress(lists, watched).map((list) => list.slug),
        ['half', 'quarter', 'untouched', 'untouched-too', 'finished'],
    );
});

test('the score to share names the list and the count', () => {
    assert.equal(scoreText('Top 10 thrillers', {seen: 7, total: 10, isComplete: false}), 'I\'ve seen 7 of 10 on "Top 10 thrillers". How many have you?');
    assert.equal(scoreText('Top 10 thrillers', {seen: 10, total: 10, isComplete: true}), 'I\'ve seen all 10 on "Top 10 thrillers". Can you?');
    assert.equal(scoreText('Top 10 thrillers', {seen: 0, total: 10, isComplete: false}), 'How many of "Top 10 thrillers" have you seen?');
});

test('rotating moves the start of the row and wraps around', () => {
    assert.deepEqual(rotate([1, 2, 3], 4), [2, 3, 1]);
    assert.deepEqual(rotate([], 4), []);
});
