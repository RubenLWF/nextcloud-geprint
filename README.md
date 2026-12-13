# nextcloud-geprint

Nextcloud app (`geprint`) that adds a **Print** action for PDFs to the Files app. It opens a print
dialog with a preview of the PDF (Nextcloud's own PDF viewer, files_pdfviewer) and the print options.
Pressing Print makes the Nextcloud server send the PDF straight to GEPRINT, which prints it right away;
the file never passes through the user's browser.

Supports Nextcloud 35 and PHP 8.2+.

## How it works

1. The Files app shows **Print** for a single readable PDF of at most 32 MiB.
2. The dialog loads the printers through `GET /index.php/apps/geprint/api/v1/printers`
   (`{"printers": [...], "default": ...}`) and preselects the default printer.
3. Print sends `POST /index.php/apps/geprint/api/v1/jobs` with JSON
   `{"fileId", "printer", "copies", "collate", "sides", "pages", "numberUp", "orientation"}`.
   Nextcloud validates the options, resolves the file as the logged-in user and streams it to
   GEPRINT's `POST /api/print_file`, with the options in the query string. It answers
   `200 {"job": "<lp output>"}`.

Errors are `{"message": ...}`: `400` for invalid options or files, `404` if the file is not found,
`502` if GEPRINT is unreachable or fails (with GEPRINT's message when it sent one).

| option | values | default |
| --- | --- | --- |
| `printer` | CUPS queue name | GEPRINT's default printer |
| `copies` | 1–999 | 1 |
| `collate` | `true` / `false` | `true` |
| `sides` | `one-sided`, `two-sided-long-edge`, `two-sided-short-edge` | `two-sided-long-edge` |
| `pages` | empty for all pages, else `N` or `N-M` ranges separated by commas | empty |
| `numberUp` | 1, 2, 4 | 1 |
| `orientation` | `auto`, `portrait`, `landscape` | `auto` |

## GEPRINT

The app calls GEPRINT's server functions, the same endpoints GEPRINT's own page uses:

| request | response |
| --- | --- |
| `GET /api/printers` | `["PSGEWIS1", ...]` |
| `GET /api/printers/default` | `"PSGEWIS1"` or `null` |
| `POST /api/print_file?printer&filename&copies&collate&sides&pages&number_up&orientation`, the PDF as body | `"request id is PSGEWIS1-42 (1 file(s))"` |

Failures are status 500 with `{"data": {"ServerError": {"message": "<message>"}}, ...}` (or
`{"error": "<message>"}` for malformed requests). GEPRINT has no authentication: restrict who can reach it
(for GEWIS, the network policy in front of GEPRINT admits only Traefik and the Nextcloud pods).

## Configuration

| key | meaning | default |
| --- | --- | --- |
| `geprint_url` | GEPRINT base URL, no trailing slash | `https://print.gewis.nl` |

```sh
occ app:enable geprint
occ config:app:set geprint geprint_url --value='https://print.gewis.nl'
```

Requests to GEPRINT are allowed to reach local (private) addresses and skip Nextcloud's DNS
pinning, so the host name is resolved by the system resolver and an `/etc/hosts` entry (for example
a Kubernetes `hostAliases` entry pointing at an in-cluster address) is honoured. The TLS certificate
must be trusted by Nextcloud (public CA, or imported with `occ security:certificates:import`).
Redirects are not followed.

## Installation

The container image `ghcr.io/rubenlwf/nextcloud-geprint` contains only the built app at
`/app/geprint`. Use it as an init container that copies the app into Nextcloud:

```sh
cp -r /app/geprint /var/www/html/custom_apps/ && chown -R 33:33 /var/www/html/custom_apps/geprint
```

## Releases

Every push to `main` runs [semantic-release](https://semantic-release.gitbook.io/) over the
[Conventional Commits](https://www.conventionalcommits.org/) since the last `vX.Y.Z` tag: `fix:` makes a
patch release, `feat:` a minor one, and `!` or a `BREAKING CHANGE:` footer a major one. Other types
(`chore:`, `ci:`, `docs:`, …) release nothing. A release tags `vX.Y.Z`, creates a GitHub release and
publishes the image as `X.Y.Z` and `latest`, with that version in `appinfo/info.xml`.

## Development

```sh
npm ci
npm run build   # writes js/ and css/
```

Build the image with `docker build -f Containerfile .`.

## License

AGPL-3.0-or-later
