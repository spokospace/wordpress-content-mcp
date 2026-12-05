# Research: the settings screen and the Agent requests page as they are today

Issue: #78 · Date: 2026-12-05 · Commit: 27de8d1 (branch `spec/78-settings-screen`, cut from `origin/main`)
Spec: .ai/specs/2026-12-05-admin-screens-at-a-glance.md

What the code does today. Proposals are in the spec. Line numbers are true for the commit above.

## Questions

1. How is Settings → Spoko Content Editor put together: registration, the order of what it prints, the form, saving?
2. Where does the tool table come from, and what decides whether a tool is registered on a site?
3. How does Posts → Agent requests print its list and its empty state, and who can open it?
4. Which stored data, capabilities, addresses and tests pin today's behaviour of the two screens?
5. What do the screens already use that a redesign can copy, and what does the plugin not have at all?
6. How does a change to these screens reach a site, and who can check the look?

## Findings

### 1. How is the settings screen put together?

- `settings.php` is loaded, and the screen hooked up, only inside `is_admin()`; `review.php` is loaded in the same block. `spoko-content-mcp.php:4787-4793`
- The screen hooks three things: `admin_init` (register the option), `admin_menu` (the page) and `plugin_action_links` (the "Settings" link on the Plugins screen). `settings.php:44-49`
- The page is added with `add_options_page()`, capability `manage_options`, slug `spoko-content-mcp` (constant `PAGE`). `settings.php:14` `settings.php:64-72`
- One option is registered, `spoko_content_mcp_settings`, type array, with `sanitize()` as its callback and `show_in_rest` false. `settings.php:51-62` `spoko-content-mcp.php:53`
- `render()` returns nothing for a user without `manage_options`. `settings.php:265-268`
- The page prints, in this order: the `h1`; "Connect an MCP client" (adapter status, endpoint, a paragraph of instructions, the JSON configuration in a `pre`, a note about restarting the client); then the form. `settings.php:273-294`
- The form posts to `options.php` and holds, in this order: the heading "Tools" with a `form-table` of four rows (Drafts, Categories and tags, Publishing, Published posts); the tool table; the heading "Media" with a `form-table` of two rows (Upload, Public media address); the Save button. `settings.php:294-373`
- The tool table is printed inside the form, between the "Tools" rows and the "Media" heading, so every tool row sits between the first switch and Save. `settings.php:339-341` `settings.php:372`
- "Accounts with an application password" is printed after the form closes, so it is the last thing on the page, below Save. `settings.php:373-376`
- The six form fields are named `spoko_content_mcp_settings[<key>]` with the keys `create_drafts`, `create_terms`, `publish_mode`, `hold_live_edits`, `media_upload`, `media_base`. `settings.php:304` `settings.php:315` `settings.php:331` `settings.php:347` `settings.php:356` `settings.php:392`
- A field whose constant is defined is printed `disabled`, with the note "Set in wp-config.php (…), so it cannot be changed here."; when code on the site hooks the setting's filter, a second note says so. Both notes are `p.description`. `settings.php:405-425`
- `sanitize()` walks every key of `SETTINGS`. A locked key keeps its previously saved value. For each of the four checkboxes the stored value is `! empty( $input[ $key ] )`: **a checkbox that was not posted is stored as off**. An unknown publish mode keeps the current one; the media address is validated and, when refused, the old one is kept with a notice. `settings.php:97-161` `settings.php:170-184`
- When a switch that adds or removes a tool changes, `sanitize()` adds an "info" settings notice asking to restart MCP clients (codes `restart_client`, `restart_client_terms`, `restart_client_hold`, `restart_client_upload`, `restart_client_publish`); `notice()` adds each code once because WordPress can run the sanitizer twice on the first save. `settings.php:109-157` `settings.php:186-197`
- Notices from saving are printed by WordPress itself, as on every Settings page; the plugin prints none of them. `settings.php:274`
- The adapter status is one plain paragraph, "MCP Adapter x.y.z is active.", built from `class_exists( 'WP\MCP\Core\McpAdapter' )` and the constant `WP_MCP_VERSION`; only the missing-adapter case is a notice (`notice notice-warning inline`). `settings.php:427-440`
- The JSON configuration comes from `client_config()` (placeholders `agent-user` and `application password`), printed escaped in a `pre` with inline styles; there is no copy control. `settings.php:202-217` `settings.php:291`
- The risk of the Direct publish mode is a `p.description` under the three radio buttons, shown whatever mode is selected. The radio group is a `fieldset` without a `legend`. `settings.php:389-402`
- The caveat that an agent account with `edit_published_posts` can still change published posts through the REST API is a `p.description` under the "Published posts" checkbox. `settings.php:334`
- The checkbox labels are single sentences of 150 to 300 characters, printed at full width of the table cell. `settings.php:305` `settings.php:316` `settings.php:332` `settings.php:348`
- The radio buttons show the saved or constant value (`setting( 'publish_mode' )`), not the value after the filter; the mode the plugin acts on is `Spoko_Content_MCP_Publishing::mode()`, which runs the filter and treats an unknown value as `approval`. `settings.php:395` `publishing.php:45-48`
- The accounts section lists up to 100 users that have at least one application password, with login, roles and "Can also, through the REST API"; with none it prints "No user has an application password yet." `settings.php:247-263` `settings.php:497-532`
- What an account "can also" do comes from `EXTRA_CAPS`: `manage_options`, `unfiltered_html`, `delete_others_posts`, `publish_posts` (skipped in Direct mode) and `edit_published_posts` (listed only while edits to published posts are held). The comment above the list says only `manage_options` is never right for an agent; the others are the owner's call. `settings.php:18-30` `settings.php:225-240`
- A setting's value is resolved as: its constant when defined, else the saved option, else the default; the caller then runs the setting's filter. `setting_locked()` says whether the constant is defined. `spoko-content-mcp.php:870-888`
- The six settings, their constants, filters and defaults are the `SETTINGS` constant. `spoko-content-mcp.php:65-100`

