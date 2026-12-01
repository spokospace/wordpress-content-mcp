# Execution plan: security audit fixes

- Issues: #16, #17, #18, #19, #20, #21, #22
- Branch: `claude/kind-wozniak-ockfqu`. The cloud session may push only to this branch, so it replaces the
  `fix/security-audit-fixes` branch the skill would pick, and one PR closes all seven issues.
- Engine: om-auto-create-pr (steps: 8, --loop: no)

## Goal

Close the findings of the 2026-11-30 security audit: agent writes are filtered by kses by default, concurrent
writes can no longer lose an edit, `move-blocks` cannot be misdirected by a planted attribute, destructive tools
say so, tool input has limits, `find-media` respects post visibility, the updater accepts packages only from this
repository's releases, and the link-images test runs on WordPress 7.x.

## Scope

- `spoko-content-mcp.php`: `abilities()`, `save()`, `mutate()`, `link_images()`, `move_blocks()`, `find_marked()`,
  `find_media()`, `link_image_block()`, `full_image_url()`, a new per-post lock.
- `updater.php`: `fetch_release()`.
- `tests/`: `link-images.php`, `updater.php`, a new `write-path.php`.
- `README.md`, `readme.txt`: behavior notes, changelog, version 2.1.0.

## Non-goals

- An approval workflow for published posts (#9), custom post types (#4), the open bugs #1 and #2.
- Release signatures and an `Update URI` header (open questions on #19).
- Changing the tools' exposure on the MCP Adapter default server (#21 only documents it).
- Changing how off-site images with a `-WxH` suffix are linked: `tests/link-images.php` ("foreign host left
  alone") and the README define that behavior; only the contradicting docblock is fixed (#21).

## Implementation plan

### Phase 1: Test groundwork

1.1 #22: `tests/link-images.php` loads `class-wp-block-processor.php` when the checkout has it, so the gate runs on
WordPress 7.x.

### Phase 2: Write path

2.1 #16: `save()` runs kses for every write unless `SPOKO_CONTENT_MCP_ALLOW_UNFILTERED_HTML` or the filter
`spoko_content_mcp_allow_unfiltered_html` opts out; `kses_init()` restores the defaults in a `finally`.
`get-blocks` / `get-outline` descriptions say the content is untrusted data.
2.2 #17: a per-post lock (an `INSERT IGNORE` row in the options table, atomic on the unique `option_name`, with
stale-lock recovery) wraps load, hash check and save in `mutate()` and `link_images()`; the post is re-read inside
the lock. A held lock past the wait time returns `post_busy`.
2.3 #18: `move_blocks()` marks the target with a key unique to the call; the unused `$marker` copy goes.
2.4 #20: `replace-block` and `unwrap-block` are `destructive: true`.

### Phase 3: Hardening

3.1 #21: `find-media` skips attachments whose parent the user cannot read; `link-images` links only http(s)
targets and reports the escaped href; `markup` gets `maxLength` 1000000, `move-blocks.count` `maximum` 100; the
`mcp.public` comment and the `full_image_url()` docblock describe the real behavior.
3.2 #19: `fetch_release()` accepts only `https://github.com/spokospace/wordpress-content-mcp/releases/download/`
assets and an `html_url` on this repository.

### Phase 4: Release and verification

4.1 Version 2.1.0 (`Version:`, `VERSION`, `Stable tag`), changelog in `README.md` and `readme.txt`, README notes
(recommended agent account, the unfiltered-HTML opt-in, destructive tools).
4.2 Full validation gate against WordPress 6.9.9 and trunk; verification on the live lab (WordPress trunk +
SQLite + MCP Adapter 0.7.2): kses for Editor with and without opt-in, Contributor unchanged, the concurrency race,
the move with a planted marker, `find-media` for an Author, `tools/list` annotations.

## Tests

- `tests/write-path.php` (new): real block parser with stubs for WordPress; kses switching and restore on error,
  lock acquire/release on success, `WP_Error` and exception, busy and stale locks, move with a planted marker,
  annotations and input limits, `find-media` visibility.
- `tests/link-images.php`: a `javascript:` src is skipped, escaped href in the report.
- `tests/updater.php`: foreign host, `http://`, foreign `html_url`.

## Risks

- The lock uses the options table directly (`$wpdb`), which Plugin Check flags unless justified; each query
  carries a `phpcs:ignore` with the reason. SQLite (lab) must accept `INSERT IGNORE` (verified in 4.2).
- Forcing kses changes behavior for sites whose agent user has `unfiltered_html`; the changelog names the opt-in
  (BACKWARD_COMPATIBILITY.md: security fixes ship in a minor release with a changelog entry).
- The updater check must keep accepting the URLs `bin/release.sh` produces, or every GitHub install stops updating.

## Verification (step 4.2, repeated after the review fixes)

- Validation gate (`validation.commands`) green with `WP_ROOT` = WordPress 6.9.9 and trunk (7.3-alpha): lint,
  `tests/updater.php` 29/29, `tests/link-images.php` ALL PASS, `tests/write-path.php` 34/34. Each new test also
  ran against the code before its fix and failed there.
- Live lab (WordPress trunk on SQLite, MCP Adapter 0.7.2), through `WP_Ability::execute()`:
  - 14/14 audit scenarios: sent script and handler removed and flagged for an Editor; opt-in keeps raw HTML for
    the Editor but not for a Contributor; lock row via `INSERT IGNORE` works on SQLite, a held lock gives
    `post_busy` after 10 s, a stale one is taken over; planted move marker ignored; `find-media` hides another
    author's draft file from an Author and lists it for an Editor; schema refuses oversized `markup` and `count`.
  - 8/8 for the review blocker: a one-block edit by an Editor's agent leaves an iframe/SVG block, the title and
    the excerpt byte for byte; block attributes with CSS variables pass unflagged.
  - 2/2: a file someone else uploaded into the Author's own draft is listed, as REST lists it; a dry run behind a
    held lock answers at once.
  - Link schemes: of 13 srcs, the 11 disguised or non-http ones are skipped, the relative and the http one are
    linked, no empty href.
- HTTP race through `/wp-json/spoko/content` (application passwords, 4 PHP workers), two parallel
  `replace-block` calls with the same hash: 0/10 lost edits, 10/10 one saved and the other `stale_hash`
  (before the fix: 7/10 lost). `tools/list` reports `destructiveHint: true` for replace, unwrap and delete.
- `bin/release.sh` (build only) accepts 2.1.0; both zips contain only the plugin files.
- Independent `om-code-review` (subagent): round 1 request changes (1 blocker, 1 major, 7 minors, 2 nits), all
  fixed in Phase 5; round 2 approve with 2 minors and 2 nits, fixed in 5.6.
- Not checked: PHP 7.4 at runtime (no 7.4 binary or Docker daemon here; a static scan found no PHP 8-only
  syntax), MySQL/MariaDB (the lab runs SQLite), WordPress 6.9 kses output, multisite, persistent object cache,
  read replicas, Plugin Check.

## Progress

PR: #23

> Convention: `- [ ]` pending, `- [x]` done. Append ` — <commit sha>` when a step lands. Do not rename step titles.

### Phase 1: Test groundwork

- [x] 1.1 Load the block processor in tests/link-images.php (#22) — 039b26a

### Phase 2: Write path

- [x] 2.1 Run kses on every write unless the site opts out (#16) — 909d15a
- [x] 2.2 Serialize writes per post with a lock and a fresh read (#17) — b933721
- [x] 2.3 Use a per-call move marker (#18) — 0e8ef50
- [x] 2.4 Mark replace-block and unwrap-block destructive (#20) — f4b26f5

### Phase 3: Hardening

- [x] 3.1 Tighten find-media, link-images targets and input limits (#21) — 0541e17
- [x] 3.2 Accept update packages only from this repository (#19) — ab309e6

### Phase 4: Release and verification

- [x] 4.1 Version 2.1.0, changelog and README notes — 9a9fe91
- [x] 4.2 Full gate and live WordPress verification — 096f986

### Phase 5: Review fixes (om-auto-review-pr)

- [x] 5.1-review-fix Filter only the markup an agent sends, not the whole post (#16, blocker) — b7dbeea
- [x] 5.2-review-fix Require the exact release asset URL (#19, major) — 0811b49
- [x] 5.3-review-fix Disguised link schemes, find-media parent check (#21, minor) — 4f2bf32
- [x] 5.4-review-fix No lock for dry runs, ownership recheck, cache entry only (#17, minor) — 51df03c
- [x] 5.5-review-fix Document new contracts and lock limits (minor) — 888e0d3
- [x] 5.6-review-fix esc_url_raw() decides link targets; meaning of the filtered flag (re-review minors) — 11f84cc
