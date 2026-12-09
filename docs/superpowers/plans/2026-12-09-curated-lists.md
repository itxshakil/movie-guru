# Curated Lists Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Hand-picked, ranked list pages at `/lists` and `/lists/{slug}`, backed by list files in the repo, published only when every title is stored (and, for platform lists, streams on its platform in India).

**Architecture:** List files in `resources/lists/*.php` are parsed and validated by a repository into DTOs. A service joins a list with stored `movie_details` rows and decides whether it is publishable. An Artisan command `lists:warm` stores missing titles from OMDb synchronously and, with `--platforms`, refreshes WatchMode sources for platform lists. A thin controller renders two Inertia pages; the sitemap and navigation link to them.

**Tech Stack:** Laravel 13, PHP 8.5, Inertia v2 + Vue 3, Tailwind, Pest, PHPStan, Mago, Pint.

**Spec:** `docs/superpowers/specs/2026-12-09-curated-lists-design.md`

## Global Constraints

- `declare(strict_types=1);` in every PHP file; typed properties and return types; constructor property promotion; readonly DTOs.
- Thin controllers (under 30 lines per method); logic in Services and Actions; Enums in `app/Enums`; DTOs in `app/DTOs`.
- `composer lint` must pass, including Mago's class cyclomatic-complexity limit. `MovieDetailService` and `WatchModeService` are at that limit: put new branching in new classes, not in them.
- Pages never call OMDb or WatchMode. Tests for page requests call `Http::preventStrayRequests()`.
- A list file must have at least 8 entries. A list is published only when every entry is stored; a platform list also only when every pick streams on its platform.
- `lists:warm` never uses `findForBot()` or `omdb.bot_daily_budget`; default `--limit` is 300.
- Platform re-check is weekly; title warm-up is daily; list pages are cached for a month and cleared on change; new-title suggestions arrive in the monthly admin digest and are never added automatically.
- No em dashes in copy, code comments or docs; use "-".
- Run `vendor/bin/pint --dirty --format agent` after PHP edits; run the narrowest tests with `php artisan test --compact <path>`.

## Review Focus

- A request for `/lists/../../.env` or any slug outside `[a-z0-9-]+`: expect 404, and the repository never builds a file path from request input (Task 4 test).
- Stored `sources` in the legacy shape `['Netflix']` (plain strings, used by existing factories): the platform matcher treats them as "not available", never throws (Task 3 test).
- One IMDb ID that OMDb rejects or that fails to save (for example a 10.0 rating overflowing `imdb_rating decimal(2,1)`): `lists:warm` reports it, still stores the other titles, and exits non-zero (Task 5 test).
- WatchMode returns no sources for a pick (outage, exhausted quota or nothing streaming): stored sources are left untouched, so the last result stands (Task 5 test).
- A poster stored as `N/A`: the page shows the placeholder (handled by `PosterTile`; Task 6 test asserts the prop passes through unchanged).

---

### Task 1: List files, DTOs and repository

**Files:**
- Create: `app/Enums/StreamingPlatform.php`, `app/DTOs/SuggestionRules.php`, `app/DTOs/CuratedList.php`, `app/DTOs/CuratedListEntry.php`, `app/Services/CuratedListRepository.php`, `app/Exceptions/InvalidCuratedListException.php`, `config/lists.php`
- Create: `tests/Fixtures/lists/valid-list.php`, `tests/Fixtures/lists/platform-list.php`
- Test: `tests/Feature/CuratedListRepositoryTest.php`

**Interfaces:**
- Produces:
  - `enum StreamingPlatform: string { Netflix = 'netflix'; PrimeVideo = 'prime'; SonyLiv = 'sonyliv'; YouTube = 'youtube'; }` with `label(): string` ("Netflix", "Prime Video", "SonyLIV", "YouTube") and `isAvailableIn(array $sources): bool` (implemented in Task 3).
  - `final readonly class CuratedListEntry { public function __construct(public string $imdbId, public string $why) {} }`
  - `final readonly class CuratedList { public function __construct(public string $slug, public string $title, public string $intro, public string $description, public string $type, public ?StreamingPlatform $platform, public CarbonImmutable $updatedOn, public array $entries, public SuggestionRules $suggest) {} }`; `updated_on` in the file is `YYYY-MM`, parsed to the first day of that month where `$entries` is `list<CuratedListEntry>` and `$type` is one of `movie`, `series`, `mixed`.
  - `final readonly class SuggestionRules { public function __construct(public array $genres, public float $minRating, public ?string $language = null, public array $rated = []) {} }` in `app/DTOs/SuggestionRules.php`, from the file's `suggest` key (`genres` non-empty list of strings and `min_rating` required).
  - `CuratedListRepository::__construct(string $directory)`, bound in `AppServiceProvider` with `config('lists.path')` (default `resource_path('lists')`).
  - `CuratedListRepository::all(): array<string, CuratedList>` keyed by slug (file name without `.php`), sorted by file name.
  - `CuratedListRepository::find(string $slug): ?CuratedList`, looking up the slug in `all()` only.
  - `InvalidCuratedListException` thrown with the file name and the reason.

