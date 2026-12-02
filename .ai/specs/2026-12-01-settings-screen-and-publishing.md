# Settings screen, and shipping the publishing tools

Issue: #27 (publishing, phase 1b), #39 (settings) · Status: accepted (S1–S6 as recommended, owner, 2026-12-02) ·
Plugin version at writing: 2.2.2 · Builds on: `.ai/specs/2026-12-01-create-draft-from-markdown.md`

## 📝 TLDR

Two things, one release (2.3.0):

1. **Ship phase 1b of the create-draft spec as designed and accepted (Q8–Q13).** Nothing in it is
   redesigned here. The three publish modes (`off`, `approval` by default, `direct` opt-in), `request-publish`
   with the review page in wp-admin, `publish-post` for `direct` mode, the shared scheduling input, and
   `find-posts` with a `status` filter and a `review` field. 2.2.0 shipped phase 1 only. The owner asked
   again on 2026-12-01 for the agent to be able to publish ("zróbmy to jako narzędzie").
2. **Add a settings screen**: Settings → Spoko Content Editor. Today every switch is a `wp-config.php`
   constant or a filter, which a site owner without file access cannot change. The screen sets the same
   switches. A constant still wins and locks the field. The screen also shows how to connect an MCP client and
   warns about an agent account with more access than it needs.

## 📝 Problem

- The plugin cannot publish, and the accepted design for publishing has not been built.
- Turning `create-draft` off, choosing a publish mode or setting the public media address needs a
  constant in `wp-config.php` or code. A site on managed hosting, or an owner who does not edit files, has
  no way to do it.
- Connecting a client means reading the README for the endpoint URL and the JSON. Nothing in wp-admin says
  which URL this site has or whether the agent's account is safe to use. The usual mistake, an
  Administrator account for the agent, gives the agent the whole REST API with that role (the application
  password is not limited to MCP).

## 📝 Proposed solution

### Settings resolution (one rule for every switch)

`constant` > `saved option` > `default`, then the existing filter runs last on the result, as today.

```text
create-draft      SPOKO_CONTENT_MCP_CREATE_DRAFTS        option create_drafts      default true
publish mode      SPOKO_CONTENT_MCP_PUBLISH              option publish_mode       default 'approval'
media base        SPOKO_CONTENT_MCP_MEDIA_BASE           option media_base         default ''
unfiltered HTML   SPOKO_CONTENT_MCP_ALLOW_UNFILTERED_HTML  not on the screen (S3)  default false
```

All options live in one autoloaded option `spoko_content_mcp_settings` (an array), registered with
`register_setting()` and a `sanitize_callback` that whitelists keys and values: `publish_mode` only `off`,
`approval` or `direct`; `media_base` through `esc_url_raw()` with http(s) only and no trailing slash. Nothing
else is stored. Existing sites keep their behaviour: no option saved means the defaults, which are today's
behaviour except that `approval` mode now adds `request-publish` (decided in Q12).

When a constant is defined, its field is shown disabled with "Set in wp-config.php" and its value. A filter
cannot be shown that way (it can depend on the post), so the screen says "A filter may change this per
post" under the publish mode and create-draft fields when `has_filter()` is true.

### The screen

`options-general.php?page=spoko-content-mcp`, capability `manage_options`, plain server-rendered
Settings API form, no JavaScript build. A "Settings" link on the plugin's row in the Plugins list.

Sections:

1. **Connect an MCP client** (read only). The endpoint URL for this site (`rest_url( 'spoko/content' )`),
   a ready JSON block for `@automattic/mcp-wordpress-remote` with this URL filled in and placeholders for
   user and password, a link to Users → Profile → Application Passwords, and the note that clients read the
   tool list at start, so restart the client after changing a setting that adds or removes a tool.
   Whether the MCP Adapter is active, and its version when it reports one; when it is missing, a notice
   with what to install.
2. **Tools.** The list of tools as they are registered now, with "writes" / "read only" and
   "destructive", so the owner sees what an agent gets. Switches: create-draft on/off; publish mode
   (`off`, `approval`, `direct`) with one line on each and, for `direct`, a warning that the agent then
   publishes without a person's click, and that its account needs `publish_posts`.