### 2. Where does the tool table come from, and what decides whether a tool is registered?

- The table lists every ability WordPress has registered now whose category is `spoko-content`; it does not ask the plugin for its own list. `settings.php:445-451` `spoko-content-mcp.php:27`
- The category `spoko-content` is shared: the plugin skips registering it when another plugin already has (the comment names SPOKO Enhanced WP REST API). Abilities that another plugin registers in this category therefore appear in the table too. `spoko-content-mcp.php:169-185`
- On the owner's site this is what happens: the screenshot in the issue shows 21 rows of this plugin followed by 19 rows named `spoko/…` (posts, pages, terms, links, translations, attachments) from the other plugin. (Issue #78, `settings-current.png` at commit `fc4342e`.)
- The plugin's own MCP server at `/wp-json/spoko/content` is created with exactly the names `abilities()` returns, so the other plugin's abilities are not served there, although the table lists them under "What an agent gets now". `spoko-content-mcp.php:213-224` `settings.php:456`
- Each row shows the tool name without the `spoko-content/` prefix and one of three access texts taken from the ability's annotations: "reads" (readonly), "writes, replaces content (clients may ask first)" (destructive), "writes" (everything else). `settings.php:466-479`
- A tool that the settings turn off is not registered, so it is simply absent from the table; nothing says it exists. `settings.php:445-451`
- Under the table one line lists the post types the tools work on. `settings.php:483-493` `spoko-content-mcp.php:944-963`
- The definitions are built by the private `abilities()`; `register_abilities()` adds the category and `meta.mcp.public` to each and registers it. No definition has a group of its own; labels and descriptions are English literals, not translatable. `spoko-content-mcp.php:246-254` `spoko-content-mcp.php:261` `spoko-content-mcp.php:309-311`
- The plugin can register 24 tools. Sixteen are unconditional (`spoko-content-mcp.php:308-661`):
  - read only: `find-posts`, `get-outline`, `get-blocks`, `validate-post`, `check-links`, `find-media`, `find-media-usage`. `spoko-content-mcp.php:343` `spoko-content-mcp.php:365` `spoko-content-mcp.php:386` `spoko-content-mcp.php:576` `spoko-content-mcp.php:603` `spoko-content-mcp.php:626` `spoko-content-mcp.php:638`
  - write: `insert-blocks`, `move-blocks`, `link-images`, `replace-media`, `set-featured-image`. `spoko-content-mcp.php:426` `spoko-content-mcp.php:471` `spoko-content-mcp.php:504` `spoko-content-mcp.php:541` `spoko-content-mcp.php:561`
  - write, marked destructive: `replace-block`, `delete-block`, `unwrap-block`, `delete-media`. `spoko-content-mcp.php:404` `spoko-content-mcp.php:443` `spoko-content-mcp.php:488` `spoko-content-mcp.php:659`
