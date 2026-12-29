# [Movie Guru](https://movieguru.shakiltech.com)

Movie Guru is your ultimate movie companion! It’s a super-fast and minimalistic Movie detail app where you can explore
movies, series, and episodes. Find ratings from major platforms like Rotten Tomatoes and IMDB - all in one place! Built
with Laravel and Vue, Movie Guru is designed to be efficient, reliable, and easy to use.

### Why is it awesome?

- **Blazing Fast:** With two levels of caching and PHP FastCGI, Movie Guru delivers lightning-fast responses.
- **Always There for You:** No internet? No problem! Search offline, and get notified with results as soon as you're
  back online.
- **Stay in the Loop:** Get periodic updates about trending movies and shows.
- **Seamless Offline Experience:** Thanks to its service worker, you can keep exploring without interruptions.

## Table of Contents
* [Features](#features)
* [Technologies Used](#technologies-used)
* [Deploying](#deploying)
* [Contributing](#contributing)
* [Security Vulnerabilities](#security-vulnerabilities)
* [License](#license)

## Features

- **Unified Ratings:** Check ratings from all major sources in one place.
- **Clean & Minimal Design:** Focus on what matters - the content.
- **IMDB Alternative:** A fresh perspective for movie lovers.
- **Installable PWA:** Access it like a native app.
- **Offline Search:** Remember your searches and notify you when back online.
- **Trending Updates:** Periodic notifications for the hottest trends.
- **Fast & Efficient:** Two-level caching and PHP FastCGI ensure smooth performance.

## Technologies Used

- Laravel
- Vue
- [OMDB API](https://www.omdbapi.com)

## Deploying

A push to `main` goes live by itself, and the server then runs Composer.
When Composer finishes, `php artisan app:deploy` clears the caches, runs new migrations and caches again.
Within a minute the scheduler runs `lists:warm`, which stores the titles new lists need.
It does nothing on other machines.

New code is live a few seconds before its migrations run, so a migration should only add things.
Remove a column or table in a later push, once no code uses it, and back up the database first.

The configuration is cached, so after editing `.env` on the server run `php artisan optimize`.

## Contributing

Want to make Movie Guru even better? Jump in and contribute to the project!

## Security Vulnerabilities

Spotted a security issue? Reach out to Shakil Alam at [itxshakil@gmail.com](mailto:itxshakil@gmail.com). We take
security seriously and will address issues promptly.

## License

Movie Guru is open source and licensed under the [MIT license](https://opensource.org/licenses/MIT).

