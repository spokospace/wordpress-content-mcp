# AGENTS.md

Spoko Content Editor for MCP is a WordPress plugin (main file `spoko-content-mcp.php`, class
`Spoko_Content_MCP`; publishing in `publishing.php`, the review page in `review.php`, edits to live posts held for approval in
`held.php`, the link check in `links.php`, the settings screen in `settings.php`, media upload in `media-upload.php`) that registers up to twenty-four Abilities API abilities and exposes them as MCP tools
through the WordPress MCP Adapter at `/wp-json/spoko/content`. AI agents use them to read and edit
posts block by block: blocks are addressed by dotted paths, every write needs the `content_hash`
of the latest read, takes `dry_run`, and saves through `wp_update_post()` so WordPress keeps a
revision. `create-draft` (on unless a site turns it off) inserts a new post or page with status
`draft` only. `update-draft` changes a draft's title, slug, excerpt, categories, tags or featured image and nothing else. `create-term` (also on unless turned off) creates a category or tag for a user with `edit_terms`. `request-publish` (publish modes `approval`, the default, and `direct`) sets a post to
`pending` and a person approves it on the review page; only `publish-post`, registered in `direct`
mode, publishes for the agent. The GitHub build also ships `updater.php` (`Spoko_Content_MCP_Updater`), which updates
the plugin from GitHub releases; the WordPress.org build ships without it. Requirements: WordPress
6.9+, PHP 8.1+, the MCP Adapter plugin. There is no Composer, no build step and no CI.

## Task routing