- [ ] **Step 1: Write the failing tests** in `tests/Feature/CuratedListRepositoryTest.php`, pointing the repository at `tests/Fixtures/lists` (or a temp directory per case):
  - `it loads a list file into a CuratedList in file order`: slug `valid-list`, title, intro, description, type `movie`, platform `null`, 8 entries, `entries[0]->imdbId === 'tt0111161'`.
  - `it reads the platform of a platform list`: `platform-list` has `platform === StreamingPlatform::Netflix`.
  - `it rejects a list with fewer than 8 entries`, `it rejects a duplicate imdb id`, `it rejects a malformed imdb id` (anything not matching `/^tt\d{7,9}$/`), `it rejects an unknown type`, `it rejects an unknown platform`, `it rejects a missing title`, `it rejects a missing or malformed updated_on`, `it rejects missing suggest rules`: each expects `InvalidCuratedListException` whose message names the file.
  - `it finds nothing for an unknown slug`: `find('nope')` is `null`.
- [ ] **Step 2: Run** `php artisan test --compact tests/Feature/CuratedListRepositoryTest.php`. Expected: FAIL, classes not found.
- [ ] **Step 3: Implement** the enum (cases and `label()` only), DTOs, exception, `config/lists.php` (`'path' => resource_path('lists')`), and the repository. Load files with `require` inside a closure, validate, build DTOs. Cache the parsed result with `Cache::rememberForever('curated-lists:' . <sha1 of every file's name and contents>, ...)`, so an edited file is picked up on the next request without a deploy step, and memoize per instance. Test `it picks up an edited list file without clearing the cache`.
- [ ] **Step 4: Run** the same command. Expected: PASS.
- [ ] **Step 5: Commit** `feat: load and validate curated list files`.

### Task 2: Store a title from OMDb synchronously

**Files:**
- Modify: `app/Services/MovieDetailService.php`
- Test: `tests/Feature/StoreTitleFromOmdbTest.php`

**Interfaces:**
- Produces: `MovieDetailService::storeFromOmdb(string $imdbId): ?MovieDetail`. It fetches through the existing `fetchFromOmdb()`, validates with `isValidDetail()`, saves with `save()` in the same call (no `defer()`), counts no view, and returns `null` when OMDb has no valid detail.

- [ ] **Step 1: Write the failing tests:**
  - `it stores a title from omdb before returning it`: `Http::fake(['omdbapi.com/*' => Http::response([...'Title' => 'The Shawshank Redemption', 'imdbID' => 'tt0111161', 'Response' => 'True' ...])])`; result is a `MovieDetail`; `assertDatabaseHas('movie_details', ['imdb_id' => 'tt0111161', 'views' => 0])`.
  - `it returns null and stores nothing when omdb has no such title`: response `['Response' => 'False', 'Error' => 'Incorrect IMDb ID.']`; result `null`; `assertDatabaseMissing`.
  - `it does not spend the crawler budget`: after the call, `BotFetchBudget` still reports its full daily budget.
- [ ] **Step 2: Run** `php artisan test --compact tests/Feature/StoreTitleFromOmdbTest.php`. Expected: FAIL, method not defined.
- [ ] **Step 3: Implement** `storeFromOmdb()` as a single guard plus `save()`. Run `vendor/bin/mago lint app/Services/MovieDetailService.php`; if the class trips the complexity limit, move `storeFromOmdb()` into a new `app/Actions/StoreTitleFromOmdb.php` with `handle(string $imdbId): ?MovieDetail` and make `save()`/`isValidDetail()` reachable by injecting `OMDBApiService` and `OmdbDetailMapper` directly, keeping one save path.
- [ ] **Step 4: Run** the tests. Expected: PASS.
- [ ] **Step 5: Commit** `feat: store a title from OMDb synchronously for list warm-up`.

