# S3 File Transfer

A Pterodactyl Panel 2.0 extension that relays file uploads and downloads through S3-compatible
object storage (e.g. Aliyun OSS), so big files skip the Panel ↔ Wings connection.

It's a port of the S3 transfer feature from
[WDFunction/pterodactyl-panel](https://github.com/WDFunction/pterodactyl-panel) (1.x). It needs
the Wings fork [WDFunction/pterodactyl-wings](https://github.com/WDFunction/pterodactyl-wings),
which adds the `files/pull-from-s3` and `files/push-to-s3` endpoints.

## How it works

**Upload (极速上传):** the browser asks the Panel for a presigned PUT URL and uploads the file
straight to S3. Files over 5 MiB go up as a multipart upload instead: the browser fetches part
URLs in batches and sends four parts at a time, retrying failed parts. On completion the Panel
lists the parts (so CORS doesn't need to expose `ETag`), checks the count and size, and assembles
the object. The Panel then tells Wings to fetch the object with a presigned GET URL and write it
into the server. When it's done, Wings reports back to the Panel.

**Download (360 高速下载):** the Panel tells Wings to PUT the file to S3. Once Wings reports
success, the browser gets a link to the object, on the public base URL if one is set or as a
presigned GET otherwise.

Wings reports the result to `POST /api/remote/file-transfers/{transfer}`, and while it works,
the bytes moved so far to `POST /api/remote/file-transfers/{transfer}/progress` every two
seconds. Both are authenticated with the node token; the extension registers them on the Panel's
`daemon` middleware. The file manager shows that progress while the server receives an upload or
prepares a download.

## UI

- File manager toolbar slot: an **极速上传** button, plus progress for each upload.
- File row / right-click menu: **360 高速下载**.
- File manager toolbar slot: a **下载记录** button that opens the server's latest 50 finished
  downloads, with their links.

Both appear only when the extension is enabled in settings, and only to users with the
`file.create` (upload) or `file.read-content` (download) permission.

## Install

Download `s3-transfer.pteroext` from the
[Releases](https://github.com/WDFunction/pterodactyl-s3-transfer/releases) page or a CI
artifact, then:

```bash
php artisan p:extension:install /path/to/s3-transfer.pteroext --enable
chown -R www-data:www-data extensions public/assets/extensions
```

Then fill in the settings under **Admin → Extensions → S3 File Transfer**: endpoint, region,
bucket, access key and secret (stored encrypted), path-style, public base URL and presigned
URL lifespan. The bucket's CORS rules must allow a `PUT` from the Panel's origin (parts are PUTs
too; creating and completing multipart uploads happens server-side).

### Migrating from the 1.x fork

The 1.x fork kept its config in `.env` (`FILE_TRANSFER_S3_*`). After upgrading to 2.0 and
enabling the extension, copy those values over with:

```bash
sudo -u www-data PANEL_DIR=/var/www/pterodactyl LEGACY_ENV=/var/www/pterodactyl-1.x/.env \
    php scripts/seed-from-legacy-env.php
```

The old `file_transfers` table isn't used. The extension keeps its records in
`ext_s3_transfer_transfers`.

## Development

The SDK comes from a Panel source checkout, so clone this repository into the `extensions`
directory of a Panel 2.0 checkout:

```bash
cd panel && npm ci && npm run sdk:testing
git clone git@github.com:WDFunction/pterodactyl-s3-transfer.git extensions/s3-transfer
cd extensions/s3-transfer
npm install
npm run typecheck && npm test && npm run build
cd ../..
php artisan p:extension:doctor extensions/s3-transfer
php artisan p:extension:pack extensions/s3-transfer --output=s3-transfer.pteroext
```

CI does the same against `pterodactyl/panel` at the tag in `PANEL_REF`. Pushing a `v*` tag
publishes a release with the `.pteroext` attached.

## API

All routes live under `/api/client/servers/{server}/extensions/s3-transfer`:

| Method | Path | Permission |
| ------ | ---- | ---------- |
| `POST` | `/upload` (`filename`, `directory`, `size`) | `file.create` |
| `POST` | `/upload/{transfer}/parts` (`parts[]`) | `file.create` |
| `POST` | `/upload/{transfer}/abort` | `file.create` |
| `POST` | `/upload/{transfer}/complete` | `file.create` |
| `POST` | `/download` (`file`) | `file.read-content` |
| `GET` | `/downloads` (latest 50 finished downloads) | `file.read-content` |
| `GET` | `/transfers/{transfer}` | depends on direction |
