# Fields of published posts, SEO fields, and embeds an edit must not lose

Refs #99. Status: implemented with this document.

## Problem

1. An agent whose account has no `unfiltered_html` edits one paragraph of a post, and WordPress filters the **whole**
   post on save. Core keeps `<object data="…pdf">` only for the uploads host, so a PDF preview that points at another
   host (an old CDN) comes out as `<object></object>`, and every `<iframe>` disappears. Blocks nobody touched are lost.
2. No tool changes the title, excerpt or SEO fields of a published post. `update-draft` refuses it, by design.
3. No tool reads or writes Rank Math fields at all (#99).

## Decisions

| # | Decision | Why |
|---|---|---|
| D1 | While a write runs, kses also accepts an `<object data>` or `<iframe src>` whose http(s) address is **exactly** one the post already has. | The agent can keep what a trusted person put there, and cannot add a new address. Type, scheme and attributes are still checked; `srcdoc` and event handlers never pass. |
| D2 | The same applies when a person approves a held edit. | Their account may lack `unfiltered_html` too (multisite). |
| D3 | A dry run on a held post filters the whole result, as the save does. | Before, only the save said `content_filtered_on_save`. |
| D4 | New tool `update-live-fields` (title, excerpt, `seo`), registered only while edits to live posts are held; on a post that is not held it answers `not_held`. | `update-draft` stays "drafts only". No setting lets an agent change a live title without a person. |
| D5 | Its changes join the post's one held edit: one review, one approval, one save, one revision. | Content and title usually change together. |
| D6 | No slug. | It breaks the address and needs a redirect. |
| D7 | `seo` is `title`, `description`, `focus_keyword`. `robots`, canonical and social fields are left out. | A wrong robots or canonical value removes a page from search results. They can be added later as further keys. |
| D8 | Rank Math is detected by `RANK_MATH_VERSION`; other plugins map meta keys with `spoko_content_mcp_seo_meta`. | One seam, no second adapter until one is needed. |
| D9 | Values are cleaned with `wp_strip_all_tags()`. | `sanitize_text_field()` removes `%ca` from `%category%`. |

## Held record

Two more keys, flat lists named `title`, `excerpt`, `seo.title`, `seo.description`, `seo.focus_keyword`: `fields` (what
is proposed) and `base_fields` (what was published when the field was first proposed). Sending the published value
again removes the field from both. `live_changed` and the fingerprint cover the fields the edit changes. A record
written by an older version has neither key and reads as two empty lists.

Approving writes the SEO meta first and then saves the post, so whatever runs on that save (cache purges, webhooks)
reads the new values; when the save fails the old meta is put back and the edit stays held.

When the SEO plugin is turned off between the proposal and the approval, approving is refused (`seo_inactive`), the
review page says why, and the edit stays held: no part of an approved edit is dropped in silence.

## Not in this change

Terms and slug of published posts, Rank Math `robots`/canonical/social fields, Yoast, SEO fields in the preview.