### Task 3: Decide which lists are published

**Files:**
- Modify: `app/Enums/StreamingPlatform.php` (add `isAvailableIn()`)
- Create: `app/DTOs/PublishedList.php`, `app/Services/CuratedListService.php`
- Test: `tests/Feature/CuratedListServiceTest.php`

**Interfaces:**
- Consumes: `CuratedListRepository::all()`, `find()`; `CuratedList`.
- Produces:
  - `StreamingPlatform::isAvailableIn(array $sources): bool`: true when any element is an array whose `availability.region` is `IN` and whose `availability.name` (case-insensitive) is one of the platform's WatchMode names. YouTube also requires `availability.type === 'free'`. Platform-to-name mapping lives in the enum (`Netflix` -> `['Netflix']`, `PrimeVideo` -> `['Prime Video', 'Amazon Prime']`, `SonyLiv` -> `['SonyLIV']`, `YouTube` -> `['YouTube']`); confirm the exact names against WatchMode's `/sources/` list before finishing.
  - `final readonly class PublishedList { public function __construct(public CuratedList $list, public array $titles, public ?CarbonImmutable $checkedOn) {} }` where `$titles` is `list<array{rank: int, why: string, movie: MovieDetail}>` in file order.
  - `CuratedListService::published(string $slug): ?PublishedList`, with one `whereIn('imdb_id', ...)` query selecting `imdb_id, title, year, poster, type, imdb_rating, genre, sources, source_last_fetched_at`. It returns `null` when the slug is unknown, any entry is not stored, or (for a platform list) any title fails `isAvailableIn`. `checkedOn` is the oldest `source_last_fetched_at` among a platform list's titles, otherwise `null`.
  - `CuratedListService::publishedLists(): list<PublishedList>`.
  - `CuratedListService::missing(CuratedList $list): list<string>` (IMDb IDs not stored) and `CuratedListService::unavailable(CuratedList $list): list<string>` (stored titles not on the platform), for the command's report.

- [ ] **Step 1: Write the failing tests** (factories for `MovieDetail`; repository bound to a temp directory with list files written by the test):
  - `it publishes a list whose titles are all stored, in file order with ranks from 1`.
  - `it does not publish a list with one title not stored`: `published()` is `null`; `missing()` returns that ID.
  - `it publishes a platform list only when every title streams there in india`: one title with `sources` holding Netflix in `IN` and one without: `null`; then both with Netflix: published, `checkedOn` equals the older `source_last_fetched_at`.
  - `it treats legacy string sources as not available`: `sources => ['Netflix']` gives `null`, no exception.
  - `it requires a free source for youtube lists`: YouTube with `type => 'rent'` is not available; `type => 'free'` is.
  - `publishedLists lists only publishable lists`.
- [ ] **Step 2: Run** `php artisan test --compact tests/Feature/CuratedListServiceTest.php`. Expected: FAIL.
- [ ] **Step 3: Implement** the enum method, DTO and service. Cache `published()` and `publishedLists()` results for a month under keys starting `curated-lists:published:`, and add `CuratedListService::forgetPublished(): void` that clears them (use a cache tag-free approach: a version number stored in the cache and included in every key, bumped by `forgetPublished()`). Test `forgetPublished makes the next call see newly stored titles`.
- [ ] **Step 4: Run** the tests. Expected: PASS.
- [ ] **Step 5: Commit** `feat: publish curated lists only when complete and available`.

### Task 4: Refresh streaming sources as one shared action

**Files:**
- Create: `app/Actions/RefreshStreamingSources.php`
- Modify: `app/Actions/RecordTitleView.php` (call the new action instead of its private `refreshSources()`)
- Test: `tests/Feature/RefreshStreamingSourcesTest.php`; existing `tests/Feature/DetailControllerTest.php` must still pass unchanged.

**Interfaces:**
- Produces: `RefreshStreamingSources::handle(string $imdbId): bool`. It calls `WatchModeService::getTitleSources($imdbId, ['IN'])` and, when the result is not empty, updates `sources` and `source_last_fetched_at` on the stored title and returns `true`. An empty result leaves the row untouched and returns `false`.

