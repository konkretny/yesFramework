# yesFramework - LEGACY

> **Project status: legacy.** yesFramework is no longer actively developed, but it still gets an update from time to time. There is no release schedule.

Simple framework in PHP.
Enjoy! :)

More information: https://yesframework.com

Version 4.1.0
https://konkretny.pl

## Requirements

PHP 8.4 or newer (tested on 8.4, 8.5 and 8.6).

## Installation

```
composer create-project konkretny/yesframework my-app
```

Then copy `.env.example` to `.env` and fill it in.

Upgrading from 3.x? Version 4.0.0 has breaking changes: see the [download page](https://yesframework.com/download).

## Security basics

- Set the web server's document root to `public/`. If you cannot, the `.htaccess` in the main folder sends every request there.
- Keep `APP_ENV="production"` on a live server. Use `development` only locally: it shows error details.
- Escape every variable in views: `<?= e($value) ?>`.
- Put `<?= csrf_field() ?>` in every form that sends data (POST, PUT, PATCH, DELETE). AJAX requests can send the token in the `X-CSRF-Token` header. Requests without a valid token get 403.
- Call `Session::regenerate()` after login and logout.
- Set `APP_SECRET` to random text (32+ characters) and limit forms and expensive pages with `RateLimiter`.
- The `var` folder (cache, limits, error log) must be writable by PHP and must stay outside `public/`.
- Use `csrf: false` in `#[Route]` only for addresses called by other programs, and check a secret key there.
- Pass user data to the database only as query parameters. Table and column names from the user go through `$db->identifier($name, $allowedNames)`.

## Disclaimer

yesFramework is a hobby project, developed and shared for free, outside any business activity.

- It is provided **"as is"**, without any warranty. It may contain bugs, including security vulnerabilities.
- **You use it entirely at your own risk.** You are responsible for reviewing, testing and securing every application you build with it, and for making that application comply with the law (for example data protection rules).
- To the maximum extent permitted by applicable law, the author is **not liable for any damage**, direct or indirect, including data loss, security breaches, lost profits or downtime, resulting from using or being unable to use this software.
- There is no obligation to provide support, updates or security fixes.

This notice summarises the license and does not replace it. The full terms are in [LICENSE.md](LICENSE.md) (MIT).
