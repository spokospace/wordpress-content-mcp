# create-draft: an agent prepares a new post as a draft from Markdown

Issue: #27 · Status: Q1–Q10 accepted; Q11–Q13 (review and approval) proposed, waiting for the owner · Plugin version at writing: 2.1.1

## 📝 TLDR

Add one ability, `spoko-content/create-draft`. It creates a new post or page with status `draft`,
always: the status is not an input. The agent reads a Markdown file, converts the body to Gutenberg
block markup itself and maps the front matter to the tool's fields; the plugin validates the markup
the way it validates every other write (block structure check, HTML filtering from 2.1.0), checks
the terms and the featured image against what already exists, and inserts the draft. It needs the
post type's `create_posts` capability (`edit_posts` for posts, `edit_pages` for pages), never
`publish_posts`, so a Contributor account is enough. By default publishing, scheduling and trashing stay
with a person in wp-admin.

Publishing goes through a review. `spoko-content/request-publish` puts a prepared post into WordPress's
"Pending Review" with an optional date and returns a review link. The agent asks the person to approve it, and
the person approves in wp-admin, on a page that shows what goes live. The click publishes or schedules the post
under the person's own rights. The agent cannot approve for them, and its user needs no `publish_posts`. For
sites that want the whole process automated, `spoko-content/publish-post` publishes or schedules directly. It is
**off by default**, needs the site's `direct` mode and the agent user's own `publish_posts`. Both take dates, a
publishing queue (`queue: true`) and rescheduling. So the argument the spoko.space case study makes for this
plugin over AI Engine and Block MCP becomes "least access by default": the agent prepares and asks, a person
approves, and full automation only when the site owner turns it on.

Decisions in one line each (details under Decisions):

- **Markdown → blocks: option A** (the agent converts, the plugin validates). No parser in the plugin.
- **On by default with an off switch** (constant and filter), because the same credentials can already
  create drafts through the core REST API; the switch is for owners who want an edit-only tool list.
