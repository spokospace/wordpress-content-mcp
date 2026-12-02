# AGENTS.md

Spoko Content Editor for MCP is a single-file WordPress plugin (`spoko-content-mcp.php`, class
`Spoko_Content_MCP`) that registers sixteen Abilities API abilities and exposes them as MCP tools
through the WordPress MCP Adapter at `/wp-json/spoko/content`. AI agents use them to read and edit
posts block by block: blocks are addressed by dotted paths, every write needs the `content_hash`
of the latest read, takes `dry_run`, and saves through `wp_update_post()` so WordPress keeps a
revision. `create-draft` (on unless a site turns it off) inserts a new post or page with status
`draft` only; nothing in the plugin publishes. The GitHub build also ships `updater.php` (`Spoko_Content_MCP_Updater`), which updates
the plugin from GitHub releases; the WordPress.org build ships without it. Requirements: WordPress
6.9+, PHP 7.4+, the MCP Adapter plugin. There is no Composer, no build step and no CI.

## Task routing

| When the task involves… | Read first | Key rules |
|---|---|---|
| A tool's input, permissions or annotations | `spoko-content-mcp.php` `abilities()`, `can_edit_input_post()`; `README.md` "Tools" | Every ability has an `input_schema` (validated by core before `permission_callback`) and a `permission_callback`; post tools check `edit_post` for the given `post_id`. Tool names, input fields and output fields are a public contract (`BACKWARD_COMPATIBILITY.md`). |
| A write tool (replace, insert, delete, move, unwrap, link-images, replace-media, set-featured-image) | `mutate()`, `save()`, `check_hash()`, `insert_at()`, `remove_at()` | Writes go through `mutate()` (load, hash check, parse, apply, validate) and `save()` (structure check, `dry_run`, `wp_update_post` with `wp_slash`). Keep the parent's `innerContent` placeholders in sync with `innerBlocks` (`tests/inner-content.php` round-trips every structural edit). Never save content that `find_problems()` rejects. |
| `create-draft` | `create_draft()`, `can_create_input_post()`, `resolve_draft_terms()`, `with_lock()`; `.ai/specs/2026-12-01-create-draft-from-markdown.md` | Status is always `draft` and never an input (`additionalProperties: false`); `publish_posts` is never needed. Validate everything before `wp_insert_post()`, so a refused call inserts nothing. Terms are resolved to existing IDs, never created. A `source_key` create runs under the lock `src_<md5(type:key)>`. |
| Block tree reads and paths | `parse_blocks()` usage in `get_outline()`, `get_blocks()`; `block_at()`, `path_to_indexes()`, `outline()` | Paths index the raw parsed tree, blank separators included; `outline()` hides separators but keeps their indexes. |
| `link-images` and media URLs | `link_image_block()`, `find_attachment()`, `full_image_url()`, `media_path()`, `public_media_url()`; `README.md` "link-images" | Escape every URL written into markup with `esc_url()`. Filters `spoko_content_mcp_image_attachment`, `spoko_content_mcp_media_aliases`, `spoko_content_mcp_media_base` and the constant `SPOKO_CONTENT_MCP_MEDIA_BASE` are public. |
| The settings screen | `settings.php` (`Spoko_Content_MCP_Settings`), `Spoko_Content_MCP::setting()`, `SETTINGS`, `tests/settings.php` | Order: constant, then the saved option `spoko_content_mcp_settings`, then the default; the existing filter runs on the result. A new switch is a `SETTINGS` entry plus a field and a sanitizer branch. Escape all output; the page needs `manage_options`. Raw HTML for the agent stays off the screen. |
| `find-media-usage`, `delete-media` | `find_media_usage()`, `delete_media()`, `media_usage()`, `usage_patterns()`, `media_files()`; `README.md` "find-media-usage" and "delete-media" | SQL `LIKE` only narrows the rows (built with `esc_like` and `prepare`); `usage_patterns()` decides, so keep both in step when a new kind of reference is added. Revisions never count, an attachment's own row and meta never count for it. `delete-media` deletes only after `media_usage()` found nothing; per-ID checks skip, never abort the batch. |
| Self-updates from GitHub | `updater.php`, `tests/updater.php`, `bin/release.sh` | A release is used only with the asset `spoko-content-mcp.zip` and a higher numeric tag. Escape release text before it reaches wp-admin (`esc_html`). |
| Releases and versioning | `README.md` "Updates and releases", `bin/release.sh`, `readme.txt` | The `Version:` header, `const VERSION` and `readme.txt` `Stable tag` must match (`release.sh` refuses otherwise). User-visible changes get a changelog entry in both `README.md` and `readme.txt`. |
| Tests | `tests/link-images.php`, `tests/replace-media.php`, `tests/write-path.php`, `tests/inner-content.php`, `tests/agent-html.php`, `tests/create-draft.php`, `tests/settings.php`, `tests/updater.php`, `tests/media-usage.php` (with `tests/media-usage-db.php`), `README.md` "Tests" | Plain PHP scripts with stubbed WordPress functions, no PHPUnit; they print PASS/FAIL lines and exit non-zero on failure. `link-images.php`, `write-path.php`, `inner-content.php`, `agent-html.php` and `create-draft.php` need a WordPress checkout (its block parser; kses and the HTML API for `agent-html.php`). |
| Docs and WordPress.org listing | `README.md`, `readme.txt`, `art/` | `readme.txt` is the WordPress.org page. Keep both in sync for user-facing changes. |

## Conventions observed in the code

- WordPress Coding Standards (tabs, `array()`, Yoda conditions, snake_case), not PSR-12. PHP 7.4
  syntax only: no union types, `match`, enums, named arguments or `str_contains()`.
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

After changing SQL in `media_usage()`, also run `SPOKO_TEST_DB=user@host:port/throwaway_db php tests/media-usage.php "$WP_ROOT"` against a real MySQL/MariaDB (not part of the gate: it needs a server).

For permission, kses or save behavior, also test on a real WordPress with the MCP Adapter active
(the unit scripts stub `current_user_can()` and `wp_update_post()`).

## Process documents

- `SDLC.md`: ticket flow, labels, QA gate, claims.
- `CODE_REVIEW.md`: review rules applied by `om-code-review`.
- `BACKWARD_COMPATIBILITY.md`: protected surfaces and how to change them.
- `.ai/agentic.config.json`: pipeline configuration; `.ai/trackers/github.md`: tracker operations.