- [ ] **Step 1: Write the failing tests** (WatchMode faked as in `DetailControllerTest`):
  - `it saves india sources and the fetch time`.
  - `it leaves stored sources untouched when watchmode returns nothing`: existing `sources` and `source_last_fetched_at` unchanged; returns `false`.
- [ ] **Step 2: Run** `php artisan test --compact tests/Feature/RefreshStreamingSourcesTest.php`. Expected: FAIL.
- [ ] **Step 3: Implement** the action by moving `RecordTitleView::refreshSources()` into it; `RecordTitleView` injects it.
- [ ] **Step 4: Run** `php artisan test --compact tests/Feature/RefreshStreamingSourcesTest.php tests/Feature/DetailControllerTest.php`. Expected: PASS.
- [ ] **Step 5: Commit** `refactor: share the streaming source refresh between title views and lists`.

### Task 5: `lists:warm` command and schedule

**Files:**
- Create: `app/Console/Commands/WarmCuratedLists.php`
- Modify: `routes/console.php`
- Test: `tests/Feature/Console/WarmCuratedListsTest.php`

**Interfaces:**
- Consumes: `CuratedListRepository::all()`, `MovieDetailService::storeFromOmdb()` (or `StoreTitleFromOmdb::handle()`), `CuratedListService::missing()` and `unavailable()`, `RefreshStreamingSources::handle()`.
- Produces: `lists:warm {--limit=300} {--platforms}`. Without `--platforms` it stores missing titles across all lists, stopping after `--limit` OMDb fetches. With `--platforms` it also refreshes sources for every title on platform lists. It prints one line per failed ID ("Could not store tt... for list {slug}"), per unavailable pick ("{title} is not on {platform label} in India (list {slug})"), and per unpublished list, then exits `1` if any list is unpublished, else `0`.

- [ ] **Step 1: Write the failing tests** (OMDb and WatchMode faked, `Http::preventStrayRequests()`):
  - `it stores every missing title and exits successfully`.
  - `it skips titles already stored`: `Http::assertSentCount` matches only the missing ones.
  - `it reports a bad id, still stores the rest and fails`: one ID returns `Response: False`; others stored; output names the ID and list; exit code `1`.
  - `it keeps going when one title cannot be saved`: make one save throw (for example a `QueryException` for the `imdb_rating` overflow); the next ID is still stored; exit code `1`.
  - `it stops after the limit`: `--limit=2` with 5 missing makes exactly 2 OMDb requests and exits `1`.
  - `it refreshes platform sources only with the platforms option`: no WatchMode request without `--platforms`; with it, sources saved for platform-list titles.
  - `it names a pick that left its platform`: output includes the title and "Netflix"; exit `1`.
  - `it keeps the last result when watchmode returns nothing`: stored Netflix sources stay, list stays published, exit `0`.
- [ ] **Step 2: Run** `php artisan test --compact tests/Feature/Console/WarmCuratedListsTest.php`. Expected: FAIL.
- [ ] **Step 3: Implement** the command (catch `Throwable` per ID, `report()` it, continue; call `CuratedListService::forgetPublished()` at the end of a run that stored a title or refreshed sources). Schedule in `routes/console.php`: `Schedule::command('lists:warm')->dailyAt('03:00')->timezone('Asia/Kolkata');` and `Schedule::command('lists:warm --platforms')->weekly()->sundays()->at('03:30')->timezone('Asia/Kolkata');`.
- [ ] **Step 4: Run** the tests. Expected: PASS.
- [ ] **Step 5: Commit** `feat: warm curated lists from OMDb and check platform availability`.

### Task 6: List pages

**Files:**
- Create: `app/Http/Controllers/CuratedListController.php`, `resources/js/Pages/Lists/Index.vue`, `resources/js/Pages/Lists/Show.vue`
- Modify: `routes/web.php` (next to the mood routes), `app/DTOs/PageMeta.php` (add `forList()`)
- Test: `tests/Feature/CuratedListPagesTest.php`

