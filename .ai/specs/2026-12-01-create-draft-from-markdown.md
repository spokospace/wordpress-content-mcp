# create-draft: an agent prepares a new post as a draft from Markdown

Issue: #27 · Status: proposed, waiting for the owner's answers (Open Questions) · Plugin version at writing: 2.1.1

## 📝 TLDR

Add one ability, `spoko-content/create-draft`. It creates a new post or page with status `draft`,
always: the status is not an input. The agent reads a Markdown file, converts the body to Gutenberg
block markup itself and maps the front matter to the tool's fields; the plugin validates the markup
the way it validates every other write (block structure check, HTML filtering from 2.1.0), checks
the terms and the featured image against what already exists, and inserts the draft. It needs the
post type's `create_posts` capability (`edit_posts` for posts, `edit_pages` for pages), never
`publish_posts`, so a Contributor account is enough. By default publishing, scheduling and trashing stay
with a person in wp-admin.

For sites that want the whole process automated, a second ability, `spoko-content/publish-post`, publishes
or schedules an existing draft. It is **off by default**: a site turns it on with a constant or filter, and
even then it works only when the agent's own user has `publish_posts`. So the argument the spoko.space case
study makes for this plugin over AI Engine and Block MCP becomes "least access by default": drafts only
until the site owner turns publishing on, and never more than the agent's user already has.

Recommendations in one line each:

- **Markdown → blocks: option A** (the agent converts, the plugin validates). No parser in the plugin.
- **On by default with an off switch** (constant and filter), because the same credentials can already
  create drafts through the core REST API; the switch is for owners who want an edit-only tool list.
