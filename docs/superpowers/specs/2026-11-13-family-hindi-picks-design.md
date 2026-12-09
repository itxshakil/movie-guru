# Picks: "what should we watch tonight?" for families, in Hindi

Date: 2026-11-13
Status: draft, awaiting approval

## Intent

Many visitors arrive without a title in mind.
They know the situation ("watching with my parents and kids", "something in Hindi", "we have Prime") but not the movie.
Movie Guru today only answers "tell me about title X", so these visitors bounce.
The growth strategy (`docs/growth-strategy.md`) shows the audience is mostly India, Pakistan and the Gulf, sessions average about 20 seconds, and failed searches for popular Hindi titles are common.

Picks answers the situation instead of the title: a three-tap chooser that returns a short, confident list of titles that are family-safe, in the chosen language, and streamable on the chosen service in India.

Success looks like:
- Longer sessions and more detail-page views per visit from people who start at Picks.
- New organic traffic from searches like "family movies in Hindi on Netflix", which we capture none of today.
- More clicks on "where to watch" and affiliate links, because every pick is something the visitor can actually stream.

## Goals

- Answer "who's watching + language + where" with 6 to 24 good titles in one or two taps.
- Make "family" mean the Indian certificate (CBFC U / UA), not a genre guess.
- Every combination has a clean, server-rendered URL with proper meta, so it can rank and preview well when shared on WhatsApp.
- Stay inside the WatchMode credit budget with room to spare.

## Non-goals

- Dubbed-audio availability ("English film with Hindi audio").
  WatchMode does not expose audio tracks, so v1 covers titles whose primary language is the chosen one.
- TV series. v1 is movies only (`types=movie`); series can follow once the movie flow proves itself.
- Personalisation from the user's library or watch history.
- Replacing or merging `/mood`. Mood stays as is; Picks is a separate entry point.

## Anti-goals

- Showing a title that is not suitable for the chosen audience. A short, safe list beats a long, risky one.
  When a title has no usable rating, it is excluded from Family and Kids, never guessed in.
- Recreating the thin-page problem from the growth doc. Combinations with too few results must not be indexed.
- Calling WatchMode during a page request. Pages read only our own database.

## Constraints

- Data source is WatchMode only (decision: approach B). No TMDB or other new vendor.
- WatchMode plan is unknown.
  This design assumes the free plan: 2,500 credits/month, streaming data for 3 enabled countries, 120 requests/minute.
  All budgets below are config values, so a paid plan just raises them.
- **Licensing risk, for the owner to decide:** the WatchMode free plan is "non-commercial use, with attribution".
  Movie Guru runs AdSense and affiliate links, which is commercial use.
  This risk exists today for the current "where to watch" feature; Picks increases our dependence on it.
  `WatchModeClient` rotating several keys to stretch quota sits on top of the same risk.
- Free-plan terms require cached WatchMode data to be refreshed or deleted within 30 days.
- India (`IN`) must be an enabled region on every configured WatchMode key (see Risks).
- Project rules: thin controllers, logic in Services and Actions, Jobs for heavy work, Form Requests or typed route binding for input, API Resources for JSON, Pest tests, `declare(strict_types=1)`.

## Approaches considered

| | Approach | Trade-off |
|---|---|---|
| A | Filter our own `movie_details` catalog | No new calls, but the catalog only holds titles someone already searched for, so "Hindi + family" returns a handful of films. |
| **B (chosen)** | **WatchMode `list-titles` + title details, synced into our DB** | **Uses the existing vendor and real India streaming data; per-title details calls cost credits and the free plan is tight.** |
| C | TMDB discover API | Best filtering (original language, CBFC certificate, India providers), but adds a new vendor and key. |

The owner picked B to avoid adding a vendor.
An earlier concern with B was that WatchMode has no age certificates.
Its title details endpoint does return `content_ratings` per country (e.g. `{"IN": "U"}`), so B can still define "family" by the Indian certificate.

## How it works

### The key budgeting idea: pay per title, not per combination

A combination is audience x language x service.
Certificates and languages are facts about a title, so they are fetched once per title and stored.
Service availability comes cheaply from list calls (one credit returns up to 250 titles).
Every combination is then answered by a plain query on our own tables.
The number of combinations offered on the site never changes the WatchMode bill.

### Sync (scheduled job, weekly)