**Interfaces:**
- Consumes: `CuratedListService::published()`, `publishedLists()`.
- Produces:
  - Routes `GET /lists` named `lists.index` and `GET /lists/{slug}` named `lists.show` with `->where('slug', '[a-z0-9-]+')`.
  - `PageMeta::forList(CuratedList $list, string $canonical, ?string $image): self`, image falling back to the site default when the first poster is missing or `N/A`.
  - Inertia `Lists/Index` props: `lists: list<{slug, title, intro, platform: ?string, posters: list<string>}>` (first 4 posters), `meta`.
  - Inertia `Lists/Show` props: `list: {slug, title, intro, platform: ?string, checkedOn: ?string (Y-m-d), updatedOn: string (e.g. "December 2026")}`, `titles: list<{rank, why, imdb_id, title, year, poster, imdb_rating, type}>`, `meta`.

- [ ] **Step 1: Write the failing tests** (lists written to a temp directory, titles from factories, `Http::preventStrayRequests()`):
  - `the index shows only published lists`: `assertInertia` component `Lists/Index`, `lists` has the complete list and not the incomplete one.
  - `a list page shows its titles in order with rank, why and rating`: component `Lists/Show`, `titles.0.rank` is 1, `titles.0.imdb_id`, `titles.0.why`, `titles.0.imdb_rating`.
  - `a list page passes an N/A poster through unchanged` (the component shows the placeholder).
  - `a list page shows when it was last updated`: `list.updatedOn` is "December 2026" for `updated_on => '2026-12'`.
  - `a platform list shows its check date`: `list.checkedOn` equals the oldest `source_last_fetched_at` date.
  - `an unknown, incomplete or unavailable list is not found`: each returns 404.
  - `a slug outside letters, digits and dashes is not found`: `/lists/..%2F.env` and `/lists/Top_10` return 404.
  - `a list page renders its meta on the server`: `assertSee` the list title in `<title>` and the canonical `https://.../lists/{slug}`.
- [ ] **Step 2: Run** `php artisan test --compact tests/Feature/CuratedListPagesTest.php`. Expected: FAIL.
- [ ] **Step 3: Implement** the controller (`index`, `show`; `abort_if($published === null, 404)`), `PageMeta::forList`, and the two Vue pages in `BaseLayout`, following `MoodDiscovery.vue`. `Show.vue` renders a header (title, intro, "Updated {Month Year}", and "Checked on {date}" for platform lists) and an ordered list of compact entry cards: a horizontal row with the rank number, a small poster (about 72px wide, linking to the title page, `N/A` falling back to the placeholder), title, year, rating and the `why` line. Cards fade and rise slightly as they enter the viewport and lift a little on hover; wrap both in `motion-safe:` so reduced-motion visitors get none. Read the `modern-web-guidance` skill for the entrance effect (prefer CSS scroll-driven animation or IntersectionObserver over a library). `Index.vue` renders one card per list with its first posters, linking to `lists.show`. Read the `inertia-vue-development` and `tailwindcss-development` skills first.
- [ ] **Step 4: Run** the tests and `npm run build`. Expected: PASS and build succeeds.
- [ ] **Step 5: Check in a browser** at `http://movie-guru.test/lists` and one list page, light and dark mode, phone and desktop widths; fix anything that looks off.
- [ ] **Step 6: Commit** `feat: curated list pages`.

### Task 7: Sitemap and navigation

**Files:**
- Modify: `app/Console/Commands/SitemapGenerator.php`, `resources/js/Layouts/navItems.js`, `resources/js/Layouts/AppFooter.vue`
- Test: `tests/Feature/Console/SitemapGeneratorTest.php` (create if absent)

**Interfaces:**
- Consumes: `CuratedListService::publishedLists()`.
- Produces: sitemap entries `/lists` and `/lists/{slug}` for published lists only, each list with `lastmod` set to its `updatedOn`; nav item `{label: 'Lists', short: 'Lists', route: 'lists.index', match: (url) => url.startsWith('/lists'), icon: <an existing icon component in resources/js/Components/Icons>}` after Mood; footer link "Lists" after Mood.

- [ ] **Step 1: Write the failing test** `the sitemap lists published curated lists only`: run `sitemap:generate`, read `public/sitemap.xml` (write to a temp path or restore it afterwards), assert `/lists` and the published slug are present with `<lastmod>` of its `updated_on` month, and the unpublished slug is absent.
- [ ] **Step 2: Run** `php artisan test --compact tests/Feature/Console/SitemapGeneratorTest.php`. Expected: FAIL.
- [ ] **Step 3: Implement** the sitemap entries, nav item and footer link.
- [ ] **Step 4: Run** the test, `npm run build`, `npm run test:js`. Expected: PASS.
- [ ] **Step 5: Commit** `feat: link curated lists from the sitemap and navigation`.