- Eight are conditional:
  - `create-draft`: the site has a post type and the `create_drafts` switch (after its filter) is on. Write. `spoko-content-mcp.php:669-670` `spoko-content-mcp.php:729` `spoko-content-mcp.php:896-898`
  - `update-draft`: the site has a post type; no switch. Write. `spoko-content-mcp.php:733-735` `spoko-content-mcp.php:775`
  - `create-term`: the `create_terms` switch (after its filter) is on and at least one allowed taxonomy exists. Write. `spoko-content-mcp.php:780-782` `spoko-content-mcp.php:829` `spoko-content-mcp.php:905-907`
  - `discard-held-edit`: edits to published posts are held (`hold_live_edits` after its filter). Write, destructive. `spoko-content-mcp.php:273` `spoko-content-mcp.php:833-834` `spoko-content-mcp.php:852` `held.php:85-87`
  - `prepare-media-upload`, `upload-media`: the `media_upload` switch (after its filter) is on. Write. `spoko-content-mcp.php:856-858` `spoko-content-mcp.php:933-935` `media-upload.php:106` `media-upload.php:137`
  - `request-publish`: the publish mode is `approval` or `direct`. Write. `publishing.php:55-59` `publishing.php:91` `publishing.php:108-114`
  - `publish-post`: the publish mode is `direct`. Write, destructive. `publishing.php:118-119` `publishing.php:131-137`
- `media_base` is the only setting that adds or removes no tool. `spoko-content-mcp.php:77-81`
- Nothing public returns the full list of 24 or says why a tool is missing: `abilities()`, `create_drafts_enabled()` and `create_terms_enabled()` are private. Public are `setting()`, `setting_locked()`, `media_upload_enabled()`, `post_types()`, `term_taxonomies()`, `Spoko_Content_MCP_Publishing::mode()` and `Spoko_Content_MCP_Held::enabled()`. `spoko-content-mcp.php:261` `spoko-content-mcp.php:870` `spoko-content-mcp.php:886` `spoko-content-mcp.php:896` `spoko-content-mcp.php:905` `spoko-content-mcp.php:916` `spoko-content-mcp.php:933` `spoko-content-mcp.php:944` `publishing.php:45` `held.php:85`
- Tests already read the private `abilities()` through reflection, with `tests/post-types-stub.php` standing in for WordPress's post types. `tests/create-term.php:241-254` `tests/create-draft.php:324`

### 3. How does Agent requests print its list and its empty state?