`SyncPickTitles` job, run weekly from `routes/console.php` (Asia/Kolkata, off-peak), also runnable via an artisan command with `--dry-run`.

For each configured language (v1: `hi`, `en`):
1. One base call: `list-titles?types=movie&regions=IN&languages={lang}&sort_by=popularity_desc&limit=250`.
2. One call per configured service: same params plus `source_ids={id}`.
   Service ids are resolved by name from the already-cached `WatchModeService::getSources()` (Netflix, Prime Video, JioHotstar; names in config).
3. One call for free services: same params plus `source_types=free`.
4. Upsert titles from step 1; replace each title's service membership from steps 2 and 3.
5. Fetch title details (by WatchMode id, 1 credit each) only for titles with no details yet or details older than 25 days, capped per run by config.
   Store `content_ratings.IN`, `us_rating`, `original_language`, `genre_names`, `poster`, `user_rating`.
6. Delete titles not seen in any list for 30 days (licensing rule).
7. The details response already includes `trailer`, so the sync also writes the existing `watchmode.trailer.{imdbID}` cache for each title with an `imdb_id`.
   Without this, every pick opened on `/i/{imdbID}` would cost a second details credit for the trailer.
   `movie_details.sources` is not touched; that stays owned by the existing detail-page flow.

Credit math on the free plan, 2 languages x 3 services:
- List calls: 2 x (1 + 3 + 1) = 10 credits per run, about 45/month.
- Details: at most 500 unique titles, each refreshed about once a month, about 500/month.
- Total about 550/month, leaving about 1,950 for the existing sources and trailer lookups.
  Current usage of those is unknown (see Risks).

### Data model

New tables, kept apart from `movie_details` so the 30-day WatchMode retention rule never touches OMDB data:

`pick_titles`
- `id`, `watchmode_id` (unique), `imdb_id` (indexed, nullable), `title`, `year`, `poster`, `original_language` (indexed), `primary_language` (indexed, the language list it came from), `certificate_in` (nullable), `us_rating` (nullable), `audience_rating` (indexed, derived, see below), `genre_names` (json), `user_rating`, `popularity_percentile` (indexed), `details_fetched_at`, `last_listed_at`, timestamps.

`pick_title_service`
- `pick_title_id` (constrained, cascade on delete), `service` (string, the config key such as `netflix` or `free`), unique on the pair, indexed on `service`.

Titles without an `imdb_id` are stored but never shown, since every pick links to `/i/{imdbID}`.

### Audience rules

Derived once at sync time into `audience_rating`, so page queries are simple:
- `kids`: IN certificate `U`. Fallback when no IN certificate: US `G`, `TV-Y`, `TV-G`.
- `family`: everything in `kids`, plus IN `UA` and `UA 7+`. Fallback: US `PG`, `TV-Y7`, `TV-PG`.
- `everyone`: any rating, including none.

The exact strings WatchMode returns for CBFC ratings (for example "U/A", "UA", "UA 7+", "UA13+") are unknown until the verification step; the mapping is a single enum method with tests so it is easy to adjust.
A title with no IN certificate and no US rating is `everyone` only.

### Pages

Routes (Inertia, server-rendered meta via `PageMeta`):
- `GET /picks`: the chooser. Three rows of chips, plus the most popular combination preloaded so the page is never empty.
- `GET /picks/{audience}/{language}/{service}`: results. All three segments are backed enums with implicit route binding, so invalid values 404.
  Example: `/picks/family/hindi/netflix`, `/picks/kids/hindi/any`, `/picks/family/english/free`.

```
Who's watching?   [Family] [Kids] [Everyone]
Language?         [Hindi] [English]
Where?            [Netflix] [Prime Video] [JioHotstar] [Free] [Any]

Family movies in Hindi on Netflix          18 picks
[poster] Title (2019)  U  ★ 7.8  Netflix
...
Streaming data by Watchmode
```

Results are ordered by `popularity_percentile`, then `user_rating`, capped at 24.
Each card shows the certificate badge and service name and links to `/i/{imdbID}`, which already shows the trailer and "where to watch".
Selecting a chip navigates to the matching URL (Inertia visit, preserve scroll), so every state is shareable.

When a combination has fewer than 6 results, the page offers one-tap widenings ("Any service", "Everyone") instead of a dead end.

### SEO and meta

