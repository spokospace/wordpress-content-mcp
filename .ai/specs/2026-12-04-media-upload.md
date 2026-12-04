# Media upload for agents

Issue: #68 · Status: implemented in one PR (`Closes #68`) · Plugin version at writing: 2.7.2

## TLDR

An agent cannot put a new photo into the media library: it can find, replace and delete media only. Two
abilities close the gap without sending the image through the model:

1. `prepare-media-upload` (`filename`, optional `size`) returns a one-time `upload_url` (HTTP PUT), an
   `upload_key`, the expiry and the byte limit.
2. The agent sends the bytes from its own machine (`curl -sS -T file "<upload_url>"`).
3. `upload-media` (`upload_key`, `title`, `alt`, `caption`, `description`, `post_id`, `dry_run`) turns the stored
   file into an attachment and returns a `find-media` item plus `path`.

Off by default behind the setting `media_upload` (constant `SPOKO_CONTENT_MCP_MEDIA_UPLOAD`, filter
`spoko_content_mcp_media_upload`, settings screen field). The abilities and the route exist only while it is on.

## Decisions

- **Own REST route** `spoko-media/v1/upload/<token>`, not the MCP route: the MCP adapter speaks JSON-RPC, this takes
  a raw body. The route's `permission_callback` is the token check; the caller is not a logged-in user.
- **Token** 40 random alphanumeric characters. Never stored: tickets are files named by its SHA-256 in
  `wp-content/uploads/spoko-content-mcp-tmp/` (`<hash>.json`: user, file name, byte cap, expiry, state;
  `<hash>.part`: the bytes). The same token is the `upload_key`; `upload-media` also requires the ticket's user to be
  the caller, and another user's key looks like an unknown one.
- **Single use** is enforced by the file system: the `.part` file is created with mode `x`, so two PUTs racing
  cannot both write. A refused PUT (too large, empty, not an image) deletes the ticket; a new `prepare` is needed.
- **TTL** 10 minutes. Expired tickets are deleted when touched, by every `prepare` call and by a single cron event
  (`spoko_content_mcp_upload_prune`) scheduled at expiry plus a minute.
- **Size** default 20 MB, filter `spoko_content_mcp_media_upload_max_bytes`; a `size` in `prepare` becomes that
  ticket's cap. `Content-Length` above the cap is refused before reading; the stream is copied with a hard cap.
- **Types** JPEG, PNG, GIF, WebP, AVIF. No SVG (a document that can carry script). Checked by file name
  extension, `wp_check_filetype_and_ext()` with this list and `getimagesize()` (type must agree), at the PUT and
  again in `upload-media`.
- **File names** control characters removed, base name only (also for backslash paths), `sanitize_file_name()`,
  leading dots dropped; the extension must be allowed.
- **Permissions** `upload_files` for both tools; `edit_post` on `post_id`. Annotations: write, not destructive.
- **Folder protection** `.htaccess` (`Require all denied`, legacy `Deny from all`), `web.config`, `index.php`.
  nginx needs a server rule (documented). The file names are unguessable hashes and carry no extension.
- **Result** `find-media` item (`Spoko_Content_MCP::media_item()`, extracted from `find-media`, whose output is
  unchanged) plus `path` (`_wp_attached_file`), ready for `link-images`, `replace-media`, `set-featured-image`.

## Errors (stable codes)

`upload_off`, `bad_file_type`, `upload_too_large`, `upload_empty`, `upload_not_found`, `upload_expired`,
`upload_used`, `not_uploaded`, `cannot_edit`, `upload_dir`, `upload_failed`. The PUT answers with HTTP 404, 410,
409, 413, 415 or 400.

## Not covered by the unit script

`tests/media-upload.php` stubs WordPress. A real-site test must check: the setting turns the tools on and the MCP
client lists them after a restart; a real `curl -T` PUT to the `upload_url` through the web server and any proxy
(body size limits, `Content-Length`, no auth header needed); `wp_handle_sideload()` moves the file, thumbnails are
generated, the attachment has title, alt, caption and parent; the URL works as `https://<site>/images/YYYY/MM/file`
on polo.blue; the `spoko-content-mcp-tmp` folder is not reachable over HTTP (apache and nginx) and is empty after
use; a second PUT to the same URL fails; an expired URL fails; an SVG and a PHP file renamed `.jpg` are refused.