- The page is a submenu of Posts (`edit.php`), title and menu label "Agent requests", capability `publish_posts`, slug `spoko-content-review`; the label carries a count bubble of open requests plus held edits. `review.php:58-65` `publishing.php:31`
- The same page shows three things, chosen by the query: `post` with `kind=edit` is one held edit, `post` alone is one publish request, neither is the list. `review.php:215-229`
- The list prints the `h1` "Agent requests" and one sentence ("Posts an AI agent prepared and asked to publish. Nothing goes live until someone approves it here."). The plugin's name, a link to its settings and the setting that sends requests here are not on the page. `review.php:231-233`
- The table "Edits to published posts" is printed only when there is at least one held edit; with none it prints nothing, not even its heading. `review.php:377-409`
- When there is no open publish request the page prints "No open requests." and stops. This also happens when held edits are listed above it. `review.php:234-239`
- The requests table has the columns Title, Requested by, Goes live, Problems. `review.php:241-263`
- Open requests are the posts with the request meta that are still open and that the current user may approve (`edit_post` and `publish_post`); held edits need `edit_post` only. Each list reads at most 100 posts. `review.php:90-103` `review.php:111-124` `review.php:136-152` `publishing.php:156-158` `held.php:224-226`
- The page's addresses: `admin.php?page=spoko-content-review&post=<ID>`, and the same with `kind=edit` for a held edit. `publishing.php:514-515` `held.php:308-310`
- The decision forms post to `admin-post.php` with a nonce per post and the hidden fields `action`, `post` and, by kind, `request_id`, `record_id`, `fingerprint`, `kind`. `review.php:561-571` `review.php:328-334` `review.php:485-492`
- After a decision the page shows one of a fixed list of messages as a core notice; the messages are plain literals, not passed through a translation function. `review.php:27-46` `review.php:590-599`
- Requests arrive here in two ways: `request-publish` in the publish modes `approval` and `direct`, and any write to a published, private or scheduled post while edits to published posts are held. `publishing.php:55-59` `publishing.php:91-93` `held.php:200-205`

### 4. What pins today's behaviour?

- `tests/settings.php` loads the whole plugin with `is_admin()` true, so `settings.php` and `review.php` are loaded and their `init()` run; it stubs only `apply_filters`, `add_action`, `add_filter`, `plugin_basename`, `get_option`, `is_admin`, `add_settings_error`, `get_settings_errors`, `wp_json_encode`, `wp_parse_url`, `esc_url_raw`, `user_can` and `__`. A WordPress call added at file load or in either `init()` beyond these would make the test fatal. `tests/settings.php:15-32` `tests/settings.php:45`
- It never renders the screen. It pins: the resolution order of `setting()` and the filters; `sanitize()` (only known keys, in the order of `SETTINGS`; a ticked box is true; an unticked box turns the switch off; locked keys keep the saved value; the media address rules; the notice codes; no duplicate notice); the publish mode; `client_config()`; and `extra_caps()`, including that the administrator's first reason contains "never use this account". `tests/settings.php:62-93` `tests/settings.php:95-117` `tests/settings.php:119-160` `tests/settings.php:163-197` `tests/settings.php:199-213`
- `tests/publishing.php` and `tests/hold-live-edits.php` load `review.php` directly and call only `Spoko_Content_MCP_Review::handle()`; nothing asserts on the list, the empty state or any markup. They pin the review address and the posted field names. `tests/publishing.php:241` `tests/publishing.php:272-282` `tests/publishing.php:328` `tests/publishing.php:375` `tests/hold-live-edits.php:265` `tests/hold-live-edits.php:495-501`
- No test in the repository renders an admin screen, so nothing automatic says today that the six fields are inside the form or that Save follows them.

### 5. What exists to copy, and what is not there?

- Core components already used on the two screens: `form-table`, `widefat striped` tables, `notice notice-warning inline`, `notice notice-<type>`, `button`, `button-primary`, `button-link`, the menu count bubble (`awaiting-mod`), `p.description`, `submit_button()`. `settings.php:298` `settings.php:372` `settings.php:433` `settings.php:457` `review.php:62` `review.php:357-368` `review.php:473` `review.php:598`
- Layout is done with inline `style` attributes in seven places; the plugin has no stylesheet. `settings.php:291` `settings.php:392` `settings.php:457` `settings.php:506` `review.php:241` `review.php:384` `review.php:612`
- `review.php` describes itself as "Plain server-rendered admin, no JavaScript". `review.php:9-10`
- Uninstall, activation and deactivation: the plugin registers no hook for any of them.