| When the task involves… | Read first | Key rules |
|---|---|---|
| A tool's input, permissions or annotations | `spoko-content-mcp.php` `abilities()`, `can_edit_input_post()`; `README.md` "Tools" | Every ability has an `input_schema` (validated by core before `permission_callback`) and a `permission_callback`; post tools check `edit_post` for the given `post_id`. Tool names, input fields and output fields are a public contract (`BACKWARD_COMPATIBILITY.md`). |
| A write tool (replace, insert, delete, move, unwrap, link-images, replace-media, set-featured-image) | `mutate()`, `save()`, `check_hash()`, `insert_at()`, `remove_at()` | Writes go through `mutate()` (load, hash check, parse, apply, validate) and `save()` (structure check, `dry_run`, `wp_update_post` with `wp_slash`). Keep the parent's `innerContent` placeholders in sync with `innerBlocks` (`tests/inner-content.php` round-trips every structural edit). Never save content that `find_problems()` rejects. |
| Publishing: `request-publish`, `publish-post`, the review page | `publishing.php` (`Spoko_Content_MCP_Publishing`: `mode()`, `request_publish()`, `publish_post()`, `decide()`, `fingerprint()`, `parse_date()`, `queue_slot()`), `review.php` (`Spoko_Content_MCP_Review`), `tests/publishing.php`; both specs in `.ai/specs/` | `create-draft` and `request-publish` never need `publish_posts`; `request-publish` sets only `pending`. Approval runs as the approving person (`edit_post` + `publish_post`), behind a nonce and the fingerprint check. `publish-post` is registered only in `direct` mode and checks the mode per post again. The review page escapes everything the agent wrote and never shows content inline. Keep the request record and the page reusable for #9. |
| Edits to live posts held for approval (#9), `discard-held-edit` | `held.php` (`Spoko_Content_MCP_Held`: `applies()`, `working()`, `store()`, `as_saved()`, `decide()`, `fingerprint()`, `preview_posts()`), the hooks in `locked_write()`, `save()`, `set_featured_image()`, the reads and `can_edit_input_post()`; `review.php` (`&kind=edit`); `tests/hold-live-edits.php`; `.ai/specs/2026-12-02-hold-published-edits.md` | Off by default (`hold_live_edits`). A post with a held edit routes every write through it until a person decides, whatever the switch says. Held content goes through `content_save_pre` for its author before it is stored. Reads and hashes use the held version; `version: "live"` only reads. A Contributor may propose (never save live: `locked_write()` re-checks `edit_post` when the hold no longer applies). Applying runs as the person with `edit_post`, behind the nonce, the record id and the fingerprint, and needs `replace_live` when the live post changed. The preview swaps in a copy, never the cached post object. |
| The link and image check, `check-links` | `links.php` (`Spoko_Content_MCP_Links`), `check_links()`, `tests/publishing.php` | Internal links and media in the database and on disk; external ones only with `$external`, through `wp_http_validate_url()` first (never private addresses), `Requests::request_multiple()` with a per-host limit, a time budget and a 24 h transient. Every finding carries its block path. Used by `check-links`, `create-draft` warnings (external only with `check_external`), `request-publish`, the review page and `publish-post`. |
| `create-draft` | `create_draft()`, `can_create_input_post()`, `resolve_draft_terms()`, `with_lock()`; `.ai/specs/2026-12-01-create-draft-from-markdown.md` | Status is always `draft` and never an input (`additionalProperties: false`); `publish_posts` is never needed. Validate everything before `wp_insert_post()`, so a refused call inserts nothing. Terms are resolved to existing IDs, never created; a name that fits more than one term is `ambiguous_term` (`find_term_ids()`, `match_terms()`, `.ai/specs/2026-12-05-ambiguous-term.md`), never the first of them. A `source_key` create runs under the lock `src_<md5(type:key)>`. Polylang `translation_of` goes through `check_translation_slot()` (before the insert and again under the lock `src_<md5(type:translation:<id>:<lang>)>`, needs `edit_post` on the original); `pll_save_post_translations()` runs after the insert. |
| Media upload: `prepare-media-upload`, `upload-media`, the PUT route | `media-upload.php` (`Spoko_Content_MCP_Media_Upload`: `prepare()`, `can_put()`, `store()`, `inspect()`, `upload()`, `prune()`), `Spoko_Content_MCP::media_upload_enabled()`, `media_item()`; `tests/media-upload.php`; `.ai/specs/2026-12-04-media-upload.md` | Off by default (`media_upload`); the abilities and the route exist only while it is on. The token is the only credential of the PUT: stored hashed (file names are its SHA-256), tied to the user, single use (exclusive create of the `.part` file), 10 minute TTL, byte cap, raw body streamed. Images only (`TYPES`, no SVG), checked by name and content at the PUT and again in `upload-media`. Both tools need `upload_files`; `post_id` needs `edit_post`. Temp files live in a guarded folder in uploads and are deleted after use or expiry. Keep the result a `find-media` item plus `path`. |
| `update-draft` | `update_draft()`, `can_update_input_draft()`, `post_term_ids()`, `resolve_draft_terms()`, `check_featured_media()`, `locked_write()`; `tests/update-draft.php`; `.ai/specs/2026-12-04-update-draft.md` | Drafts only (`not_a_draft`) and never a post with a held edit (`held_edit`); permission is plain `edit_post` on the post (not the held-edit proposal right). Only the fields sent change; categories and tags are the complete new list (`[]` empties). Every check, the term resolution (same code as `create-draft`, in the language of the post, so `ambiguous_term` too) and the image check run before the first write, so a refused call changes nothing. `expected_hash` guards the content only; the response has `previous` and `current`, read back after the save. Not behind the `create_drafts` switch. |
| `create-term` | `create_term()`, `can_create_input_term()`, `term_taxonomies()`, `find_existing_term()`, `check_term_translation_slot()`, `term_item()`; `tests/create-term.php`; `.ai/specs/2026-12-04-create-term.md` | Needs the taxonomy's `edit_terms` (not `assign_terms`), for a taxonomy in `term_taxonomies()` (`category`, `post_tag`, filter `spoko_content_mcp_term_taxonomies`). An existing term (same slug sent, or same name / derived slug under the same parent) is returned with `created: false`, never duplicated. Validate everything before `wp_insert_term()`, which unslashes: pass `wp_slash()`ed name and args. A Polylang term of another language is not a duplicate: with `lang` and no slug the new term gets `<slug>-<lang>` (`term_candidates()`), and `term_exists` is never passed through in core's words (`term_exists_error()`). Names are returned decoded (`term_name()`). On by default behind `create_terms` (constant, option, filter, read at registration). |
| Block tree reads and paths | `parse_blocks()` usage in `get_outline()`, `get_blocks()`; `block_at()`, `path_to_indexes()`, `outline()` | Paths index the raw parsed tree, blank separators included; `outline()` hides separators but keeps their indexes. |
| `link-images` and media URLs | `link_image_block()`, `find_attachment()`, `full_image_url()`, `media_path()`, `public_media_url()`; `README.md` "link-images" | Escape every URL written into markup with `esc_url()`. Filters `spoko_content_mcp_image_attachment`, `spoko_content_mcp_media_aliases`, `spoko_content_mcp_media_base` and the constant `SPOKO_CONTENT_MCP_MEDIA_BASE` are public. |
| The settings screen | `settings.php` (`Spoko_Content_MCP_Settings`), `Spoko_Content_MCP::setting()`, `SETTINGS`, `tests/settings.php` | Order: constant, then the saved option `spoko_content_mcp_settings`, then the default; the existing filter runs on the result. A new switch is a `SETTINGS` entry plus a field and a sanitizer branch. Escape all output; the page needs `manage_options`. Raw HTML for the agent stays off the screen. The top of the screen (warnings, status) shows the value in effect after the constant and the filter, never the saved one (`source_note()` says where it comes from), and the Copy button's script is loaded on this screen only (`enqueue()`); `tests/settings-status.php` renders the screen and each tab. The plugin's own style rules are `Spoko_Content_MCP_Settings::css()`, registered inline by `enqueue_style()` for the settings screen and Agent requests only (no CSS file: `bin/release.sh` ships a fixed list of files); **every rule starts with `.spoko-mcp`** (printed as `.wrap.spoko-mcp`), and the test fails on a rule that does not. The tool list (`tool_groups()`, `tool_totals()`) lists every tool in `Spoko_Content_MCP_Settings::TOOLS` with its group, access and controlling setting, and marks as "Off" the ones WordPress has not registered now; the MCP server and the list both take what is on from `Spoko_Content_MCP::tool_names()`, never from the ability category: other plugins register abilities in `spoko-content` too. **A new tool is also added to `TOOLS`** (`tests/settings.php` fails when the list and the plugin disagree). The screen has four tabs (`TABS`, `current_tab()`, `tab_url()`; each a page load, the address without `tab` opens the first); the screen has two forms, listed in `Spoko_Content_MCP_Settings::FORMS`: the Settings tab's form holds its five switches and Save and nothing else, the Connection tab's form (`render_headless_form()`) holds the public media address and its own Save. Each form posts `_form` with its name, and `sanitize()` keeps the saved value of every key outside the posted form (an unticked checkbox is saved as off, so without this the other form's Save would switch it off); a save without `_form` covers every key. A new setting goes into exactly one form (`tests/settings.php` checks it); the tools and accounts stay on their own tabs (`tests/settings-status.php` counts the fields in each form). |
| `find-media-usage`, `delete-media` | `find_media_usage()`, `delete_media()`, `media_usage()`, `usage_patterns()`, `media_files()`; `README.md` "find-media-usage" and "delete-media" | SQL `LIKE` only narrows the rows (built with `esc_like` and `prepare`); `usage_patterns()` decides, so keep both in step when a new kind of reference is added. Revisions never count, an attachment's own row and meta never count for it. `delete-media` deletes only after `media_usage()` found nothing; per-ID checks skip, never abort the batch. |
| Self-updates from GitHub | `updater.php`, `tests/updater.php`, `bin/release.sh` | A release is used only with the asset `spoko-content-mcp.zip` and a higher numeric tag. Escape release text before it reaches wp-admin (`esc_html`). |
| Releases and versioning | `README.md` "Updates and releases", `bin/release.sh`, `readme.txt` | The `Version:` header, `const VERSION` and `readme.txt` `Stable tag` must match (`release.sh` refuses otherwise). User-visible changes get a changelog entry in both `README.md` and `readme.txt`. |
| Tests | `tests/link-images.php`, `tests/replace-media.php`, `tests/write-path.php`, `tests/inner-content.php`, `tests/agent-html.php`, `tests/create-draft.php`, `tests/create-term.php`, `tests/update-draft.php`, `tests/publishing.php`, `tests/hold-live-edits.php`, `tests/settings.php`, `tests/settings-status.php`, `tests/agent-requests.php`, `tests/updater.php`, `tests/media-upload.php`, `tests/media-usage.php` (with `tests/media-usage-db.php`), `README.md` "Tests" | Plain PHP scripts with stubbed WordPress functions, no PHPUnit; they print PASS/FAIL lines and exit non-zero on failure. A test that renders in a child process passes its case with `putenv()` (as `tests/settings.php`, `tests/settings-status.php` and `tests/agent-requests.php` do), never with a `VAR=value` prefix on the command, because the gate also runs on Windows. `link-images.php`, `write-path.php`, `inner-content.php`, `agent-html.php`, `create-draft.php`, `update-draft.php`, `publishing.php` and `hold-live-edits.php` need a WordPress checkout (its block parser; kses and the HTML API for `agent-html.php`; the HTML API for `create-draft.php` and `publishing.php`). |
| Docs and WordPress.org listing | `README.md`, `readme.txt`, `art/` | `readme.txt` is the WordPress.org page. Keep both in sync for user-facing changes. |

## Conventions observed in the code

- WordPress Coding Standards (tabs, `array()`, Yoda conditions, snake_case), not PSR-12. PHP 8.1
  is the minimum, and PHP 7.4 is no longer supported (owner's decision, 2026-12-05): new code may use PHP 8.0
  and 8.1 syntax and functions, but no 8.2+ features (readonly classes, DNF types, `json_validate()`).
  Existing code is not rewritten to 8.x syntax for its own sake. Known cost: the GitHub updater reports the
  installed version's `Requires PHP`, so a GitHub-build site on PHP below 8.1 that still runs 2.7.x is offered
  every later release, and the first release with PHP 8 syntax breaks it. The pull request that first uses
  such syntax says so in the changelog (`README.md` and `readme.txt`).
- Errors are returned as `WP_Error` with a stable code and a human sentence, never thrown.
- Code comments and docs are in English.
- `phpcs:ignore` comments carry the reason after `--`.

## Validation

Run in order (`.ai/agentic.config.json` → `validation.commands`); any non-zero exit fails the gate:

1. `for f in *.php tests/*.php; do php -l "$f" >/dev/null || exit 1; done`
2. `php tests/updater.php`
3. `php tests/link-images.php "${WP_ROOT:?set WP_ROOT to a WordPress checkout}" spoko-content-mcp.php`
4. `php tests/replace-media.php "${WP_ROOT:?set WP_ROOT to a WordPress checkout}" spoko-content-mcp.php`
5. `php tests/write-path.php "${WP_ROOT:?set WP_ROOT to a WordPress checkout}" spoko-content-mcp.php`
6. `php tests/agent-html.php "${WP_ROOT:?set WP_ROOT to a WordPress checkout}" spoko-content-mcp.php`
7. `php tests/create-draft.php "${WP_ROOT:?set WP_ROOT to a WordPress checkout}" spoko-content-mcp.php`
8. `php tests/settings.php`
9. `php tests/media-usage.php`
10. `php tests/inner-content.php "${WP_ROOT:?set WP_ROOT to a WordPress checkout}" spoko-content-mcp.php`
11. `php tests/publishing.php "${WP_ROOT:?set WP_ROOT to a WordPress checkout}" spoko-content-mcp.php`
12. `php tests/hold-live-edits.php "${WP_ROOT:?set WP_ROOT to a WordPress checkout}" spoko-content-mcp.php`
13. `php tests/media-upload.php`
14. `php tests/create-term.php`
15. `php tests/update-draft.php "${WP_ROOT:?set WP_ROOT to a WordPress checkout}" spoko-content-mcp.php`
16. `php tests/agent-requests.php`
17. `php tests/settings-status.php`

After changing SQL in `media_usage()`, also run `SPOKO_TEST_DB=user@host:port/throwaway_db php tests/media-usage.php "$WP_ROOT"` against a real MySQL/MariaDB (not part of the gate: it needs a server).

For media upload, also test on a real site (a real PUT with curl, sideload, thumbnails, the protected folder on nginx); the unit script stubs all of that.

For permission, kses or save behavior, also test on a real WordPress with the MCP Adapter active
(the unit scripts stub `current_user_can()` and `wp_update_post()`).

## Process documents

- `SDLC.md`: ticket flow, labels, QA gate, claims.
- `CODE_REVIEW.md`: review rules applied by `om-code-review`.
- `BACKWARD_COMPATIBILITY.md`: protected surfaces and how to change them.
- `.ai/agentic.config.json`: pipeline configuration; `.ai/trackers/github.md`: tracker operations.
