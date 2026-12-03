# Hold an agent's edits to published posts for approval

Issue: #9 · Status: accepted (H1–H8 decided by the owner, 2026-12-02; H2 after research); #27 phase 1b merged (#55, #56); implementation on its own PR (`Closes #9`) · Plugin version at writing: 2.6.1 ·
Builds on: `.ai/specs/2026-12-01-create-draft-from-markdown.md` (Q13: the review page approves #9's held edits) and
`.ai/specs/2026-12-01-settings-screen-and-publishing.md` (settings resolution, review page under Posts)

## 📝 TLDR

A per-site switch, **hold edits to live posts**. When it is on, a write tool called on a post that is live
(`publish`, `private`, `future`) does not touch the post. The new content (and a new featured image) is stored as
**one held edit per post, in post meta of that post**, and the tool answers `held: true` with a `review_url` and a
`preview_link`. The agent keeps working on the held version: reads return it and its `content_hash`, so later
edits stack on it with the same hash rules as today. A person opens the review page that phase 1b of #27 builds
(Posts → Agent requests), sees the diff against the live post and the preview, and clicks **Approve and apply**:
the plugin saves the held content with `wp_update_post()` under the person's own rights, so WordPress keeps a
revision as for any other save. **Send back** keeps the held edit with a comment for the agent; **Discard** drops
it. A person who edits the live post in the meantime is never overwritten silently: the page shows the conflict
and the agent sees it in its next read.

Decided (H1–H8, see Decisions): storage in protected post meta on the live post (not a draft copy, not an
autosave), chosen after research into how other plugins do it; switch **off** by default for every site, with
constant, filter and a field on the settings screen; with the switch on, a Contributor-level agent account may
propose edits to any live post, so the limit is enforced by the role and not only by the tool; approval on the
#27 review page, so the implementation starts after phase 1b is merged.

## ✅ Decisions (owner, 2026-12-02)

- **H1.** Yes, implemented right after #27 phase 1b is merged (likely 2.7.0).
- **H2.** The owner asked for research before choosing, verified against documentation and core source. Result:
  **C, protected post meta on the live post** (section "Research behind H2"). Both the plugin survey and the core
  check rejected A (core can delete or show the wrong autosave) and found B's model behind years of compatibility
  bugs in the two plugins that use it.
- **H3.** Off by default for every site; settings screen field, constant and filter.
- **H4.** With the hold on, an account with the post type's `edit_posts` may propose edits to any live post, other
  people's included.
- **H5.** Approval on the #27 review page (request kind `edit`); no interim approval box.
- **H6.** A held edit enters the queue at once, on its first held write; `request-publish` only adds a note.
- **H7.** `saved: true` plus `held: true`.
- **H8.** `discard-held-edit` ships as an agent tool.

## 📝 Problem

Every write goes through `save()` → `wp_update_post()` (`replace-block`, `insert-blocks`, `delete-block`,
`move-blocks`, `unwrap-block`, `link-images`, `replace-media`) or `set_post_thumbnail()` (`set-featured-image`).
An edit to a published post is live the moment the agent saves it. "The agent proposes, I approve" is today a
rule of the workflow (the MCP client asks before each tool call), not something the plugin enforces:

- a client set to auto-approve the block tools puts every change live;
- an agent acting on instructions planted in content it read can change a live post, within what its HTML
  filtering allows;
- the revision makes a bad edit reversible, but only after readers (and caches, feeds, a headless rebuild) saw it.

For new content #27 solved this by construction: `create-draft` makes drafts only, and publishing goes through
`request-publish` and the review page. Edits to posts that are already live are the missing half (Q8 and Q13 of
the create-draft spec left them to #9).

## 📝 What every write does today (the parts that matter here)

- **Read**: `load_post()` → `get_post()`; `get-outline`, `get-blocks`, `validate-post` return
  `content_hash = md5( post_content )`.
- **Write**: `locked_write()` takes the post's lock row, reads the post fresh, `check_hash()` compares
  `expected_hash` with the live content, the tool builds the new content, `save()` checks the structure
  (`added_problems()`), honours `dry_run`, renews the lock (`check_lock()`) and calls `wp_update_post()`.
- **Featured image**: `set_featured_image()` takes the same lock but has no hash (featured images have no
  revisions; the tool returns `previous`).

So the content tools have exactly one place where content is read for a write (`load_post()` inside
`locked_write()`) and one where it is written (`save()`). The hold hooks into those two, plus
`set_featured_image()`. No tool's own logic changes.

## 📝 Where the pending change lives (H2)

| | A. Agent user's autosave | B. Draft copy ("pending revision" post) | **C. Post meta on the live post** (recommended) |
|---|---|---|---|
| How | `wp_create_post_autosave()` as the agent user: a `revision` post named `{id}-autosave-v1` | a second post of the same type, custom status (e.g. `spoko-held`), meta pointing at the original; approve copies it back. PublishPress Revisions works this way. | one meta row `_spoko_content_mcp_held_edit` on the live post: content, featured image, base hash, author, times |
| Preview | core preview shows the newest autosave of **any** user (`_set_preview()` → `wp_get_post_autosave( $id )` without a user), so a person's own later autosave hides the agent's | native draft preview of the copy | plugin's preview link (below) |
| Person can edit the proposal in the block editor before approving | partly: every editor sees the "more recent autosave" notice, but restoring it means editing as that person | **yes**, the copy opens in Gutenberg | no: approve, then edit the live post; or send back with a comment |
| Other plugins see it | autosave revisions are mostly ignored | **yes**: a new post fires `wp_insert_post`, `save_post`, `transition_post_status`; SEO, translation (Polylang), cache, search-index and headless rebuild hooks react to a post that is not real; it shows in counts, exports, `find-posts`, menus' "add posts" lists unless every query excludes the status | no: one meta row, invisible to queries |
| Hash and lock | autosave has no lock; core overwrites it when the agent user edits in the editor | two post IDs to keep in step (lock, hash, which ID the agent passes) | same post ID, same lock row, same `post_id` the agent already uses |
| Featured image | not stored in autosaves | own `_thumbnail_id` | a field in the record |
| Cleanup | core **silently deletes** it when the block editor opens and the autosave is older than `post_modified` (any later save of the live post, by a person or a plugin) | delete the copy (and its revisions, meta, terms) | delete one meta row |
| Fit for later "update-draft" fields (title, excerpt, terms) | title, excerpt, content only | everything | add fields to the record |

**Recommendation: C.** The plugin's tools change only the content and the featured image, so a copy of the whole
post is more than the hold needs, and a second post is exactly what other plugins on real sites (Polylang, SEO
plugins, the headless rebuild hooks on panel.polo.blue) would react to. The meta record keeps the post ID, the
lock and the hash machinery as they are. A is ruled out: core can delete the pending change silently and mixes it
with people's own autosaves.

What C gives up is **editing the proposal in Gutenberg before approving** (B's main advantage). The person can
approve and then edit the live post (one more revision), or send it back with a comment. H2 asks whether that is
enough.

The record (one per post; a second hold on the same post is the same record):

```text
_spoko_content_mcp_held_edit = {
  id:          one-time ID (uuid), new on every change of the held content
  content:     held post_content (already filtered for the agent user, as save() filters today)
  base_hash:   md5 of the live content when the hold started
  base_thumb:  live featured image ID when the hold started
  author:      user ID of the agent account that made the first held write
  updated_by:  user ID of the account that made the latest held write
  created, updated: Unix times
  note:        the agent's note for the reviewer (request-publish), at most 1,000 characters
  review:      { state: open | sent_back, comment }
}
_spoko_content_mcp_held_thumb = held featured image ID, 0 = remove it; absent = unchanged
```

The held featured image is a meta row of its own, not a field of the record, so `find-media-usage` finds it with
the same indexed `meta_key IN (...) AND meta_value IN (...)` lookup as `_thumbnail_id`, without unserializing every
record.

The meta key starts with `_`, so it is protected: hidden from the Custom Fields box and not writable there; the
REST API does not expose it because it is not registered with `show_in_rest`. Post meta is not copied into
revisions unless registered with `revisions_enabled` (WP 6.4+), which this key is not. Stored as a PHP array (not
JSON, so `wp search-replace` can rewrite URLs in it during a migration) with `update_post_meta()` and `wp_slash()`
(`update_post_meta()` unslashes, which would corrupt `\u003c`-style escapes in block attributes). Kept out of
copies made by other plugins: `pll_copy_post_metas` (Polylang already skips protected keys; the filter is belt and
braces) and Yoast Duplicate Post's meta exclude list (filter name to confirm at implementation).

**Size.** All of a post's meta is one object cache entry (`post_meta` group), loaded on every front-end view of the
post; memcached's default item limit is 1 MB, above which the entry silently stops being cached. A held edit
therefore refuses held content over 512 KB less a 4 KB margin for the other fields (`held_too_large`, filter
`spoko_content_mcp_held_max_bytes`), and the record is deleted as soon as it is approved or discarded.

### Research behind H2

Two independent checks (2026-12-02), one surveying plugins, one reading WordPress 7.1.5 core source:

- **PublishPress Revisions** stores each pending revision as its own `wp_posts` row (same type, `post_mime_type`
  `pending-revision`, `_rvy_base_post_id`). Its changelog shows years of fixes for that model: Polylang language not
  stored on the revision, WPML queue and database errors, Rank Math and Yoast failures, ACF fields cleared, the live
  post's featured image cleared on submit, revisions in search results, previews visible to anonymous users.
- **Yoast Duplicate Post, Rewrite & Republish** makes a copy with an internal status, copies terms and meta back into
  the original ID with revisions turned off, then deletes the copy. Polylang had to ship a dedicated integration
  for it (translation groups broke, `_dp_*` meta synced to translations); WPML created copies in the wrong language;
  CoSchedule lost data on the copy's deletion.
- **Core**: Trac #23314 ("Allow published posts to be revised without being updated immediately") is still open.
  Autosaves: see the A column. Meta revisioning (6.4+) only snapshots and restores live values; it cannot stage one.
- **Precedent for C**: Beaver Builder keeps unpublished layout changes in post meta on the live post
  (`_fl_builder_draft` next to `_fl_builder_data`).
- **Why C here**: the tools change only content and the featured image; on the owner's sites Polylang and a headless
  rebuild hook react to posts, not to protected meta (`update_post_meta()` fires no `save_post` or status transition).

## 📝 Which posts are held, and when (H3, H4)

A write is held when **the switch is on for that post and the post is live**: status `publish`, `private` or
`future` (a scheduled post goes live by itself at its date, after whoever scheduled it approved it). `draft`,
`pending` and `auto-draft` are written as today: they are not live, and `request-publish` already guards their
way to going live.

A post that **already has a held edit** always routes through the hold until the edit is approved or discarded,
even if the switch was turned off meanwhile or a person moved the post to draft. Otherwise the live content and
the held content would drift apart without anyone deciding.

The switch, by the settings rule (`constant` > saved option > default, then the filter):

```php
define( 'SPOKO_CONTENT_MCP_HOLD_LIVE_EDITS', true );
add_filter( 'spoko_content_mcp_hold_live_edits', fn ( bool $hold, WP_Post $post ) => $hold, 10, 2 );
```

Option key `hold_live_edits` in `spoko_content_mcp_settings`, a checkbox in the Tools section of the settings
screen ("Edits to published posts wait for approval"). It is independent of the publish mode: a site in `direct`
mode has chosen automation for new posts and may still want a person to approve changes to live ones (that is
what the create-draft spec's "Relation to #9" says).

**Default (H3, decided).** **Off** for every site, so pipelines that edit live posts (link fixes, `replace-media`
after an image swap) keep working; the settings screen offers it. The filter runs with `$post = null` when the tools
are registered (it decides whether `discard-held-edit` is listed and whether the write tools' descriptions mention
the hold) and with the post when a tool runs.

## 📝 Permissions: who may propose, who may approve (H4)

Today every post tool needs `edit_post` on the post. For a published post WordPress maps that to
`edit_published_posts` (and `edit_others_posts` for someone else's post). An agent account that has those can
also change the post through the **core REST API** (`PUT /wp/v2/posts/123`) with the same application password,
bypassing the hold. So the hold in the tool alone is a promise about this plugin's tools, not about the account.

The way to make it a guarantee is the role: an agent account **without** `edit_published_posts` (a Contributor,
or an Author for other people's posts) cannot change a live post through any API. Today such an account cannot
use the plugin's tools on live posts at all. With the hold on, the recommended rule is:

- **Propose (held write, and the reads it needs):** `edit_post` as today, **or**, when the hold applies to the post,
  the post type's `edit_posts` plus `read_post`. A proposal changes nothing live, so a Contributor-level account
  may make one. This is what turns "the plugin holds edits" into "the agent's account cannot put an edit live".
- **Approve, send back, discard on the review page:** a logged-in person with `edit_post` on the post (for a
  live post that means `edit_published_posts`, plus `edit_others_posts` for someone else's), with a nonce. The
  approval runs under that person's rights.
- **Discard by the agent** (`discard-held-edit`, below): the same right as proposing.

The settings screen's "Agent accounts" section (S4) adds `edit_published_posts` to its warning list when the hold
is on: "This account can change published posts through the REST API without approval."

Decided (H4): a Contributor-level account may propose edits to **other people's** live posts too. `find-posts` lists
the live posts such an account may propose edits to, as it lists the posts it may edit.

**HTML filtering of a proposal.** WordPress filters the content of a user without `unfiltered_html` when that user
saves (kses through `content_save_pre`). A held write saves nothing, and the approving person (often with
`unfiltered_html`) would save it unfiltered. So the held content is run through `content_save_pre` as the agent's
own save would be, before it is stored: a proposal never carries HTML its author could not have saved.

**A post that stopped being live.** Permission is checked before the write; the write lock then reads the post
again. If the hold no longer applies (a person moved the post to draft and there is no record) and the agent lacks
`edit_post`, the write is refused with `cannot_edit` instead of saving live.

## 📝 Reads and later edits: content_hash semantics (stacking)

While a post has a held edit, **for the agent the held version is the post**:

- `get-outline`, `get-blocks`, `validate-post` and `check-links` return the held content, its paths and
  `content_hash = md5( held content )`, plus a `held` object only when the post has a held edit: `{ state: open |
  sent_back, comment, since, updated, live_changed, review_url, preview_link }`. Optional input `version: "live"`
  (get-outline, get-blocks, validate-post) reads the live content instead (read-only; its hash cannot be used for a
  write while a hold exists, `stale_hash` explains why).
- A write checks `expected_hash` against the held content, builds on it and stores the result back into the record
  (new `id`, new `updated`, the editor's user ID added). So edits **stack**: read, edit, read, edit, exactly as
  today, and two agents racing on the same held edit get `stale_hash` from the same lock as today.
- A write whose result equals the live content (the agent undid its own change) drops the hold, so nothing waits
  for approval that would change nothing.
- `set-featured-image` on a held post stores the image in `_spoko_content_mcp_held_thumb`; `previous` reports the held value if there
  is one, else the live one.
- `find-posts` adds `held_edit` per post: the same object as `held`, or null. The `review` field stays what #27
  made it (publish requests only), so a scheduled post can show both.

Write results stay as today plus three fields, so an agent that ignores them keeps working:

```text
saved: true          the change is stored (in the hold)
held: true           not live; a person approves it
review_url, preview_link
revision_id: null    no revision yet: WordPress makes one when the edit is approved
```

`saved: true` with `held: true` rather than `saved: false` (H7): a client that retries on `saved: false` would
repeat the edit. The tool descriptions get one sentence: "On sites that hold edits to published posts, the result
has held: true: tell the person and give them review_url; never open it yourself." It is added to the
`expected_hash` field's description only when the hold is on at registration, so a site with the switch off lists
the same tools with the same text as before.

`dry_run` on a held post validates against the held content and stores nothing, as today.

## 📝 Preview link

`preview_link` = `add_query_arg( array( 'spoko_held' => <record id> ), get_preview_post_link( $post ) )`. When that
query var is present (read from `$_GET`; a registered query var is not needed), the main query is for that post
and the **viewer** has `edit_post` on it, a `the_posts` filter replaces the post with a **clone** carrying the held
content (never the same object changed in place: WP_Query then caches the changed object in the `posts` cache group
for everyone), the `_thumbnail_id` read is swapped via `get_post_metadata` for that request only, and the response
gets `X-Robots-Tag: noindex`, `nocache_headers()` and `DONOTCACHEPAGE`. For a published post `redirect_canonical`
turns `is_preview` off without a preview nonce, so the plugin does not rely on `is_preview()`. Code that calls
`get_post()` on its own (SEO plugins' meta descriptions) still sees the live content; the preview is for the body.
No nonce in the link: the agent creates it and a person opens it,
and nonces are per user; the capability check is the gate, and showing content changes nothing. A record ID that
is no longer current shows the current held version with a notice, never the live one under a held label.

**Headless sites.** The WordPress theme may not render the real frontend (panel.polo.blue vs
catalog.polo.blue). The review page therefore always shows the content **diff** itself (below), and a filter
`spoko_content_mcp_held_preview_link` (`$url, $post, $record`) lets such a site point the link at its frontend's
preview route.

## 📝 Approval: reuse the #27 review page (H5)

Phase 1b of #27 (merged in #55) built the review page `wp-admin/admin.php?page=spoko-content-review&post=<id>`
under Posts → "Agent requests" (`review.php`, `Spoko_Content_MCP_Review`), its form handler (`admin-post.php`,
action `spoko_content_review`, nonce per post) and the decisions in `Spoko_Content_MCP_Publishing::decide()`. #9 adds
a second kind of request to that page and does not build its own:

- **URL.** `…&post=<id>&kind=edit` shows the held edit; without `kind` the page shows the publish request as today.
  A scheduled post can have both. The form posts `kind=edit`, and the handler sends those decisions to
  `Spoko_Content_MCP_Held::decide()`.
- **Who.** Approving a held edit needs `edit_post` on the post (for a live post: `edit_published_posts`, plus
  `edit_others_posts` for someone else's), not `publish_post`: the post is already published. The submenu keeps its
  `publish_posts` capability.
- **Queue.** A held edit is an open request from the moment it exists; the agent does not have to call anything
  else (H6). The list shows a second table, "Edits to published posts", the count bubble adds them, and the posts
  list gets a "Review agent edit" row action. `request-publish` on a published or private post with a held edit
  only attaches a `note` for the reviewer; on one without a held edit it stays `not_a_draft` as today.
- **Page.** Title and status of the live post; who proposed it and when; the agent's note; the content diff
  live → held with `wp_text_diff()` (the same renderer as the core Revisions screen; it escapes the compared text, but its `title` arguments are printed raw, so they go through `esc_html()`), and the featured image
  before/after; the structure check of the held content; links to the preview and to the live post; a warning
  block when the live post changed since the hold started (next section).
- **Approve and apply.** Under the post's lock: reload the post and the record, refuse when the record's `id`, the
  live content hash or the live featured image is not what the page showed (fingerprint, as in #27), refuse
  when the live content changed and the person did not tick "Replace the changes made since" (below), then
  `wp_update_post( ID, wp_slash( content ) )` as the approving person, set or remove the thumbnail, delete the
  record, and store `_spoko_content_mcp_applied` (agent user, record id, approver) on the new revision with
  `update_metadata( 'post', … )` (`update_post_meta()` would write to the parent post), so the revision can say
  the text came from the agent. A save that WordPress refuses keeps the record.
- **Send back** with a comment: the record stays, `review.state = sent_back`; the agent sees the comment in its
  next read, edits further (which reopens the request) or discards.
- **Discard**: deletes the record; the live post is untouched.

Held edits do not expire (the 7-day TTL of publish requests does not apply): the record is the agent's work, and a
stale one is visible in the queue with its age.

## 📝 Conflicts: a person edits the live post meanwhile

`base_hash` is the live content's hash when the hold started. If the live content changes later (a person in the
editor, another plugin, a scheduled post's content edited by hand), the held edit is **based on an old version**:

- the agent's reads show `held.live_changed: true` with a sentence: "The published post changed after your held
  edit started. Discard it and redo the change on the current post, or ask the person to decide on the review page";
- the review page shows a warning naming who last saved the live post and when, with a Compare revisions link to
  WordPress's own revisions screen (the record keeps only the base hash, not the base content, so there is no
  base → live diff of its own), and **Approve** needs an extra tick "Replace the changes made to the published post
  since this edit started"; without it, Approve is refused with `live_changed` and the person can Discard or Send back;
- there is no automatic three-way merge in v1. Block-level merging (apply the agent's block changes onto the new
  live tree) is possible because both sides are parsed trees, but a wrong merge on a live post is worse than asking;
  it is listed under Later.

The base for the comparison is the content hash, so a person changing only the title, slug or terms is not a
conflict (the held edit never touches them); a person changing the featured image while a held one waits is
compared through `base_thumb` the same way.

## 📝 The new tool: `discard-held-edit`

`spoko-content/discard-held-edit`: input `post_id`, `expected_hash` (of the held version), `dry_run`. Deletes the
held record, under the post's lock; returns the live `content_hash` so the agent can start again from the live
post. Annotations: `write( true )` (it throws away work). Registered when the hold is on at registration (filter with
`$post = null`). A site that turns the switch off while records exist keeps them reviewable on the review page, where
a person can discard them; the agent's writes to those posts still go to the record. An agent needs it after `live_changed` or a send-back it cannot fix (H8:
recommended as a tool; alternative: only a person discards, on the review page).

## 📝 Other tools and paths that must know about the hold

- `find-media-usage` / `delete-media`: a held edit that uses an image must keep it from being deleted. The meta
  scan in `media_usage()` already reads non-revision post meta with `LIKE`, so the serialized record is found; the
  place is reported as `where: "held_edit"` instead of a generic meta key, and the held featured image
  (`_spoko_content_mcp_held_thumb`) is found by the same query as `_thumbnail_id`. A test covers both.
- `link-images`, `replace-media`: go through `locked_write()` and `save()`, so they are held like the block tools.
- `create-draft`: never live, never held.
- `publish-post` / `request-publish` (#27) on a draft: unchanged. A draft with a held record (a person unpublished
  it while an edit waited) still routes through the hold, per the rule above.
- Deleting a post deletes its meta, so the record goes with it. The plugin has no uninstall routine today; records
  of a removed plugin are inert protected meta.
- Polylang, multisite: the record is per post and per site; nothing language-specific.

## 📝 What the README must promise

Under Safety, one bullet, with no stronger claim than the code makes:

> **Edits to published posts can wait for approval.** With "hold edits to live posts" on, a tool call on a
> published, private or scheduled post stores the change next to the post instead of saving it; the result says
> `held: true` with a review link. A person with the right to edit the post approves it in wp-admin, and only then
> is it saved, with a revision. This covers this plugin's tools. An account that has `edit_published_posts` can
> still change published posts through the core REST API with the same application password; give the agent a
> Contributor account (or an Author account for other people's posts) and it can only propose.

`readme.txt` gets the same bullet and the switch under its FAQ; `BACKWARD_COMPATIBILITY.md` lists the constant, the
filter, the option key, the meta keys `_spoko_content_mcp_held_edit` and `_spoko_content_mcp_applied`, the new
output fields (`held`, `review_url`, `preview_link`, `held_edit`, `live_changed`), the read input `version`, the
tool `discard-held-edit`, the filter `spoko_content_mcp_held_max_bytes`, the error codes `nothing_held`,
`held_too_large` and the `stale_hash` variant, and the query var
`spoko_held`. All additive: with the switch off and no records, every tool behaves byte for byte as today.

## ❓ Questions as asked (recommendation first)

- **H1. Is the hold wanted at all for v2.7, or later?** Recommended: yes, as designed here, after #27 phase 1b is
  merged. The issue itself said "not needed for the first public version".
- **H2. Where the pending change lives.** Recommended: post meta on the live post (C). Alternative: a draft copy (B),
  which costs a second post that other plugins see but lets a person edit the proposal in the block editor before
  approving.
- **H3. Default.** Recommended: off for every site, switch on the settings screen, constant and filter.
  Alternatives: on for new installs only; on for everyone (would hold edits that pipelines expect to go live).
- **H4. Contributor-level agents.** Recommended: with the hold on, an account with the type's `edit_posts` may propose
  edits to any live post (also other people's), since nothing goes live without approval. Alternative: only to posts
  it authored; or keep `edit_post` (then the hold protects only against the tool, not the account).
- **H5. Approval UI.** Recommended: the #27 review page with a new `edit` kind; #9's implementation starts when phase
  1b is merged. Alternative: ship a minimal "Approve held edit / Discard" box on the post edit screen first and move
  it to the review page later (two UIs to maintain).
- **H6. When a held edit enters the queue.** Recommended: at once, on the first held write; `request-publish` only
  adds a note. Alternative: only after the agent calls `request-publish` (the agent decides when its edit is ready,
  but a forgotten call leaves an edit no person ever sees).
- **H7. Result shape.** Recommended: `saved: true` plus `held: true`. Alternative: `saved: false`, `held: true`.
- **H8. `discard-held-edit` for the agent.** Recommended: yes. Alternative: only a person discards on the review page.

## 📝 Edge cases

- **Hold on, agent writes to a draft** → saved live as today; a person publishes it later through #27.
- **Post published while the agent works** (read as draft, written after a person published it): the hash still
  matches (content unchanged), the post is now live → held. The result says so.
- **Person unpublishes a post with a held record** → still routed through the hold; approving applies to the draft.
- **Held content equal to live** → record dropped, `held: false`.
- **Agent user deleted** → the record stays (author ID no longer resolves; the page says "deleted user").
- **Two agent accounts** edit the same held post → both stack on one record; `author` is the first, `updated_by`
  the latest, and both are written to the applied revision's `_spoko_content_mcp_applied` meta.
- **`replace-media` across many posts** with the hold on → each live post gets its own held edit; the queue shows
  them one by one (bulk approve is Later).
- **Approve while WordPress refuses the save** (`wp_update_post` error, another plugin's `wp_insert_post_data`) →
  error shown, record kept.
- **kses at approval**: the held content was filtered for the agent account when written; the approving person's
  save filters again only if that person lacks `unfiltered_html`, as WordPress always does.
- **Large content**: the record holds one copy of the content; above the size limit the write is refused with
  `held_too_large` (nothing stored) and the agent tells the person to make that edit in the editor.
- **Migration with `wp search-replace`**: the record is a PHP array, so URLs inside it are rewritten like other meta;
  `base_hash` then no longer matches if the live content changed too, which shows as `live_changed`.

## 📝 Risks & impact

- **Contract** (`BACKWARD_COMPATIBILITY.md`): additive only, listed above; switch off by default means no change on
  update.
- **Agent confusion**: an agent that ignores `held` may tell the person "done" while nothing is live. Mitigated by
  the tool description sentence and by `held` in every read.
- **Approving without reading**: the residual risk of #27, same mitigations (diff, preview, structure check, the
  record-id fingerprint).
- **Review page renders agent text**: diff output from `wp_text_diff()` is escaped; the note through `esc_html()`;
  the content itself only through the diff and the preview.
- **Preview leaks**: only viewers with `edit_post` see held content; the link is `noindex`, `nocache`, `DONOTCACHEPAGE`.
  A page cache that serves logged-in users by URL alone could still cache it; the README notes it.
- **Object cache**: a held record adds its size to the post's meta cache entry while it exists; capped at 512 KB.
- Risk label: `risk-medium` (changes the destination of existing write paths when the switch is on).

## 📋 Phasing

1. **This spec**, design-only PR, owner's decisions recorded.
2. **Implementation** (after #27 phase 1b is merged, if H5 as recommended), one PR, `Closes #9`:
   switch (`SETTINGS` entry, field, sanitizer branch); `held_record()` / `store_held()` helpers; routing in
   `locked_write()` (content to check and to build on) and in `save()` (store instead of `wp_update_post()`);
   `set_featured_image()`; reads with `held` and `version`; permission rule (H4); `discard-held-edit`; preview
   filter; review page kind `edit` (approve/apply under lock, send back, discard, conflict tick); `find-posts`
   fields; `media_usage()` place; docs.
   Tests (`tests/hold-live-edits.php`, plain PHP, WordPress checkout for the block parser): switch off → byte-for-byte
   today's results; draft not held; publish/private/future held; read returns held hash; second edit stacks and
   `stale_hash` on the live hash; edit back to live drops the hold; `dry_run` stores nothing; featured image held;
   Contributor may propose but not approve; approve refused on a changed record id, refused on `live_changed`
   without the tick, applies with it; send back keeps the record; discard restores live hash; preview swaps content
   only for a viewer with `edit_post` and never changes the cached post object; `held_too_large` above the cap
   stores nothing; `wp_slash()` keeps `<` escapes byte for byte; `media_usage()` counts held content and held
   thumbnail.
3. **Later**: block-level merge on conflict; bulk approve; held changes to title/excerpt/terms when `update-draft`
   lands; approving in the chat if MCP elicitation reaches clients.