3. **Agent accounts** (read only, S4). Users who have at least one application password, with their role,
   and a warning next to any that has `manage_options`, `unfiltered_html`, `delete_others_posts` or (when the
   mode is not `direct`) `publish_posts`: "This account can do more through the REST API than the plugin's
   tools need. Give it the smallest role that works." The README's role advice, in place.
4. **Media.** The public media address (`media_base`) for headless sites, with the current uploads URL as
   the hint.

The review queue (phase 1b's review page) gets its own submenu under Posts ("Agent requests", count
bubble for open requests), not a tab here, because the people who approve are editors, who often lack
`manage_options`.

### Publishing (phase 1b, unchanged)

As in the create-draft spec, sections "Review, approval and publishing", "Direct publishing" and
"Scheduling", and phase 1b's test list. One addition from the settings: `publish_mode` comes from
the resolution above instead of the constant alone, and the filter `spoko_content_mcp_publish_mode`
keeps its two calls (registration with `$post = null`, then per post).

The `check-links` part of phase 1c that the review page uses (internal checks) ships with it; external HTTP
checks and the `check-links` tool stay a separate PR (S6).

### What changes for the docs and the spoko.space case study

README and readme.txt get a "Settings" section and the publishing sections; `BACKWARD_COMPATIBILITY.md`
adds the option `spoko_content_mcp_settings`, the constant `SPOKO_CONTENT_MCP_PUBLISH`, the filters
`spoko_content_mcp_publish_mode`, `spoko_content_mcp_review_ttl`, `spoko_content_mcp_schedule_slots`, the
tools `request-publish` and `publish-post`, post meta `_spoko_content_mcp_publish_request`, the new error
codes. The case study on spoko.space says today "no admin screen" and "no tool that publishes"; after the
release both change to "publishing only after a person's approval by default, direct publishing only when the
site turns it on", as the create-draft spec already foresaw.

## ✅ Decisions (owner, 2026-12-02)

The owner accepted every recommendation below: S1 the screen can switch on `direct`, with the warning; S2
`approval` for every site; S3 raw HTML stays constant/filter only; S4 the agent accounts section ships; S5 two
PRs, settings first; S6 external link checks later.

## ❓ Questions as asked (recommendation first)

- **S1. Can the screen switch on `direct` mode, or only `wp-config.php`?** Recommended: the screen can, with
  the warning, because an Administrator can install any plugin anyway and the agent's account still needs
  `publish_posts`. Alternative: `direct` only through the constant, the screen shows it read only.
- **S2. Default publish mode for sites updating from 2.2.x.** Recommended: `approval`, as Q12 decided (it adds
  a tool, gives no new power). Alternative: `off` for updated sites, `approval` only for new installs.
- **S3. Raw HTML for the agent on the screen?** Recommended: no, constant or filter only, shown read only on
  the screen. It is a security switch that should take a file edit.
- **S4. Agent accounts section.** Recommended: yes, read only, listing users with application passwords.
  It reads user data only in wp-admin, for `manage_options`, and changes nothing.
- **S5. One release or two?** Recommended: one PR for the settings screen first (small, reviewable, 2.3.0
  alone if publishing is not ready), then one PR for phase 1b (2.3.0 or 2.4.0).
- **S6. External link checks.** Recommended: out of this release; the review page shows the internal checks.

## 📝 Edge cases

- Multisite: settings are per site (`get_option`), and the screen appears in each site's Settings.
- A site that set `SPOKO_CONTENT_MCP_CREATE_DRAFTS` keeps it; the field shows it locked.
- Changing a switch that adds or removes a tool takes effect for clients only after they restart; the
  screen says so after saving (an admin notice).
- WordPress.org build: the screen ships in both builds; it adds no external calls.
- The option is read at `wp_abilities_api_init` and `mcp_adapter_init`, both after `plugins_loaded`, so
  `get_option()` is available.

## 📋 Phasing

1. **Settings screen** (PR 1): resolution helper `setting( $key )`, option and sanitizer, the screen
   with sections 1–4, the Plugins-list link, tests for the resolution order and the sanitizer
   (`tests/settings.php`), docs. Release 2.3.0.
2. **Publishing** (PR 2): phase 1b of the create-draft spec on top of `setting( 'publish_mode' )`, with its
   test list (`tests/publishing.php`), the review page under Posts, docs and the case study follow-up on
   spoko.space. Release 2.3.0 if both are ready together, otherwise 2.4.0.