- **Images: existing media only** in v1 (`find-media` IDs and URLs); uploading is a separate ability later.
- **Terms: existing ones only** in v1; creating terms belongs to the Roadmap's terms item.
- **Polylang: language in v1, pairing as a second phase**, behind `edit_post` on the original.
- **Duplicate protection** with an optional `source_key` (e.g. the Markdown file's path), stored as post meta.
- **Publishing: a separate, opt-in `publish-post`**, never a flag on `create-draft`, so a site can expose drafts
  only, or drafts plus publishing, and an MCP client can ask for approval on publishing alone.

## ❓ Open Questions

- **Q1. Default on or opt-in?** Recommended: on, with `SPOKO_CONTENT_MCP_CREATE_DRAFTS` (`false` turns it
  off) and the filter `spoko_content_mcp_create_drafts`. Alternative: off until a site sets the constant to `true`.
- **Q2. Markdown conversion: A (agent) or B (bundled parser)?** Recommended: A for v1, see the comparison.
- **Q3. Unknown tags: refuse, or create them when the user has the taxonomy's `edit_terms`?** Recommended:
  refuse in v1 and list the unknown names, so the agent asks; creating terms ships with the terms Roadmap item.
- **Q4. Polylang pairing (`translation_of`) in v1, or only `lang`?** Recommended: `lang` in v1, pairing in
  phase 2. Pairing changes the original post's translation group, which for a published original is a change
  to a live post (see #9).
- **Q5. Allow `status: "pending"` (Pending Review) besides `draft`?** Recommended: no, draft only. Pending is
  still unpublished, but it puts the post into an editorial queue on behalf of the agent; it can be added later
  without breaking anything.
- **Q6. README Roadmap: keep "moving them to the trash"?** Recommended: drop it for now. Publishing now has an
  opt-in path, but trashing removes content readers may be using; if automation ever needs it, it gets its own
  opt-in ability the same way `publish-post` does.
- **Q7. Follow-up `update-draft` (title, slug, excerpt, terms, featured image of a post that is still a draft)?**
  The block tools already edit a draft's content, but not its other fields. Recommended: a separate, small
  spec after this one ships; it refuses any post whose status is not `draft`.
- **Q8. `publish-post` scope: publish and schedule only, or also unpublish (back to draft) and reschedule?**
  Recommended: publish and schedule a `draft` or `pending` post only. Unpublishing a live post is a change to a
  published post (#9's territory) and can come later behind the same switch.
- **Q9. Mark `publish-post` as destructive (`destructiveHint`)?** Publishing deletes nothing, but it is the one
  outward-facing step. Recommended: yes, so clients that confirm destructive tools ask before it, as they do for
  `replace-block`.
- **Q10. Ship `publish-post` in the same release as `create-draft`, or one minor release later?** Recommended:
  the same release (2.2.0) as phase 1b, since it is small and the owner wants it; it stays off unless turned on.

## 📝 Problem Statement

The owner writes articles as Markdown files (front matter plus body) and wants an agent to put them into
WordPress. Today the plugin can only edit posts that exist: `load_post()` reads by ID, and the eleven
abilities read, validate or rewrite blocks of that post. So someone has to create the post and paste the
article first, or give the agent another tool that can also publish:

- **AI Engine** (Meow Apps) has an MCP server that creates and edits posts and, per its WordPress.org page,
  turns Markdown into real blocks. It can publish; its page says a site can "keep assistants on drafts only",
  so drafts-only is a setting the owner has to choose, not the tool's shape.
- **GravityKit Block MCP** has `create_post` with status `draft`, `publish` or `future`, and `update_post`,
  which also trashes and untrashes. Publishing is refused only when the user lacks the capability.

Both are good tools. This plugin's position, made in the spoko.space case study, is narrower: an agent edits,
a person decides what goes live. A create tool that can only make drafts keeps that position. The agent's
WordPress user can be a Contributor, who cannot publish even through the REST API, so the limit is enforced
twice: by the tool, which has no status input, and by the role.

The owner also wants the option of a fully automated pipeline (write, convert, publish) on sites where that is
the point. The difference from the tools above is then the default and the shape, not whether publishing is
possible at all: publishing is a separate tool that does not exist on a site until its owner turns it on, needs
the agent user's own `publish_posts`, and goes through the same hash check, lock and dry run as every write.

## 📝 Proposed Solution

### The ability

`spoko-content/create-draft` (clients see `spoko-content-create-draft`), annotations `write( false )`
(not read-only, not destructive, not idempotent). Description, in the tool text the agent reads:
"Create a new post or page as a draft from block markup. The draft is not published; a person reviews and
publishes it in WordPress. Convert Markdown to blocks first (core/paragraph, core/heading, core/list with
core/list-item, core/quote, core/code, core/table, core/image, core/separator)."

Input (all optional except `title` and `markup`):

| Field | Type | Front matter key it usually comes from | Notes |
|---|---|---|---|
| `post_type` | `post` \| `page` | — | Default `post`. The list comes from the same place as #4's when that lands. |
| `title` | string, 1–300 chars | `title` | Plain text: tags are stripped, entities decoded once. |
| `markup` | string, 1–1,000,000 chars | the body | Same schema and limit as the other write tools. |
| `slug` | string | `slug` | `sanitize_title()`. See Edge Cases for uniqueness. |
| `excerpt` | string, up to 1,000 chars | `excerpt`, `description` | Plain text. |
| `categories` | array of strings or integers | `categories` | Name, slug or ID of an existing category. Posts only. |
| `tags` | array of strings or integers | `tags` | Same, for `post_tag`. |
| `featured_media` | integer | `image`, `cover`, `featured_image` | Attachment ID, e.g. from `find-media`. |
| `lang` | string | `lang`, `language` | Polylang language slug; only when Polylang is active. |
| `translation_of` | integer | `translation_of` | Phase 2 (Q4). |
| `source_key` | string, up to 191 chars | the file path, or `id` | Duplicate protection, see below. |
| `dry_run` | boolean | — | Validate everything, insert nothing. |

There is no `status`, `date`, `author`, `parent`, `template`, `password` or `meta` input. `post_author` is the
current user. A field outside the schema is refused by core's input validation.

Output:

```json
{
  "saved": true,
  "post_id": 123,
  "status": "draft",
  "content_hash": "…",
  "edit_link": "https://site/wp-admin/post.php?post=123&action=edit",
  "preview_link": "https://site/?p=123&preview=true",
  "categories": [5],
  "tags": [12, 14],
  "featured_media": 456,
  "content_filtered_on_save": false,
  "warnings": []
}
```

`content_hash` is the same hash `get-outline` returns, so the agent can go on editing the new draft with the
block tools without reading it first. `revision_id` is not returned: WordPress makes no revision for a first
insert, and the way back from a wrong draft is deleting it, which a person does. Every later edit through the
block tools saves a revision as usual. A dry run returns `dry_run: true`, `saved: false`, the would-be
`content_hash`, the resolved term IDs and the warnings.

### Opt-in or not (Q1)

The tool gives the agent no power its user does not already have: an application password with `edit_posts`
can `POST /wp/v2/posts` with `status: draft` today, and with `publish_posts` it can publish. What changes is
the tool list the agent sees and that the plugin's own promise ("edits existing posts") gets wider. A draft is
not public, and a Contributor account bounds it. So the recommendation is on by default, with an off switch
that removes the ability from the list altogether (not registered, rather than registered and refusing):

```php
define( 'SPOKO_CONTENT_MCP_CREATE_DRAFTS', false );
// or
add_filter( 'spoko_content_mcp_create_drafts', '__return_false' );
```

The changelog and the WordPress.org readme say that the release adds a tool and how to turn it off. If the
owner prefers opt-in, the same constant with `true` turns it on and nothing else in this spec changes.

### Markdown to blocks (Q2)

**Option A: the agent converts, the plugin validates.** The plugin never sees Markdown. The agent writes block
markup, as it already does for `insert-blocks`, and the plugin runs the existing checks:

1. `filter_agent_markup()` (kses with the plugin's embed, PDF and SVG allowances, or `wp_kses_post()` for users
   without `unfiltered_html`), unless `allow_unfiltered_html()` says otherwise. These take a `$post`; for a new
   post they get an unsaved `WP_Post` with `ID 0`, the requested `post_type` and status `draft`, so the
   `spoko_content_mcp_allowed_html` and `spoko_content_mcp_allow_unfiltered_html` filters keep receiving a
   `WP_Post` as documented.
2. `parse_markup()`: refuses HTML outside block comments (`freeform_html`) and empty markup (`no_blocks`).
3. `find_problems()` on the serialized result: refuses unbalanced block comments (`invalid_result`).
4. New, as warnings only: block names that are not registered (`WP_Block_Type_Registry::is_registered()`),
   and images that are not in the media library (see Images).

What the server cannot check is whether a block's inner HTML matches what the block's JavaScript `save()`
would produce; that check exists only in the editor. A mismatch shows as "This block contains unexpected or
invalid content" with a one-click recovery. For a draft that a person opens before publishing, that is the
right place for it to surface. The tool description lists the expected markup for the common blocks (list
items as `core/list-item` inner blocks since WordPress 6.1, code escaped inside `core/code`), so the agent
gets it right more often.

**Option B: the plugin converts with a bundled parser.** The candidates are Parsedown (MIT, one file, last
stable release in 2019) and league/commonmark (BSD-3, maintained, but a Composer package with several
dependencies). Either one produces HTML, not blocks. WordPress has no PHP converter from HTML to blocks (the
raw-handling transforms live in `@wordpress/blocks`, in JavaScript), so option B is a parser plus a home-grown
HTML-to-block-markup serializer that has to follow core's block markup as it changes. On WordPress.org, bundled
libraries are allowed when GPL-compatible, but they have to be shipped (not downloaded), guarded against
another plugin loading the same class, and they widen what the review and Plugin Check look at. The repo has
no Composer and no build step today.

| | A: agent converts | B: bundled parser |
|---|---|---|
| Code in the plugin | none new for conversion | parser + HTML→blocks mapper |
| WordPress.org review | nothing new | bundled library, class collisions, more to check |
| Output consistency | depends on the agent; the structure check catches broken markup, the editor catches invalid block HTML | the same input always gives the same output |
| Markdown flavours (tables, footnotes, front matter) | whatever the agent reads | whatever the parser supports |
| Fits the plugin's model | yes: every write tool already takes block markup | a second input format |

Recommendation: **A for v1.** If agents keep producing invalid block HTML, the cheaper next step is a
reference converter outside the plugin (a small script or skill the agent runs before calling the tool), not a
parser inside it.

### Front matter

The agent maps the front matter to the input fields; the plugin does not parse YAML. The table above names the
usual keys (Jekyll, Hugo and Astro use these). Keys with no field (`date`, `draft`, `author`, `layout`) are
ignored by the agent; the tool description says so. A `draft: false` in the file does not publish anything.

**Terms.** Each entry of `categories` and `tags` is resolved to an existing term of that taxonomy, by ID, slug,
then name. The user needs the taxonomy's `assign_terms` capability (`edit_posts` for both core taxonomies),
which `wp_insert_post()`'s `tax_input` checks too. An entry that matches nothing makes the call fail with
`unknown_term`, listing every unmatched entry, so the agent can ask the person or drop them (Q3). Pages have no
categories or tags; sending them for a page is `unknown_term` as well. Creating terms is the README's
"categories and tags" item and needs the taxonomy's `edit_terms` (Editor and above).

**Featured image.** `featured_media` must be an existing image attachment the user may read (the same
`read_post` rule `find-media` uses), and the post type must support thumbnails; otherwise `bad_media`.

**Polylang (Q4).** When Polylang is active (`function_exists( 'pll_set_post_language' )`), `lang` must be one
of `pll_languages_list()` (else `unknown_language`) and is set on the draft. Without Polylang, `lang` is
ignored with a warning. Phase 2 adds `translation_of`: the user needs `edit_post` on that post, the original must
have a language different from `lang`, and the slot must be free (`pll_get_post_translations()`); then
`pll_save_post_translations()` joins the draft to the original's group. Pairing touches the original's
translation group, not its content, which is why it gets its own phase and its own check.

### Images

Option kept for v1: **existing attachments only.** The agent looks images up with `find-media` (or the person
uploads them first) and writes `core/image` blocks with the attachment's `id`, `wp-image-{id}` class and URL.
The plugin checks every `core/image` `id` against the media library; an image with no attachment, or whose
`src` is outside the uploads base and the media aliases (`media_path()`), is not refused but listed in
`warnings` (`image_not_in_library`), because hotlinked or external images are sometimes intended.

Uploading is a separate ability later (`upload-media`, needs `upload_files`). It is out of v1 because each way
in has its own risk: base64 in the MCP call is large and slow, and sideloading from a URL makes the server
fetch an address the agent chose (`wp_safe_remote_get()` and a size and type limit at the least).

### Duplicate protection and locking

A retried call must not leave two drafts. With `source_key` (e.g. `content/posts/2026-12-01-foo.md`), the
plugin stores it in the post meta `_spoko_content_mcp_source_key` and refuses a second create with the same key
for the same post type with `draft_exists`, returning the existing `post_id` and its status (whatever the status
is, including published: the agent then edits that post with the block tools, or a person decides). Without
`source_key` there is no check, and the tool description recommends sending one.

The 2.1.0 write lock is per post ID and a new post has none. The create takes the same kind of lock row on the
key instead, `_spoko_content_mcp_lock_src_<md5( post_type:source_key )>`, with the same TTL, wait,
`post_busy` and `lock_lost` behaviour, so two concurrent creates with one key give one draft and one
`draft_exists` (or `post_busy`). Without `source_key` no lock is taken. A dry run takes none either. The new row
prefix is additive: the lock rows of the existing tools are unchanged.

Every draft the tool creates also gets `_spoko_content_mcp_created` (Unix time), so a person can find the
agent's drafts and a later `find-posts` filter can list them.

### Capabilities

| Check | Where | Why |
|---|---|---|
| `current_user_can( $type->cap->create_posts )` | `permission_callback`, with the post type from the input | `wp_insert_post()` checks nothing itself. `create_posts` maps to `edit_posts` / `edit_pages`. |
| `assign_terms` of each taxonomy | execute, before insert | Same rule as `tax_input`. |
| `read_post` on `featured_media` | execute | As `find-media`. |
| `edit_post` on `translation_of` | execute, phase 2 | Pairing changes that post's group. |
| `publish_posts` | **never checked, never needed by `create-draft`** | Status is hard-coded to `draft`. Only the opt-in `publish-post` checks it (`publish_post` meta capability). |

After the insert the plugin reads the status back. A plugin hooked on `wp_insert_post_data` could change it;
then the response carries the real `status` and a `status_changed` warning. The tool does not try to undo it.

### Opt-in publishing: `publish-post`

**Switch.** Not registered unless the site turns it on; the default is `false`:

```php
define( 'SPOKO_CONTENT_MCP_ALLOW_PUBLISH', true );
// or, e.g. per user or per post type:
add_filter( 'spoko_content_mcp_allow_publish', '__return_true' );
```

The filter (`$allow, $post`) runs twice: at registration with `$post = null`, which decides whether the tool is
listed at all, and again inside `execute` with the post, so a site can allow publishing for some posts or post
types only. Turning it on changes nothing for an agent user without
`publish_posts`: the permission check refuses, as it would in wp-admin. A site that wants drafts-only for one
agent and publishing for another gives them two WordPress users, a Contributor and an Author.

**Input:** `post_id`, `expected_hash` (from the latest read, as for every write), optional `date` (ISO 8601
with a time zone offset; a future date schedules the post as `future`, no date publishes now, a past date is
refused with `bad_date` because backdating is not what an automated pipeline needs), `dry_run`.

**Permission:** `current_user_can( 'publish_post', $post_id )`, the meta capability WordPress maps to the post
type's `publish_posts` (and to `edit_others_posts` for someone else's post), plus `edit_post`.

**What it does.** Runs under `locked_write()`, so the hash check and the lock from 2.1.0 apply: if a person
changed the draft after the agent read it, publishing is refused with `stale_hash`. It refuses a post whose
status is not `draft` or `pending` (`not_a_draft`, with the current status), and content that `find_problems()`
rejects (`invalid_result`) or that has an empty title (`no_title`). Then `wp_update_post()` with `post_status`
`publish` or `future`, and for a date `post_date`, `post_date_gmt` and `edit_date => true`. The content is not
touched, so WordPress saves no new revision; the latest content revision stays the way back, and the response
returns `previous_status` so a person (or a later unpublish tool, Q8) can put it back.

**Dry run** does every check and returns the status and date the post would get and its permalink, without
saving or locking.

**Output:** `saved`, `post_id`, `status` (`publish` or `future`), `previous_status`, `date_gmt`, `permalink`,
`content_hash`. Error codes: `not_a_draft`, `bad_date`, `no_title`, plus the shared `stale_hash`, `post_busy`,
`lock_lost`, `invalid_result`.

**Why a separate tool, not `create-draft` with `publish: true`.** The switch can remove it from the tool list,
so a drafts-only site has no publishing tool for an agent to be talked into using; MCP clients approve tools one
by one, so an owner can auto-approve `create-draft` and confirm every `publish-post`; and the agent publishes a
post that already exists, which a person may have opened and changed in between, which the hash check catches.

**Against the "least access" argument.** The default install is unchanged: drafts only, nothing can go live.
Publishing needs two decisions by the site, not by the agent: the switch and a user with `publish_posts`.
The case study's wording changes from "it cannot publish" to "it cannot publish unless the site owner turns it
on, and then only through one tool with the same checks as every edit".

## 📝 Relation to #9 and to the Roadmap

**#9 (hold edits to published posts for approval)** is the same rule for existing posts: an agent proposes, a
person approves. For new content `create-draft` gets it by construction, since a draft is not live; #9 is
still needed for edits to published posts and does not block this spec. A site that turns `publish-post` on
has chosen automation over approval for new posts; #9's hold would then be the remaining guard for edits to
posts already live, and the two switches are independent. Two pieces are worth sharing when #9 is
built: the `preview_link` in the response, and the `_spoko_content_mcp_created`-style marker, so a person can
list "everything the agent prepared".

**README Roadmap** today lists "creating and updating posts and pages, moving them to the trash", "categories
and tags" and Polylang pairing. After this ships it would read:

- creating drafts — **done** (`create-draft`), moved to the tool table;
- publishing and scheduling — **done, opt-in** (`publish-post`), with the switch documented under Safety;
- updating a draft's title, slug, excerpt, terms and featured image — `update-draft` (Q7);
- categories and tags: creating terms;
- Polylang pairing — phase 2 of this spec, or the existing item if Q4 says later;
- moving posts to the trash — dropped (Q6): stays with a person.

`readme.txt` (the WordPress.org page) gets the same tool row, the off switch and the changelog entry.

## 📝 Edge Cases & Failure Scenarios

- **Slug already taken.** WordPress makes a draft's slug unique only when it is published, so two drafts can
  hold the same slug and the published one gets `-2`. The tool keeps the slug and adds `slug_taken` to
  `warnings` with the other post's ID when a post of that type already uses it.
- **Huge or empty body.** `markup` limits as for the other tools; `no_blocks` when nothing is left after filtering.
- **Markup that kses changes.** Saved filtered, `content_filtered_on_save: true`, as in 2.1.0.
- **Agent sends `status`, `date` or `author`.** Refused by schema validation (no such field).
- **Contributor account.** Works: creates the draft, can edit it afterwards with the block tools, cannot
  publish; cannot upload, so `featured_media` must already exist.
- **Page with categories/tags.** `unknown_term`.
- **Polylang inactive, `lang` given.** Ignored, warning `polylang_inactive`.
- **Duplicate key in a published post.** `draft_exists` with that post's ID and status `publish`; nothing created.
- **Insert fails** (`wp_insert_post()` returns `WP_Error`): passed through, lock released.
- **Terms or Polylang fail after insert.** Resolve and validate everything before inserting, so the only
  post-insert failures are database errors; then the draft exists and the error names its `post_id`.

## 📝 Risks & Impact Review

- **Contract (BACKWARD_COMPATIBILITY.md):** two new tools (one of them off by default), two constants and two
  filters, new error codes (`draft_exists`, `unknown_term`, `bad_media`, `unknown_language`, `not_a_draft`,
  `bad_date`, `no_title`) and a new lock row prefix. All additive. Docs that say "eleven abilities" (AGENTS.md,
  BACKWARD_COMPATIBILITY.md) change to say how many are always on and which are behind a switch. Clients pick
  up new tools after a restart.
- **Publishing turned on.** An agent acting on instructions planted in content it read could publish a draft.
  Mitigations: off by default, the user's own `publish_posts`, the destructive hint (Q9) so clients confirm it,
  the hash check, and HTML filtering of everything the agent wrote. The README says plainly that turning it on
  means an agent can put content live without a person.
- **Draft clutter.** An agent in a loop can create many drafts. They are not public, carry the marker meta and
  the `source_key`, and a person deletes them in bulk. A per-user rate limit is not proposed for v1.
- **Positioning.** The README and the case study say the plugin edits existing posts. The release note has to
  say plainly: it can now create drafts, never publish, and here is the switch.
- Risk label: `risk-medium` (a new write path, no change to existing ones).

## 📋 Phasing

1. **create-draft core:** ability, schema, permission, kses/structure validation with the unsaved `WP_Post`,
   terms and featured image resolution, `source_key` dedupe and lock, warnings, dry run, off switch; tests;
   README, readme.txt, AGENTS.md, BACKWARD_COMPATIBILITY.md, changelog. Minor release (2.2.0).
1b. **publish-post (opt-in):** switch, ability, `publish_post` check, status and date rules, dry run; tests that
   it is not registered by default, refused without `publish_posts`, refused on a stale hash and on a post that
   is not a draft, and schedules for a future date. Same release as phase 1 unless Q10 says otherwise.
2. **Polylang:** `lang` (if not already in phase 1) and `translation_of` per Q4.
3. **Separate specs:** `update-draft` (Q7), `upload-media`, creating terms.

## 📋 Implementation Plan (phase 1)

1. `abilities()`: add `spoko-content/create-draft`, registered only when the switch allows it; schema as above,
   reusing `$markup` and `$dry_run`; `permission_callback` checks the post type's `create_posts`.
2. `create_draft()`: build the unsaved `WP_Post`, filter and parse the markup (`filter_agent_markup()`,
   `parse_markup()`, `serialize_blocks()`, `find_problems()`), resolve terms, check `featured_media`, collect
   warnings; return on `dry_run`.
3. With `source_key`: take the key lock (a variant of `acquire_lock()` keyed by name, not post ID), look up the
   meta, refuse with `draft_exists`.
4. `wp_insert_post()` with `post_status => 'draft'`, `post_author => get_current_user_id()`, `wp_slash()`ed
   content, title, excerpt, slug and `meta_input`; then terms, thumbnail, Polylang language; read the status back.
5. Tests in `tests/write-path.php` (or a new `tests/create-draft.php` added to the validation commands): status
   is always `draft`; refused without `create_posts`; kses applied for users without and with `unfiltered_html`;
   dry run inserts nothing; `draft_exists` on a repeated key; `unknown_term`; `bad_media`; warnings for
   unregistered blocks and external images.
6. Check on a real WordPress with the MCP Adapter: a Contributor and an Author create drafts, the drafts open in
   the editor without block validation errors for the common blocks, nothing can be published through the tool.
