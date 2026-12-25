=== Spoko Content Editor for MCP ===
Contributors: spokospace
Tags: mcp, ai, gutenberg, blocks, abilities
Requires at least: 6.9
Tested up to: 7.1
Requires PHP: 8.1
Requires Plugins: mcp-adapter
Stable tag: 2.11.0
License: MIT
License URI: https://opensource.org/license/mit

Lets AI agents read and edit posts block by block over MCP, with a hash check, a dry run and a revision on every save.

== Description ==

Spoko Content Editor for MCP gives AI agents (Claude, Cursor or any other MCP client) safe, block-level tools for WordPress content. It runs on the official [MCP Adapter](https://wordpress.org/plugins/mcp-adapter/) and the Abilities API that ships with WordPress 6.9.

An agent that rewrites a whole post to change one paragraph can break blocks it never meant to touch, or overwrite an edit someone made a minute ago. This plugin gives it smaller, safer steps:

* **Edit one block, not the whole post.** Blocks are addressed by a path (for example `12.0.3`), so a change replaces, inserts, moves or deletes exactly that block and leaves the rest of the post byte for byte.
* **No lost edits.** Every read returns a content hash and every edit of post content needs it. If the post changed in the meantime, the write is refused. Writes to one post run one at a time, so two at once cannot both pass the check.
* **Look before you save.** Every write takes `dry_run`.
* **Always a way back.** Every save is a normal post update with a revision.
* **Valid blocks only.** Before saving, the new content is checked for broken block structure; if the edit would add a problem, nothing is saved. Problems the post already had (HTML left over from the classic editor, an unclosed block) do not block an edit: the response lists them as `existing_problems`.

= Tools =

* `find-posts`: search posts, pages and custom post types by title, slug or ID.
* `get-outline`: the block tree with paths, names and text previews, plus the content hash.
* `get-blocks`: the markup of blocks by path.
* `validate-post`: report broken block structure.
* `check-links`: check the links and images of one post, including links to other sites.
* `find-media`: search the media library by title or file name.
* `find-media-usage`: for up to 100 attachments, every place that uses their files or IDs: the content of posts of any status (drafts and private posts included), featured images, post meta, widgets, theme mods and the site icon.
* `prepare-media-upload` and `upload-media` (off by default, see "Media upload" below): add an image to the media library without it passing through the model.
* `delete-media`: permanently delete up to 100 attachments and their files, skipping every one that is still used somewhere.
* `replace-block`, `insert-blocks`, `delete-block`, `move-blocks`, `unwrap-block`: edit blocks by path.
* `link-images`: link every unlinked image of a post to its full-size file, so a lightbox can open it.
* `replace-media`: point the images of a post from one attachment to another in one save, for example from duplicate copies back to the originals.
* `set-featured-image`: set, change or remove the featured image of an existing post or page.
* `create-draft`: create a new post, page or custom post type entry as a draft, for example from a Markdown file. It never publishes.
* `update-draft`: change the title, slug, excerpt, categories, tags, featured image or SEO fields of a draft, and nothing else. It refuses posts that are not drafts and returns the previous and the new value of each field, so a change can be undone.
* `create-term`: create a category or tag, for example one that `create-draft` refused as unknown. It needs the right to create terms (an Editor) and returns an existing term instead of a duplicate.
* `request-publish`: ask a person to publish or schedule a prepared post. The post becomes Pending Review and the agent gets a link to a review page in wp-admin, where a person approves it.
* `publish-post`: publish, schedule, reschedule or unschedule without a person. Only in `direct` mode, which is off by default.
* `update-live-fields`: propose a new title, excerpt or SEO title, description and focus keyword (Rank Math) for a published post. A person approves it. Only while edits to published posts are held (off by default).
* `discard-held-edit`: throw away an edit held for approval. Only while edits to published posts are held (off by default).

The tools work on posts, pages and every custom post type the block editor can open (registered with an edit screen, `show_in_rest` and `editor` support). The `spoko_content_mcp_post_types` filter narrows or extends the list; attachments are always left out.

Every tool runs with the capabilities of the WordPress user the agent signs in as (`edit_post` for the post, `upload_files` for the media library, which lists only files the user may read, `delete_post` on each attachment for `delete-media`, `edit_posts`, `edit_pages` or a custom post type's own `create_posts` for `create-draft`, the taxonomy's `edit_terms` for `create-term`). `replace-block`, `unwrap-block`, `delete-block`, `delete-media`, `publish-post` and `discard-held-edit` are marked destructive, so MCP clients that confirm destructive tools ask before running them. Its settings screen (Settings > Spoko Content Editor) saves one option. Its other data is a short-lived lock row in the options table while a write runs, two post meta fields on the drafts `create-draft` makes, one post meta field with the latest publish request of a post, the results of the external link check as transients (kept for up to a day), and, while edits to published posts are held, two post meta fields with the held edit and its featured image, plus one on the revision an approved edit makes. While media upload is on, files wait in a protected folder in the uploads directory for up to ten minutes and a scheduled event removes the expired ones.

= Drafts from Markdown =

`create-draft` puts an article written elsewhere into WordPress as a draft. The agent converts the Markdown to blocks and maps the front matter to the tool's fields: title, slug, excerpt, existing categories and tags, a featured image from the media library and, with Polylang, the language. With Polylang, `translation_of` makes the draft a translation of an existing post the user can edit, in a language the post has no translation in yet; `find-posts` filters by language and lists each post's translations. The status is always draft, so the agent's user needs `edit_posts` and never `publish_posts`; a Contributor account is enough, and a person publishes. The markup is filtered and checked like every other write, `dry_run` creates nothing, and a `source_key` (for example the file path) keeps a retried call from making a second draft.

`create-term` creates one category or tag (`taxonomy`, `name`, optional `slug`, `parent` for categories, `description`, and with Polylang `lang` and `translation_of`). It checks the taxonomy's `edit_terms` capability, which core gives to Editors and above, not to Authors or Contributors, so assigning existing tags (`edit_posts`) and creating new ones stay separate rights. A term with the same slug, or the same name under the same parent, is returned with `created` false and nothing is made; `dry_run` creates nothing. Turn it off on the settings screen, with `SPOKO_CONTENT_MCP_CREATE_TERMS` or the `spoko_content_mcp_create_terms` filter; the `spoko_content_mcp_term_taxonomies` filter adds other taxonomies.

A site that wants the agent to edit only existing posts turns it off:

`define( 'SPOKO_CONTENT_MCP_CREATE_DRAFTS', false );`

or with the `spoko_content_mcp_create_drafts` filter.

= Review and publishing =

By default an agent can prepare a post and ask; a person approves in WordPress. `request-publish` checks the post, sets it to Pending Review and returns a review link, which the agent hands to the person. The review page (Posts > Agent requests) shows what goes live: title, slug, excerpt, terms, featured image, the agent's note, broken links and images, and links to the preview and the editor. Approve publishes or schedules the post under the approving person's own account, so the agent's user never needs `publish_posts`; if the post changed after the page was loaded, nothing is approved. Send back returns it to draft with a comment the agent reads with `find-posts`. While something waits for you, the toolbar in wp-admin shows Agent requests with the count and a link to each request.

The publish mode is set under Settings > Spoko Content Editor or in `wp-config.php`:

`define( 'SPOKO_CONTENT_MCP_PUBLISH', 'approval' ); // 'off', 'approval' (default) or 'direct'`

or per post with the `spoko_content_mcp_publish_mode` filter. In `direct` mode the agent also gets `publish-post`, which publishes without a person's click and needs the agent user's own `publish_posts`. Use it only for automated pipelines you trust.

Both tools take a date (ISO 8601, in the site's time zone unless it has an offset) or `queue: true` for the next free slot of a publishing plan set with the `spoko_content_mcp_schedule_slots` filter. Before publishing, links and images are checked: links to missing or unpublished posts, deleted attachments, missing files and `#fragment` links without a target (headings without an `id` count by their text as a slug, and the `spoko_content_mcp_link_anchors` filter adds IDs the site renders) in the database and on disk, and links to other sites with a HEAD request (never to private or local addresses, 20 seconds at most, results cached for a day; 404 and 410 are broken, 301 is a redirect to update, and sites that refuse bots are only "unchecked"). `check-links` runs the same check on any post. Problems warn; the `spoko_content_mcp_block_on_broken_links` filter can make them stop `publish-post`, and `spoko_content_mcp_check_external` turns the external requests off.

= Edits to published posts =

Off by default. With it on (Settings > Spoko Content Editor, or `define( 'SPOKO_CONTENT_MCP_HOLD_LIVE_EDITS', true );`, or the `spoko_content_mcp_hold_live_edits` filter), an agent's edit to a published, private or scheduled post does not change the post. The change is stored next to it and the tool answers `held: true` with a review link and a preview link. The agent keeps working on the held version: reads return it and its content hash, and further edits stack on it. A person opens Posts > Agent requests, sees the diff against the published content, and approves (the post is saved under that person's account, with a revision), sends the edit back with a comment, or discards it. If someone changed the published post in the meantime, approving needs an extra tick, so that change is never replaced silently. While edits are held, a Contributor account can propose edits to published posts; it cannot change them through the REST API, so nothing it writes goes live without a person.

= Media upload =

Off by default. Turn it on under Settings > Spoko Content Editor > Media (or with `define( 'SPOKO_CONTENT_MCP_MEDIA_UPLOAD', true );`, or the `spoko_content_mcp_media_upload` filter) and restart the MCP client. `prepare-media-upload` gives the agent a one-time URL, valid for ten minutes; the agent sends the file to it from its own machine with an HTTP PUT (for example `curl -T photo.jpg URL`), so the image never passes through the model; `upload-media` then adds it to the media library with title, alt text, caption and description, and returns the attachment ID, URLs and sizes. The URL's token is stored hashed, works once and belongs to the account that asked for it. Only JPEG, PNG, GIF, WebP and AVIF up to 20 MB (`spoko_content_mcp_media_upload_max_bytes` changes the limit) are accepted, checked by name and content; SVG is refused. Files wait in a protected folder inside the uploads directory until `upload-media` or expiry; on nginx, deny that folder (`spoko-content-mcp-tmp`) in the server configuration. Both tools need `upload_files`.

= HTML filtering =

An agent decides what to write after reading content that other people wrote, and that content can contain instructions meant for it. So the markup an agent sends is filtered the way WordPress filters authors without the `unfiltered_html` capability (scripts, event handlers and unknown tags are removed), also when the agent signs in as an Administrator or Editor. The plugin filters only what the agent sends: for users with `unfiltered_html` the rest of the post, its title and excerpt stay as they are; for users without it WordPress filters every save of the whole post, as it always does. The tool reports `content_filtered_on_save: true` when the filter changed the markup (removed something, or normalized it, for example attribute order or `<img/>`), in a dry run too. An agent that re-sends a block containing such HTML, for example to fix a typo next to a script, loses that HTML unless the site opts in. Of core blocks, this affects `data:` URLs, as it does for Authors in the editor.

For users with `unfiltered_html` the filter also keeps what cannot run a script in the page: iframes from `https://` embed addresses of YouTube, Vimeo, Google Maps, Google Drive and Docs, Spotify, SoundCloud and OpenStreetMap (change the list with the `spoko_content_mcp_embed_hosts` filter); PDFs from the media library in an iframe or in the File block's preview; and inline SVG drawings without scripts, links or animation. Any other iframe or object loses its address. The `spoko_content_mcp_allowed_html` filter (`$tags`, `$post`) changes the whole tag list.

A site that needs raw HTML from the agent can opt in, which only matters for users who have `unfiltered_html`:

`define( 'SPOKO_CONTENT_MCP_ALLOW_UNFILTERED_HTML', true );`

or with the `spoko_content_mcp_allow_unfiltered_html` filter (`$allow`, `$post`).

= Headless sites =

If your frontend serves the uploads under its own address, `link-images` can link there instead of to WordPress. Set the address under Settings > Spoko Content Editor > Connection > Headless site, or in `wp-config.php`:

`define( 'SPOKO_CONTENT_MCP_MEDIA_BASE', 'https://example.com/images' );`

or with the `spoko_content_mcp_media_base` filter. Older media hosts to rewrite as well can be added with the `spoko_content_mcp_media_aliases` filter.

More about the plugin, with examples: [spoko.space/wordpress-content-editor-mcp](https://spoko.space/wordpress-content-editor-mcp/). Development happens on [GitHub](https://github.com/spokospace/wordpress-content-mcp). Made by [spoko.space](https://spoko.space).

== Installation ==

1. Install and activate the [MCP Adapter](https://wordpress.org/plugins/mcp-adapter/) plugin.
2. Install and activate Spoko Content Editor for MCP.
3. Create a WordPress user for the agent and an application password for it (Users > Profile > Application Passwords).
4. Point your MCP client at `https://your-site/wp-json/spoko/content`, for example with `@automattic/mcp-wordpress-remote`, using that user and application password. Settings > Spoko Content Editor shows the configuration with your site's address filled in.

== Frequently Asked Questions ==

= Which MCP clients work with it? =

Any client that can reach a WordPress MCP Adapter server, for example Claude (desktop and Claude Code) or Cursor through `@automattic/mcp-wordpress-remote`.

= Can the agent change posts it should not? =

No more than the WordPress user it signs in as. Give that user the smallest role that works, for example Author for its own posts or Editor for everyone's, and never an administrator account. Its HTML is filtered either way (see HTML filtering).

= Can the agent publish? =

Not by default. `create-draft` makes drafts only, and `request-publish` only asks: a person approves on the review page, which publishes under that person's account. Only a site that turns on `direct` mode gives the agent `publish-post`, and then its user also needs `publish_posts`.

= Can edits to published posts wait for approval? =

Yes, when the site turns it on (see Edits to published posts). Then the plugin's tools hold every edit to a published post until a person approves it. An agent account with `edit_published_posts` (Author, Editor) could still change published posts through the core REST API, so use a Contributor account for an agent that should only propose.

= How do I undo a change? =

Every save creates a normal revision, as long as revisions are enabled for the post type. Restore it from the block editor (Revisions), or note the `revision_id` the tool returns.

= Does it check the content of blocks? =

It checks the block structure: a save that would break the block tree is refused. It does not check the markup inside a block against what the block itself would save, so markup an agent writes by hand can still make the editor say "This block contains unexpected or invalid content".

= Does it work when the MCP Adapter is installed with Composer? =

The plugin needs the MCP Adapter installed as a plugin in `wp-content/plugins/mcp-adapter`; WordPress checks the `Requires Plugins` header against that directory. It was tested with MCP Adapter 0.7.2. If a later version changes the API, the `/wp-json/spoko/content` server is not registered and the reason is written to the PHP error log.

= How does it compare to Block MCP? =

This plugin keeps to a small tool set on the official Abilities API and MCP Adapter, with no server of its own. Edits to post content need the content hash of the latest read, and every write takes a dry run. For more, such as batches of edits, persistent block IDs or SEO plugin fields, see GravityKit's [Block MCP](https://github.com/GravityKit/block-mcp).

= Does it work with the classic editor? =

The tools work on block content. Classic (freeform) content is reported as such and left alone. A post that has some can still be edited around it, and each chunk can be replaced with blocks one at a time.

== Screenshots ==

1. An MCP client calls `get-outline`: the post's blocks as paths with names and text previews, plus the `content_hash` every edit of post content needs.
2. `replace-block` with `dry_run: true` changes one paragraph by its path, checks the result and saves nothing. Tools that can remove content are marked destructive.
3. Every save is a normal revision. Here wp-admin compares the agent's edit with the version before it, so a person can review it and restore the old text.
4. `create-draft` turns an article (for example a Markdown file the agent converted to blocks) into a new post with existing categories and tags. The status is always `draft`.
5. The new draft waits in wp-admin, written by the agent's own Editor account, until a person publishes it.
6. Settings > Spoko Content Editor: the status tiles (adapter and endpoint, publishing mode, published posts, accounts, tools), the tabs Settings, Tools, Accounts and Connection, and the top of the Permissions card with the create-draft and create-term switches.
7. The Tools tab: every tool an agent gets in six groups, with how many are on, whether each reads, writes or can replace or delete content, and the setting that turns on a tool that is off.

== Changelog ==

= 2.11.0 =
* New tool `update-live-fields`: an agent proposes a title, excerpt and SEO fields for a published post, and a person approves them together with the content edit. Only while edits to published posts are held.
* New: an `seo` object (Rank Math title, description and focus keyword) in `get-outline`, `create-draft` and `update-draft`. Another SEO plugin can be mapped with the filter `spoko_content_mcp_seo_meta`.
* Fixed: an edit by an account without `unfiltered_html` emptied PDF previews from another host and removed iframes elsewhere in the post. Embeds the post already has are now kept; new addresses are filtered as before.
* Changed: a dry run on a held post reports `content_filtered_on_save` for the whole post. Restart the MCP client to see the new tool.

= 2.10.0 =
* New: while an agent's request waits for your decision, the toolbar in wp-admin shows Agent requests with the count. It opens Posts > Agent requests, and its submenu opens each request: posts to publish and edits to published posts, the first ten by title. Only people who can decide on a request see it, and with nothing waiting there is no item.
* Nothing stored and nothing an agent may do changed, so MCP clients need no restart.

= 2.9.2 =
* Changed: the warning about an administrator account with an application password names the account first, by its display name with the user name labelled as one. It used to print the user name right after "application password:", where a random-looking user name read like the password itself. The Accounts tab names accounts the same way.
* Changed: the public media address moved from the Settings tab to the Connection tab, under Headless site, in a form with its own Save. Saving either tab leaves the other tab's settings as they are. The option, the `SPOKO_CONTENT_MCP_MEDIA_BASE` constant and the filters are unchanged.
* Nothing stored and nothing an agent may do changed, so MCP clients need no restart.

= 2.9.1 =
* Fixed: on a site that filters `rest_url()` down to a path (`/wp-json/...`), `prepare-media-upload` returned an `upload_url` without scheme and host, so the agent could not send the file to it. The URL is now always a full address.
* Fixed: on such a site the endpoint on Settings > Spoko Content Editor, and in the configuration copied from the Connection tab, was a path as well. It is now a full address.
* Nothing stored and nothing an agent may do changed, so MCP clients need no restart.

= 2.9.0 =
* Changed: Settings > Spoko Content Editor opens with its warnings and its status. A warning notice appears under the title for each of these while it is true, and cannot be dismissed: the MCP Adapter is not active, publishing is in Direct mode, an administrator account has an application password (named and linked to its profile). Five status tiles show what is in effect now: the adapter and this site's endpoint, the publishing mode, whether edits to published posts wait for approval, the accounts with an application password, and how many tools are on. A value that wp-config.php fixes or code on the site changes is shown as it really is, with the constant or the filter named.
* Changed: the settings screen has four tabs under its status (Settings, Tools, Accounts, Connection; each tab is a page load of the same screen). The switches stand together under Permissions and Media in one form, with Save right after the last field. The help texts are shorter, and the risk of Direct mode and the limit of holding edits are notices next to their fields.
* Changed: the Tools tab lists all 24 tools in six groups (Posts and pages, Blocks, Media, Categories and tags, Links, Publishing and approval), each with how many are on. A tool that is not available now is shown as Off with the setting that turns it on, where it used to be missing from the list.
* New: Copy the configuration on the Connection tab puts the MCP client configuration on the clipboard. Without JavaScript the configuration is selected by hand, as before.
* Changed: Posts > Agent requests shows its two kinds of request as two cards with their own empty states. Its texts and the status on the settings screen no longer say more than is true: for a kind that is switched off they speak about the setting instead of saying that no request can arrive, name the filter when code on the site decides per post, and say that edits held before the switch was turned off still wait for a decision.
* Changed: both screens have the plugin's own look. Its style rules are printed inline on these two screens only, so no other admin page changes.
* Fixed: on a site with more than 100 accounts that have an application password, the warning about an administrator account no longer misses one that stands after the first 100, and the totals say that they are a lower bound. On a multisite network, a super administrator with an application password is warned about and listed as well, with or without a role on the site.
* Nothing stored and nothing an agent may do changed, so MCP clients need no restart.

= 2.8.0 =
* Changed: Posts > Agent requests names Spoko Content Editor for MCP under its title and links to the plugin settings for people who can open them. For posts waiting to be published and for edits to published posts it says whether each kind is on, how a request arrives and what you can do with it, and shows its own "nothing waiting" line. When both are off it says that no request can arrive with the current settings. Nothing stored and nothing an agent may do changed.
* Fixed: the tool table on Settings → Spoko Content Editor also listed tools of another plugin that uses the same ability category. It now lists exactly the tools this plugin's MCP server offers. What agents get did not change.
* Changed: `create-draft` and `update-draft` no longer pick the first term when a category or tag name fits more than one (for example the same category name under two parents). The call is refused with the error `ambiguous_term`, nothing is saved, and the answer lists the candidates (ID, slug, parent, path) so the agent can send the ID or the slug of the one it means. An entry that is exactly a term's slug always means that term, even when other terms have it as their name; IDs and names that fit one term work as before; a term and its Polylang translations count as one.
* New tool `update-draft`: an agent changes the title, slug, excerpt, categories, tags or featured image of a draft after `create-draft`. Drafts only (pending and published posts are refused), only the fields sent change, categories and tags are the complete new list of existing terms (nothing is created), and the answer has the previous and the new value of each field. It needs `edit_post` on the post and the right to assign terms. The content hash guards the content only.
* Changed: the minimum PHP version is now 8.1 (was 7.4; PHP 7.4 has been out of support since November 2022). WordPress.org does not offer this update to sites on older PHP. The GitHub build checks the requirement of the installed version, so a site on older PHP that runs 2.7.x is still offered it; after installing it, later releases are held back until the site runs PHP 8.1.
* New tool `create-term`: an agent creates a category or tag when `create-draft` refuses one as unknown. It needs the taxonomy's `edit_terms` capability (an Editor), returns the existing term instead of a duplicate, and supports `parent`, `description`, `dry_run` and Polylang `lang` / `translation_of`. On by default; turn it off in Settings > Spoko Content Editor, with `SPOKO_CONTENT_MCP_CREATE_TERMS` or the `spoko_content_mcp_create_terms` filter. The `spoko_content_mcp_term_taxonomies` filter adds other taxonomies. The same name in a second Polylang language gets the slug `<slug>-<lang>`, and the term name is returned as sent (`Fish & Chips`). A slug WordPress had to change comes back as a `slug_changed` warning. `create-draft` with `lang` finds a term of that language by name or slug even when it has no translation pair.
* New, off by default: media upload. `prepare-media-upload` returns a one-time PUT URL (10 minutes, single use, token stored hashed) and `upload-media` turns the file sent there into a media-library attachment, so an agent can add a photo without it passing through the model. Images only (JPEG, PNG, GIF, WebP, AVIF; no SVG), 20 MB by default. Turn it on with Settings > Spoko Content Editor, `SPOKO_CONTENT_MCP_MEDIA_UPLOAD` or the `spoko_content_mcp_media_upload` filter.

= 2.7.2 =
* GitHub build only: the "View details" popup on the Plugins screen shows the plugin's WordPress.org page (banner, description, FAQ, screenshots, ratings) with the GitHub release's version and package. The WordPress.org build has no self-updater and does not change.

= 2.7.1 =
* Fixed: `check-links` no longer reports a `#fragment` link to a heading without an `id` as broken when the site adds the `id` on render (table-of-contents plugins, REST filters). A fragment matches the heading's text as a slug, also under its parent heading and numbered for repeats. The new `spoko_content_mcp_link_anchors` filter adds other IDs the site renders.

= 2.7.0 =
* New: publishing with a person's approval. `request-publish` puts a prepared post into Pending Review and gives the agent a review link; a person approves on Posts > Agent requests, which publishes or schedules the post under their own account. Publish modes `off`, `approval` (default) and `direct` on the settings screen or with `SPOKO_CONTENT_MCP_PUBLISH`.
* New (opt-in): `publish-post` in `direct` mode publishes, schedules, reschedules or unschedules without a person; it needs the agent's own `publish_posts`.
* New: scheduling with dates (site time zone or an offset) or a publishing queue (`spoko_content_mcp_schedule_slots`).
* New tool `check-links`: the links and images of one post, internal ones in the database and on disk, external ones over HTTP (404/410 broken, 301 with the new address; private addresses are never requested; results cached for a day; `spoko_content_mcp_check_external` turns the HTTP part off). `create-draft`, `request-publish`, the review page and `publish-post` run the same check.
* New (opt-in): agent edits to published, private and scheduled posts can wait for approval on the same page and are applied with a revision. New tool `discard-held-edit`, a `held` field on reads, `version: "live"` on `get-outline`, `get-blocks` and `validate-post`; Contributors may propose edits.
* Custom post types: the tools work on every post type the block editor can open; the `spoko_content_mcp_post_types` filter narrows or extends the list.
* `find-posts` filters by `status` and by Polylang language (`lang`) and returns `date`, `review` and `translations`; `search` is optional. `create-draft` takes Polylang `translation_of`.
* A change in the MCP Adapter API no longer causes a fatal error: the server is not registered and the reason goes to the PHP error log.
* Fixed: a PCRE error could make `link-images` link an already linked image, drop an image's CSS classes or blank a block preview.

= 2.6.1 =
* Posts that already have broken block structure (HTML left over from the classic editor, an unclosed block) can be edited. Only an edit that adds a problem is refused; the problems already there come back as `existing_problems`, so they can be fixed one at a time.
* `get-outline` with `from_path: "0"` lists the children of the first block instead of the whole post.

= 2.6.0 =
* New tool `find-media-usage`: for up to 100 attachments, lists every place that uses them: the content of posts of any type and status (drafts, private and trashed posts included, revisions left out), featured images, post meta, widgets, theme mods and the site icon. Files count by their path in the media library (every size and the original upload, on any host), attachments by the `wp-image` class and the block ID.
* New tool `delete-media` (destructive): permanently deletes attachments and their files after the same check; anything still used is skipped with the places that use it. It takes `dry_run` and an optional `only_path_prefix` such as `2026/10/`.

= 2.5.0 =
* New settings screen, Settings > Spoko Content Editor: turn create-draft on or off and set the public media address without editing `wp-config.php` (a constant still wins and locks the field), copy the MCP client configuration with this site's endpoint, see the tools an agent gets, and see which accounts with an application password can do more through the REST API than the tools need.

= 2.4.0 =
* New tool `set-featured-image`: set, change or remove the featured image of an existing post or page, with an image from the media library. It returns the previous image, so the change can be undone.
* `find-posts` shows each post's featured image ID (`featured_media`, 0 when none).

= 2.3.0 =
* New tool `replace-media`: points the image blocks of a post (galleries and columns included) from one attachment to another in one save, for example from duplicates an import plugin made back to the originals. Each `src` and `href` gets the file of the new attachment with the same dimensions; the block ID and its `wp-image` class change where they were the old attachment. It reports how many references to the old files are left.

= 2.2.2 =
* GitHub build only: the "View details" popup on the Plugins screen shows the release notes as formatted text instead of raw Markdown. The WordPress.org build has no self-updater and does not change.

= 2.2.1 =
* Refused calls reach the client with their error code and data as a JSON object (`code`, `message`, `data`) instead of the message alone, so `draft_exists` carries the existing draft's `post_id`.
* `find-posts` gives a never-edited draft its real `modified` date instead of `0000-00-00 00:00:00`.

= 2.2.0 =
* New tool `create-draft`: an agent creates a new post or page as a draft, for example from a Markdown file, with title, slug, excerpt, existing categories and tags, featured image and Polylang language. It never publishes and needs no `publish_posts`. Turn it off with `SPOKO_CONTENT_MCP_CREATE_DRAFTS` or the `spoko_content_mcp_create_drafts` filter.

= 2.1.1 =
* Inline SVG keeps its camelCase attribute names (`viewBox`, `preserveAspectRatio`, `gradientUnits` and the like) on WordPress 7.x, so an unchanged drawing is saved byte for byte and is not reported as filtered.

= 2.1.0 =
* Security: markup an agent sends is filtered like content from users without `unfiltered_html`, also for Administrators and Editors (who keep iframes from known embed hosts, PDFs from the site and inline SVG drawings); the rest of the post is left as it is. Opt out with `SPOKO_CONTENT_MCP_ALLOW_UNFILTERED_HTML` or the `spoko_content_mcp_allow_unfiltered_html` filter.
* Writes to one post run one at a time, so two writes that start from the same content hash can no longer both save. A write that waits too long returns `post_busy`; one that ran so long that its lock was taken over returns `lock_lost` instead of saving.
* Move blocks: no longer misplaced when the post already contains the attribute the tool used to mark its target.
* `replace-block` and `unwrap-block` are marked destructive.
* Find media: lists only files the user may read, as the REST API does.
* Link images: only http and https targets are linked.
* Tool input limits: `markup` up to 1,000,000 characters, `move-blocks` `count` up to 100.
* Updates from GitHub (GitHub build only): packages are accepted only from this plugin's own GitHub releases.

= 2.0.3 =
* Link images: an image whose attachment ID is missing or points at a deleted attachment (for example lost when a translation plugin switched the post's language) gets the ID back when its file is in the media library. With Polylang's media translation the attachment in the post's language is used; the filter `spoko_content_mcp_image_attachment` can pick another.
* Link images: images not in the media library are linked to their own file when it lies under the uploads.
* Find media: also matches file names, as the media library does.

= 2.0.2 =
* Renamed to Spoko Content Editor for MCP. The slug, the endpoint and the abilities are unchanged.

= 2.0.1 =
* One endpoint: `/wp-json/spoko/content`.

= 2.0.0 =
* First public release.

== Upgrade Notice ==

= 2.11.0 =
Agents can propose the title, excerpt and Rank Math fields of a published post, held for your approval. Edits no longer empty PDF previews already in a post. Restart the MCP client to see the new tool.

= 2.10.0 =
The wp-admin toolbar shows how many agent requests wait for your decision, with a link to each. Nothing stored changed.

= 2.9.2 =
The administrator warning names the account before the words "application password", and the public media address moved to the Connection tab. Nothing stored changed.

= 2.9.1 =
Fixes the upload URL of prepare-media-upload and the endpoint on the settings screen on sites where rest_url() returns a path without scheme and host.

= 2.9.0 =
The settings screen and Posts > Agent requests are redesigned: warnings and status at the top, four tabs, tools in groups with the ones that are off shown. Nothing stored and nothing an agent may do changed.

= 2.8.0 =
New: update-draft, create-term and opt-in media upload. An ambiguous category or tag name is refused (ambiguous_term). Requires PHP 8.1. Restart the MCP client to see the new tools.

= 2.7.2 =
The "View details" popup of the GitHub build shows the full plugin page. No change for the WordPress.org build.

= 2.7.1 =
Fixed: check-links no longer reports links to headings whose id the site adds on render (table of contents) as broken.

= 2.7.0 =
New: request-publish with approval in wp-admin, check-links, scheduling, custom post types, and an opt-in hold for edits to published posts. Nothing goes live without a person unless you turn on direct mode. Restart the MCP client to see the new tools.

= 2.6.1 =
Posts with HTML left over from the classic editor can now be edited around it. get-outline from_path "0" works.

= 2.6.0 =
New tools find-media-usage and delete-media: see where attachments are used, then delete the unused ones. Restart the MCP client to see them.

= 2.5.0 =
New settings screen (Settings > Spoko Content Editor): turn create-draft on or off, set the media address, copy the MCP client configuration and check the agent accounts.

= 2.4.0 =
New tool set-featured-image: agents can set or change the featured image of existing posts. Restart the MCP client to see it.

= 2.3.0 =
New tool replace-media: point a post's images from duplicate attachments back to the originals in one save. Restart the MCP client to see it.

= 2.2.2 =
The "View details" popup of the GitHub build shows readable release notes.

= 2.2.1 =
Agents now get error codes and data (e.g. draft_exists with the existing post_id) instead of the message alone.

= 2.2.0 =
New tool create-draft: agents can create posts and pages as drafts (never published). Turn it off with SPOKO_CONTENT_MCP_CREATE_DRAFTS.

= 2.1.1 =
Inline SVG written by an agent keeps viewBox and other camelCase attribute names on WordPress 7.x.

= 2.1.0 =
Agent markup is now HTML-filtered for every user; existing content is untouched. Administrators and Editors keep known embeds, site PDFs and inline SVG. For unfiltered HTML, set SPOKO_CONTENT_MCP_ALLOW_UNFILTERED_HTML.
