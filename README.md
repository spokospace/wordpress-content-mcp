<picture>
  <source media="(prefers-color-scheme: dark)" srcset="art/cover-dark.jpg">
  <img alt="Spoko Content Editor for MCP: AI agents read and edit WordPress posts block by block, with a hash check and a revision on every save" src="art/cover-light.jpg">
</picture>

# Spoko Content Editor for MCP

[![Latest release](https://img.shields.io/github/v/release/spokospace/wordpress-content-mcp)](https://github.com/spokospace/wordpress-content-mcp/releases)
[![WordPress](https://img.shields.io/badge/WordPress-6.9%2B-21759b)](https://wordpress.org)
[![PHP](https://img.shields.io/badge/PHP-8.1%2B-777bb4)](https://www.php.net)
[![License: MIT](https://img.shields.io/badge/License-MIT-green)](LICENSE)
[![Made by spoko.space](https://img.shields.io/badge/made%20by-spoko.space-0d87cd)](https://spoko.space)

A WordPress plugin that lets AI agents (Claude, Cursor, any MCP client) read and edit posts and
their Gutenberg blocks, through the official [MCP Adapter](https://github.com/WordPress/mcp-adapter)
and the [Abilities API](https://make.wordpress.org/core/2025/11/10/abilities-api-in-wordpress-6-9/).
More about it, with examples: [spoko.space/wordpress-content-editor-mcp](https://spoko.space/wordpress-content-editor-mcp/).

An agent that rewrites a whole post to change one paragraph can break blocks it never meant to
touch, or overwrite an edit someone made a minute ago. This plugin gives it smaller, safer steps:

- **Edit one block, not the whole post.** Blocks are addressed by a path (`12.0.3`), so a change
  replaces, inserts, moves or deletes exactly that block and leaves the rest byte for byte.
- **No lost edits.** Every read returns a `content_hash`; every edit of post content needs it. If
  the post changed in the meantime, the write is refused. Writes to one post run one at a time, so two at once
  cannot both pass the check.
- **Look before you save.** Every write takes `dry_run`.
- **Always a way back.** Every save is a normal post update with a revision (`revision_id`).
- **Valid blocks only.** Before saving, the content is checked for broken block structure; if the
  edit would add a problem, nothing is saved. Problems the post already had (HTML left over from
  the classic editor, an unclosed block) do not block an edit: the response lists them as
  `existing_problems`, so they can be fixed one at a time.

## Requirements

- WordPress 6.9+ (Abilities API in core), PHP 8.1+
- The [MCP Adapter](https://github.com/WordPress/mcp-adapter) plugin, tested with 0.7.2. The
  plugin header says `Requires Plugins: mcp-adapter`, which WordPress checks only against a plugin
  installed in `wp-content/plugins/mcp-adapter`. If the adapter is loaded another way (as a
  Composer package inside a theme or another plugin), WordPress does not see it and refuses to
  activate this plugin; install the adapter as a plugin in that directory instead. If a later
  adapter changes the API this plugin calls, `/wp-json/spoko/content` is not registered and the
  reason is written to the PHP error log; the tools stay listed on the adapter's default server.
- A WordPress user for the agent (an application password). The tools run with that user's own
  capabilities: `edit_post` for the post, `upload_files` for `find-media`, `find-media-usage`,
  `prepare-media-upload` and `upload-media`,
  `upload_files` plus `delete_post` on each attachment for `delete-media`, `edit_posts` (or
  `edit_pages`, or a custom post type's own `create_posts`) for `create-draft`, the taxonomy's `edit_terms` (an Editor: `manage_categories`) for `create-term`. Give it the smallest role that works (Contributor to prepare
  drafts, Author for its own posts, Editor for everyone's), never an administrator account.

## Install

1. Download `spoko-content-mcp.zip` from the [latest release](https://github.com/spokospace/wordpress-content-mcp/releases/latest).
2. **Plugins → Add New → Upload Plugin**, activate it.
3. Turn on **Enable auto-updates** for it: new releases install themselves (see
   [Updates](#updates-and-releases)).
4. Point your MCP client at `https://your-site/wp-json/spoko/content`, e.g. with
   [`@automattic/mcp-wordpress-remote`](https://www.npmjs.com/package/@automattic/mcp-wordpress-remote):

```json
{
  "mcpServers": {
    "spoko-content": {
      "command": "npx",
      "args": ["-y", "@automattic/mcp-wordpress-remote@latest"],
      "env": {
        "WP_API_URL": "https://your-site/wp-json/spoko/content",
        "WP_API_USERNAME": "agent-user",
        "WP_API_PASSWORD": "application password"
      }
    }
  }
}
```

MCP clients list the tools as `spoko-content-<name>`, e.g. `spoko-content-get-outline`. Most
clients read the tool list once when they start, so restart the client after an update that adds
tools.

### Settings

**Settings → Spoko Content Editor** (also the "Settings" link on the Plugins screen, for users with
`manage_options`) opens with its warnings and its status, and has four tabs under them: **Settings**, **Tools**,
**Accounts** and **Connection**. Each tab is a page load of the same screen (`&tab=tools`, `&tab=accounts`,
`&tab=connection`; the address without a tab opens Settings). The screen has the plugin's own look, whose style
rules are printed in the page on this screen and on Posts → Agent requests only (the toolbar item for waiting
requests brings a few rules of its own).

![Settings → Spoko Content Editor: the status tiles, the four tabs, and the top of the Permissions card with the switches for drafts and for categories and tags](art/wporg/screenshot-6.png)

- **Warnings**, under the title: a warning notice while the MCP Adapter is not active, publishing is in Direct
  mode, or an administrator account has an application password (the account is named and linked).
- **Status**, five tiles: the adapter and this site's endpoint, the publishing mode, whether edits to published
  posts are held, how many accounts have an application password (and how many are administrators or can do more
  than the tools need), and how many tools are on. They show what is in effect now, after `wp-config.php` and
  after code on the site.
- **Settings** tab, one form with one Save: **Permissions** (create-draft and create-term on or off, the publish
  mode `off`, `approval` or `direct`, see [Publishing](#publishing), and holding edits to published posts for
  approval, see [Edits to published posts](#edits-to-published-posts)) and **Media** (whether agents may upload
  images, see [Media upload](#media-upload)). Each switch says what it does and which tools it adds; the risk of Direct and the
  limit of holding edits are notices next to their fields.
- **Tools** tab: every tool the plugin has, in six groups (Posts and pages, Blocks, Media, Categories and tags,
  Links, Publishing and approval), each group with "n of m on", the access of each tool (reads, writes, can
  replace or delete) and the post types they work on. A tool that is not available now is listed as **Off** with
  the setting that turns it on, and with `wp-config.php` or the filter when one of them decides. Only this
  plugin's tools are listed, which are the ones its endpoint offers.
- **Accounts** tab: each user with an application password, their role and what the account can also do through
  the REST API with that password (change settings, save raw HTML, delete other people's posts, publish, and,
  while edits to published posts are held, change published posts without approval), since the password is not
  limited to these tools. An administrator's row is marked.
- **Connection** tab: this site's endpoint, three steps (a separate user, an application password, the
  configuration) and the client configuration with a Copy button, then **Headless site**: the public media address
  for sites whose frontend serves the uploads under its own address, see [link-images](#link-images), in a form with
  its own Save that changes nothing else.

![The Tools tab: the six groups of tools with how many are on, what each tool reads or writes, and the setting that turns on a tool that is off](art/wporg/screenshot-7.png)

A constant in `wp-config.php` wins over the screen and locks its field: `SPOKO_CONTENT_MCP_CREATE_DRAFTS`,
`SPOKO_CONTENT_MCP_CREATE_TERMS`, `SPOKO_CONTENT_MCP_PUBLISH`, `SPOKO_CONTENT_MCP_HOLD_LIVE_EDITS`, `SPOKO_CONTENT_MCP_MEDIA_UPLOAD`, `SPOKO_CONTENT_MCP_MEDIA_BASE`. The filters
(`spoko_content_mcp_create_drafts`, `spoko_content_mcp_create_terms`, `spoko_content_mcp_publish_mode`, `spoko_content_mcp_hold_live_edits`,
`spoko_content_mcp_media_upload`, `spoko_content_mcp_media_base`) run last, as before, and the screen notes when one is in use. The
screen saves one option, `spoko_content_mcp_settings`. Raw HTML for the agent
(`SPOKO_CONTENT_MCP_ALLOW_UNFILTERED_HTML`) is not on the screen: it stays a constant or a filter.

## Tools

| Tool | Writes | What it does |
|---|---|---|
| `find-posts` | no | Search posts, pages and [custom post types](#post-types) by title text, slug or ID, or list them by `status` (`draft`, `pending`, `future`: the publishing schedule); shows each one's date, featured image ID, publish request (`review`) and edit held for approval (`held_edit`). With Polylang, `lang` limits the search to one language (all languages without it) and `translations` maps each language to the ID of that translation. |
| `get-outline` | no | Block tree with paths, names and text previews, plus `content_hash`. For a post with an [edit held for approval](#edits-to-published-posts), the held version unless `version: "live"`. |
| `get-blocks` | no | Serialized markup of blocks by path, plus `content_hash`. |
| `validate-post` | no | Report broken block structure. |
| `check-links` | no | Check the links and images of one post: missing or unpublished posts, deleted attachments, missing files, `#fragment` targets, and other sites over HTTP. |
| `find-media` | no | Search the media library by title or file name: IDs, URLs, image sizes. |
| `find-media-usage` | no | For up to 100 attachments, every place that uses their files or IDs: posts of any status, featured images, post meta, widgets, theme mods, site icon. |
| `prepare-media-upload` | yes | Only when [media upload](#media-upload) is on. A one-time URL the agent sends an image to with HTTP PUT. |
| `upload-media` | yes | Only when [media upload](#media-upload) is on. Adds the file sent to that URL to the media library; returns the `find-media` shape plus `path`. |
| `replace-block` | yes | Replace the block at a path with new markup. |
| `insert-blocks` | yes | Insert blocks before or after a path. |
| `delete-block` | yes | Delete the block at a path. |
| `move-blocks` | yes | Move consecutive sibling blocks next to another block, markup unchanged. |
| `unwrap-block` | yes | Replace a container (e.g. a group) with its inner blocks. |
| `link-images` | yes | Link every unlinked image of a post to its full-size file. |
| `replace-media` | yes | Point the images of a post from one attachment to another, in one save. |
| `set-featured-image` | yes | Set, change or remove the featured image of an existing post. |
| `delete-media` | yes | Permanently delete up to 100 attachments and their files, skipping any that are still used. |
| `create-draft` | yes | Create a new post, page or custom post type entry as a draft, e.g. from a Markdown file. Never publishes. |
| `update-draft` | yes | Change the title, slug, excerpt, categories, tags, featured image or [SEO fields](#seo-fields) of a draft (drafts only; the content has the block tools). Returns the previous and the new value of each field. |
| `create-term` | yes | Create a category or tag (needs the right to create terms, an Editor; a term that already exists is returned, not duplicated). |
| `request-publish` | status only | Ask a person to publish or schedule a prepared post: it becomes Pending Review and the agent gets a review link (`approval` and `direct` mode). |
| `publish-post` | status only | Publish, schedule, reschedule or unschedule a post without a person (`direct` mode only, off by default). |
| `update-live-fields` | held edit only | Propose a new title, excerpt or [SEO fields](#seo-fields) for a published post; a person approves it (only while [edits to published posts](#edits-to-published-posts) are held). |
| `discard-held-edit` | held edit only | Throw away an edit held for approval; the published post is not touched (only while [edits to published posts](#edits-to-published-posts) are held). |

`replace-block`, `unwrap-block`, `delete-block`, `delete-media`, `publish-post` and `discard-held-edit` are marked destructive (`destructiveHint`), so MCP
clients that confirm destructive tools ask before running them.

A block's **path** is its index in the parsed block tree, joined with dots: `12` is the 13th
top-level block, `12.0.3` the 4th inner block of its 1st inner block. Blank separators between
blocks take an index too, so top-level blocks are usually 0, 2, 4… Get paths from `get-outline`.

Typical edit:

1. `get-outline` → paths and `content_hash`.
2. The write tool with `expected_hash` and `dry_run: true` → check the result.
3. The same call without `dry_run` → saved; `revision_id` is the backup.

A call the tool refuses comes back as an MCP error (`isError: true`) whose text is a JSON object
with the error `code`, a `message` and, where there is any, `data`:

```json
{"code":"draft_exists","message":"Post 123 (status draft) was already created from this source_key. Edit it with the block tools instead.","data":{"post_id":123,"status":"draft"}}
```

(The MCP Adapter on its own would send only the message.) A call refused before the tool runs, such
as one without permission for the post, still comes back as the adapter's plain-text message.

### Post types

The tools work on posts, pages and every custom post type the block editor can open: registered
with an edit screen (`show_ui`), `show_in_rest` and support for `editor` (case studies, docs,
products…). Core's other types
(attachments, synced patterns, templates, navigation menus) stay out. `find-posts` and
`create-draft` list the types in their `post_type` field; a post of any other type is `not_found`.
Each call still checks the user's capabilities for that type (`edit_post`, and the type's
`create_posts` for `create-draft`).

The filter `spoko_content_mcp_post_types` narrows or extends the list; attachments and types that are
not registered are always dropped. When the list has no `post`, a `create-draft` call without
`post_type` uses the first type in it; when the list is empty, `create-draft` is not registered:

```php
// Only posts and case studies.
add_filter( 'spoko_content_mcp_post_types', function ( $types ) {
	return array( 'post', 'case_study' );
} );
```

The list is read when the tools are registered, so register custom post types on `init` (as usual)
and keep the filter independent of the current user.

### link-images

Lightboxes usually open only images that have a link (`<a href>` around the `<img>`). Images
added with "Link to: None" have none, so the lightbox skips them. For every `core/image` block in
the post, galleries and columns included, `link-images`:

- **links it** the way the editor does for "Link to: Media file": `linkDestination: "media"` and
  `<a href="…">` around the `<img>`. The file is the attachment's full URL (the `-scaled` file for
  big uploads); without an attachment, the `src` without its `-WxH` size suffix, or the `src`
  itself when it has no size suffix and lies in the media library (the uploads or a media alias).
  Only http and https targets are linked;
- **restores a lost attachment ID**: when the block has no `id`, or its `id` points at a deleted
  attachment (e.g. after a translation plugin switched the post's language), it looks the file up
  in the media library and sets `id` and the `wp-image-{id}` class back, as the editor would. When
  several attachments share the file (Polylang's media translation), the one in the post's
  language wins; the filter `spoko_content_mcp_image_attachment` (`$id, $ids, $post_id, $src`)
  can pick another. `linked` reports it as `restored_id`;
- **leaves it alone** when it already has a link outside the caption (never a double `<a>`);
- **skips it**, with a reason in `skipped`, when the figure has the class `no-lightbox` (the
  opt-out), the full file cannot be told, or the markup is unexpected.

Nothing else in the post changes, and a second run saves nothing. Images outside `core/image`
blocks (tables, classic content, `core/html`) are out of scope.

**Headless sites:** if the frontend serves the uploads under its own address, set it, and links
point there instead of at WordPress:

```php
// wp-config.php
define( 'SPOKO_CONTENT_MCP_MEDIA_BASE', 'https://example.com/images' );

// or in code, plus old media hosts to rewrite as well:
add_filter( 'spoko_content_mcp_media_base', fn () => 'https://example.com/images' );
add_filter( 'spoko_content_mcp_media_aliases', fn ( array $bases ) => [ ...$bases, 'https://img.example.com' ] );
```

URLs under the uploads base URL (and under the aliases) are rewritten; other hosts are left as
they are. Without a media base, links use the URLs WordPress gives.

### replace-media

Cleans up duplicate attachments, e.g. the copies an auto-import plugin downloads into a new
`YYYY/MM` folder and puts into the image blocks. It takes `replace: [{from, to}]` (attachment IDs,
up to 500 pairs) and, in one save, rewrites every `core/image` block of the post, galleries and
columns included:

- a `src` or `href` that points to **any file of `from`** (its full file, any of its sizes or the
  upload it was scaled from; under the uploads base URL, a media alias or the public media
  address) gets the file of `to` with **the same width and height**. When `to` has no such size,
  it gets the smallest size of `to` with the same proportions that is at least as wide, else its
  full file, and the block is reported with `size_fallback: true`. URLs use the public media
  address when one is set (see "Headless sites" above);
- the block's `id` and the `wp-image-{id}` class change **only where they are `from`**. A block
  that already carries another ID (e.g. the original's) keeps it;
- links to other hosts and anything outside `core/image` blocks stay as they are. `remaining`
  counts the references to `from` files still in the post after the change (in a paragraph, a
  table, a skipped block), so the agent knows whether `from` is still in use before anyone deletes
  it.

`from` and `to` must be images the user may read. A second run with the same pairs saves nothing.

### set-featured-image

Sets the featured image (post thumbnail) of an existing post or page: `featured_media` is an
attachment ID from `find-media`, `0` removes it. The image must be in the media library and
readable by the user, and the post type must support thumbnails (the checks `create-draft` uses).
Featured images have no revisions, so the result carries `previous`: call the tool again with that
ID to undo. Setting the image the post already has saves nothing. `find-posts` shows the current
one as `featured_media` (0 when none). Headless frontends often use it as the cover and `og:image`.

### Media upload

Off by default. Turn it on under **Settings → Spoko Content Editor → Media → Upload**, with
`define( 'SPOKO_CONTENT_MCP_MEDIA_UPLOAD', true );` or the `spoko_content_mcp_media_upload` filter, and restart
the MCP client: two tools appear. The image never passes through the model.

1. `prepare-media-upload` (`filename`, optional `size`) returns a one-time `upload_url`, an `upload_key`, the
   expiry (10 minutes) and `max_bytes`.
2. The agent sends the file from its own machine: `curl -sS -T photo.jpg "<upload_url>"` (HTTP PUT, raw body).
3. `upload-media` (`upload_key`, `title`, `alt`, `caption`, `description`, optional `post_id`, `dry_run`) adds the
   stored file to the media library and returns what `find-media` returns plus `path`, so the ID goes straight into
   `link-images`, `replace-media`, `set-featured-image` or `create-draft`.

The PUT endpoint is `/wp-json/spoko-media/v1/upload/<token>`. The token is the only credential: it is stored
hashed, belongs to the account that prepared it, works once and expires after 10 minutes. The bytes wait in
`wp-content/uploads/spoko-content-mcp-tmp/` (with `.htaccess`, `web.config` and `index.php` guards; on nginx deny
that folder in the server config) until `upload-media` moves them into the library or the ticket expires; expired
tickets are deleted on the next `prepare-media-upload` and by a one-off cron event. Only JPEG, PNG, GIF, WebP and
AVIF are accepted, checked by name and by content (`wp_check_filetype_and_ext()`, `getimagesize()`); SVG is refused.
The default limit is 20 MB; the filter `spoko_content_mcp_media_upload_max_bytes` changes it. Both tools need
`upload_files`, a `post_id` also needs `edit_post`. Errors: `upload_off`, `bad_file_type`, `upload_too_large`,
`upload_empty`, `upload_not_found`, `upload_expired`, `upload_used`, `not_uploaded`, `cannot_edit`, `upload_dir`,
`upload_failed`.

### find-media-usage

Before an attachment is deleted, the public REST API cannot say whether something still uses it:
it does not see drafts, private posts, widgets or menus. `find-media-usage` asks the database. For
each ID in `ids` (up to 100 attachments) it returns `files` (the paths of the full file, every
size and the upload before scaling, e.g. `2026/10/photo.jpg`), `used` and `usage`, the list of
places:

| `where` | What counts |
|---|---|
| `post_content` | The content of a post of any type and status: published, drafts, pending, private, scheduled, trashed, menu items, custom post types. Revisions do not count. |
| `featured_image` | The post's `_thumbnail_id`. |
| `post_meta` | Any post meta of a post (not of an attachment), e.g. an SEO plugin's social image URL or a menu item's link. |
| `widget` | A `widget_*` option: a block or text widget naming the file, a media widget's `attachment_id`. |
| `theme_mod` | A `theme_mods_*` option of any theme: the custom logo, a header or background image. |
| `site_icon` | The site icon. |

A file counts by its path inside the media library, on any host (the uploads URL, an old media
host, a CDN), also with JSON-escaped slashes or a URL-encoded name; a longer name that merely
contains it does not (`2026/10/a.jpg` is not used by `2026/10/a.jpg.webp`). The ID counts in the
`wp-image-{id}` class and in `"id":{id}` inside a block comment. Each place says what matched
(`matches`); places in posts carry `post_id`, `post_type`, `post_status` and, when the user may read
the post, its `title`. An attachment's own description and metadata do not count. IDs that are not
attachments the user may read come back in `skipped` with the reason `not_found`. The whole batch
takes four queries; the content and post meta queries scan their tables with one `LIKE` per file
name.

Not seen: images that a theme or plugin uses only through its own PHP code or its own tables, and
attachment IDs inside other post meta (ACF image fields, an SEO plugin's image ID). Check those
by hand before deleting files a theme might use.

### delete-media

Permanently deletes attachments with `wp_delete_attachment( $id, true )`: the attachment, its
files and every size. Media has no revisions and the tool does not use the trash, so a deleted file
is gone; take a backup first. For each ID in `ids` (up to 100):

- `not_allowed`: the user may not delete it (`delete_post`); a missing ID looks the same;
- `not_attachment`: it is a post, not an attachment;
- `outside_prefix`: with `only_path_prefix` (e.g. `2026/10/`), its file path does not start with
  the prefix;
- `in_use`: `find-media-usage` finds it somewhere; `usage` lists the places;
- `delete_failed`: WordPress did not delete it.

Those go to `skipped` with their `reason` (and `file`, where the user may see it); the rest are
deleted and listed in `deleted` as `{id, file}`. With `dry_run: true` nothing is deleted and
`deleted` lists what would be. Run it again with the same IDs: deleted IDs then come back as
`not_allowed`.

### create-draft

Puts an article written elsewhere (typically a Markdown file with front matter) into WordPress as a
**draft**. The status is always `draft` and is not an input, so the tool needs `edit_posts`
(`edit_pages` for a page, the type's own `create_posts` for a custom post type) and never `publish_posts`: a Contributor account is enough. A person reviews
and publishes the draft in WordPress.

The agent converts the Markdown body to block markup itself (`core/paragraph`, `core/heading`,
`core/list` with `core/list-item`, `core/quote`, `core/code`, `core/table`, `core/image`…), as it
does for `insert-blocks`, and maps the front matter to the fields:

| Field | Front matter | Notes |
|---|---|---|
| `title` (required) | `title` | Plain text. |
| `markup` (required) | the body | Block markup, filtered like every other write (see [Safety](#safety)). |
| `post_type` | | `post` (default), `page` or a [custom post type](#post-types). |
| `slug` | `slug` | A warning (`slug_taken`) when another post already uses it. |
| `excerpt` | `excerpt`, `description` | Plain text. |
| `categories`, `tags` | `categories`, `tags` | Existing terms by name, slug or ID. Unknown ones refuse the call (`unknown_term`); this tool does not create terms, [`create-term`](#create-term) does. A name that fits **more than one** term (the same name under two parents, or two untranslated Polylang terms of one name when `lang` is not sent) refuses the call too, with `ambiguous_term`: the answer lists the candidates (`term_id`, `name`, `slug`, `parent`, `path` such as `Silnik > Turbo`, `lang` on a Polylang site), every ambiguous name of the call at once, and nothing is saved. Send the term ID or the slug of the one you mean. An ID or a slug always names one term; a term and its Polylang translations count as one. |
| `featured_media` | `image`, `cover` | An image attachment ID from `find-media` (`bad_media` otherwise). |
| `lang` | `lang` | Polylang language slug; ignored with a warning without Polylang (`polylang_inactive`) or for a post type Polylang does not translate (`polylang_untranslated_type`). |
| `translation_of` | `translation_of` | Polylang: the ID of the post this draft translates (from `find-posts`). Needs `lang` and `edit_post` on the original, which must be the same post type and in another language. The draft joins the original's translation group; the original is not changed. `translation_exists` (with the translation's `post_id` when you may edit it) when the group already has `lang`; `bad_translation` for the other refusals; ignored with the same warnings as `lang`. The response has `translation_of` and `translations`. |
| `source_key` | file path | A second call with the same key returns `draft_exists` with the post's ID instead of a second draft. |

Images have to be in the media library already; `warnings` lists images that are not
(`image_not_in_library`) and blocks the site does not have (`unknown_block`), with their paths. The
response carries `post_id`, `content_hash` (to keep editing with the block tools), `edit_link` and
`preview_link` (`null` for a post type that is not publicly viewable). `dry_run` checks everything and creates nothing. Drafts made by the tool carry the
post meta `_spoko_content_mcp_created` (and `_spoko_content_mcp_source_key`).

The tool is on by default. A site that wants the agent to edit only existing posts turns it off:

```php
define( 'SPOKO_CONTENT_MCP_CREATE_DRAFTS', false );
// or
add_filter( 'spoko_content_mcp_create_drafts', '__return_false' );
```

The switch is read when the tools are registered, before the user is known, so it is per site. To keep
a particular agent from creating drafts, give its WordPress user a role without `edit_posts`.

`warnings` also carries the [link and image check](#link-and-image-check) (`link_broken`,
`link_not_public`, `link_missing_file`, `link_no_attachment`, `link_mismatch`, `link_redirect`,
`link_unchecked`, each with its block path). Links to other sites are requested only with
`check_external: true`, so creating a draft stays fast.

### update-draft

Changes the **title, slug, excerpt, categories, tags, featured image and SEO fields** of a draft, and nothing else: the
content has the block tools, and the status, date and author have no field. It works on a post with status
`draft` only (`not_a_draft` for `pending`, published, scheduled, private or trashed posts, and `held_edit` for a post
that has an [edit held for approval](#edits-to-published-posts)). A person moves a pending post back to draft first.
It needs `edit_post` on that post (a Contributor can edit their own drafts) and `assign_terms` for the taxonomies
sent.

| Field | Notes |
|---|---|
| `post_id`, `expected_hash` (required) | `expected_hash` is the `content_hash` of your latest read (`get-outline`). It guards the **content only**: a change to the title or terms made meanwhile is overwritten, which is why the answer has the old values. |
| `title` | Plain text, not empty (`no_title`). |
| `slug` | Sanitized (`bad_slug` when nothing usable is left); `""` removes it, WordPress then makes one from the title on publish. Warning `slug_taken` when another post uses it. |
| `excerpt` | Plain text; `""` clears it. |
| `categories`, `tags` | The **complete** new list, as existing terms by name, slug or ID (as in `create-draft`; `unknown_term` for the rest, naming every missing term, `ambiguous_term` for a name that fits more than one term, listing the candidates, and the whole call changes nothing). `[]` removes them all; a post is then back in the default category, and `previous`, `current` and the change detection use that effective set (`[]` on a draft that has only the default category changes nothing). With Polylang the terms are taken in the language of this post. |
| `featured_media` | An image attachment ID from `find-media` (`bad_media` otherwise); `0` removes the image. |
| `seo` | An object with `title`, `description` and `focus_keyword`, see [SEO fields](#seo-fields). |
| `dry_run` | Runs every check and writes nothing. |

Only the fields sent change, and a value the post already has is not a change (`changed` lists what differs; a call
that changes nothing saves nothing). The answer has `previous` and `current` for every field sent (terms and the
image as IDs), so a change is undone by sending `previous` back, `content_hash`, and `revision_id` (the revision of
the title or excerpt change, `null` when none was made). `current` is read back after the save: when WordPress kept
something else (a plugin changed the title, the image was not set), it holds the stored value and the `warnings`
have `field_not_as_requested`. With Polylang, changing one translation never touches its other translations;
update each with its own call.

Unlike `create-draft` it is not behind the create-drafts switch: it edits a draft that exists and gives an agent no
power the block tools do not have. Design:
[`.ai/specs/2026-12-04-update-draft.md`](.ai/specs/2026-12-04-update-draft.md).

### create-term

Creates a category or a tag, so a new tag does not need a person in wp-admin first. It is a tool of its own and
not a flag on `create-draft` because it needs a different right: assigning a term needs `assign_terms`
(`edit_posts`, a Contributor can tag), creating one needs the taxonomy's `edit_terms` (`manage_categories` for
categories and tags, so an Editor; the check wp-admin makes when you add a term). An Author or Contributor
account is refused and a person creates the term. (Core's REST API lets even a Contributor create tags with
`assign_terms`; this tool is stricter on purpose, since new terms change the structure of the site.) Typical flow: `create-draft` answers `unknown_term` with the
names, the agent calls `create-term` for each (after asking, if the person wants to approve new tags) and repeats
`create-draft`. A category can have the same name as another one under a different parent; `create-draft` and
`update-draft` then refuse that name (`ambiguous_term`) and want the ID or the slug, which `create-term` returns.

| Field | Notes |
|---|---|
| `taxonomy` (required) | `category` or `post_tag`. Other taxonomies only through the filter below. |
| `name` (required) | Plain text, up to 200 characters (`no_name` when nothing is left after removing tags). |
| `slug` | Made from the name when left out (`bad_slug` when it has no usable character). |
| `parent` | The ID of a parent term in the same taxonomy: categories only (`bad_parent` for a tag, `unknown_parent` when it does not exist). |
| `description` | Plain text. |
| `lang` | Polylang language slug; ignored with a warning without Polylang (`polylang_inactive`) or for a taxonomy Polylang does not translate (`polylang_untranslated_taxonomy`); `unknown_language` for a language the site does not have. Without `lang`, a term under a parent takes the parent's language. |
| `translation_of` | Polylang: the ID of the term this one translates. Needs `lang` and `edit_term` on the original, which must be in another language. The new term joins the original's translation group. `translation_exists` (with the term's `term_id`) when the group already has `lang`, `bad_translation` for the other refusals. |
| `dry_run` | Checks everything and creates nothing. |

A term that already exists is **returned, not duplicated**: one with the same slug (when you send one), or the same
name (or the slug WordPress makes from it) under the same parent (anywhere, in a tag taxonomy). The answer has
`created: false`, `matched_by` (`name` or `slug`) and the `term`; a `description` or `parent` sent with it is not applied.
A new term answers `created: true`, `saved: true`. The `term` has `term_id`, `name`, `slug`, `taxonomy`, `parent`,
`description`, `lang`, `translations` and `edit_link`. With `dry_run: true` the answer is `would_create: true` and a
`term` without `term_id`, or the existing term. The `name` is returned as you sent it (`Fish & Chips`, although
WordPress stores `Fish &amp; Chips`). A term of the same name in another Polylang language does not count as a
duplicate: with `lang` and no `slug` the new term gets the slug `<slug>-<lang>` (Polylang's own convention, e.g.
`uncategorized-pl`), because WordPress refuses a second term of the same name otherwise; a `slug` you send is kept, and when WordPress still has to change it (it belongs to a term in another language)
the answer has a `slug_changed` warning with the slug the term got. `create-draft` with `lang` finds such a term by
name or slug even when it has no translation pair. A
clash the tool cannot resolve answers `term_exists` in English, with the `term_id` of the term in the way (never
WordPress's own text, which is in the site's language); a dry run answers it too. A real call holds a lock on the
taxonomy from its first check to its last write, so two calls cannot both find a translation slot free or a name
unused: one waits, and `term_busy` comes back when the other takes too long (`lock_lost`, with the new term removed
again, when a call outlives the lock). When Polylang does not keep the new term in the original's translations, the
term is removed again and the answer is `translation_failed`. Only a term the call itself made is ever removed.

The tool never edits or deletes an existing term (only a term the same call made, when Polylang did not pair it).
Turn it off, like `create-draft`:

```php
define( 'SPOKO_CONTENT_MCP_CREATE_TERMS', false );
// or
add_filter( 'spoko_content_mcp_create_terms', '__return_false' );
```

The switch is read when the tools are registered, before the user is known, so it is per site; to keep one agent
from creating terms, give its user a role without `edit_terms`. Other taxonomies are added (or removed) with
`spoko_content_mcp_term_taxonomies`, which must not depend on the current user:

```php
add_filter( 'spoko_content_mcp_term_taxonomies', fn ( array $taxonomies ) => array_merge( $taxonomies, array( 'genre' ) ) );
```

Design: [`.ai/specs/2026-12-04-create-term.md`](.ai/specs/2026-12-04-create-term.md).

## Publishing

By default an agent can prepare a post and **ask**; a person approves in WordPress, and only then
does the post go live. Three publish modes, set on the settings screen or in `wp-config.php`:

```php
define( 'SPOKO_CONTENT_MCP_PUBLISH', 'approval' ); // 'off' | 'approval' (default) | 'direct'
// or, per post type or post:
add_filter( 'spoko_content_mcp_publish_mode', fn ( string $mode, ?WP_Post $post ) => $mode, 10, 2 );
```

| Mode | Tools | Who makes the post live | The agent's user needs |
|---|---|---|---|
| `off` | none of these | a person in wp-admin | |
| `approval` (default) | `request-publish` | the person who approves the request, with their own rights | `edit_post` (a Contributor is enough) |
| `direct` | `request-publish`, `publish-post` | the agent | its own `publish_post` (Author, Editor) |

The filter runs when the tools are registered (`$post` is `null`, which decides the tool list) and
again for each post a tool works on, so a site can use `direct` for one post type and `approval`
for another. An unknown value counts as `approval`.

### request-publish

1. The agent prepares the post (`create-draft`, the block tools) and calls `request-publish` with
   `post_id`, `expected_hash`, optionally `date` or `queue` (see [Scheduling](#scheduling)), a `note`
   for the reviewer (plain text, up to 1,000 characters) and `dry_run`.
2. The plugin checks the post (a title, intact block structure, the status), runs the
   [link and image check](#link-and-image-check), sets a draft to **Pending Review** (a scheduled
   post keeps its schedule until someone decides) and stores the request in the post meta
   `_spoko_content_mcp_publish_request`. One request per post; a new one replaces the old one. It
   needs no `publish_posts` and never sets any status but `pending`.
3. The response carries `review_url`, `preview_link`, `request_id`, the planned `date_gmt` (`null`:
   when approved), `expires_gmt` and the link problems found. The agent gives the person the link,
   e.g. "Ready to publish 'X' on 3 Dec at 9:00. Review and approve here: …". The tool tells it never to
   open the link itself.
4. The person opens the **review page**, `wp-admin/admin.php?page=spoko-content-review&post=<ID>`,
   also listed under **Posts → Agent requests** (with a count of open requests) and as "Review agent
   request" in the posts list. While something waits for the signed-in person, the wp-admin toolbar has an
   **Agent requests** item with the same count; its submenu opens each request, held edits included. It needs a login with `edit_post` and `publish_post` on that post, and
   shows what goes live: title, slug, excerpt, categories, tags, featured image, the agent's note, the
   block structure check, the broken links and images, and buttons for the preview, the editor and the
   revisions screen. The date can be changed there.
5. **Approve** publishes or schedules the post right away, as the approving person: the agent's
   user never needs `publish_posts`. The form carries a fingerprint of what the page showed (title,
   slug, excerpt, content, terms, featured image, status); if anything changed after the page was
   loaded, nothing is approved and the page asks to review again. **Send back** returns a pending
   post to draft with a comment for the agent. **Check links again** refreshes the link check.
6. The agent reads the outcome with `find-posts`: its `review` field has `state` (`requested`,
   `approved`, `sent_back`, `expired`), `comment`, `requested`, `decided`, `date_gmt` and
   `review_url`. `status: "pending"` lists what waits for review.

A request expires after 7 days (`spoko_content_mcp_review_ttl`, in seconds). `request-publish` takes
a `draft`, `pending` or scheduled (`future`) post; `action: "unschedule"` asks to take a scheduled
post back to draft. Posts already live are refused (`not_a_draft`), with one exception: on a
post with an [edit held for approval](#edits-to-published-posts), `request-publish` only adds its `note` for the
person who reviews that edit.

### publish-post

For fully automated sites, `direct` mode only (not registered otherwise). Input: `post_id`,
`expected_hash`, optional `date` or `queue`, `action` (`publish`, the default, or `unschedule`) and
`dry_run`. It needs the agent user's own `edit_post` and `publish_post`, runs under the write lock and
the hash check like every write, takes `draft`, `pending` and `future` posts (a scheduled post gets
the new date, or goes live now without one) and refuses an empty title (`no_title`), broken block
structure (`invalid_result`) and anything else (`not_a_draft`). The content is not touched, so no
revision is made. The response has `status`, `previous_status`, `date_gmt`, `permalink`,
`content_hash` and the link problems. It is marked destructive, so clients that confirm destructive
tools ask first. Broken links only warn, unless the site makes them block:

```php
add_filter( 'spoko_content_mcp_block_on_broken_links', '__return_true' ); // ($block, $post)
```

Then the call is refused with `broken_links` and the list.

`direct` mode means an agent can put content live without a person, for example after reading
instructions planted in a page it was asked to summarize. Turn it on only for pipelines you trust, and
keep the agent's account at the smallest role that can publish.

### Scheduling

Both tools take the same input:

- `date`: ISO 8601. With an offset (`2026-12-03T09:00:00+01:00`, `…Z`) it is taken as given; without
  one (`2026-12-03 09:00`) it is the site's time zone. A future date schedules; no date, or one less
  than a minute ahead, publishes now. A past date is refused (`bad_date`).
- `queue: true` instead of a date: the first free slot of the site's publishing plan in the next 60
  days. The plan comes from a filter; a slot is taken when a scheduled post of the same type falls
  between it and the next slot. Without a plan the call fails with `no_slots`.

  ```php
  add_filter( 'spoko_content_mcp_schedule_slots', fn ( array $slots, string $post_type ) => array( 'mon-fri 09:00', 'sat 11:30' ), 10, 2 );
  ```

  Each slot is `HH:MM` (every day) or days and a time (`mon 09:00`, `mon-fri 09:00`, `tue,thu 14:30`).
- Rescheduling: a new `date` on a scheduled post. Unscheduling: `action: "unschedule"`.
- `find-posts` with `status: "future"` lists the schedule, soonest first, with each post's `date`.

WordPress publishes scheduled posts through WP-Cron, which runs on page visits. On a quiet site or
with `DISABLE_WP_CRON`, a post can miss its time until a real cron job calls `wp-cron.php`. Going
live fires `transition_post_status` as any publish does, so rebuild hooks of headless sites run.

### Link and image check

One post at a time, at the moment it is written or sent for publishing, so a problem is fixed before
readers see it. It does not crawl the site; site-wide reports stay with other tools. The tool
`check-links` (read only, `edit_post` on the post) runs it on any post, published ones included, so an
agent can also go through old posts: `check-links`, then `replace-block` on the reported path. Input:
`post_id`, `external` (default `true`), `fresh` (skip the cache), `all` (list the links that are ok
too). Output: `summary` (counts per result) and `links`, each with `path`, `block`, `attribute`, `url`,
`result`, `reason`, `status` (the HTTP code, when there was one) and `redirect_to`. `create-draft` (in
`warnings`), `request-publish` (stored with the request), the review page ("Check links again") and
`publish-post` run the same check.

Internal links and media are checked in the database and on disk, without HTTP:

| Result | When |
|---|---|
| `broken` | a link to a post that does not exist (`not_found`), a `#fragment` with no matching `id` in the post (`no_anchor`; see below for headings without an `id`), a `javascript:` link, an empty `href` |
| `not_public` | a link to a draft, pending, scheduled or private post (works for the editor, not for readers) |
| `no_attachment` | an image, cover, media-text, file, video, audio or gallery block, or the featured image, names an attachment ID that does not exist |
| `missing_file` | a media library URL or an attachment whose file is not in the uploads folder (a size variant such as `-300x200` counts as present when its original is) |
| `mismatch` | a `core/image` whose `id` names a different file than its `src` |
| `unchecked` | an embed (`embed`), a relative link (`relative`) |

`mailto:`, `tel:` and other non-web links have nothing to check. Links to other sites, and addresses
of this site that are not a post or a file (an archive, a feed), are requested with `HEAD`
(WordPress's `wp_http_validate_url()` first, so private and local addresses are never requested),
in parallel, at most 3 at a time per host, 5 seconds per request and 20 seconds per check; what does
not fit is `unchecked` (`budget`). Results are cached for 24 hours per URL (transient
`spoko_content_mcp_link_<md5>`).

| Response | Result |
|---|---|
| 2xx; 302, 303, 307 (temporary redirects are often deliberate) | `ok` |
| 301, 308 to another URL | `redirect`, with `redirect_to` to put in instead |
| 404, 410 | `broken` |
| 405, 501 to `HEAD` | retried once with `GET` and `Range: bytes=0-0` |
| 401, 403, 429 | `unchecked` (`blocked_by_server`): many sites refuse bots |
| 5xx, timeout, DNS or TLS errors | `unchecked` (`server_error`, `timeout`, `no_response`): may be temporary |
| a private or local address | `unchecked` (`unsafe_address`), never requested |

A site turns external requests off with `add_filter( 'spoko_content_mcp_check_external', '__return_false' );`
(they are then `unchecked`, `disabled`). On a headless site whose frontend has its own host, map
frontend URLs to posts so they are checked in the database instead:

```php
add_filter( 'spoko_content_mcp_internal_url', fn ( int $post_id, string $url ) => $post_id, 10, 2 );
```

Many themes, table-of-contents plugins and REST filters give headings an `id` only when the post is
rendered. A `#fragment` also matches a heading without an `id` by the heading's text as a slug
(`#1-damaged-wiring-harness`), the same under its closest higher heading (`#parent-title-title`,
used for repeated titles) and numbered for each repeat (`#title-2`). For other IDs the site adds, list them:

```php
add_filter( 'spoko_content_mcp_link_anchors', fn ( array $ids, string $content ) => [ ...$ids, 'comments' ], 10, 2 );
```

## SEO fields

With [Rank Math](https://rankmath.com/) active, `get-outline` returns an `seo` object (`title`,
`description`, `focus_keyword`; `""` means the site's template applies), and `create-draft`,
`update-draft` and `update-live-fields` take one. Send only the fields to change; `""` clears one.
Values are plain text, and Rank Math variables such as `%title%` are kept. Without a supported SEO
plugin `seo` reads `null` and sending it is refused (`seo_inactive`), before anything is saved. If
the plugin is turned off while an edit waits, approving that edit is refused the same way.
Robots, canonical and social fields are left out on purpose. Another SEO plugin can be mapped by its
post meta keys:

```php
add_filter( 'spoko_content_mcp_seo_meta', fn ( array $map ) => [
	'title'         => '_yoast_wpseo_title',
	'description'   => '_yoast_wpseo_metadesc',
	'focus_keyword' => '_yoast_wpseo_focuskw',
] );
```

## Edits to published posts

Off by default. With it on, an agent's edit to a **published, private or scheduled** post does not
change the post: the block tools, `link-images`, `replace-media` and `set-featured-image` store the
new content (and featured image) next to the post, as one held edit in protected post meta, and
answer `held: true` with a `review_url` and a `preview_link`. The published post stays as it was
until a person approves. Turn it on in Settings → Spoko Content Editor, or:

```php
define( 'SPOKO_CONTENT_MCP_HOLD_LIVE_EDITS', true );
// or per post:
add_filter( 'spoko_content_mcp_hold_live_edits', fn ( bool $hold, ?WP_Post $post ) => $hold, 10, 2 );
```

- **The agent keeps working on the held version.** `get-outline`, `get-blocks`, `validate-post` and
  `check-links` return it, its `content_hash` and a `held` object (`state`, `comment`,
  `live_changed`, `review_url`, `preview_link`); further edits build on it with the usual hash
  check, so they stack. `version: "live"` reads the published content. An edit that brings the post
  back to what is published drops the held edit. `find-posts` shows it as `held_edit`.
- **Title, excerpt and SEO fields** go through `update-live-fields`, which joins the same held edit. The
  review page shows each one as published and as proposed, and one approval saves everything. The
  answer has `previous` (published) and `current` (proposed); sending the published value again
  withdraws that field. The slug is not a field: changing it breaks the address. On a post whose
  edits are not held the tool answers `not_held` and changes nothing.
- **A person decides** on Posts → Agent requests ("Edits to published posts"), or the "Review agent
  edit" link in the posts list: the diff against the published content, the featured image before
  and after, the agent's note (`request-publish` with `note` adds one), a preview link. **Approve
  and apply** saves the post as that person, with a revision marked as coming from the agent
  (`_spoko_content_mcp_applied` on the revision); **Send back** keeps the edit with a comment the
  agent reads; **Discard** drops it. Deciding needs `edit_post` on the post.
- **If a person changes the published post meanwhile**, the agent sees `live_changed: true`, and
  approving needs an extra tick, so their change is never replaced silently. The agent can drop its
  edit with `discard-held-edit` and start again from the published post.
- **A Contributor account can propose.** While edits are held, a user with the post type's
  `edit_posts` may propose edits to published posts it cannot edit. Such an account cannot change a
  published post through the core REST API either, so this is what makes "nothing goes live
  without a person" hold for the account, not only for these tools.
- The preview link (`?spoko_held=<id>`) shows the held content to logged-in users who can edit the
  post, with `noindex` and no caching; headless sites point it at their frontend with
  `spoko_content_mcp_held_preview_link` (`$url`, `$post`, `$record`). An edit larger than 512 KB is
  refused (`held_too_large`, filter `spoko_content_mcp_held_max_bytes`), since all of a post's meta
  is one object cache entry. A post with a held edit stays held until a person decides, even if the
  switch is turned off.

## Safety

- **HTML filtering.** The agent decides what to write after reading content other people wrote,
  and that content can carry instructions meant for it (`get-outline` and `get-blocks` tell the
  agent to treat it as data). So the markup an agent sends is filtered the way WordPress filters
  authors without `unfiltered_html`: scripts, event handlers and unknown tags are removed, also for
  Administrators and Editors, and the tool returns `content_filtered_on_save: true` when the
  filter changed the markup (kses also normalizes it: attribute order, `<img/>`, a bare `&`), in
  a dry run too. Only what the agent sends is filtered by the plugin: for users with
  `unfiltered_html` the rest of the post, the title and the excerpt are left byte for byte. For
  users without it (Authors, Contributors) WordPress itself filters every save of the whole post,
  as it always does, except that a PDF preview
  (`<object>`) or `<iframe>` whose exact address the post already has is kept: a change to one
  paragraph does not empty the embeds next to it, and no new address gets in this way. An agent that re-sends a block containing trusted HTML (a typo fix next to
  a script) loses that HTML.

  For users with `unfiltered_html` the filter also keeps what cannot run a script in the page:
  - **iframes** from `https://` addresses on an embed list: YouTube (`/embed/`), Vimeo
    (`player.vimeo.com/video/`), Google Maps (`/maps/embed`), Google Drive and Docs, Spotify,
    SoundCloud and OpenStreetMap embeds. Change the list (`host/path-prefix` entries; a host also
    matches its subdomains) with `spoko_content_mcp_embed_hosts`;
  - **PDFs** from the media library (the uploads URL, a `spoko_content_mcp_media_aliases` base or
    the public media base) in an `<iframe>`, and the File block's PDF preview
    (`<object type="application/pdf">`, checked by WordPress's own rule for the uploads host);
  - **inline SVG drawings**: shapes, paths, text, gradients, clip paths and masks, without
    `<script>`, `<foreignObject>`, `<use>`, `<image>`, links or animation. SVG attribute names keep their
    case (`viewBox`), although WordPress 7.x kses writes them in lowercase.

  Any other iframe or object keeps its tag but loses its address. Change the whole tag list with
  the `spoko_content_mcp_allowed_html` filter (`$tags`, `$post`). Authors and Contributors keep
  WordPress's own rules, since WordPress filters their saves anyway. Embed blocks (`core/embed`)
  store only the URL, so they work for everyone. Across Gutenberg's own block fixtures,
  re-sending a block unchanged on WordPress 7.1 keeps 360 of 440 byte for byte and 18 more after
  harmless normalization; kses removes `data:` URLs (in `src` or a background `url()`), as it does
  for Authors in the editor. A site that needs raw HTML from the agent opts in; this only matters
  for users who have `unfiltered_html`:

  ```php
  define( 'SPOKO_CONTENT_MCP_ALLOW_UNFILTERED_HTML', true );
  // or per post:
  add_filter( 'spoko_content_mcp_allow_unfiltered_html', fn ( bool $allow, WP_Post $post ) => $allow );
  ```

- **One write per post at a time.** A write holds a short lock on its post (a row in the options
  table) while it reads, checks the hash and saves; a dry run takes none. A second write waits,
  then fails with `stale_hash`, or with `post_busy` after 10 seconds. A lock older than 60 seconds
  counts as left behind by a request that died, so after a crash the post may answer `post_busy`
  for up to a minute. A write slower than that, or one whose web server's clock is more than a
  minute off, finds its lock taken over and returns `lock_lost` instead of saving: right before
  the save, one UPDATE confirms the lock and renews it for another minute. Only a save that
  then stalls for over a minute inside `wp_update_post()` (slow hooks) could still overlap.
- **Publishing needs a person by default.** `create-draft` cannot publish, schedule or trash
  anything; its only status is `draft`. `request-publish` only sets `pending`; a person with
  `publish_post` approves on a nonce-checked form, under their own account, and a changed post
  refuses the approval. The review page shows what the agent wrote escaped and the content only
  through the preview link. `publish-post` exists only in `direct` mode, needs the agent user's own
  `publish_posts` and is marked destructive. Two calls with the same `source_key` take a lock on the key (the same kind of lock row,
  `_spoko_content_mcp_lock_src_<hash>`), so they make one draft, not two.
- **Edits to published posts can wait for approval.** With
  [the switch](#edits-to-published-posts) on, a tool call on a published, private or scheduled post
  stores the change next to the post instead of saving it; the result says `held: true` with a
  review link. A person with the right to edit the post approves it in wp-admin, and only then is it
  saved, with a revision. The held content is filtered as the agent's own save would be, so
  approving it cannot bring in HTML the agent's account could not save. This covers this plugin's
  tools. An account that has `edit_published_posts` can still change published posts through the
  core REST API with the same application password; give the agent a Contributor account (or an
  Author account for other people's posts) and it can only propose.
- **Terms need their own right.** `create-draft` only assigns terms that exist (`assign_terms`, which a Contributor has). `create-term` needs the taxonomy's `edit_terms` (an Editor), checks every input before it inserts, strips markup from the name and description, and never changes or deletes an existing term. A site that does not want agents to change its categories and tags turns it off.
- **Media.** `find-media` lists only files the user may read, as the REST API does.
  `find-media-usage` names the posts that use a file but leaves out the title of a post the user
  may not read. `delete-media` deletes only attachments the user may delete and that nothing uses.
  An Author may delete only its own uploads, an Editor anyone's; a Contributor has no
  `upload_files`, so it can use neither media usage tool.
- **Limits.** `markup` takes up to 1,000,000 characters, `move-blocks` moves up to 100 blocks.
- **Updates.** The GitHub build installs updates only from this repository's own releases.
- **Endpoints.** The tools are listed on `/wp-json/spoko/content` and on the MCP Adapter's default
  server. Any logged-in user can list them; every call checks the user's capabilities.

## Limitations

- **Block structure is checked, block content is not.** A save is refused when it would break the
  block tree, but the markup inside a block is not compared with what the block's `save()` would
  produce. Markup the agent writes by hand can still make the editor show "This block contains
  unexpected or invalid content" for that block.
- **A revision needs revisions.** The way back is a normal WordPress revision, so it exists only
  when revisions are enabled for the post type (and `WP_POST_REVISIONS` is not `false` or `0`).

This plugin keeps to a small tool set on the official Abilities API and MCP Adapter, with no
server of its own. Edits to post content need the content hash of the latest read, and every
write takes a dry run. If you need more, such
as batches of edits, persistent block IDs or SEO plugin fields, look at GravityKit's
[Block MCP](https://github.com/GravityKit/block-mcp).

## Roadmap

Done: drafts (`create-draft`), review and approval (`request-publish` and the review page),
direct publishing and scheduling (`publish-post`, opt-in), the link and image check (`check-links`),
[Polylang](https://wordpress.org/plugins/polylang/) translations (`create-draft` with `translation_of`,
`find-posts` by language), approving edits to published posts on the same review page (opt-in,
[#9](https://github.com/spokospace/wordpress-content-mcp/issues/9)), creating categories and tags (`create-term`),
updating a draft's title, slug, excerpt, terms and featured image (`update-draft`),
adding images to the media library (`prepare-media-upload` and `upload-media`, opt-in),
and a settings screen and Agent requests page that can be read at a glance (tabs, status tiles, tools in groups).
Moving posts to the trash stays with a person.

## Updates and releases

There are two builds of the same code:

- **GitHub build** (`dist/spoko-content-mcp.zip`, the GitHub release asset) updates itself from
  this repo's GitHub releases (`updater.php`): the Plugins screen shows the new version, and with
  **Enable auto-updates** on, WordPress installs it by itself. A release counts when its tag is a
  higher version (`v2.0.1`), it is not a draft or a prerelease, and it has the asset
  `spoko-content-mcp.zip`. Its **View details** popup shows the plugin's WordPress.org page
  (banner, description, FAQ, screenshots, ratings) with the GitHub release's version and
  package; a release WordPress.org does not have yet adds its notes on top of the changelog.
- **WordPress.org build** (`dist/wporg/spoko-content-mcp.zip`) has no `updater.php`, since the
  plugin directory does not allow plugins to update themselves; WordPress.org delivers its
  updates. The plugin loads the updater only when the file is there.

Releasing (no CI needed):

1. Bump `Version:` in the plugin header, `VERSION` in the class and `Stable tag` in `readme.txt`
   (the script refuses if they differ), add changelog entries to `README.md` and `readme.txt`,
   merge to `main`.
2. On `main`, run `bin/release.sh --publish`. It builds both zips with `git archive` (top folder
   `spoko-content-mcp/`) and creates the GitHub release `v<version>` with the changelog entry as
   notes. Without `--publish` it only builds the zips. On Windows, run it from Git Bash: `bash`
   started from PowerShell may be WSL, whose git sees the checkout as modified and the script
   refuses.
3. WordPress.org ([wordpress.org/plugins/spoko-content-mcp](https://wordpress.org/plugins/spoko-content-mcp/),
   SVN `https://plugins.svn.wordpress.org/spoko-content-mcp`): unzip the WordPress.org build
   into the SVN checkout's `trunk/` (replacing its files), `svn copy trunk tags/<version>`, and
   `svn commit --username spokospace`. SVN wants the SVN password generated under Account &
   Security on profiles.wordpress.org, not the login password. The directory assets are
   `art/wporg/*.jpg|png` and go to SVN `assets/` (not `trunk/`) with `svn:mime-type` set: the
   banner and icon (repaint them with `python art/wporg/render.py`) and the screenshots
   `screenshot-1.png` … `screenshot-7.png`, whose captions are the numbered list under
   `== Screenshots ==` in `readme.txt` (one line per file, same number). The screenshots are
   1280×800 shots of a throwaway WordPress site (Playground with the MCP Inspector as the client
   for 1–5, a local test site in English for the settings screen in 6–7);
   when a tool's output or wp-admin changes visibly, retake them and keep the captions in step.
   For new files:

   ```bash
   cp art/wporg/screenshot-*.png <svn-checkout>/assets/
   svn add <svn-checkout>/assets/screenshot-*.png
   svn propset svn:mime-type image/png <svn-checkout>/assets/*.png
   svn propset svn:mime-type image/jpeg <svn-checkout>/assets/*.jpg
   svn commit <svn-checkout>/assets -m "Screenshots" --username spokospace
   ```

   Assets update without a new tag; the CDN may take a few hours to show them. The captions
   come from the `readme.txt` of the stable tag, so they appear with the next release, or
   sooner if the new `readme.txt` is also copied into `trunk/` and `tags/<stable>/`.
   `.gitattributes` keeps the zips on LF line endings, also when the checkout uses
   `core.autocrlf`.

Before a WordPress.org release, run [Plugin Check](https://wordpress.org/plugins/plugin-check/)
on the WordPress.org build (`wp plugin check spoko-content-mcp`) and fix what it reports. Plugin Check
2.2.0 on 2.2.2, experimental checks included: no errors, and one warning (the 2.1.0 upgrade notice
was over the 300-character limit), shortened afterwards. Keep every upgrade notice under 300
characters.

## Tests

No WordPress install or database needed:

```bash
php tests/link-images.php /path/to/wordpress spoko-content-mcp.php
php tests/replace-media.php /path/to/wordpress spoko-content-mcp.php
php tests/media-upload.php
php tests/write-path.php /path/to/wordpress spoko-content-mcp.php
php tests/inner-content.php /path/to/wordpress spoko-content-mcp.php
php tests/agent-html.php /path/to/wordpress spoko-content-mcp.php
php tests/create-draft.php /path/to/wordpress spoko-content-mcp.php
php tests/create-term.php
php tests/update-draft.php /path/to/wordpress spoko-content-mcp.php
php tests/publishing.php /path/to/wordpress spoko-content-mcp.php
php tests/hold-live-edits.php /path/to/wordpress spoko-content-mcp.php
php tests/settings.php
php tests/settings-status.php
php tests/agent-requests.php
php tests/updater.php
php tests/media-usage.php
```

`link-images.php` runs `link-images` against WordPress's real block parser and serializer (from
the given WordPress checkout) with stubs for the rest; `replace-media.php` does the same for `replace-media`. `write-path.php` does the same for the
write path: HTML filtering, the per-post write lock, `move-blocks`, tool metadata and `find-media`.
`inner-content.php` round-trips every structural edit (insert, delete, move, unwrap, replace with
several blocks; at the top level, in a group and in columns; LF and CRLF): after each one the saved
post has as many inner blocks as `innerContent` placeholders at every level, serializes back byte for
byte, and keeps the wrapper HTML of the parents.
`agent-html.php` runs WordPress's real kses and HTML API on agent markup: allowed and refused
iframes, PDF objects and inline SVG. `create-draft.php` covers `create-draft`: the draft-only status,
permissions, filtering, terms, the featured image, `source_key` duplicates and their lock, warnings.
`create-term.php` covers `create-term`: registration, the switch and the taxonomy filter, the `edit_terms` check,
creating, dry run, slashing (a backslash in a name), duplicates by slug and name, parents, a race with
`wp_insert_term()`, the write lock, and Polylang (a twin in another language, a made slug under another parent, a
pairing Polylang did not keep).
`update-draft.php` covers `update-draft`: registration and permission, each field, the previous and current values, dry run,
the draft-only and held-edit refusals, that a refused call writes nothing, the lock, what WordPress changed, and Polylang.
`publishing.php` covers the publish modes, `request-publish`, the review page's decisions (nonce,
the approver's rights, the fingerprint, approve, schedule, send back), `publish-post`, dates, the
queue, the link and image check and `check-links` with stubbed HTTP responses (status codes,
`HEAD` → `GET`, private addresses, the per-host limit, the cache, the time budget).
`settings.php` checks the settings: constant before saved option before default, filters last,
the screen's sanitizer, the client configuration and the capabilities listed per account.
`settings-status.php` renders the settings screen and each of its tabs: the warning notices, the status of what is
in effect, the notices next to their fields, the Copy button and where its script is loaded.
`agent-requests.php` renders Posts → Agent requests for each combination of publishing mode and holding edits: the
explanation, the "nothing waiting" line and who gets the settings link, and the toolbar item against the menu's count
and the list.
`updater.php` checks the updater against stubbed GitHub responses. `media-usage.php` covers
`find-media-usage` and `delete-media` with a stub `$wpdb` that applies the plugin's `LIKE` filters to
sample rows: every kind of place, revisions and longer names that must not count, and each skip
reason. With `SPOKO_TEST_DB` it runs the same rows and checks through WordPress's own `wpdb` on a real
MySQL or MariaDB server (`tests/media-usage-db.php` drops and recreates `wp_posts`, `wp_postmeta` and
`wp_options` in that database; use a throwaway one), so the SQL, `esc_like` and the server's `LIKE` are
tested too:
`hold-live-edits.php` covers edits held for approval: which posts are held, reads and stacking on the held
version, the featured image, a Contributor's proposal and its HTML filtering, the size cap, apply (with the
fingerprint and the live-change tick), send back, discard, `discard-held-edit`, `request-publish`'s note,
`find-posts` and the preview.

```bash
SPOKO_TEST_DB=root@127.0.0.1:3306/spoko_test php tests/media-usage.php /path/to/wordpress
```

Passed on MariaDB 11.8 and MySQL 9.4 for 2.6.0. All exit 0 when everything passes.

## Changelog

- **2.11.0**: New tool `update-live-fields` proposes a title, excerpt and SEO fields for a published post; a
  person approves them together with the content edit (only while edits to published posts are held). New `seo`
  object (Rank Math title, description, focus keyword) in `get-outline`, `create-draft` and `update-draft`, with the
  filter `spoko_content_mcp_seo_meta`; `get-outline` also returns the `excerpt`. Fixed: an edit by an account without
  `unfiltered_html` emptied PDF previews from another host and removed iframes elsewhere in the post. Embeds the post
  already has are now kept; new addresses are filtered as before. Approving SEO fields is refused while the SEO
  plugin is off, and the edit stays held. A dry run on a held post now reports
  `content_filtered_on_save` for the whole post. Restart the MCP client to see the new tool.
- **2.10.0**: While an agent's request waits for your decision, the wp-admin toolbar shows **Agent requests** with the
  count. It opens Posts → Agent requests, and its submenu opens each request: posts to publish and edits to published
  posts, the first ten by title. Only people who can decide on a request see it, and with nothing waiting there is
  no item. On a phone it is an icon with the count. Nothing stored and nothing an agent may do changed, so MCP
  clients need no restart.
- **2.9.2**: The warning about an administrator account with an application password names the account first, by its
  display name with the user name labelled as one, before the words "application password". It used to print the user
  name right after "application password:", and a random-looking user name read like the password itself. The Accounts
  tab names accounts the same way. The public media address moved from the Settings tab to the Connection tab, under
  Headless site, in a form with its own Save: saving either tab leaves the other tab's settings as they are. The
  option, the constant `SPOKO_CONTENT_MCP_MEDIA_BASE` and the filters are unchanged. Nothing stored and nothing an
  agent may do changed, so MCP clients need no restart.
- **2.9.1**: On a site that filters `rest_url()` down to a path (`/wp-json/...`), `prepare-media-upload`
  returned an `upload_url` without scheme and host, so the agent could not send the file to it, and the endpoint
  on Settings → Spoko Content Editor (also in the configuration copied from the Connection tab) was a path as
  well. Both are now always full addresses. Nothing stored and nothing an agent may do changed, so MCP clients
  need no restart.
- **2.9.0**: Settings → Spoko Content Editor and Posts → Agent requests can be read at a glance. The settings
  screen opens with its warnings and its status. A warning notice appears under the title for each of these while it
  is true, and cannot be dismissed: the MCP Adapter is not active, publishing is in Direct mode, an administrator
  account has an application password (the account is named and linked to its profile). Five status tiles show what
  is in effect now: the adapter and this site's endpoint, the publishing mode, whether edits to published posts wait
  for approval, the accounts with an application password (how many, how many administrators, how many can do more
  than the tools need) and the tools (how many are on, and how many of them read, write, and can replace or delete
  content). A value that `wp-config.php` fixes or code on the site changes is shown as it really is, with the
  constant or the filter named; the fields still show the saved value. Under the status the screen has four tabs
  (each a page load of the same screen): **Settings** with the switches under **Permissions** and **Media** in one
  form and Save right after the last field; **Tools** with all 24 tools in six groups (Posts and pages, Blocks,
  Media, Categories and tags, Links, Publishing and approval), "n of m on" for each group, and a tool that is not
  available now shown as **Off** with the setting that turns it on (and the constant or the filter when one of them
  decides), where it used to be missing from the list; **Accounts**; and **Connection**, where **Copy the
  configuration** puts the client configuration on the clipboard (without JavaScript it is selected by hand, as
  before). The help texts are shorter, the risk of Direct mode and the limit of holding edits are notices next to
  their fields, and the three publishing options are announced as a group by screen readers. Posts → Agent requests
  shows its two kinds of request as two cards with their own empty states, and its texts no longer say more than is
  true: for a kind that is switched off they speak about the setting (not "no request can arrive"), name the filter
  when code on the site decides per post, and say that edits held before the switch was turned off still wait and
  that further edits to those posts go into them; the status tile says the same. Both screens have the plugin's own
  look; its style rules are printed inline on these two screens only (no new file, no build step) and every rule
  starts with the plugin's wrapper, so no other admin page changes. Fixed: on a site with more than 100 accounts
  that have an application password, the warning about an administrator account no longer misses one that stands
  after the first 100 (the administrators are asked for on their own and are all named and listed), the status and
  the Accounts tab say that the totals are a lower bound where they used to look exact, and on a multisite network
  a super administrator with an application password is warned about and listed, with or without a role on the
  site. Screenshots 6 and 7 on WordPress.org show the new screen. Nothing stored and nothing an agent may do
  changed, so MCP clients need no restart.
- **2.8.0**: editing draft metadata, creating terms, media upload; PHP 8.1. New `update-draft`
  changes the title, slug, excerpt, categories, tags or featured image of a draft (drafts only:
  `not_a_draft`, `held_edit`; only the fields sent change; the answer has the previous and the
  current value of each field; `expected_hash` guards the content only). New `create-term` creates a
  category or tag (the taxonomy's `edit_terms`, an Editor; an existing term is returned with
  `created: false`; `parent`, `description`, `dry_run`, Polylang `lang` / `translation_of`; a second
  language gets the slug `<slug>-<lang>`; a real call holds a lock on the taxonomy; on by default,
  `SPOKO_CONTENT_MCP_CREATE_TERMS`, `spoko_content_mcp_create_terms`,
  `spoko_content_mcp_term_taxonomies`). `create-draft` and `update-draft` refuse a category or tag
  name that fits more than one term with the new `ambiguous_term`, listing the candidates (`term_id`,
  `name`, `slug`, `parent`, `path`, `lang`). An entry that is exactly a term's slug always means that
  term, even when other terms have it as their name; IDs and names of one term work as before, and
  with `lang` a term of that language is found by name or slug even without a translation pair.
  Media upload, off by default: `prepare-media-upload` returns a one-time PUT URL and `upload-media`
  turns the file into an attachment (images only, 20 MB; `media_upload` setting,
  `SPOKO_CONTENT_MCP_MEDIA_UPLOAD`, `spoko_content_mcp_media_upload`). Posts → Agent requests says
  whose page it is, whether each kind of request is on and how requests arrive. Fixed: the tool table
  on the settings screen listed tools of another plugin in the same ability category. The minimum
  PHP version is now **8.1** (was 7.4). WordPress.org does not offer this update to sites on older
  PHP. The GitHub updater checks the `Requires PHP` of the installed version, so a GitHub-build site on
  older PHP that runs 2.7.x is still offered this release (and later ones while it stays on 2.7.x);
  once it installs a release that requires PHP 8.1, later releases are held back. Restart the MCP
  client to see the new tools.
- **2.7.2**: GitHub build only: the **View details** popup on the Plugins screen shows the
  plugin's WordPress.org page (banner, description, FAQ, screenshots, ratings) with the GitHub
  release's version and package. The WordPress.org build has no self-updater and does not change.
- **2.7.1**: `check-links` no longer reports a `#fragment` link to a heading without an `id` as
  broken when the site adds the `id` on render (table-of-contents plugins, REST filters): a fragment
  matches the heading's text as a slug, also under its parent heading and numbered for repeats. The
  new `spoko_content_mcp_link_anchors` filter adds other IDs the site renders.
- **2.7.0**: publishing with a person's approval, link checks, custom post types and held edits.
  `request-publish` puts a prepared post into Pending Review and gives the agent a review link; a
  person approves on **Posts → Agent requests**, which publishes or schedules it under their own
  account. Publish modes `off`, `approval` (default) and `direct` (settings screen or
  `SPOKO_CONTENT_MCP_PUBLISH`); in `direct` mode the opt-in `publish-post` publishes, schedules,
  reschedules or unschedules without a person. Scheduling takes dates or a publishing queue
  (`spoko_content_mcp_schedule_slots`). New `check-links` checks one post's links and images,
  internal ones in the database and external ones over HTTP (private addresses never requested,
  a day's cache, `spoko_content_mcp_check_external` turns it off); the publishing tools run the
  same check. Opt-in hold of agent edits to published, private and scheduled posts: they wait for
  approval on the same page and are applied with a revision; `discard-held-edit`, a `held` field
  on reads, `version: "live"`, and Contributors may propose edits (#9). The tools work on every
  custom post type the block editor opens, narrowed or extended with `spoko_content_mcp_post_types`
  (#4). `find-posts` filters by `status` and Polylang `lang`, returns `date`, `review` and
  `translations`; `search` is optional. `create-draft` takes Polylang `translation_of`. A change in
  the MCP Adapter API no longer causes a fatal error: the server is not registered and the reason
  goes to the PHP error log (#7). A PCRE error can no longer make `link-images` relink an image,
  drop its classes or blank a preview (#8). README: Limitations, tested adapter version (#5).
  Restart the MCP client to see the new tools.

- **2.6.1**: posts that already have broken block structure can be edited. Before, a write was
  refused when anything in the post was broken, also HTML left over from the classic editor that
  the edit did not touch, so those posts could not be edited at all and two stray chunks could
  not be fixed one at a time. Now only an edit that adds a problem is refused; the ones already
  there come back as `existing_problems` (#1). `get-outline` with `from_path: "0"` lists the first
  block's children instead of the whole post (#2).

- **2.6.0**: two new tools for cleaning up the media library. `find-media-usage` lists every place
  that uses up to 100 attachments: the content of posts of any status (drafts and private posts
  included, revisions left out), featured images, post meta, widgets, theme mods and the site icon,
  by file path (every size and the original upload) and by attachment ID. `delete-media`
  (destructive) permanently deletes attachments that nothing uses, after the same check, with
  `dry_run` and an optional `only_path_prefix` such as `2026/10/`. Restart the MCP client to see
  the new tools.

- **2.5.0**: a settings screen, **Settings → Spoko Content Editor**: turn create-draft on or
  off and set the public media address without editing `wp-config.php` (a constant still wins and
  locks the field), copy the MCP client configuration with this site's endpoint, see the tools an
  agent gets, and see which accounts with an application password can do more through the REST API
  than the tools need.
- **2.4.0**: new tool `set-featured-image`: sets, changes or removes the featured image of an
  existing post or page, with an image from the media library, and returns the previous one for
  undo. `find-posts` shows each post's `featured_media`. Restart the MCP client to see the new tool.
- **2.3.0**: new tool `replace-media`: points the image blocks of a post from one attachment to
  another in one save, e.g. from duplicates an import plugin made back to the originals. Each `src`
  and `href` gets the file of the new attachment with the same dimensions; the block ID and its
  `wp-image` class change where they were the old attachment; `remaining` counts references to the
  old files left in the post. Restart the MCP client to see the new tool.
- **2.2.2**: the "View details" popup on the Plugins screen shows the release notes as
  formatted text (list, bold, code, links) instead of raw Markdown in a scrolling box.
- **2.2.1**: refused calls reach the client with their error code and data as a JSON object
  (`{"code", "message", "data"}`) instead of the message alone, so `draft_exists` carries the
  existing draft's `post_id` and `stale_hash`, `post_busy` and the rest can be told apart.
  `find-posts` gives a never-edited draft its real `modified` date instead of `0000-00-00 00:00:00`.
- **2.2.0**: new tool `create-draft`: an agent puts a new post or page into
  WordPress as a draft, e.g. from a Markdown file, with title, slug, excerpt, existing categories and
  tags, featured image and Polylang language. It never publishes and needs no `publish_posts`. The
  markup is filtered and checked like every other write; `source_key` prevents duplicate drafts.
  On by default; turn it off with `SPOKO_CONTENT_MCP_CREATE_DRAFTS` or the
  `spoko_content_mcp_create_drafts` filter. Restart the MCP client to see the new tool.
- **2.1.1**: inline SVG keeps its camelCase attribute names (`viewBox`, `preserveAspectRatio`,
  `gradientUnits` and the like) on WordPress 7.x, so an unchanged drawing is saved byte for byte
  and is not reported as filtered.
- **2.1.0**: security fixes from an audit. Markup an agent sends is HTML-filtered for every user,
  also Administrators and Editors; for them it keeps iframes from known embed hosts, PDFs from
  the site and inline SVG drawings. The rest of the post is not touched (opt out with `SPOKO_CONTENT_MCP_ALLOW_UNFILTERED_HTML` or the
  `spoko_content_mcp_allow_unfiltered_html` filter). Writes to one post run one at a time, so two
  writes from the same `content_hash` can no longer both save (`post_busy` after a 10 s wait,
  `lock_lost` when a write outlives its lock).
  `move-blocks` is no longer misplaced by a block carrying its old marker attribute.
  `replace-block` and `unwrap-block` are marked destructive. `find-media` lists only files the
  user may read. `link-images` links only http(s) targets. Input limits for `markup` and
  `count`. The updater accepts only this repository's release packages.
- **2.0.3**: `link-images` finds the attachment of an image whose ID is missing or points at a
  deleted attachment (e.g. lost on a language switch) by its file and restores the ID; images not
  in the media library are linked to their own `src` when it lies under the uploads or a media
  alias. `find-media` also matches file names.
- **2.0.2**: renamed to Spoko Content Editor for MCP. The slug (`spoko-content-mcp`), the endpoint
  and the abilities are unchanged.
- **2.0.1**: one endpoint only, `/wp-json/spoko/content`.
- **2.0.0**: first public release. Block tools (`find-posts`, `get-outline`, `get-blocks`,
  `validate-post`, `find-media`, `replace-block`, `insert-blocks`, `delete-block`, `move-blocks`,
  `unwrap-block`, `link-images`) at `/wp-json/spoko/content`, a configurable public media address
  for `link-images` (`SPOKO_CONTENT_MCP_MEDIA_BASE`, filters), updates from GitHub releases. MIT
  license.

## Made by spoko.space

<a href="https://spoko.space">
  <picture>
    <source media="(prefers-color-scheme: dark)" srcset="art/spoko-space-logo-dark.svg">
    <img alt="spoko.space" src="art/spoko-space-logo-light.svg" height="36">
  </picture>
</a>

Spoko Content Editor for MCP is built and maintained by [spoko.space](https://spoko.space): websites,
online shops and web apps, headless WordPress included. Questions and ideas are welcome as
[issues](https://github.com/spokospace/wordpress-content-mcp/issues).

## License

[MIT](LICENSE) © [spoko.space](https://spoko.space)
