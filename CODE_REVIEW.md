# Code review rules

`om-code-review` applies this file on top of its built-in checklist. It is derived from this
repository: a WordPress plugin that gives AI agents write access to post content through MCP.

## Priorities

1. **Authorization and content safety.** Every change to who can call a tool, what it can read,
   or what it can write.
2. **Data integrity of post content.** Block structure, `innerContent` bookkeeping, the
   `content_hash` contract, revisions.
3. **Public contracts.** Tool names, input and output fields, filters, constants, the endpoint,
   the update channel (`BACKWARD_COMPATIBILITY.md`).
4. Everything else: readability, small cleanups.

## Repo-specific checks

### Abilities and permissions

- Every ability has an `input_schema` and a `permission_callback`. Post tools use
  `can_edit_input_post()` (`edit_post` on the given `post_id`); new tools that read or write a
  post do the same. `__return_true` is never acceptable.
- Input limits live in the schema (`minimum`, `maximum`, `maxLength`, `pattern`, `enum`), because
  core validates the schema before the permission check. Callbacks still cast (`(int)`, `(string)`).
- Search results that cross posts (`find-posts`, `find-media`) filter each item by the reader's
  capability; a new listing tool does the same.
- MCP annotations match reality: a tool that overwrites or removes existing content is
  `destructive: true`; read tools are `readonly: true`.

### Writes

- Writes go through `mutate()` / `save()` (or the same steps: `load_post`, `check_hash`, validate
  with `find_problems()`, `dry_run`, `wp_update_post` with `wp_slash`). No direct `$wpdb` writes
  to `post_content`.
- The hash check and the save must not be separable by a concurrent write to the same post.
- Content written on behalf of an agent is treated as untrusted HTML: kses rules apply unless the
  site explicitly opts out.
- Inserting or removing an inner block updates both `innerBlocks` and the parent's `innerContent`
  placeholders (`insert_at()`, `remove_at()`, `placeholder_index()`).
- Internal markers or temporary attributes added during a write never reach saved content and
  cannot collide with attributes already in the post.

### Output and URLs

- Any URL written into block markup goes through `esc_url()`; only `http`/`https` targets are
  linked. Text shown in wp-admin (updater changelog, plugin info) is escaped (`esc_html`).
- Tool output is JSON; post content returned to agents is data written by other users. Tool
  descriptions say so where it matters.

### Updater

- Only HTTPS release assets from this repository are accepted; versions are validated
  (`/^\d+(\.\d+)*$/`) before `version_compare()`.
- Failed checks are cached (`FAIL_TTL`) so a GitHub outage does not slow every admin request.

### PHP and WordPress conventions

- PHP 8.1 is the minimum and PHP 7.4 is no longer supported: plugin code and tests may use PHP 8.0 and 8.1
  syntax and functions, nothing from 8.2+. The first pull request that uses PHP 8 syntax in plugin code has a
  changelog entry saying so: see the PHP rule in `AGENTS.md`.
- WordPress Coding Standards; errors as `WP_Error`, not exceptions.
- `preg_*` results that can be `null` (PCRE errors, invalid UTF-8 with `/u`) are not passed on
  unchecked.

### Tests and release hygiene

- A behavior change comes with a test in `tests/` (plain PHP, PASS/FAIL lines, non-zero exit on
  failure). Permission, kses and save behavior that the stubs cannot show are verified on a real
  WordPress and described in the PR.
- A user-visible change bumps nothing by itself, but the PR says whether it needs a release; when
  it bumps the version, `Version:`, `VERSION`, `readme.txt` `Stable tag` and both changelogs move
  together.

## Validation gate

`.ai/agentic.config.json` → `validation.commands` (lint every PHP file, `tests/updater.php`,
`tests/link-images.php`, `tests/write-path.php` and `tests/agent-html.php` against a WordPress checkout in `WP_ROOT`). No CI
runs; the gate is local.

## Severity

- **Blocker:** a tool reachable without the capability it should require, unescaped output or URL
  in saved markup, content saved with broken block structure, a lost or overwritten edit, an
  update package accepted from outside this repository.
- **Major:** a public contract changed without the path in `BACKWARD_COMPATIBILITY.md`, a write
  path without a test, wrong MCP annotations on a destructive tool.
- **Minor:** style, naming, comments, docs drift.