### Task 8: Monthly suggestions in the admin digest

**Files:**
- Create: `app/Services/ListSuggestionService.php`, `app/DTOs/ListSuggestions.php`
- Modify: `app/DTOs/AdminDigestData.php` (add `public array $listSuggestions = []`), `app/Services/AdminDigestService.php` (fill it for the `monthly` type only), the admin digest email view in `resources/views/emails/` (new "New picks for your lists" section, hidden when empty)
- Test: `tests/Feature/ListSuggestionServiceTest.php`, and extend the existing admin digest test

**Interfaces:**
- Consumes: `CuratedListRepository::all()`, `SuggestionRules`, `StreamingPlatform::isAvailableIn()`.
- Produces:
  - `final readonly class ListSuggestions { public function __construct(public CuratedList $list, public array $titles) {} }` with `$titles` as `list<MovieDetail>` (at most 5, highest rating first).
  - `ListSuggestionService::forPeriod(CarbonImmutable $start, CarbonImmutable $end): list<ListSuggestions>`, only lists with at least one suggestion. One query per list over `movie_details` with `created_at` in the period, `type` matching (skipped for `mixed`), any `genre like %X%`, `imdb_rating >= max(min_rating, lowest rating among the list's stored picks)` (strictly above the lowest pick), optional `details->Language like %X%`, optional `details->Rated in (...)`, `imdb_id not in` the list; platform filtering in PHP on the stored `sources`.

- [ ] **Step 1: Write the failing tests:**
  - `it suggests matching titles stored during the period, best rated first, at most five`.
  - `it skips titles already on the list, outside the period, of the wrong type or genre, or not above the lowest pick`.
  - `it applies the language and rating rules` (a Hindi rule excludes an English title; a `rated: [U, PG]` rule excludes an `A` title).
  - `it only suggests titles on the platform for platform lists`.
  - Digest: `the monthly digest lists suggestions per list` and `the weekly digest has none`.
- [ ] **Step 2: Run** `php artisan test --compact tests/Feature/ListSuggestionServiceTest.php` and the digest test. Expected: FAIL.
- [ ] **Step 3: Implement** the service, DTO, digest data, and the email section (list title, then each suggestion's title, year, rating and a link to its Movie Guru page).
- [ ] **Step 4: Run** the tests. Expected: PASS.
- [ ] **Step 5: Commit** `feat: suggest new titles for curated lists in the monthly digest`.

### Task 9: Launch lists

**Files:**
- Create: 12 files in `resources/lists/`: `films-to-see-in-your-lifetime.php` (50 entries), `top-10-thrillers.php`, `top-10-indian-family-movies.php`, `family-movies-on-netflix-india.php` (platform `netflix`), `family-movies-on-prime-video-india.php` (`prime`), `family-movies-on-sonyliv.php` (`sonyliv`), `free-family-movies-on-youtube.php` (`youtube`), `date-night-movies-for-couples.php`, `movies-to-watch-with-friends.php`, `movies-that-make-you-think.php`, `rom-coms-worth-rewatching.php`, `tv-series-without-a-bad-episode.php` (type `series`).
- Test: `tests/Feature/LaunchListsTest.php`

- [ ] **Step 1: Write the failing test** `every list in resources/lists is valid`: the real repository's `all()` returns 12 lists without throwing; "top-10" slugs have exactly 10 entries; the lifetime list has 50; others have 10 to 20.
- [ ] **Step 2: Run** `php artisan test --compact tests/Feature/LaunchListsTest.php`. Expected: FAIL (no files).
- [ ] **Step 3: Write the lists** with `updated_on => '2026-12'` and `suggest` rules that match each list's theme: our own selection, order, titles, intros and one-sentence `why` lines; nothing copied from the two X posts. Family lists hold only titles suitable for all ages. Platform lists hold titles believed to stream there in India; `lists:warm --platforms` on production is the real check.
- [ ] **Step 4: Run** the test and `composer lint`, `composer test`. Expected: PASS.
- [ ] **Step 5: Commit** `feat: twelve launch lists`.
- [ ] **Step 6: Hand-off note for the owner** (in the final summary, not a file): after deploy, run `php artisan lists:warm --platforms` on production, fix any IDs or picks it names, and re-run until it exits 0.