### 6. How does a change reach a site, and who can check the look?

- `bin/release.sh` builds two archives from the committed HEAD with `git archive` and an explicit file list: the GitHub build (eleven files) and the WordPress.org build (the same without `updater.php` and `README.md`). A new file that is not added to both lists is not shipped. `bin/release.sh:30-35`
- The script refuses when the `Version:` header, `const VERSION` and the `Stable tag` differ or the tree is dirty; with `--publish` (on `main`, in sync with origin) it creates the GitHub release with the README changelog entry of that version as notes. `bin/release.sh:11-26` `bin/release.sh:38-62`
- GitHub-build sites update themselves from GitHub releases; WordPress.org sites get the update after the build is committed to the directory's SVN by hand. Screenshots go to SVN `assets/` and need no new tag. `README.md:765-774` `README.md:786-810`
- Plugin Check is run on the WordPress.org build before a directory release. `README.md:814-818`
- The current version is 2.7.2, and `main` already carries five "Unreleased" changelog entries in the README and one "Unreleased" block in `readme.txt`. `spoko-content-mcp.php:6` `spoko-content-mcp.php:32` `README.md:883-913` `readme.txt:163-168`
- A local browser provider for QA (`agent-browser`) is configured in the repository. `.ai/agentic.config.json:5` `.ai/browsers/agent-browser.md:3-6`

## Constraints

- The option `spoko_content_mcp_settings`, its keys and their types, and the page slug `spoko-content-mcp` are a compatibility contract. The row's key list leaves out `create_terms`, which the code has. `BACKWARD_COMPATIBILITY.md:16` `spoko-content-mcp.php:72-76`
- The review page address, its query arguments, the admin-post action `spoko_content_review` and the preview argument are a contract; old review links must keep working. `BACKWARD_COMPATIBILITY.md:19`
- The plugin slug and the text domain `spoko-content-mcp` never change. `BACKWARD_COMPATIBILITY.md:20`
- Settings screen rules: order constant, saved option, default, then the filter; escape all output; the page needs `manage_options`; raw HTML for the agent stays off the screen. `AGENTS.md:31`
- Review page rules: everything the agent wrote is escaped, content is never shown inline, approval runs behind a nonce and the fingerprint. `AGENTS.md:22`
- There is no Composer, no build step and no CI. `AGENTS.md:14`
- Code follows the WordPress Coding Standards and stays PHP 7.4-compatible although 8.1 is the declared minimum. `AGENTS.md:40-44`
- User-visible changes get a changelog entry in both `README.md` and `readme.txt`; the two stay in sync. `AGENTS.md:34` `AGENTS.md:36`
- Text shown in wp-admin is escaped; unescaped output is a Blocker in review. `CODE_REVIEW.md:45-46` `CODE_REVIEW.md:81-83`
- A behaviour change comes with a test in `tests/`; what the stubs cannot show is verified on a real WordPress and described in the pull request; the pull request says whether it needs a release. `CODE_REVIEW.md:66-71`
- UI changes carry `needs-qa`; QA covers the state matrix (default, empty, loading, error, no permission, long content, narrow viewport) and needs `qa-approved` to merge. `SDLC.md:180-183` `.ai/agentic.config.json:33-34`
- For a user-facing change the flow and its states are settled before the code; only an accepted design version becomes the ticket's `Prototype:` reference. Prototypes have a configured folder, `.ai/prototypes`, which does not exist yet. `SDLC.md:29` `.ai/agentic.config.json:46`
- The accepted settings spec placed the review queue under Posts and not on the settings screen, because the people who approve often lack `manage_options`. `.ai/specs/2026-12-01-settings-screen-and-publishing.md:78-80`
- The README describes the settings screen section by section and names the path "Settings → Spoko Content Editor → Media → Upload"; `readme.txt` points at "Settings > Spoko Content Editor" in several places. `README.md:79-106` `README.md:256` `readme.txt:68` `readme.txt:98` `readme.txt:111`
- Screenshots 6 and 7 of the WordPress.org listing show the settings screen; their captions are in `readme.txt`, and the README says to retake them (1280×800, a local test site in English) when wp-admin changes visibly. No screenshot shows Agent requests. `readme.txt:158-159` `README.md:84` `README.md:106` `README.md:794-797`

