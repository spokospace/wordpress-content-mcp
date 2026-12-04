# create-term: an agent creates a category or tag

Issue: #66 (part of epic #67) · Status: implemented in one PR (`Closes #66`) · Plugin version at writing: 2.7.2

## TLDR

`create-draft` (and the coming `update-draft`, #65) resolve categories and tags to terms that already exist and
refuse an unknown one with `unknown_term`. A new tag therefore needs a person in wp-admin first. One new ability
closes the gap:

`spoko-content/create-term` (`taxonomy`, `name`, optional `slug`, `parent`, `description`, `lang`,
`translation_of`, `dry_run`) creates one term in `category` or `post_tag` (other taxonomies only through a filter)
and returns it. A term that already exists (same slug, or same name under the same parent) is returned as it is,
`created: false`; a second term is never made. On by default behind the setting `create_terms` (constant
`SPOKO_CONTENT_MCP_CREATE_TERMS`, filter `spoko_content_mcp_create_terms`, settings screen field), since creating
taxonomy changes the site's structure.

## Decision: a separate tool, not a `create_missing_terms` flag (the open question of #66)

- **Different right.** Assigning a term needs the taxonomy's `assign_terms` (`edit_posts` is enough for core
  taxonomies, so a Contributor can tag). Creating one needs `edit_terms` (Editor and above for core taxonomies, via
  `edit_categories` / `edit_post_tags` → `manage_categories`). A flag on `create-draft` would make one tool call
  need two different rights, and a Contributor's call with the flag would fail in a way that depends on the data.
  A tool of its own has one `permission_callback` and one clear refusal.
- **Explicit and reviewable.** The agent states which terms are new (`dry_run` first), instead of a typo in
  `tags` silently making a new tag. Today's `unknown_term` is the safety net for typos; it stays.
- **Polylang and hierarchy fit.** A category's `parent`, `description`, `lang` and `translation_of` do not belong in
  a list of names.
- **Not a dead end.** A `create_missing_terms` flag can be added later on `create-draft` / `update-draft`
  (additive, calling the same code) without breaking this tool. The decision closes nothing in the public contract.
- Cost: one more call before `create-draft` when a tag is new. The `unknown_term` message now names `create-term`
  when it is registered, so the agent knows what to do.

## Decisions

- **Taxonomies:** `category` and `post_tag`. The filter `spoko_content_mcp_term_taxonomies` (array of taxonomy
  slugs, default `category`, `post_tag`) adds or removes taxonomies; slugs that are not registered are dropped. The
  list builds the `taxonomy` enum at registration, so, like the other registration filters, it must not depend on
  the current user. The tool needs no post type, so it exists even when the post type list is empty.
