# NachtVanCuijk

This website is meant as sign up and information place for the event that happens every half a year
at [Koning Willem 1 College Cuijk](https://kw1c.nl/). Anybody is able to access the source code and use it to what they
want and request pull requests. Any feedback will be thought about and discussed.

## Installation

The website runs on Laravel. Requirements: PHP 8.3 or newer and Node.js.

```bash
composer install
npm install
npm run build
cp .env.example .env
php artisan key:generate
php artisan storage:link
```

Fill in the database settings in `.env`. The main database is SQL Server, which needs the `pdo_sqlsrv` PHP extension.
For local development you can set `DB_CONNECTION=sqlite`. The document root of the web server must be the `public` folder.

## Deploying

Run on the server, in this order:

```bash
composer install --no-dev --optimize-autoloader
npm ci
npm run build
php artisan optimize:clear
php artisan migrate --force
php artisan cache:clear
php artisan optimize
```

`optimize:clear` throws away the config, routes, views and cached content of the previous version; `optimize` builds
config, routes and views again. Run `cache:clear` after the migrations: it removes cache files made by the user that
deploys, which the web server might not be allowed to overwrite.

`public/.htaccess` (Apache) and `public/web.config` (IIS) let browsers keep built files and uploads for a year and other
images for a week, and compress text. Pages are never cached by the browser. Apache needs `mod_headers`, `mod_setenvif`
and `mod_deflate` for this; without them the site works, only slower. IIS needs the features "Static Content
Compression" and "Dynamic Content Compression".

## Caching

The public pages keep the settings, menu, edition, blocks, pages, games, sponsors and timeline in the cache
(`CACHE_STORE`, `file` is the best choice for one server). Every change made in the panel shows at once. A change made
straight in the database shows within 10 minutes, or at once after `php artisan cache:clear`. Free places, the number of
signups and the days left are never cached, and neither are the panel, the editor or the forms being sent. If the cache
does not work, the pages are read from the database.

## Uploaded images

The panel stores images for games, sponsors, the timeline and the page blocks in `storage/app/public`. They are served through the
`public/storage` link that `php artisan storage:link` creates, so run that once on every server. Without the link the
uploads succeed but the images do not show.

- The web server user (on IIS usually `IIS_IUSRS`) needs write access to `storage` and `bootstrap/cache`.
- Photos up to 15 MB are accepted and resized: set `upload_max_filesize` to `16M`, `post_max_size` to `100M` (several
  photos can be sent at once) and the limit of the web server to match. The `gd` (JPEG, PNG, WebP) and `exif` extensions
  are needed.
- Include `storage/app/public` in the backups, together with the database. A new deployment must not overwrite it.
- The images in `public/images` belong to the code. The panel never deletes them.

## Managing the site

In production set `APP_URL` to the address of the site (scheme and host): every link is built from it. A visit to the
same host with or without `www` is redirected there permanently; a request for any other host is refused with a 400.
So both names need DNS and a certificate.

Editions, opening and closing signups, games, sponsors and the timeline are managed in the panel (`/panel`).
Organisers can read how in [docs/edities.md](docs/edities.md) (editions) and [docs/paginas.md](docs/paginas.md) (texts and
photos of the website), both in Dutch. Developers find the layout of the code in
[docs/structuur.md](docs/structuur.md).

## E-mail

The site sends the signup confirmation and mailings to earlier visitors. Set the SMTP settings (`MAIL_*`) and `APP_URL`
in `.env`, run `php artisan migrate` for the mail tables, and let the server run `php artisan schedule:run` every minute.
Without that last step mailings are not sent. Details, including SPF, DKIM, DMARC, Linux cron and Windows Task
Scheduler, are in [docs/mail.md](docs/mail.md) (Dutch).

## Contributing to the website

There is a [Trello](https://trello.com/) page. On this page are cards of things need to be done and other information
over future features of the website. If you do want to contribue you can join the Trello board and move these cards to
start working on a project. After that you fork the project. Add the feature and execute a pull request to add the
feature to the website. This feature will then be intergrated into the website if executed properly.

[Link to trello board](https://trello.com/invite/b/ZK4vNmnt/ATTI3b329438779fb9967a6583236b5d7ac4C23F73E5/nachtvancuijk)

## Credits

This website has been made by: Justin Lama Perez

If you feel like you work deserves credit contact me at: contact@justinlamaperez.nl
