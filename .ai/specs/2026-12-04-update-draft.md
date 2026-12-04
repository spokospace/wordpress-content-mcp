# update-draft: an agent changes a draft's title, slug, excerpt, terms and featured image

Issue: #65 (part of epic #67) · Status: implemented in one PR (`Closes #65`) · Plugin version at writing: 2.7.2 (the tool ships unreleased)

This is Q7 of `2026-12-01-create-draft-from-markdown.md`.

## TLDR

After `create-draft` an agent can change the content of a draft (block tools) and its featured image
(`set-featured-image`), but not its title, slug, excerpt, categories or tags. `spoko-content/update-draft`
(`post_id`, `expected_hash`, any of `title`, `slug`, `excerpt`, `categories`, `tags`, `featured_media`, `dry_run`)
changes exactly the fields sent, on a post that is still a `draft`, and answers with the previous and the current
value of each. It never touches the content, the status, the date or the author.

## Decisions (the three open questions of #65)

- **`pending` posts: no, drafts only.** A pending post is waiting for a person (`request-publish`, the review page
  with its fingerprint): changing its title behind the reviewer's back is what the review page exists to prevent.
  A person moves it back to draft first. A call on a `pending`, `publish`, `future`, `private` or trashed post is
  refused with `not_a_draft`; the message names the status and the way out. Widening the rule later (adding
  `pending`) breaks nobody; narrowing it would, so the tool starts narrow.
- **`featured_media` in `update-draft`: yes, and `set-featured-image` stays.** The use case is syncing a draft with
  its Markdown front matter after `create-draft`, where `image` / `cover` is one of the fields: one call instead
  of two, with the same checks (`check_featured_media()`, `bad_media`). `0` removes the image. The old tool keeps
  working for any post, including live ones (held edits). Confirmed by the owner on 2026-12-04.
- **Polylang: one translation at a time.** Changing the slug, title or terms of a post never touches its
  translations: slugs are per post (Polylang allows the same slug in two languages) and terms are resolved in the
  language of *this* post (`pll_get_post_language()`), by the same code as `create-draft`
  (`resolve_draft_terms()` → `find_term_id()`), so an English tag name given for a Polish draft is taken through its
  Polish translation, or refused as `unknown_term`. The agent updates each translation with its own call.
  (`find-posts` shows the translations.)

## Behavior

- **Fields.** Only the fields present change. `title` (plain text, not empty: `no_title`), `excerpt` (plain text,
  `""` clears it), `slug` (sanitized; `""` removes it so WordPress makes one from the title on publish; a slug with no
  usable character is `bad_slug`; another post with the slug gives the warning `slug_taken`, as in `create-draft`:
  WordPress makes a draft's slug unique only on publish), `categories` and `tags` (the **complete** new list, by
  name, slug or ID; `[]` removes all; a post cannot have no category, so `[]` for categories means the default
  category, as WordPress will apply it: `previous`, `current`, `dry_run` and the change detection all use that
  effective set, so `[]` on a draft that has only the default category is no change; `tags: []` stays a real
  empty list), `featured_media` (attachment ID, `0` removes). Replacing the whole list, not add/remove, keeps
  the call idempotent and the result easy to undo.
- **Nothing sent** is `nothing_to_update`. A value equal to the current one is not a change: `changed` lists what
  differs, and a call that changes nothing writes nothing (`saved: false`, no revision).
- **Terms** are never created (`unknown_term`, with the `create-term` hint). All fields are resolved before any
  write and an unknown term in one field refuses the whole call: a refused call changes nothing. The error lists
  every missing term of both fields. `assign_terms` is needed for each taxonomy sent, also to empty it
  (`cannot_assign_terms`). Naming terms of a taxonomy the post type does not have is `unknown_term` (as in
  `create-draft`); emptying it is a no-op.
- **Status and held edits.** `draft` only (`not_a_draft`). A post that has an edit held for approval (#9) is refused
  with `held_edit` whatever its status: a person decides first. The block tools' "propose a held edit" right does
  not apply: the permission is plain `edit_post` on that post.
- **Hash.** `expected_hash` is the post's `content_hash`, checked under the post's write lock like every write.
  It guards the **content only**: a change to the title, excerpt, slug or terms between the read and this call is
  overwritten (last write wins). `content_hash` is a public contract and covers the content, so it was not widened.
  The tool description says so, and the response carries what was replaced, so a lost change can be put back.
- **Lock, dry run.** A real call holds the post's write lock (`post_busy` when another write has it, `lock_lost` if
  it took too long); `dry_run` takes no lock, runs every check and writes nothing.
- **Saving.** Title, excerpt and slug go through one `wp_update_post()` (one revision, only when title or excerpt
  changed: WordPress does not revision the slug, the terms or the thumbnail); categories through
  `wp_set_post_categories()`, tags through `wp_set_post_terms()` with IDs, the image through
  `set_post_thumbnail()` / `delete_post_thumbnail()`. The content passes through `wp_update_post()` unchanged, so for
  an account without `unfiltered_html` WordPress filters it as it would on any save; `content_hash` in the response
  is read back after the save.
- **What WordPress kept.** After the writes the fields are read back. If one differs from what was asked (a plugin
  changed the title, the image was not set, the default category) the response has the stored value in `current` and a
  `field_not_as_requested` warning with the field.

## Result

```
{ saved, dry_run?, post_id,
  changed: [field...],                 // fields whose value differs
  previous: { field: old value },      // only the fields sent
  current:  { field: new value },      // what the post has now (with dry_run: what it would have)
  content_hash, revision_id,           // revision_id: null when this call made none
  warnings: [ { code, ... } ] }
```

Terms are IDs, sorted; `featured_media` is an ID (`0` none); `slug` and the text fields are strings.

## Registration and compatibility

- Registered whenever the site has at least one post type (the list `post_types()`), **not** behind the
  `create_drafts` switch: it edits a draft that exists and gives an agent no power the block tools do not have.
  `annotations`: not destructive, not read-only, idempotent (the same call again changes nothing).
- Additive: a new tool, new warning code `field_not_as_requested`, new error codes `nothing_to_update` and
  `held_edit`; `not_a_draft`, `unknown_term`, `cannot_assign_terms`, `bad_slug`, `no_title`, `bad_media`,
  `stale_hash`, `not_found`, `cannot_edit` are existing codes with the same meaning.
- `#71` (an ambiguous category name makes `create-draft` pick the first one) is a separate issue. `update-draft`
  uses the same resolution, so the bug affects it too; fixing `resolve_draft_terms()` fixes both.

## Not covered

- Real WordPress: that one revision is saved, the permission of Contributors and Authors on `post_name`, Polylang's
  own hooks on `save_post`, a plugin that rewrites titles. The unit test stubs them; a real-site test must check
  those and a draft in each of two languages.
- Changing `post_type`, `status`, the date, the author, the parent or custom fields: no field, by design.

## Tests

`tests/update-draft.php` (stubbed WordPress, in `validation.commands`): registration, schema and annotations,
permission, each field, previous/current, dry run, no-op, undo with the previous values, nothing written on any
refusal (hash, status, held edit, unknown term, permission, bad media, a failing `wp_update_post()`), the lock, what
WordPress changed, Polylang (language of the post, the other translation untouched).
