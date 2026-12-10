# File Storage with limited retention

A Laravel application that stores PDF and DOCX files for 24 hours.

- **Upload** page: asynchronous upload (multi-select and drag-and-drop, one request per file, per-file
  progress in an upload panel), up to 10 MB per file, plus the three most recently uploaded files.
- **My files** page: every active file with the time it has left, download and delete (with a confirmation).
- Files are deleted automatically 24 hours after upload.
- Every deletion, manual or automatic, publishes an "email notification" message to RabbitMQ,
  addressed to `FILES_NOTIFY_EMAIL`. Sending the actual email is out of scope.

Stack: PHP 8.3, Laravel 12, MySQL 8.4, RabbitMQ 3, MinIO (S3-compatible storage), Bootstrap 5, jQuery,
Docker Compose.

## Requirements

- Docker with Docker Compose v2. PHP, Composer and Node are **not** needed on the host.
- Free ports 8080, 9000, 9001 and 15672 (see [Configuration](#configuration) to change them).

## Setup

```bash
git clone <repository-url> file-retention-storage
cd file-retention-storage
cp .env.example .env
docker compose up -d --build
```

The first build takes a few minutes. Database migrations run automatically when the `app` container
starts, and the storage bucket is created by the one-shot `minio-init` service.

Check that everything is up (all services `healthy`):

```bash
docker compose ps
```

To run migrations by hand: `docker compose exec app php artisan migrate --force`.

## URLs

| What | URL | Login |
|---|---|---|
| Upload | http://localhost:8080 | none |
| My files | http://localhost:8080/files | none |
| RabbitMQ management UI | http://localhost:15672 | `app` / `secret` |
| MinIO console | http://localhost:9001 | `minioadmin` / `minioadmin` |

## Using the app

- **Upload**: drop PDF or DOCX files on the drop zone, or click it (tap on phones) to choose files. Each file
  uploads on its own; the upload panel shows progress, a check mark when done, or the reason a file was
  rejected (wrong type, larger than 10 MB). New files appear at the top of **Recently uploaded**.
- **My files**: 20 files per page, newest first. The bar in **Expires in** shows how much of the 24 hours
  is left and turns orange in the last quarter. Download opens a short-lived link; Delete asks for
  confirmation, then removes the file at once and sends the notification.
- Delete also works from **Recently uploaded** on the Upload page. The sidebar (tab bar on phones) shows how
  many files are active.
- **Preview**: click (tap) anywhere on a file row in My files or Recently uploaded, or Tab to the file name and
  press Enter, to open the file in a popup; Download and Delete in the row keep their own action. PDFs render
  page by page. Word (DOCX) files get a simplified preview: the text, tables, lists and images are laid out
  as HTML, so the layout may differ from Word, and a notice above the pages says so (Download gives the
  original). On wide screens the popup opens at fit to width with zoom from 50 to 300 %; on phones it is
  full screen with pinch to zoom. Escape or Close returns to the row. If the file expired or was deleted meanwhile, the popup closes, the row
  goes away and a snackbar says so.

![Upload page at 1440 px](docs/screenshots/upload-1440.png)

![My files at 1440 px](docs/screenshots/my-files-1440.png)

<img src="docs/screenshots/my-files-393.png" alt="My files on a 393 px phone" width="262">

### Design notes

- **Theme.** "Ephemera": dark only, built on Bootstrap 5 (`data-bs-theme="dark"`). Colour, type, spacing,
  radius and shadow tokens are CSS custom properties in `resources/css/app.css`. Iris blue (`#a8b0ff`) is the
  accent, green is used only for success, and orange marks files close to deletion.
- **Type and icons.** Figtree (400/500/600) and Bootstrap Icons, bundled by Vite (no external requests). The
  layout preloads the font files and Figtree uses `font-display: optional` with a size-matched fallback, so
  the first paint already has the final fonts and nothing moves (layout shift 0 on first load).
- **Navigation.** Turbo Drive (`@hotwired/turbo`, bundled): links and the pager swap the page body without
  reloading the document, with a 3 px accent progress bar for slow visits. Pages are never shown from Turbo's
  cache (back/forward fetches them again), so lists are always current. The upload panel and the snackbars
  stay across pages: an upload keeps going on My files, and the page refreshes in place when it finishes.
- **Layout.** From 768 px: a sidebar with the Upload button, navigation and the active file count, next to a
  rounded content panel. Below 768 px: a top bar, a bottom tab bar and, on My files, a floating Upload button.
  When the content gets narrow, tables switch to two-line rows (name, then size and time left) through
  container queries, so the page never scrolls sideways (checked at 360, 393, 768, 1024, 1440 and 1920 px).
- **Upload panel.** A floating card at the bottom right on wide screens. On phones, a card above the tab bar
  that starts collapsed to its summary ("Uploading 1 of 3", "2 uploaded, 1 failed") and expands with Show/Hide.
- **Delete dialog.** A centred 400 px dialog from 768 px, a bottom sheet below that. Focus starts on Cancel,
  the request cannot be dismissed half-way, and a snackbar confirms the result.
- **Motion and accessibility.** Short animations play only for new rows (meter fill, highlight) and for row
  removal, and are switched off under `prefers-reduced-motion`. Every action is keyboard reachable, focus
  moves to a sensible element after a row is removed, and text contrast is at least 4.5:1.
- **Preview popup.** A native `<dialog>`: 1040 px over a 60 % scrim from 768 px, full screen below. pdf.js and
  docx-preview are each loaded with `import()` only when a preview of that type opens, so the first page load
  carries neither. A Word document is rendered into a shadow root inside a paint-contained frame, so it cannot
  paint over the popup's controls. HTML pages carry a strict Content-Security-Policy (same origin only, no
  inline script).
- **Code.** Blade views and components in `resources/views`; `resources/js/upload.js` (Upload page),
  `files.js` (My files), `delete-file.js` (the shared delete flow), `file-preview.js` (opening the preview from
  rows) with the viewer in `resources/js/preview/`, `countdown.js` (meters) and `app.js` (shell, snackbars,
  Turbo). `app.js` imports every page script and starts the one named by
  `<body data-page>` on each visit; each returns a teardown that runs before Turbo renders the next page.
  Styles per page in `resources/css`. The `web` image builds them with Vite.

## Inspecting notification messages

The exchange `notifications` and the queue `email_notifications` are declared on the first publish,
so the queue appears after the first file deletion. Nothing consumes it, so messages accumulate there.

In the RabbitMQ UI: **Queues and Streams** → `email_notifications` → **Get messages** (keep the ack mode
"Nack message requeue true" to leave them in the queue).

Or from the command line:

```bash
docker compose exec rabbitmq rabbitmqadmin --username=app --password=secret \
  get queue=email_notifications ackmode=ack_requeue_true count=10
```

A message (`content_type: application/json`, persistent, AMQP `message_id` equal to the payload's):

```json
{
  "message_id": "9b2f6c1e-…",
  "type": "file.deleted",
  "occurred_at": "2026-01-01T12:00:00+00:00",
  "to": "admin@example.com",
  "subject": "File \"report.pdf\" was deleted",
  "body": "…",
  "file": {
    "uuid": "…",
    "original_name": "report.pdf",
    "mime_type": "application/pdf",
    "size_bytes": 12345,
    "uploaded_at": "2025-12-31T12:00:00+00:00",
    "deleted_at": "2026-01-01T12:00:00+00:00",
    "reason": "expired"
  }
}
```

`reason` is `manual` or `expired`.

## Testing expiry without waiting 24 hours

1. Set `FILES_RETENTION_MINUTES=2` in `.env`.
2. Apply it: `docker compose up -d` (recreates the PHP containers).
3. Upload a file and wait about 3 minutes. It disappears from the list, the scheduler removes the object
   from storage, and a message with `"reason": "expired"` arrives in the queue.
4. Set it back to `1440` and run `docker compose up -d` again.

Retention applies to existing files too: with a 2-minute setting, every file older than 2 minutes expires
at once.

The sweep runs every minute; to run it immediately: `docker compose exec app php artisan files:purge-expired`.

To see which objects are in storage:

```bash
docker compose exec minio sh -c \
  'mc alias set local http://127.0.0.1:9000 "$MINIO_ROOT_USER" "$MINIO_ROOT_PASSWORD" >/dev/null && mc ls --recursive local/files'
```

## Configuration

Set in `.env`, then apply with `docker compose up -d`.

| Variable | Default | Meaning |
|---|---|---|
| `FILES_NOTIFY_EMAIL` | `admin@example.com` | Recipient put into the deletion notification |
| `FILES_RETENTION_MINUTES` | `1440` | Lifetime of a file |
| `FILES_MAX_SIZE_KB` | `10240` | Upload size limit. nginx and PHP cap requests at 12 MB; raise `docker/nginx/default.conf` and `docker/php/app.ini` too if you need more |
| `FILES_PRESIGN_TTL_MINUTES` | `5` | Lifetime of a download link |
| `RABBITMQ_EXCHANGE` / `RABBITMQ_QUEUE` / `RABBITMQ_ROUTING_KEY` | `notifications` / `email_notifications` / `email.file_deleted` | Where notifications are published |
| `APP_PORT` | `8080` | Host port of the app (update `APP_URL` to match) |
| `MINIO_PORT` | `9000` | Host port of storage (update `AWS_PUBLIC_ENDPOINT` to match) |
| `MINIO_CONSOLE_PORT` / `RABBITMQ_UI_PORT` | `9001` / `15672` | Host ports of the admin UIs |
| `AWS_PUBLIC_ENDPOINT` | `http://localhost:9000` | Storage address **as the browser sees it**; used for download links |
| `AWS_CONNECT_TIMEOUT` / `AWS_TIMEOUT` | `5` / `20` | Seconds to connect to storage / for one whole storage request, connecting included (upload, delete, reading a file for preview). With a remote S3 over a slow link, raise `AWS_TIMEOUT` so a 10 MB file fits in it, keeping attempts × `AWS_TIMEOUT` under nginx's 60 s |
| `AWS_MAX_ATTEMPTS` | `2` | Tries per storage call. A hung storage fails after about attempts × `AWS_TIMEOUT`, 40 s by default, below nginx's 60 s |

The credentials and `APP_KEY` in `.env.example` are for local development only.

## Tests and linters

`bin/check` runs the tools in throwaway containers against the running stack, using a separate database,
bucket and queue so application data is not touched. The argument is any alphanumeric name for that set.

```bash
bin/check local           # Pint (code style) + Larastan (level 6) + PHPUnit
bin/check local test      # PHPUnit only; extra arguments are passed on, e.g. --filter=Upload
bin/check local pint      # code style check
bin/check local fix       # fix code style
bin/check local stan      # static analysis
bin/check local assets    # build front-end assets
```

The first run installs Composer dependencies into `vendor/`. One test (`--group=integration`) publishes to
the real RabbitMQ. GitHub Actions runs the same checks (`.github/workflows/ci.yml`).

## Stopping

```bash
docker compose down        # keep data
docker compose down -v     # also delete the database, files and queues
```

Application code is baked into the images, so after changing it run `docker compose up -d --build`.

Logs: `docker compose logs -f app worker scheduler`.

## Architecture

| Service | Role |
|---|---|
| `nginx` | Serves static assets, passes requests to `app` |
| `app` | php-fpm: web UI and HTTP endpoints; runs migrations on start |
| `scheduler` | `schedule:work`; runs `files:purge-expired` every minute |
| `worker` | `queue:work database`; publishes notifications to RabbitMQ |
| `mysql` | File metadata, job queue, sessions |
| `minio` | File contents, in a private bucket |
| `rabbitmq` | Receives the notifications |

HTTP endpoints:

| Request | Result |
|---|---|
| `GET /` | Upload page (with the 3 most recent files) |
| `POST /files` (field `file`) | `201` with file data, or `422` with validation errors |
| `GET /files` | My files: active files, 20 per page, newest first |
| `GET /files/{uuid}/download` | `302` to a short-lived presigned storage URL; `404` if not active |
| `GET /files/{uuid}/content` | `200`: the file streamed through the app for preview (`Content-Disposition: inline`, `nosniff`, `no-store`, sandbox CSP); `404` if not active or the object is missing, `503` if storage is unreachable. `HEAD` answers the same status and headers after only an existence check on storage |
| `DELETE /files/{uuid}` | `204`, or `404` if not active |

**Upload.** The type is detected from the file's contents, not its name. The file is streamed to storage
as `files/{uuid}.{ext}`, then the database row is inserted; if the insert fails, the object is removed.

**Deletion** (`App\Services\FileDeleter`, shared by the delete buttons on both pages and the sweep):

1. Delete the object from storage. If that fails, nothing else changes and it can be retried.
2. In a transaction, soft-delete the row and record `deletion_reason`. Only one of any concurrent
   callers wins and fires the `App\Events\FileDeleted` domain event, so one deletion produces one
   notification.
3. `FileDeleted` implements `ShouldDispatchAfterCommit`: Laravel holds it until the transaction commits
   and drops it on rollback. Its subscriber `App\Listeners\QueueFileDeletedNotification` (synchronous,
   found by listener auto-discovery) builds the message and queues a job on the `database` queue. The
   `worker` publishes it to RabbitMQ with publisher confirms, attempting up to 10 times with exponential
   backoff. The message, including `message_id`, is built once, so every retry sends the same content.

**Backend conventions.**

- Core logic changes state and fires a domain event; side effects (such as notifications) live in
  subscribers of that event, never inline in a service or a transaction. Events are added only when
  something reacts to them, so today `FileDeleted` is the only one.
- Lazy loading is disabled in every environment, production included (`Model::preventLazyLoading()`).
  Relations must be eager-loaded with `with()` or `load()`.
- A column name written as a string in `app/` is preceded by `/** @see StoredFile::$column */`, which
  links to the model's `@property` docblock, so every column has a `@property`.

There is no `expires_at` column: a file expires at `created_at + FILES_RETENTION_MINUTES`. Expired files
are hidden and return 404 immediately, even before the sweep has removed them.

## Known limitations and trade-offs

- **No authentication.** Anyone who can reach the app can see, download and delete every file.
- **Expiry lag.** An expired file is hidden at once, but its object is removed and the notification sent
  by the next sweep, up to about a minute later.
- **Notification delivery is at-least-once.** A retry after an unclear failure can publish the same
  message twice; consumers should de-duplicate on `message_id`.
- **A notification can be lost** if the process crashes (or the database fails) after the deletion is
  committed but before the publish job is saved. A transactional outbox would close this gap.
- **Long RabbitMQ outages need a manual step.** After 10 attempts (about 85 minutes) a job moves to the
  `failed_jobs` table. Once the broker is back, run
  `docker compose exec app php artisan queue:retry all` (`queue:failed` lists them).
- **Delayed delivery after short outages.** Because of the backoff, a message may arrive some time after
  RabbitMQ recovers: the longer the outage, the longer the wait for the next attempt.
- **Download links point at storage directly.** Presigned URLs are signed for `AWS_PUBLIC_ENDPOINT`, so it
  must be reachable from the browser; change it if you open the app from another machine. A link stays
  valid until it expires (5 minutes by default), though it stops working once the object is deleted.
- **DOCX detection is deliberately strict.** A file is accepted as DOCX if it is a zip containing
  `word/document.xml` whose `[Content_Types].xml` declares the Word document type. Rejected: macro-enabled
  documents and templates, password-protected documents, packages with more than 4096 zip entries, and
  packages whose `[Content_Types].xml` is larger than 64 KB or encoded in UTF-16 (both unusual). The limits
  protect against crafted files that would tie up the server. Contents are not scanned for malware.
- **Storage outages fail slowly, not forever.** If storage stops answering, an upload, delete or preview
  waits up to about 40 s (see `AWS_TIMEOUT`), then fails cleanly: upload and delete answer 500 and change
  nothing (the file stays listed), preview answers 503, and the sweep logs the file and retries it next
  minute. Download links are signed locally, so they still work while storage is down (the browser then
  fails to reach storage).
- **Word preview is simplified and meant for local, single-user use.** docx-preview approximates Word's
  layout (fonts, page breaks and floating objects can differ). Its output gets a minimal clean-up (no script,
  frame or plugin elements, no event handlers or `javascript:` links) and its CSS is not filtered: the
  Content-Security-Policy is what blocks a document from loading anything from another origin. That fits an
  app where the person who uploads a file is the one who views it; a shared or public deployment would need
  stricter handling of documents from other people.
- **Third-party MinIO image.** `pgsty/minio` (a community build) is used because the official MinIO images
  could no longer be pulled. Any S3-compatible storage can be used instead through the `AWS_*` variables.
- **Local setup, not production-hardened.** Debug mode is on, there is no TLS, and the default passwords
  must be changed. The Content-Security-Policy blocks the debug error page's inline scripts on purpose, so its
  interactive parts do not work; the text and `storage/logs` still show the error.