- `PageMeta::forPicks(...)` builds title and description, e.g. "Family movies in Hindi on Netflix (India)".
- Combinations with 6 or more results are indexable and added to the sitemap by `SitemapGenerator`.
- Combinations with fewer are served with `noindex` and left out of the sitemap.
- The threshold is a config value.

### Entry points

- Home page: a prominent "Not sure what to watch?" block linking to `/picks` with the three most useful combinations as shortcut chips.
- Navigation: a "Picks" item next to Mood.
- Search "couldn't find" page: link to `/picks` so failed searches have somewhere to go.

### Analytics

GA4 events `picks_select` (audience, language, service) and `picks_open_title` (position, imdb id), matching the existing `play_trailer` event style, so the success metrics above can be measured.

## Code layout (per project rules)

- `app/Enums/PickAudience.php`, `PickLanguage.php`, `PickService.php`.
- `app/Services/WatchModeService.php`: add `listTitles(...)` and `getTitleDetails(...)`, reusing `WatchModeClient`.
- `app/Services/PickCatalogService.php`: the sync logic (list, upsert, membership, details, pruning) and audience derivation.
- `app/Jobs/SyncPickTitles.php` (idempotent) and an artisan command wrapping it with `--dry-run`.
- `app/Models/PickTitle.php` with scopes `forAudience`, `inLanguage`, `onService`, `showable`.
- `app/Http/Controllers/PicksController.php` with `index` and `show` only; data shaping in a ViewModel.
- `resources/js/Pages/Picks.vue`, reusing the existing movie card and chip/button components.
- `config/picks.php`: languages, services, details cap per run, indexable threshold, refresh cadence.

## Testing

- Unit: audience derivation for every rating string and fallback; enum route values.
- Feature: sync job against `Http::fake()` WatchMode responses (upsert, membership replace, details cap, 30-day prune, no calls when nothing is stale); `/picks` and a results page render the right titles; invalid segments 404; `noindex` below threshold; sitemap inclusion; no WatchMode HTTP call during any page request.

## Risks and assumptions to verify first

The first plan task is a verification run, before any UI work.
It needs the production WatchMode key, which only the owner has, and costs about 25 credits.

1. **Region per key.** `WatchModeClient` picks a random key per call.
   If `IN` is not enabled on every configured key, list calls fail or return nothing depending on the key picked.
   Verify with `/v1/regions/` per key; if not all keys have `IN`, pin Picks calls to a dedicated key in config.
2. **Hindi coverage.** How many titles `languages=hi&regions=IN` returns, and whether "primary language" includes dubbed titles (compare with `original_language` from details).
3. **Certificate coverage and format.** On 20 sampled Hindi titles, how many have `content_ratings.IN`, and the exact strings used.
   If coverage is low, Family and Kids lists may be too short; the US-rating fallback is the mitigation, and the owner should know the real numbers before launch.
4. **Current credit usage.** Read `/v1/status/` to see how much of the monthly quota existing features already use.
5. **Plan and licensing.** Which plan the production key is on; see Constraints.

The artisan command's `--dry-run` mode doubles as this verification: it prints counts per language and service, certificate coverage, rating strings seen, and credits used, without writing.

**Checkpoint.** The plan pauses after the dry run and the owner reviews the numbers before any table, page or UI work starts.
Default go rule (designer's call): go ahead if Hindi Family has at least 60 titles across all services; otherwise revisit the audience mapping or the fallback with the owner before building pages.
It also confirms whether the 2,500-credit quota is per key or pooled, and the credit caps in `config/picks.php` are set from the measured existing usage.
Detail-page traffic from Picks adds `getTitleSources` calls (monthly per title, about 500/month at most) on top of the sync; the budget must cover both.

## Calls made by the designer (not decided by the owner)

- Free-plan budget as the default, configurable upward.
- Movies only; languages Hindi and English; services Netflix, Prime Video, JioHotstar, Free, Any.
- Audiences Family, Kids, Everyone (not Couple or Solo).
- Weekly sync; 6-result indexability threshold; 24-result cap.
- Separate `pick_titles` tables instead of new columns on `movie_details`.
- Strict exclusion of unrated titles from Family and Kids.

## Left to the builder

- Exact chip and card styling, matching existing components.
- ViewModel shape and Resource for any JSON response.
- Sitemap integration details inside `SitemapGenerator`.
