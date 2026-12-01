# Backward compatibility

Sites run this plugin with auto-updates on, and MCP clients cache the tool list. These surfaces
are contracts; review skills check changes against them.

| Surface | What it is | Breaking change | Required path |
|---|---|---|---|
| MCP endpoint | `/wp-json/spoko/content` (server id `spoko-content`, namespace `spoko`, route `content`) | Moving or renaming it | Keep the old route registered for at least one minor release; changelog note; major version when removed. |
| Tool names | The twelve abilities `spoko-content/<name>` (`create-draft` only while a site has not turned it off) (clients see `spoko-content-<name>`) and the category `spoko-content` | Renaming or removing a tool | Add the new tool first, keep the old one as an alias for at least one minor release, then remove it in a major release with a changelog note. |
| Tool input | Field names, types, `required` lists and allowed values in each `input_schema` | Renaming or removing a field, making an optional field required, narrowing allowed values or limits that existing callers rely on | New fields are optional with the old behavior as default. Tightening a limit for safety is allowed in a minor release when the changelog says so. |
| Tool output | Response fields (`content_hash`, `saved`, `dry_run`, `revision_id`, `content_filtered_on_save`, `blocks`, `posts`, `media`, `linked`, `skipped`, `problems`; for `create-draft` also `post_id`, `status`, `edit_link`, `preview_link`, `warnings` and their codes; error codes such as `stale_hash`, `bad_path`, `post_busy`, `lock_lost`, `lock_failed`, `draft_exists`, `unknown_term`, `bad_media`, `unknown_language`, `no_title`, `cannot_assign_terms`, `bad_slug`) | Removing or renaming a field or error code, changing a field's meaning or type | Add fields freely; keep existing ones. A removed field or code needs a major release and a changelog note. |
| `content_hash` | `md5` of `post_content`, compared with `expected_hash` | Changing the algorithm or what it covers | Accept both forms for one minor release, or make it a major release; changelog note. |
| Path format | Dotted indexes into the raw parsed block tree, blank separators included | Changing how paths are counted | Major release only. |
| Filters and constants | `spoko_content_mcp_image_attachment`, `spoko_content_mcp_media_aliases`, `spoko_content_mcp_media_base`, `spoko_content_mcp_allow_unfiltered_html`, `spoko_content_mcp_create_drafts`, `SPOKO_CONTENT_MCP_MEDIA_BASE`, `SPOKO_CONTENT_MCP_ALLOW_UNFILTERED_HTML`, `SPOKO_CONTENT_MCP_CREATE_DRAFTS` | Renaming, removing, or changing arguments or their order | Keep the old hook working (call it too) for at least one minor release; document the replacement. New hooks and constants are additive. |
| Write lock rows | Options `_spoko_content_mcp_lock_<post ID>` and, for `create-draft` with a `source_key`, `_spoko_content_mcp_lock_src_<md5 of post type:key>` (value `<unix time>:<uuid>`, autoload off), present only while a write runs | Renaming the prefix or changing the value format | Old and new versions can run side by side during an update: accept both formats for one minor release, or change it only in a major release. |
| Post meta | `_spoko_content_mcp_created` (Unix time) and `_spoko_content_mcp_source_key` on drafts made by `create-draft`; a repeated `source_key` is found through the latter | Renaming them or changing what they hold | Read the old key too for at least one minor release, or change it only in a major release. |
| Plugin identity | Slug `spoko-content-mcp`, main file `spoko-content-mcp/spoko-content-mcp.php`, text domain `spoko-content-mcp` | Any change (WordPress would treat it as a different plugin and stop updating it) | Not changed. |
| Update channel | GitHub releases of `spokospace/wordpress-content-mcp` with tag `v<version>` and asset `spoko-content-mcp.zip`; transient `spoko_content_mcp_release` | Changing the repository, tag format or asset name | Old installs only know the current rules: keep publishing releases they can read until a release that understands the new rules has been out long enough. |
| Requirements | WordPress 6.9+, PHP 7.4+, MCP Adapter | Raising a minimum | Minor release at least, `Requires at least` / `Requires PHP` headers and both readmes updated, changelog note. |

Security fixes may change behavior that callers relied on (for example, filtering HTML that used
to be saved as is). Ship them in a minor release with a changelog entry that says what changed and
how to restore the old behavior when that is safe.
