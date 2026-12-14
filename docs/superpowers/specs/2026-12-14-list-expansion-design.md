# More lists, watch progress and share images

Date: 2026-12-14
Status: approved 2026-12-14

## Intent

Curated lists exist but visitors cannot find them from the homepage, have no reason to come back to them, and shares of them show a single poster.
Surface the lists, show each person how far they are through each one, and make every shared list link look worth opening.

## Goals

- Ten new lists (plot twists, weekend mini-series, detective films, spy series, horror series, adult animation, anime, A24, "see it again for the first time", best of the 21st century) and four more picks on the "no bad episode" list.
- A lists row under the homepage search, unfinished lists first.
- Watch progress ("3 of 10") on the homepage row, the lists index and each list page, from the existing watched library (guests and members).
- On a list page: one-tap "Seen it" per title, a jump to the next unwatched title, and sharing your count.
- A generated 1200x630 share image for the lists index and each list.

## Non-goals

- Streaks, badges, points or leaderboards.
- Changing the "50 films" list, whose size is part of its title.
- Platform-specific versions of the new lists.

## Approaches considered

| | Approach | Trade-off |
|---|---|---|
| A (chosen) | Progress computed in the browser from the library already loaded there | No new tables or endpoints; works for guests; server-rendered pages show progress only after JS runs. |
| B | Progress computed on the server | Only works for members, and breaks the month-long cache of published lists. |
| C | Streaks and badges on top | More upkeep, pays off only once people already return. |

For share images: generate with Imagick during `lists:warm` and store on the public disk (chosen), rather than on request (bots would trigger remote poster downloads) or in the browser (crawlers never run it).

## Design

- Picks are chosen and worded by us; the X posts that prompted them are inspiration only.
- `PublishedListResource` gains the list's IMDb IDs; a pure JS module counts progress.
- One `ListCard.vue` is used by the homepage row and the lists index.
- Share images are a poster collage with the list title, keyed by a hash of title and posters so an edited list gets a new URL. A list without an image falls back to its first poster.
- New lists stay hidden until `lists:warm` has stored their titles.