- **Images: existing media only** in v1 (`find-media` IDs and URLs); uploading is a separate ability later.
- **Terms: existing ones only** in v1; creating terms belongs to the Roadmap's terms item.
- **Polylang: language in v1, pairing as a second phase**, behind `edit_post` on the original.
- **Duplicate protection** with an optional `source_key` (e.g. the Markdown file's path), stored as post meta.
- **Review and approval:** `request-publish` plus a review page in wp-admin, on by default (`approval` mode).
- **Direct publishing: a separate, opt-in `publish-post`** (`direct` mode), never a flag on `create-draft`.
- **Scheduling:** a date in the site's time zone or with an offset, `queue: true` for the next free slot,
  rescheduling and unscheduling of posts that are not live yet.
- **Link and image check:** `check-links` for any post, run also by `create-draft`, `request-publish`, the
  review page and `publish-post`; internal links and media checked in the database and on disk, external links
  over HTTP with a time budget and a 24-hour cache. Warns by default, never crawls the whole site.

## ✅ Decisions (owner, 2026-12-01)

The owner accepted every recommendation and asked for scheduling options for automated pipelines (Q8, and
"Scheduling" under `publish-post`).

- **Q1.** `create-draft` is on by default, with an off switch: `SPOKO_CONTENT_MCP_CREATE_DRAFTS` (`false`) and
  the filter `spoko_content_mcp_create_drafts`.
- **Q2.** Option A: the agent converts Markdown to blocks, the plugin validates. No parser in the plugin.
- **Q3.** Unknown tags and categories are refused with `unknown_term`, listing the names; creating terms ships
  with the terms Roadmap item.
- **Q4.** `lang` in phase 1; Polylang pairing (`translation_of`) in phase 2, behind `edit_post` on the original.
- **Q5.** `create-draft` creates `draft` only; no `pending`.
- **Q6.** "Moving them to the trash" is dropped from the README Roadmap. If automation ever needs it, it gets its
  own opt-in ability the way `publish-post` does.
- **Q7.** `update-draft` (title, slug, excerpt, terms, featured image of a post still in `draft`) is a separate,
  small spec after this one ships.
- **Q8.** `publish-post` publishes and schedules `draft` and `pending` posts, and manages posts that are scheduled
  but not live yet (`future`): reschedule, publish now, or take back to draft. Unpublishing a live post stays out
  (#9's territory).
- **Q9.** `publish-post` carries `destructiveHint`, so clients that confirm destructive tools ask before it.
- **Q10.** `publish-post` ships in the same release as `create-draft` (2.2.0), as phase 1b, off unless turned on.

Added after a second note from the owner: "we need some kind of review, and with consent the option to publish
not only drafts; e.g. a question to the user for approval, and after that question and consent, publishing".
The section "Review, approval and publishing" answers it. These points follow from it and are open for the
owner to confirm:

- **Q11.** Consent is given in WordPress (review page, a logged-in person with `publish_post`), not by the agent
  saying the user agreed. The agent asks the question in the chat and hands over the link. Proposed: yes; MCP
  elicitation (asking in the chat itself) only once the adapter is shown to support it.
- **Q12.** `approval` mode is the default, so `request-publish` and the review page come with the update. Proposed:
  yes, because nothing goes live without a person's click. Alternative: `off` by default.
- **Q13.** The review page is also where #9's held edits to live posts get approved, but holding those edits
  stays in #9. Proposed: yes, build the page and request record here so #9 reuses them.
- **Q14 (decided).** A link and image check for one post goes into this spec: internal and external links, the
  tool `check-links` and the same check in the draft, review and publish steps (section "Link and image check").
  Site-wide periodic reports stay with the existing tools (the broken-link plugin on blog.polo.blue, the
  broken-images page in panel.polo.blue).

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

The owner also wants publishing to happen after a review, with consent, and, on sites where that is the
point, a fully automated pipeline (write, convert, schedule, publish). The difference from the tools above is
then the default and the shape, not whether publishing is possible at all: by default the agent can only ask,
a person approves in WordPress, and direct publishing is a separate tool that does not exist on a site until
its owner turns it on, needs the agent user's own `publish_posts`, and goes through the same hash check, lock
and dry run as every write.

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
`warnings` (`image_not_in_library`), because hotlinked or external images are sometimes intended. A missing file
behind an existing attachment and an `id` that disagrees with the `src` are found by the link and image check.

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
| `publish_posts` | **never needed by `create-draft` or `request-publish`** | Status is hard-coded to `draft` / `pending`. The review page checks the approving person's `publish_post`; only the opt-in `publish-post` checks the agent user's. |

After the insert the plugin reads the status back. A plugin hooked on `wp_insert_post_data` could change it;
then the response carries the real `status` and a `status_changed` warning. The tool does not try to undo it.

### Review, approval and publishing

The owner's requirements: a review step, and publishing beyond drafts **after the person has been asked and said
yes**, plus scheduling for automated pipelines. The plugin cannot know that the agent really asked the person.
An agent can claim "the user approved" whether or not it did, and so can text planted in content it read. So the
consent is given **in WordPress, by a logged-in person with the right to publish**, never in a tool argument.
Three modes, set per site:

```php
define( 'SPOKO_CONTENT_MCP_PUBLISH', 'approval' ); // 'off' | 'approval' (default) | 'direct'
add_filter( 'spoko_content_mcp_publish_mode', fn ( string $mode, ?WP_Post $post ) => $mode, 10, 2 );
```

The filter runs at registration (`$post = null`, decides which tools are listed) and again per post in
`execute`, so a site can use `direct` for one post type and `approval` for another.

| Mode | Tools listed | Who makes the post live | Agent user needs |
|---|---|---|---|
| `off` | `create-draft` only | a person in wp-admin, as today | `create_posts` |
| `approval` (default) | + `request-publish` | the person who approves the request, at the moment they click | `edit_post` (a Contributor is enough) |
| `direct` (opt-in) | + `request-publish`, `publish-post` | the agent | its own `publish_post` |

`approval` is the default because it adds no power: nothing goes live without a click by a person who could
publish the post anyway.

#### The approval flow (`request-publish`)

1. The agent prepares the post (`create-draft`, block tools) and calls `request-publish` with `post_id`,
   `expected_hash`, an optional `date` (see Scheduling), an optional `note` for the reviewer (plain text, up to
   1,000 characters: what changed, the source file) and `dry_run`.
2. The plugin validates the post as `publish-post` would (structure, title, status), sets it to `pending`
   (WordPress's own "Pending Review", so it shows up in the posts list's Pending view), stores the request in
   post meta `_spoko_content_mcp_publish_request` (requesting user, time, date, note, a one-time request ID) and
   returns `review_url` plus `preview_link`.
3. **The agent asks the person**, in the conversation: "Ready to publish 'X' on 3 Dec at 9:00. Review and approve
   here: <review_url>". This is the question the owner asked for; the tool description tells the agent to ask
   it and to pass the link on, never to open it itself.
4. The person opens `review_url` (`wp-admin/admin.php?page=spoko-content-review&post=123`). The page needs a
   login and `publish_post` on that post. It shows what goes live: title, slug, excerpt, categories and tags,
   featured image, the date (editable), the agent's note, the validation result, a link to the preview and to
   the editor, and the diff against the last published revision when the post was live before. Buttons:
   **Approve and publish** (or **Approve and schedule**) and **Send back** with a comment.
5. Approve publishes or schedules the post right away, **under the approving person's own capabilities**, so the
   agent user never needs `publish_posts`. The form carries a fingerprint of what the page showed (title, slug,
   excerpt, content, terms, featured image, date); if the post changed between loading the page and the click,
   the approval is refused and the page reloads with the new state. A person cannot approve what they did not see.
6. Send back returns the post to `draft` and stores the comment. The agent reads the outcome with `find-posts`,
   which gains a `review` field (`requested`, `approved`, `sent_back`, with the comment and dates) and a `status`
   filter (`draft`, `pending`, `future`), so it can also list the review queue and the publishing schedule.

A request expires after 7 days (`spoko_content_mcp_review_ttl`), one open request per post; a new request
replaces the old one. The page is plain server-rendered admin (a hidden admin page, a nonce in the form,
`check_admin_referer()`), no JavaScript build. A row action "Review agent request" in the posts list leads to it too.

**Not only drafts.** `request-publish` takes a `draft`, a `pending` or a `future` post, and the same page
approves rescheduling or unscheduling a post that is scheduled but not live. Edits to posts already live are #9:
the change is held as a copy instead of being saved, and approving it on this same page applies it. This spec
builds the page and the request record so #9 reuses them; holding the edit itself stays in #9.

**Asking in the chat instead of a link.** MCP has a mechanism for a server to ask the person directly through the
client (elicitation), which the agent cannot answer for them. Whether the WordPress MCP Adapter and the remote
proxy pass it through is not established; if they do, a later version can offer "approve in the chat" as a
second channel. The wp-admin page stays the one that works with every client.

#### Direct publishing (`publish-post`, opt-in)

For fully automated sites (`direct` mode only). **Input:** `post_id`, `expected_hash`, optional `date`, optional
`action` (`publish`, the default, or `unschedule`, which takes a `future` post back to `draft`), `dry_run`.
**Permission:** `current_user_can( 'publish_post', $post_id )`, the meta capability WordPress maps to the post
type's `publish_posts` (and `edit_others_posts` for someone else's post), plus `edit_post`. Runs under
`locked_write()`, so the hash check and the lock from 2.1.0 apply: a person's edit after the agent's read gives
`stale_hash`. Takes `draft`, `pending` and `future` posts (a `future` post is rescheduled or published now);
anything else is `not_a_draft` with its status. Refuses content `find_problems()` rejects (`invalid_result`) and
an empty title (`no_title`). Then `wp_update_post()` with the new status, and for a date `post_date`,
`post_date_gmt`, `edit_date => true`. The content is not touched, so WordPress saves no revision; the response
returns `previous_status`. Annotated `destructiveHint` (Q9), so clients that confirm destructive tools ask
first. **Output:** `saved`, `post_id`, `status`, `previous_status`, `date_gmt`, `permalink`, `content_hash`.

Why a separate tool and not `create-draft` with `publish: true`: a site that is not in `direct` mode has no
publishing tool for an agent to be talked into using, and clients approve tools one by one, so an owner can
auto-approve `create-draft` and `request-publish` and confirm every `publish-post`.

#### Scheduling

Both `request-publish` and `publish-post` take the same scheduling input:

- `date`: ISO 8601. With an offset it is taken as given; without one, in the site's time zone (`wp_timezone()`),
  which is how people write dates in front matter. A future date schedules (`future`); no date, or a date less
  than a minute ahead, publishes now. A past date is `bad_date` (no backdating).
- `queue: true` instead of a date: the first free slot of the site's publishing plan, from the filter
  `spoko_content_mcp_schedule_slots` (e.g. weekdays at 09:00 site time); a slot is free when no post of that type
  is scheduled within it. Without a plan, `no_slots`. This lets a pipeline drop articles into a queue without
  tracking dates itself.
- Rescheduling: a new `date` on a `future` post. Unscheduling: `action: "unschedule"`.
- `find-posts` with `status: "future"` lists the queue with dates, so the agent can see what is planned.

WordPress publishes scheduled posts through WP-Cron, which runs on page visits. On a quiet site or with
`DISABLE_WP_CRON`, a post can miss its time ("Missed schedule") until a real cron job runs `wp-cron`; the README
says so. A `future` post past its date can be published now by either tool. For headless sites the `future` →
`publish` transition fires `transition_post_status` like any publish, so existing rebuild hooks run.

**Against the "least access" argument.** The default install can make drafts and ask for approval, and nothing
goes live without a person's click in WordPress. Direct publishing needs two decisions by the site, not by the
agent: `direct` mode and a user with `publish_posts`. The case study's line becomes "least access by default:
the agent prepares and asks, a person approves; full automation only when the owner turns it on".

### Link and image check (`check-links`)

Added at the owner's request (Q14). Today blog.polo.blue runs a broken-link plugin that reports on the whole
site now and then, and panel.polo.blue has its own page for images that fail to load. Both find a problem after
it has gone live. This check runs on **one post, at the moment the agent writes it or asks to publish it**, so
the problem is fixed before anyone sees it. It does not replace the site-wide reports and does not crawl the site.

**The tool.** `spoko-content/check-links`, read-only (`read_only()` annotations), permission `edit_post` on the
post (`can_edit_input_post()`). Input: `post_id`, optional `external` (check links to other sites over HTTP,
default `true`), optional `fresh` (skip the cache). It works on any post, published ones included, so an agent
can also go through old posts: `check-links`, then `replace-block` on the reported path.

**What it collects**, from the parsed blocks (so every finding has a block path):

- `href` of every `<a>`; `src` and each `srcset` entry of every `<img>`;
- block attributes that hold media: `core/image` `id`, `core/cover` `id`/`url`, `core/media-text`
  `mediaId`/`mediaUrl`, `core/file` `id`/`href`, `core/video` and `core/audio` `id`/`src`, `core/gallery` images;
- the featured image (`_thumbnail_id`);
- `#fragment` links to the same page: the target `id` must exist in the post (a heading anchor or an `anchor`
  attribute).

Skipped: `mailto:`, `tel:`, `javascript:` and other non-http schemes (`javascript:` is reported as `broken`,
kses removes it anyway), and `core/embed` URLs (their provider decides; reported as `unchecked`).

**Internal links and media, without HTTP.** A URL is internal when its host is the site's (`home_url()`), the
uploads base, a media alias (`spoko_content_mcp_media_aliases`) or the public media base. These are checked in
the database and on disk, so they are fast and cost the server nothing:

- a link to a post: `url_to_postid()`; `broken` (`not_found`) when nothing matches, `not_public` when the target
  is a draft, pending, private or in the trash (a link that works for the editor but not for readers);
- an attachment ID: the attachment exists and its file is on disk (`get_attached_file()`), else
  `no_attachment` or `missing_file`;
- a media URL: mapped to a file with `media_path()`, size variants (`-300x200`) included, else `missing_file`;
  an image whose `id` and `src` point at different files is `mismatch`;
- an internal URL that is not a post or a file (an archive, a feed, a custom route) goes to the HTTP check below.

Headless sites whose frontend has its own host (catalog.polo.blue against panel.polo.blue): a filter
`spoko_content_mcp_internal_url` (`$post_id, $url`) maps a frontend URL to a post, so those links are checked in
the database as well; without it they are checked over HTTP as external.

**External links, over HTTP.** `wp_safe_remote_head()` (refuses private and local addresses, so the check cannot
be pointed at the internal network), http and https only, a 5-second timeout, requests sent in parallel
(`WpOrg\Requests\Requests::request_multiple()`, as `wp_remote_*` uses), at most 3 at a time per host, and a time
budget of 20 seconds per call; what does not fit is `unchecked` (`budget`). The User-Agent names the plugin and
the site. Results are cached per URL for 24 hours (a transient), so the review page and repeated calls do not hit
the same servers again.

| Response | Result |
|---|---|
| 2xx | `ok` |
| 301, 308 to another URL | `redirect`, with `redirect_to`, so the agent can put the final address in |
| 302, 303, 307 | `ok` (temporary redirects are often deliberate: logins, language detection) |
| 404, 410 | `broken` |
| 405 or 501 to HEAD | retried once with GET and `Range: bytes=0-0` |
| 401, 403, 429 | `unchecked` (`blocked_by_server`): many sites refuse bots; not called broken |
| 5xx, timeout, DNS, TLS errors | `unchecked` with the reason; may be temporary |

A site turns external checks off with `spoko_content_mcp_check_external` (`false`); external links are then
`unchecked` (`disabled`).

**Output.** `summary` (counts per result) and `links`: `path`, `block`, `attribute`, `url`, `result` (`ok`,
`broken`, `not_public`, `missing_file`, `no_attachment`, `mismatch`, `redirect`, `unchecked`), `status` (HTTP
code when there was one), `reason`, `redirect_to`. Only problems are listed unless `all: true`.

**Where else it runs.**

- `create-draft` (also with `dry_run`) runs the internal checks and reports problems in `warnings`; external
  checks only with `check_external: true`, so creating a draft stays fast.
- `request-publish` runs the full check and stores the result with the request.
- The **review page** shows a "Broken links and images" section from that stored result, with the block path
  and a link to the editor, and a "Check again" button. Nothing blocks the click: the person decides.
- `publish-post` (`direct` mode) runs the full check. A site can make broken links block it with
  `spoko_content_mcp_block_on_broken_links` (`true`); then it is refused with `broken_links` and the list.
  Default: warn only, because a server that is down for a minute should not stop a scheduled pipeline.

The `image_not_in_library` warning from "Images" is one of these results (`no_attachment` / external image).

## 📝 Relation to #9 and to the Roadmap

**#9 (hold edits to published posts for approval)** is the same rule for existing posts: an agent proposes, a
person approves. For new content `create-draft` gets it by construction, since a draft is not live; #9 is
still needed for edits to published posts and does not block this spec. This spec builds what #9 needs
on the approving side: the review page, the request record in post meta, the fingerprint check and the
`review` field in `find-posts`. #9 then only has to hold an edit to a live post as a copy instead of saving it,
and the same page approves it (Q13). A site in `direct` mode has chosen automation over approval for new posts;
#9's hold stays the guard for edits to posts already live.

**README Roadmap** today lists "creating and updating posts and pages, moving them to the trash", "categories
and tags" and Polylang pairing. After this ships it would read:

- creating drafts — **done** (`create-draft`), moved to the tool table;
- review and approval of publishing — **done** (`request-publish` and the review page);
- direct publishing and scheduling — **done, opt-in** (`publish-post`), with the modes documented under Safety;
- approving edits to live posts — #9, on the same review page;
- updating a draft's title, slug, excerpt, terms and featured image — `update-draft` (Q7);
- categories and tags: creating terms;
- Polylang pairing — phase 2 of this spec (Q4);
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

- **Contract (BACKWARD_COMPATIBILITY.md):** the link check adds the tool `check-links`, the filters
  `spoko_content_mcp_check_external`, `spoko_content_mcp_internal_url` and
  `spoko_content_mcp_block_on_broken_links`, the error code `broken_links`, and link results in `warnings`.
  Besides that, three new tools (`publish-post` off by default), a new `find-posts`
  input (`status`) and output field (`review`), the constants `SPOKO_CONTENT_MCP_CREATE_DRAFTS` and
  `SPOKO_CONTENT_MCP_PUBLISH`, the filters `spoko_content_mcp_create_drafts`, `spoko_content_mcp_publish_mode`,
  `spoko_content_mcp_review_ttl` and `spoko_content_mcp_schedule_slots`, the review page's URL, new error codes
  (`draft_exists`, `unknown_term`, `bad_media`, `unknown_language`, `not_a_draft`, `bad_date`, `no_title`,
  `no_slots`) and a new lock row prefix. All additive. Docs that say "eleven abilities" (AGENTS.md,
  BACKWARD_COMPATIBILITY.md) change to say how many are always on and which are behind a switch. Clients pick
  up new tools after a restart.
- **Approval faked or rushed.** The agent cannot approve: approval is a nonce-checked form submitted by a
  logged-in person with `publish_post`, and the agent user is told never to open the review link. A person who
  clicks without reading is the residual risk; the page shows the preview link, the diff and the validation
  result to make reading cheap. The fingerprint stops a change slipped in between loading the page and the click.
- **Review page as an attack surface.** It renders text the agent wrote (title, excerpt, note): escaped with
  `esc_html()`, and the content only through the preview link, never inline.
- **Direct publishing turned on.** An agent acting on instructions planted in content it read could publish a
  draft. Mitigations: off by default, the user's own `publish_posts`, the destructive hint (Q9) so clients
  confirm it, the hash check, and HTML filtering of everything the agent wrote. The README says plainly that
  `direct` mode means an agent can put content live without a person.
- **Draft clutter.** An agent in a loop can create many drafts. They are not public, carry the marker meta and
  the `source_key`, and a person deletes them in bulk. A per-user rate limit is not proposed for v1.
- **Positioning.** The README and the case study say the plugin edits existing posts. The release note has to
  say plainly: it can now create drafts and ask for approval, a person publishes, direct publishing exists only
  in `direct` mode, and here are the switches.
- **Outgoing requests from the link check.** The site's server fetches addresses written in a post. Limited to
  `wp_safe_remote_head()` (no private or local addresses), http and https, a time budget, a per-host limit and a
  24-hour cache; a site can turn external checks off. A slow or hostile server costs at most the timeout.
- **False alarms.** Sites that refuse bots or HEAD requests would look broken; they are `unchecked`, not
  `broken`, and only 404 and 410 count as broken.
- Risk label: `risk-medium` (a new write path, no change to existing ones).

## 📋 Phasing

1. **create-draft core:** ability, schema, permission, kses/structure validation with the unsaved `WP_Post`,
   terms and featured image resolution, `source_key` dedupe and lock, warnings, dry run, off switch; tests;
   README, readme.txt, AGENTS.md, BACKWARD_COMPATIBILITY.md, changelog. Minor release (2.2.0).
1b. **Review and publishing (same release, 2.2.0):** the publish modes; `request-publish`; the review page
   (approve, schedule, send back, fingerprint check); `find-posts` `status` filter and `review` field;
   `publish-post` for `direct` mode; the shared scheduling input (`date` with or without offset, `queue`,
   reschedule, unschedule). Tests: `publish-post` is not registered by default; `request-publish` needs no
   `publish_posts` and never changes the status to anything but `pending`; the review page refuses a user without
   `publish_post`, a missing nonce and a changed fingerprint; approval publishes under the approver; dates without
   offset use the site time zone; `queue` picks the first free slot; `publish-post` is refused without
   `publish_posts`, on a stale hash and on a live post.
1c. **Link and image check:** the internal checks ship with phase 1, because `create-draft` and the review page
   use them; `check-links` and the external HTTP check ship in 2.2.0 too if they fit, otherwise in 2.3.0. Tests:
   a link to a draft is `not_public`; a deleted attachment is `no_attachment`; a missing file is `missing_file`;
   a size variant of an existing file is `ok`; a missing `#fragment` target is `broken`; with stubbed HTTP
   responses, 404 is `broken`, 301 is `redirect` with the target, 403 and timeouts are `unchecked`, a private
   address is never requested, the budget leaves the rest `unchecked`, and a second call is served from the cache.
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