## Earlier specs

| Spec | Relation | Where it differs from the code |
|---|---|---|
| `.ai/specs/2026-12-01-settings-screen-and-publishing.md` | extends: its rules (one option, constant wins, a server-rendered form, the review queue under Posts) stay; this issue changes the arrangement only | It lists four settings and the section order Connect, Tools, Agent accounts, Media. The code has six settings and prints the accounts last, after Save. It says "A filter may change this per post"; the code prints "Code on this site uses the filter …" for every setting. |
| `.ai/specs/2026-12-02-hold-published-edits.md` | extends: the second table "Edits to published posts", the count bubble and `kind=edit` stay as designed | matches |
| `.ai/specs/2026-12-01-create-draft-from-markdown.md` | unrelated to the look of the screens (it designed the review page's decisions) | not compared |
| `.ai/specs/2026-12-04-create-term.md`, `2026-12-04-media-upload.md`, `2026-12-04-update-draft.md`, `2026-12-05-ambiguous-term.md` | unrelated (each added a switch or a tool the screen now lists) | not compared |

## Not found, not verified

Looked for and not there:

- Any script or stylesheet of the plugin's own in wp-admin: no `wp_enqueue_*`, no `admin_enqueue_scripts`, no `script` or `style` element, no `.js` or `.css` file. A copy button would be the plugin's first JavaScript in wp-admin.
- Translation files or a loader: no `load_plugin_textdomain`, no `Domain Path` header, no `languages` folder, no `.pot`, `.po` or `.mo`. The strings on both screens go through translation functions with the text domain `spoko-content-mcp`, except the decision messages in `review.php:27-46`.
- A written rule "only core admin styles, no external assets": it is in issue #78 and in the WordPress.org guidelines, not in `AGENTS.md`, `CODE_REVIEW.md`, `BACKWARD_COMPATIBILITY.md` or `SDLC.md`.
- A statement in the repository that the developer agent's container cannot open wp-admin: only issue #78 says so. `SDLC.md` names the QA reviewer by role and the browser provider is configured, but nothing says where a WordPress site for QA comes from.
- A mockup or prototype of either screen, and the folder `.ai/prototypes`.
- `.ai/lessons.md`.
- An open pull request or an earlier spec file for issue #78 (checked with `gh pr list` and a search of `.ai/specs`); the issue carries a claim comment for the branch `spec/78-settings-screen`.

Not verified:

- That WordPress 6.9 and later ship the script handles a copy button would lean on (`clipboard`, `wp-a11y`): there is no WordPress checkout next to this worktree, so this comes from general knowledge of core, not from a file read here.
- The 19 `spoko/…` rows were read from the issue's screenshot. Checked afterwards in the other plugin's repository (SPOKO Enhanced WP REST API, `src/Features/Mcp/`): it registers them with the category `spoko-content` and has done so since 2026-05-18, before this screen existed. Whether it offers them to agents on an endpoint of its own was not looked at.
- How the screens look at 375 and 768 px today: only the 1100 px screenshots in the issue were seen; no site was opened.
- Reported by a subagent and not opened by the author of this file: the details of `updater.php` (the README's description of it, cited above, was read instead).
- Where the validation gate can run: it needs PHP and a WordPress checkout, and the repository says nothing about which machines have them.
- No test was run in this session (the brief ruled out the PHP suite), so "existing tests pass" is the state of `main` as merged, not something observed here.
