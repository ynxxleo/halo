# MyGee marketing design — 5 December 2026

Status: the user requested a visual revert after deployment. The four public marketing pages have been restored in source to the preceding MyGee release, retaining the supplied G logo and application branding. The historical artwork/layout assets remain available but are no longer referenced by these pages. Actual server page restoration uses the verified private page backup and still awaits terminal confirmation. The notes below record the redesign and its deployment history.

The home, assistant, pricing and contact pages now present MyGee as a WhatsApp AI sales assistant. Forest green and lime lead the design, with sage, lilac and chalk surfaces, large editorial headings, and the user's original G symbol. Sign-in, dashboard links, real plan prices and purchase forms, contact validation, business pages and contactless products retain their existing destinations and behavior.

## Visual system and artwork

| Role | Value |
| --- | --- |
| Forest / main text | `#18382e` |
| Deep forest | `#122a23` |
| Lime / primary action | `#e4ed77` |
| Sage / supporting surface | `#c7dac7` |
| Lilac / demonstration surface | `#e8ddff` |
| Chalk / page surface | `#f7f8f2` |
| Headings | Manrope, sans-serif fallback |
| Body | DM Sans, sans-serif fallback |
| Wordmark accent | Georgia, serif fallback |

Three assets were generated with the built-in image generation tool and visually inspected: a boutique-owner portrait, sculptural chat bubbles, and a MyGee canvas tote. The exact final prompts are in [mygee-nextgen-prompts.json](mygee-nextgen-prompts.json). Original PNG masters are retained in the development workspace under `output/imagegen/mygee-nextgen/`; versioned WebP files in `public/assets/brand/nextgen/` total approximately 404 KiB. The original G images remain unchanged.

The public layout, styles and scripts are separate from dashboard and authentication layouts. The example chat uses three deterministic, explicitly fictional scenarios. It makes no API requests, takes no payments and sends no WhatsApp messages. Copy explains required setup and plan eligibility; no customer testimonials, performance figures or live activity indicators are invented.

## Backups and deployment

Before changing pages, both the existing development workspace and clean release pages/assets were archived privately, decompressed and checked. The local manifest records their SHA-256 checksums. Git tag `backup/mygee-pages-before-nextgen-20261204` identifies the preceding MyGee branding release.

The initial deployment must preserve the actual server pages, regardless of which reviewed release is active. **Do not check out the target before running the new updater from a private temporary file.** Fetch the reviewed commit, extract `scripts/apply-nextgen-pages.sh` using `git show COMMIT:scripts/apply-nextgen-pages.sh`, and run that private copy with the existing application directory and full reviewed commit SHA.

The updater accepts only the previously reviewed deployed commits or an already-applied target. It requires clean tracked files apart from the narrowly validated shared-storage layout described below, unchanged dependencies, the expected active webroot, a cached production configuration, and no collision with newly tracked paths. It takes an account-level deployment lock, archives the actual current templates/CSS/JS/assets and runtime caches, and saves the current environment and commit in a private backup directory outside the webroot. Archives and checksums must pass before checkout.

It then applies the existing display-name continuity helper, pins active session/cache namespaces, rebuilds configuration/routes/views, and checks that all artwork is present. It never runs migrations, seeds, key generation, database restoration, provider activation or a global cache flush. On failure or interruption it attempts to restore the preceding commit, exact environment and runtime caches, and reports recovery failure explicitly.

For a later visual revert, the printed private `restore-pages.sh` restores only the archived templates and public assets with their original modes (`tar -xzpf`), then rebuilds views. It preserves the current environment and all customer data. It refuses a changed Git revision or unexpected dirty tracked files, applying the same shared-storage validation as deployment. Restored pages become intentional local changes that need review before the next Git update; newly added, unused assets may remain. This is a page backup, not a coordinated database snapshot.

## Existing shared storage

Production diagnostics at the preceding MyGee release show seven unstaged `.gitignore` deletions under `storage`. Git reports these tracked descendants as deleted because the release deliberately links its `storage` directory to the original application's persistent storage. Reproducing the layout confirms this behavior even when the physical files exist.

The updater permits exactly those seven housekeeping deletions only when the storage link resolves to the original application's storage recorded in the private deployment backup. It requires an unchanged index, rejects every other tracked difference and requires the entire incoming Git storage tree to remain unchanged. The destination is pinned and checked before/after checkout and recovery. The manual page restore uses the same guard. No persistent file is recreated or removed, no Git skip flags are set, and the storage link remains in place. These marketing backups cover pages/configuration; existing private database/upload backups remain separate.

## Validation and remaining hosting checks

- Full application suite: **132 tests / 623 assertions passed**, with a disposable key and test database.
- All Blade templates compiled; rendered homepage asset references exist.
- JavaScript and shell syntax and Git whitespace checks passed.
- Eighteen disposable deployment integration tests passed: real Git/tar backup before checkout, manual page restoration, forced-failure recovery, the established shared-storage symlink, and rejection of other edits, staged changes, missing ordinary directories, wrong/broken symlinks and incoming storage changes. Additional checks cover private temporary-file cleanup, NUL-delimited incoming filenames, inspection failures, empty incoming lists, public permissions, symlink rejection and the standalone repair using real PHP. Upload/session/log sentinels and the link remain intact through update and recovery. PHP processes in these shell tests are inert fixtures; production continuity checks are handled by the separately tested PHP helper.
- Generated artwork was inspected. Browser visual and authenticated acceptance checks remain outstanding because the browser runtime fails during initialization.

Production terminal output confirms that marketing release `4a0cb841f6f91a4145bce87fda6f07cc4bbe18c9` was applied. Page/runtime/environment archive checksums and all continuity/configuration/route/view checks passed. Public HTTP checks return 200 for home, assistant, pricing, contact, login and health; the existing logo matches its source. The original Halo HTTPS health check still returns 200 using the system certificate store.

The five newly checked-out campaign assets initially return nginx 403 because the private umask made their files `0600` and the new image directory `0700`. The updated installer sets only the public campaign files to `0644` and their public directory chain to `0755`; private environments/backups remain restricted. `scripts/repair-mygee-public-assets.php` applies this targeted fix to the already deployed release without a checkout and optionally updates the private page-restore script to preserve archived permissions, backing up that script privately first. The hosting terminal confirms this repair passed, including preservation of the saved restore permissions, with no checkout, environment, database or storage-link changes. Follow-up HTTP checks confirm all five assets return 200 with the correct CSS/JavaScript/WebP content types and SHA-256 hashes matching the reviewed release. All four public marketing pages, login and health also return 200 with expected content.

The host also lacks `/dev/fd` support for Bash process substitution, so the old incoming-path collision precheck emitted an error while non-forced checkout and the later checks succeeded. The installer now uses a private, NUL-delimited named file and stops on inspection failure. It does not require reapplying the completed marketing release.

Trusted HTTPS still fails: the certificate currently covers the server hostname rather than `mygee.ng`. Issue the domain's certificate through DirectAdmin SSL Certificates / ACME settings, following the [official domain certificate guide](https://docs.directadmin.com/webservices/ssl/ssl-and-letsencrypt-for-domains.html). Browser navigation, responsive layout, chat controls, real plan forms and contact validation still need acceptance checks because browser initialization remains unavailable. Existing cron/provider setup and disabled automation flags are not changed by this marketing update.