- **Permission:** `current_user_can( get_taxonomy( $taxonomy )->cap->edit_terms )`. Answer to the question in #66
  ("is `manage_terms` right?"): `manage_terms` opens the Tags / Categories screen, `edit_terms` is what that screen
  checks to add a term (`wp-admin/edit-tags.php`, `add-tag`). For `category` and `post_tag` both end at
  `manage_categories` (Editor and above), so `edit_posts` is indeed not enough. Core's REST API is looser for flat
  taxonomies: `POST /wp/v2/tags` needs only `assign_terms`, so a Contributor can already create tags over REST with an
  application password. The tool is deliberately stricter than that and follows wp-admin, because creating taxonomy is a
  site-structure change; a site that wants Authors to create tags through the agent can give the role the capability
  (`edit_post_tags`, mapped to `manage_categories` by core, or the custom taxonomy's own). A taxonomy outside the list is
  refused (`cannot_create_terms`).
- **Input** (`additionalProperties: false`):
  `taxonomy` (enum, required), `name` (required, 1–200 characters, plain text), `slug` (≤ 200), `parent` (term ID,
  hierarchical taxonomies only), `description` (≤ 2000, plain text), `lang`, `translation_of` (term ID),
  `dry_run`.
- **Duplicates, no second term.** Before inserting: an existing term with the slug the call sent (slugs are unique in
  a taxonomy; WordPress would suffix it), else one with this name, or the slug WordPress makes from it, under the
  same parent (hierarchical taxonomies: `parent` or top level; flat taxonomies: anywhere), case-insensitive as MySQL
  is. "Foo" under another parent is not a duplicate: core allows it. The term is returned with `created: false` and
  `matched_by: "slug"` or `"name"` (so the agent can see when a slug match has a different name), nothing is saved
  and the call's `description`/`parent` are not applied to it. If `wp_insert_term()` itself answers `term_exists`
  (a race, or a rule this check does not know), the term it names is returned the same way.
- **Name matching is on the cleaned name.** Tags are stripped, whitespace trimmed. An empty result is `no_name`; a
  `slug` with no usable characters is `bad_slug`.
- **`parent`:** the taxonomy must be hierarchical (`bad_parent` otherwise) and the parent must exist in it
  (`unknown_parent`). With Polylang, a parent that has a language other than `lang` is `bad_parent`; without `lang`
  the new term takes the parent's language.
- **Polylang** (`lang`, `translation_of`, as in `create-draft`): `lang` is ignored with a warning without Polylang
  (`polylang_inactive`) or for a taxonomy Polylang does not translate (`polylang_untranslated_taxonomy`); an unknown
  language is `unknown_language`. A term of the same name in another language is not a duplicate, but core refuses a
  second term of the same name (flat taxonomy: anywhere; hierarchical: under the same parent) unless the slug differs
  and is free. So with `lang`, no `slug`, and such a term in another language, the new term gets the slug
  `<slug>-<lang>` (Polylang's convention, e.g. `uncategorized-pl`; found live on 4.12.2026: without it
  `"Polo 6R"` in `pl` was refused). If that slug exists: in `lang` (or in no language) that term is returned
  (`matched_by`), in another language the call is refused (`term_exists`). A `slug` the agent sends is kept as it is;
  when WordPress still has to change it (the slug belongs to a term in another language, so the term gets e.g.
  `polo-6r-test-2`), the answer carries a `slug_changed` warning with the slug the term got (a dry run warns that the
  slug would change, without the new value). A child category with the name of a term under another parent keeps
  core's slug (`turbo-test-silnik-test-pl`, not `turbo-test-pl`): unique and working, left as it is on purpose.
  `translation_of`
  needs `lang`, a term of the same taxonomy with a language other than `lang` and the right `edit_term`, and a
  translation group with no term in `lang` yet (`bad_translation`, `translation_exists` with the term's ID). The new
  term joins the original's group; the original is not changed.
- **Dry run** checks everything and creates nothing: `dry_run: true`, `saved: false`, `created: false`,
  `would_create: true` and a `term` with `term_id: null` for a new term, or the existing term as above.
- **Result:** `saved` (true only when a term was just created), `created`, `matched_by` (existing terms only),
  `term` (`term_id`, `name`, `slug`, `taxonomy`, `parent`, `description`, `lang`, `translations`, `edit_link`),
  `warnings`.
- **Slashing:** `wp_insert_term()` unslashes its input, so name, slug and description go through `wp_slash()` first
  (as core's REST controller does); a backslash or apostrophe in a name survives.
- **Name as sent.** Core stores `&` as `&amp;`; `term.name` is returned decoded (`html_entity_decode`), so it matches
  what the agent sent, and `matched_by` compares the decoded name. Dedup is by slug and is not affected.
- **Annotations:** write, not destructive, **idempotent** (`idempotentHint: true`): the same call again returns the
  existing term and changes nothing (a different `description` or `parent` is ignored for an existing term; a
  repeated `translation_of` is `translation_exists`). The tool never changes or deletes an existing term.
- **No lock.** Two calls with the same name race into `wp_insert_term()`, whose duplicate check answers one of them
  with `term_exists`; that becomes the existing-term answer above.
- **Switch:** like `create_drafts`, on by default, constant → saved option → default, the filter last, read at
  registration; changing it on the screen shows the "restart MCP clients" notice. An owner who wants the
  conservative default can set `SPOKO_CONTENT_MCP_CREATE_TERMS` to `false`; flipping the default to off later is a
  one-line change (`SETTINGS['create_terms']['default']`).

## `create-draft` finds a term without a pair (fix after the live re-test of 25cff6b)

`create-term` without `translation_of` makes a Polish term that is not in the group of the English term of the same
name. `create-draft` used to look a string up with `term_exists()` in any language, hit the English term, ask Polylang
for its Polish translation and get none, so it answered `unknown_term` with the hint to use `create-term`, which then
returned the Polish term again: a loop. Now, with `lang` set (Polylang, a translated taxonomy), `find_term_id()`
first looks for a term **of that language** whose slug (as sanitized) or name is the entry (`get_terms()` with
`lang`; the name is encoded as stored, so `Fish & Chips` matches `Fish &amp; Chips`; the language of each hit is
checked again with `pll_get_term_language()`). Only when there is none does it fall back to the old rule: a match in
any language counts through its translation in `lang`, or not at all. Paired terms, IDs and slugs behave as before;
without `lang` nothing changes. When one name exists twice in a hierarchical taxonomy (different parents) the first
hit still wins: that ambiguity is #71 and is not changed here.

## Errors (stable codes)

`no_name`, `bad_slug`, `bad_parent`, `unknown_parent`, `unknown_language`, `bad_translation`,
`translation_exists`, `cannot_create_terms`, `term_exists` (the plugin's own English message with `term_id` of the
clashing term, when a term in another language or a taken slug is in the way; core's localized `term_exists` text is
never passed through), and WordPress's other `WP_Error`s from `wp_insert_term()` passed through (e.g.
`invalid_term`, `db_insert_error`). `create-draft` keeps `unknown_term` and its message now ends with a hint to
use `create-term` when it is registered; the code is unchanged.

## Backward compatibility

Additive only: a new tool, a new setting, new filters, a new constant. No tool, field, code or option changes its
name or meaning (`BACKWARD_COMPATIBILITY.md`). The one edited string is the human sentence of `unknown_term`.

## Not covered by the unit script

`tests/create-term.php` stubs WordPress (terms, capabilities, Polylang). A real-site test must check: an Editor
account creates a tag and a child category over MCP and a Contributor is refused; the new tag then works in
`create-draft`; a repeated call returns the existing term; names with an apostrophe, a backslash, `&` and non-Latin
letters; a hierarchical parent; the switch hides the tool after a client restart; with Polylang: `lang`,
`translation_of`, the same name in two languages (checked live on 4.12.2026: needed the `<slug>-<lang>` slug), a parent in another language, `create-draft` with `lang` and an unpaired term name (tag, category, `&`), and a `slug` taken by a term in another language (`slug_changed` warning).
