import {beforeEach, test} from 'node:test';
import assert from 'node:assert/strict';
import {readFileSync} from 'node:fs';
import vm from 'node:vm';

// Pages embed the signed-in user, so the worker must never answer with a page cached for someone else.
const source = readFileSync(new URL('../../public/sw.js', import.meta.url), 'utf8');
const origin = 'https://movieguru.test';

let worker;
let stores;
let signedInAs;
let isOffline;

const urlOf = (key) => new URL(typeof key === 'string' ? key : key.url, origin).href;

function fakeCache() {
    const entries = new Map();

    return {
        match: async (key) => entries.get(urlOf(key))?.clone(),
        put: async (key, response) => {
            entries.delete(urlOf(key));
            entries.set(urlOf(key), response);
        },
        delete: async (key) => entries.delete(urlOf(key)),
        keys: async () => [...entries.keys()].map((url) => ({url})),
    };
}

beforeEach(() => {
    stores = new Map();
    signedInAs = 'guest';
    isOffline = false;

    const caches = {
        open: async (name) => {
            if (!stores.has(name)) {
                stores.set(name, fakeCache());
            }
            return stores.get(name);
        },
        delete: async (name) => stores.delete(name),
    };

    worker = vm.createContext({
        self: {addEventListener: () => {}, location: {origin}, registration: {}, caches},
        BroadcastChannel: class {
            postMessage() {}
        },
        caches,
        fetch: async () => {
            if (isOffline) {
                throw new TypeError('Failed to fetch');
            }
            return new Response(`page for ${signedInAs}`, {headers: {date: new Date().toUTCString()}});
        },
        Request,
        Response,
        Headers,
        URL,
        console,
    });
    vm.runInContext(source, worker);
});

const visit = async (path, {method = 'GET', isInertia = false} = {}) => {
    const request = {
        url: `${origin}${path}`,
        method,
        mode: isInertia ? 'cors' : 'navigate',
        headers: new Headers(isInertia ? {'X-Inertia': 'true'} : {}),
    };
    const response = await worker.handleFetchWithOfflineFallback({request, waitUntil: () => {}});
    return response.type === 'error' ? 'network error' : response.text();
};

for (const isInertia of [true, false]) {
    const kind = isInertia ? 'an Inertia visit' : 'a full page load';

    test(`${kind} shows the current session, not the page cached before it changed`, async () => {
        await visit('/watchlist', {isInertia});
        // For example a session that expired, or a sign-in from another window.
        signedInAs = 'member';

        assert.equal(await visit('/watchlist', {isInertia}), 'page for member');
    });

    test(`${kind} falls back to the cached page offline`, async () => {
        await visit('/lists', {isInertia});
        isOffline = true;

        assert.equal(await visit('/lists', {isInertia}), 'page for guest');
    });
}

for (const [method, path] of [['POST', '/login'], ['POST', '/register'], ['POST', '/logout'], ['DELETE', '/profile']]) {
    test(`${method} ${path} drops every page cached for the previous person`, async () => {
        const paths = ['/', '/i/tt1375666'];
        for (const page of paths) {
            await visit(page);
        }
        await visit('/lists', {isInertia: true});
        await (await worker.caches.open('watchlist-cache-v1')).put('/watchlist', new Response('page for guest'));

        await visit(path, {method, isInertia: true});
        isOffline = true;

        assert.equal(await visit('/'), 'network error');
        assert.equal(await visit('/i/tt1375666'), 'network error');
        assert.equal(await visit('/lists', {isInertia: true}), 'network error');
        assert.equal(await visit('/watchlist'), 'network error');
        assert.equal(await (await worker.caches.open('watchlist-cache-v1')).match('/watchlist'), undefined);
    });
}

test('saved posters are kept when the person changes', async () => {
    const poster = 'https://m.media-amazon.com/images/a.jpg';
    await (await worker.caches.open('watchlist-cache-v1')).put(poster, new Response('poster'));

    await visit('/login', {method: 'POST', isInertia: true});

    assert.ok(await (await worker.caches.open('watchlist-cache-v1')).match(poster));
});
