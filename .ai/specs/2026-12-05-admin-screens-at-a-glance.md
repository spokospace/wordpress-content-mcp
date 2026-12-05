# Settings and Agent requests that can be read at a glance

Issue: #78 · Status: draft (D4, D8, D9 and D11 answered and D6, D7 and D13 confirmed and D3 and D15 picked from the mockups by the owner on 2026-12-05; no decision is open) · Date: 2026-12-05
Prototype: .ai/prototypes/2026-12-05-admin-screens-at-a-glance/revision-002/variant-b.html
Research: .ai/specs/research/2026-12-05-admin-screens-at-a-glance.md
Extends: .ai/specs/2026-12-01-settings-screen-and-publishing.md

## Summary

A site owner who opens Settings → Spoko Content Editor today has to read two and a half screens to learn what an
agent may do and whether anything is unsafe, and scrolls past the whole tool table to reach Save. Posts → Agent
requests does not say which plugin it belongs to, and its empty state is one line. After this change the settings
screen opens with its status and its warnings, the switches and Save sit together, the tools are grouped with the
switched-off ones shown as off, and Agent requests explains itself. Nothing that is stored, and nothing an agent
may do, changes. Now, because the owner reported it from a live site on 2026-12-05 and the screen has grown from
three settings to six since it was designed. Both screens are in one spec because the issue asks for one outcome
(a first visit to either screen tells what the plugin allows and where to change it); the Agent requests part is
Phase 1 and can be taken alone.

## Problem

Evidence: issue #78 with two screenshots of the owner's site (settings at 1100 px wide, about 2000 px tall).

On **Settings → Spoko Content Editor**:

- The tool table sits in the middle of the form. On the owner's site it has 40 rows, so Save is about 1800 px
  down the page, below everything else.
- 19 of those 40 rows are tools of another plugin (SPOKO REST API). WordPress files every registered tool under a
  category name, the two plugins use the same name, and the table lists the whole category. So these rows stand
  under "What an agent gets now", although the address MCP clients connect to for this plugin (the endpoint shown
  at the top of the same screen) does not offer them. The issue's "about 45 rows" and its groups "terms, links,
  translations" come from these rows. It has been so since the screen was added (#45): the endpoint is built from
  the plugin's own tool definitions, the table from the category, and the other plugin was in that category first.
  No test noticed, because no test prints the table or registers a second plugin's tool.
- The table is flat: no groups, no totals, and one of three long phrases repeated in every row.
- A tool that a switch turns off disappears from the table. Nothing says that it exists or which switch brings
  it back.
- The one line that matters most, an administrator account with an application password, is the last row of the
  last table, below Save.
- The risk of the Direct publishing mode, and the limit of holding edits to published posts (an Author or Editor
  account can still change them through the REST API), are small grey description text like every other hint.
- "MCP Adapter 0.7.2 is active." is one plain line; nothing answers "is this set up safely?".
- The connection instructions, needed once, take the top third of the screen on every visit, and the
  configuration has to be selected by hand to copy it.
- The help texts are single sentences of 150 to 300 characters across the full width.

On **Posts → Agent requests**:

- The page has a title and one sentence. It does not name the plugin, link to its settings, or say which setting
  sends requests here.
- With nothing waiting it says "No open requests." and stops. It says the same under a table of waiting edits to
  published posts when there is no publish request.

One thing the issue names as a risk is sharper than it looks: the screen saves a checkbox that was not sent as
"off". If a redesign puts some switches in a form of their own, saving that form silently switches off the others.

## Solution

**The settings screen, top to bottom:**

1. **What needs attention**, as standard WordPress warning notices directly under the title, each only while it is
   true: the MCP Adapter is not active; the publishing mode in effect is Direct; an administrator account has an
   application password (the account is named and linked to its profile).
2. **Status**, five short lines: the adapter and this site's endpoint; the publishing mode in effect; whether edits
   to published posts wait for approval; how many accounts have an application password, how many of them are
   administrators and how many can do more than the tools need; how many tools are on, by kind of access
   ("23 of 24 tools on: 7 read, 11 write, 5 can replace or delete content"; this fifth line arrives with the tool
   list in Phase 3). The lines show what is in effect, so a value fixed in wp-config.php or changed by code on the
   site is shown as it really is, with a word on where it comes from.
3. **Permissions** (today's "Tools" switches: drafts, categories and tags, publishing, published posts) and
   **Media** (upload, public media address), in one form, with **Save** right after the last field. The risk of
   Direct and the limit of holding edits stand next to their fields as notices, not as grey text. Help texts start
   with what the switch does and keep to a readable line length.
4. **Tools**, for reference, after Save: six groups (Posts and pages, Blocks, Media, Categories and tags, Links,
   Publishing and approval), each with "n of m on". Every tool the plugin has is listed; one that is not available
   now is marked "Off" with the setting that controls it. Tools that other plugins register in the same category
   are no longer listed: the table shows what this plugin's endpoint serves (D8).
5. **Accounts with an application password**, as today.
6. **Connection**: the instructions and the configuration, with a **Copy** button.

The groups sit in tabs under the status (D3): Settings (Permissions and Media with Save), Tools, Accounts, Connection.

The tool groups (D7), with the setting that switches a tool on or off where there is one:

| Group | Tools |
|---|---|
| Posts and pages | `find-posts`, `create-draft` (Drafts), `update-draft` |
| Blocks | `get-outline`, `get-blocks`, `validate-post`, `insert-blocks`, `move-blocks`, `replace-block`, `delete-block`, `unwrap-block` |
| Media | `find-media`, `find-media-usage`, `link-images`, `replace-media`, `set-featured-image`, `delete-media`, `prepare-media-upload` and `upload-media` (Media → Upload) |
| Categories and tags | `create-term` (Categories and tags) |
| Links | `check-links` |
| Publishing and approval | `request-publish` (Publishing: Approval or Direct), `publish-post` (Publishing: Direct), `discard-held-edit` (Published posts) |

**Agent requests** keeps its title and its place under Posts. Under the title it says that it is part of Spoko
Content Editor for MCP, with a link to the settings for people who may open them. It then says, for each of the two
kinds of request, whether that kind is switched on, how a request gets here (an agent asks to publish a post; an
agent edits a published post while such edits are held) and what the person can do with it (preview, compare,
approve, send back with a comment). Each kind has its own "nothing waiting" line.

Two behaviours of the built page, both accepted:

- The sentence "Nothing goes live until someone approves it here." is shown only when publishing is in Approval
  mode. In Direct mode it is left out, because `publish-post` publishes without approval; the mockup shows it for
  Approval only.
- A kind that is switched off but still has requests from before it was switched off keeps listing them, with one
  sentence saying so ("Requests made before it was switched off are listed below." and, for held edits, "Edits
  held before it was switched off are listed below.").

Alternatives considered:

- Tabs that split the switches over several forms: lost, because saving one tab would switch off the checkboxes on
  the others unless saving itself changes (D2).
- A settings application built with the block editor's components: lost, it needs a build step, which the issue
  rules out.
- Leaving the page as it is and adding a "jump to Save" link: lost, it answers one of the ten complaints.
- Leaving the tool table inside the form and folding it shut: lost, it would still stand between the fields and
  Save for keyboard and screen-reader users, and moving it after Save costs nothing.

## Scope

**In:**

- The arrangement, headings, notices and help texts of Settings → Spoko Content Editor.
- A status summary and warnings computed from what the screen already knows.
- The tool list: groups, counts, tools that are off; other plugins' tools leave the list.
- A copy button for the client configuration.
- The Agent requests list page: plugin name, settings link, explanation, empty states.
- README, readme.txt, changelog entries and screenshots 6 and 7 of the WordPress.org listing.

**Out:**

- New settings or tools, and any change to what agents may do (the issue rules it out).
- Anything stored: the option, its keys and values, capabilities, page addresses, the way saving works.
- A JavaScript build step (the issue rules it out).
- The pages for a single request ("Review agent request", "Review agent edit"): the issue is about the list.
- A rendered preview of the change on those pages, next to the line-by-line comparison (owner, 2026-12-05: the
  comparison looks like a diff on GitHub and puts off less technical people). Today the rendered version is one
  click away, behind the Preview button. It becomes its own issue.
- A Polish translation shipped with the plugin (D11): the owner wants it as a separate issue after this ships. The
  plugin ships no translation files today, so it has its own questions (which build carries the files, who
  maintains them).
- Marking an account as "not an agent" to silence its warning: that needs stored data. If the warning in D9 turns
  out to be noise, it becomes its own issue.
- Two things found on the way, each a small fix of its own: the messages shown after a decision on a review page
  cannot be translated, and the compatibility document's list of settings keys leaves out the categories-and-tags
  switch.

## Decisions

| ID | Decision | Status | Why |
|---|---|---|---|
| D1 | Presentation only: nothing stored, no capability, no page address and no tool changes | decided | Issue #78 (acceptance criteria and "Out of scope") and the compatibility document, which protects the option, its keys and both page addresses |
| D2 | All six fields stay in one form with one Save, on one view | decided | An unticked checkbox is simply not sent by the browser, so saving has to read "not sent" as "off". A form with only some of the switches would therefore switch off the rest. Changing how saving works is ruled out by D1 |
| D3 | Tabs under the status: Settings (Permissions and Media, with Save), Tools, Accounts, Connection. Each tab is a page load of the same screen | decided | Owner, 2026-12-05, from the mockups of three layouts (one page with a section menu, tabs, one page with Tools and Connection folded shut): "B mi się podoba ze względu na tabs". Both settings groups stay on one tab, so D2 holds |
| D4 | Both screens stay server-rendered. The only JavaScript is the copy button: the clipboard script that WordPress ships, loaded on this screen only, with a few lines to wire the button. No build step and no new file in the plugin | decided | Owner, 2026-12-05: a small script for the copy button and nothing more (no live preview of the switches). The issue asks for one-click copy and rules out a build step. No new file, because the release script (`bin/release.sh`) builds its two archives from a list of file names each, and a file missing from a list is not shipped. Changing it later costs one file name added to both lists |
| D5 | "Off" means "not available to agents right now": the screen asks WordPress which tools exist at that moment and does not work it out again from the switches | decided | It is what the table means today and what the accepted settings spec says ("the tools as they are registered now"); it also stays right when a constant or code on the site decides |
| D6 | The settings screen carries its own list of the plugin's 24 tools with group and controlling setting, and a test keeps it equal to what the plugin registers | decided | Owner, 2026-12-05: confirmed. Smallest change: the place where the plugin defines its tools (and decides which to offer) is left as it is, so nothing agents see can change by accident. Cost of changing later: move the group and the setting next to each tool's definition and delete the list |
| D7 | Six groups: Posts and pages (3 tools), Blocks (8), Media (8), Categories and tags (1), Links (1), Publishing and approval (3). No "Translations" group | decided | Owner, 2026-12-05: confirmed. The plugin has no translation tool; that group in the issue comes from the other plugin's rows. Regrouping later is a change to the list in D6 |
| D8 | The tool list shows only the tools this plugin registers, which is what its endpoint serves. Tools that other plugins register in the same category are not listed and not counted | decided | Owner, 2026-12-05: their rows in the table are a bug. The screen was always meant to show this plugin's tools; the shared category name let the others in |
| D9 | Only an administrator account with an application password is a warning. Other extra abilities (publishing, deleting other people's posts, raw HTML, changing published posts while edits are held) stay information in the status line and the accounts table. The warning cannot be dismissed | decided | Owner, 2026-12-05: the warnings are the adapter, Direct mode and an administrator account; an account like the agent's own Editor-level one gets none. An administrator password gives an agent the whole site (settings, plugins, users); the other abilities are a judgement the owner makes per account, and the screen's code and the accepted settings spec already draw the line there. A dismiss button would need stored data (D1). Cost: an owner who keeps such a password for other tooling sees the warning on every visit |
| D10 | The status lines and warnings show values in effect (after wp-config.php and after code on the site); the form fields keep showing the saved value with today's notes | decided | The code acts on the value in effect, and the question on the screen is "what may an agent do now" |
| D11 | No Polish translation in this change; every new text is translatable | decided | Owner, 2026-12-05: a separate issue after this ships, because most texts change here anyway. Shipping translations is new ground for the plugin (see Scope) |
| D12 | Agent requests keeps its title, menu place, address and capability. The settings link is shown only to people who can open the settings; others read that an administrator sets this | decided | The accepted settings spec put the page under Posts because approvers often cannot open Settings; the address is a compatibility promise |
| D13 | The explanation on Agent requests tells everyone who can open the page which of the two kinds of request is switched on, and nothing else about the settings | decided | Owner, 2026-12-05: confirmed. Without it the empty page cannot say why nothing arrives. It gives away nothing new: a person who approves already sees from the requests themselves whether publishing needs approval and whether edits are held. Removing the sentence for non-administrators later is a one-line change |
| D15 | Both screens get the look of the second revision of the mockups: status as tiles, settings in cards, tools in grouped cards with badges. Its style rules are the plugin's own and are printed in the page on these two screens only: no new file in the release archives and no build step | decided | Owner, 2026-12-05, after seeing the second revision: the look is accepted, and its rules are printed in the page rather than shipped as a CSS file in both archives. The first mockups used only WordPress's own styles and looked, in the owner's words, like "kiepski tekst z lat 90". Printing the rules changes neither the list of shipped files nor the build, so D4 holds. Phases 1 to 3 change wording, order and grouping and ship in WordPress's own styles; Phase 4 adds the look. Cost of changing later: moving the rules into a file is one file name added to both lists of the release script |
| D14 | Each phase adds an "Unreleased" changelog entry; when to release is the owner's call | decided | Project rule: a user-visible change bumps no version by itself, and `main` already carries unreleased entries |

## Interface

**Why people come to the settings screen, most frequent first:**

1. *Is the setup safe, and what may an agent do?* Today: read the whole page, about two and a half screens at
   1440 px, with the answer spread over five places. After: the warnings and the status, without scrolling.
2. *Change a switch and save.* Today: scroll past 21 to 40 tool rows to Save. After: Save follows the last field.
3. *Which tools does an agent have, and why is one missing?* Today: scan a flat list; a missing tool is invisible.
   After: six groups with counts; a tool that is off says which setting turns it on.
4. *Connect a client* (once per client). Today: select the configuration by hand. After: one click.

**Without scrolling, once Phase 4 is in:**

- 1440 px: title, warnings, the five status lines, the tabs, the start of Permissions.
- 768 px: title, warnings, the five status lines, the tabs.
- 375 px: title, warnings and the first status lines; the menu wraps onto its own lines. The mockups have to show
  that this is still readable.

**States:**

- First visit, nothing saved, no account with an application password: the status says so and points to
  Connection; no warning.
- Saved, validation error, no permission: as today. On Agent requests a person without access to Settings sees no
  link (D12).
- Locked or overridden: a field fixed in wp-config.php is greyed with its note, as today; the status shows the
  value in effect (D10).
- Long lists: 24 tools, up to 100 accounts (today's limit). The reference tables come after Save, so their length
  no longer costs anything.
- A tool that is off is plain text "Off" in a neutral style, never a warning: `publish-post` being off is the safe
  state.
- Agent requests: both kinds on and empty; one kind off; both off (the page then says that no request can arrive
  with the current settings); held edits waiting with no publish request (no "No open requests." under them); a kind switched off that still has requests from before (the list stays, with one sentence saying so);
  Direct mode (the "Nothing goes live until someone approves it here." sentence is left out).

**What moves, and why nobody will miss it where it was:**

- The tool table leaves the form and follows Save. It is reference material; nobody edits it.
- Connection moves from first to last. The endpoint stays in the status at the top, and a site without any
  application password gets a pointer to Connection there.
- The grey risk texts become notices in the same place.
- The settings heading "Tools" becomes "Permissions", because "Tools" now names the list. The README's path to the
  upload switch ("… → Media → Upload") stays true.
- The 19 rows of the other plugin leave the screen (D8): this plugin's endpoint never served them.

**Keyboard and screen readers.** Not worse than today is the minimum. Better: the three publishing options get a
group name that is read out (today the group has none); the page has one main heading and group headings in order;
"Off" and every warning are words, not only a colour; the tabs are ordinary links in reading
order; the copy button is a real button, works with Enter and Space, and "Copied" is shown as text and announced.
With JavaScript off the configuration can still be selected and copied by hand.

**What the mockups settled.** Three layouts were mocked up with the numbers of the owner's site (24 tools, one of
them off, two accounts, one warning) at 375, 768 and 1440 px, together with the empty Agent requests page; the
owner picked the tabs (D3). The first mockups used only WordPress's own admin styles and read as a plain form;
the second revision keeps the tabs and shows a designed look, which the owner accepted (D15). The mockups are in
the repository's prototypes folder; the accepted one is named in the header of this spec. It is a picture of the
arrangement and the look. Where it differs from this spec in a text or a detail (it has a second Copy button, for
the endpoint), the spec decides.

## WordPress plugin

- **Versions.** WordPress 6.9 and PHP 8.1 stay the minimum. The project dropped PHP 7.4 compatibility on
  2026-12-05 (the PHP rule in `AGENTS.md`), so Phases 2 to 4 may use PHP 8.0 and 8.1 syntax; Phase 1 was written
  before that, to the old rule. Nothing here needs a newer WordPress.
- **Stored data.** None added, none changed. The plugin has no activation, deactivation or uninstall step, and an
  update from the previous release needs nothing.
- **Entry points.** No REST route, tool, hook or filter is added, removed or changed. Both page addresses and both
  capabilities stay. New in wp-admin only: the plugin asks WordPress to load its bundled clipboard script on the
  settings screen (D4). The tabs (D3) add a `tab` argument to the settings address; the address without it keeps
  opening the first tab.
- **Admin screens.** Only WordPress's own admin styles and components (notices, form tables, list tables, the tab
  strip, buttons) in Phases 1 to 3. Phase 4 adds the plugin's own style rules for the accepted look (D15; about
  230 lines in the mockup): printed in a `<style>` element on these two screens only, and every rule limited to
  the plugin's own wrapper on the page, so that nothing else in wp-admin changes. No external asset. Every new
  text is translatable and every printed value escaped. The settings
  form keeps WordPress's own nonce; the copy button sends nothing to the server.
- **Distribution.** No new file in either release archive. A changelog entry in README and readme.txt for each
  phase. Screenshots 6 and 7 of the WordPress.org listing show the settings screen and are retaken, with their
  captions, once the layout is final. Plugin Check runs on the WordPress.org build before the release, as today.

## Testing

Automatic, in the project's plain test scripts, through the screens' own functions (there is no browser or HTTP
harness in the repository, so these are the highest entry points that exist):

- **The tool list.** The screen and the endpoint must not disagree again, so one check compares them directly:
  the tools the screen lists as on are exactly the tools the endpoint is created with, for every combination of
  the switches. The same check registers a stand-in tool of another plugin in the shared category and expects it
  in neither list (it fails on today's code). For each
  switch turned off, exactly the tools tied to it are reported as off, with that setting as the reason. Group
  counts and the totals by access for a known combination. Model: the registration checks in the create-term and
  create-draft tests, which already read the plugin's tool definitions.
- **Status and warnings.** Each warning appears only under its condition (adapter missing; Direct in effect,
  including when code on the site forces it; an administrator with an application password), and none when all is
  well. Model: the account checks in the settings test.
- **Saving.** The existing checks in the settings test pass without changes to them. New, and the first test in
  the repository that prints a screen: the settings page is rendered with stand-ins for WordPress's output
  functions, and the test confirms one form, each of the six fields in it exactly once, Save inside it, and no
  tool or account table between the first field and Save.
- **Agent requests.** Which explanation and which "nothing waiting" line the page gives for each combination of
  publishing mode and holding edits, and that the settings link is there only for a person who can open the
  settings. Model: the publishing test, which already loads the review page.

What no automatic test here can show: the look at 375, 768 and 1440 px, the keyboard walk, what a screen reader
announces, the copy button in a real browser (also on a site without HTTPS), a Polish wp-admin, a site with the
other plugin active, and saving each field once and reading it back on a real WordPress with the MCP Adapter. The
issue says the developer agent's container cannot open wp-admin, so every pull request of this spec carries
`needs-qa`, and the owner (the QA reviewer role today) checks it on a real site against the state list above, with
screenshots at the three widths attached to the pull request.

## Acceptance criteria

- AC1: Above the first setting, Settings → Spoko Content Editor shows a status summary with the adapter's state
  and version, this site's endpoint, the publishing mode in effect, whether edits to published posts wait for
  approval, and how many accounts have an application password, how many of them are administrators and how many
  can do more than the tools need.
- AC2: The summary shows values in effect: with a setting fixed in wp-config.php or changed by code on the site, it
  shows the result and names which of the two it comes from.
- AC3: Each of these is a standard WordPress warning notice above the summary, only while it is true: the MCP
  Adapter is not active; the publishing mode in effect is Direct; an administrator account has an application
  password (named, linked to its profile). With none true there is no warning notice.
- AC4: The risk of Direct mode and the limit of holding edits are notices next to their fields, not description
  text.
- AC5: All six fields are in one form, Save follows the last field, and no tool or account table stands between the
  first field and Save.
- AC6: Saving stores exactly what it stores today for the same input: the existing checks in `tests/settings.php`
  pass unchanged, and the option name, its keys and value types, the capability checks and the addresses of both
  screens are the same as before.
- AC7: The plugin's tools are shown under the heading "Tools" in the six groups of D7, each group heading with
  "n of m on"; the switches' heading is "Permissions"; the status summary carries the total by kind of access.
- AC8: A tool the plugin has that is not available now is listed as "Off", in words, with the setting that controls
  it; when wp-config.php or code on the site decides, the row says so.
- AC9: A tool that another plugin registers in the same category is not listed on the screen and not counted in
  any total.
- AC10: One click, or Enter or Space, on Copy puts the exact client configuration on the clipboard; "Copied" is
  shown as text and announced to screen readers (checked by hand with a screen reader); when the browser refuses
  the clipboard, the text says that copying failed and does not begin with "Copied"; with JavaScript off the text
  can still be selected by hand.
- AC11: The screen is arranged in the groups Permissions, Media, Tools, Accounts and Connection and matches the
  mockup named in this spec's header in arrangement and look; the Agent requests page, with its two cards and
  their empty states, matches `agent-requests.html` of the same mockup revision in look; every group can be
  reached from the tabs with the keyboard; no line of help text is longer than 100 characters at 1440 px; the plugin's style rules are
  printed on the settings screen and on Agent requests and on no other admin page.
- AC12: The Agent requests list names Spoko Content Editor for MCP under its title, with a link to the settings
  that is shown only to people who can open them.
- AC13: For each of the two kinds of request the list says whether it is switched on, how a request arrives and
  what the person can do with it, and has its own "nothing waiting" line; "No open requests." never appears under
  a table of waiting edits.
- AC14: On both screens: one main heading and group headings in order, every field with a label, the publishing
  options with a group name, no state shown by colour alone; an axe-core run of each screen reports no violation
  that a run on `main` before the phase does not; focus in reading order is checked by hand.
- AC15: Every new text is translatable and every printed value escaped; Plugin Check on the WordPress.org build
  reports no error or warning that the build of `main` before the phase does not; README and readme.txt each have
  a changelog entry for the phase.
- AC16: The README's "Settings" section names the groups as the screen does, and screenshots 6 and 7 of the
  WordPress.org listing are retaken with captions in readme.txt that say what they show.

## Phases

AC6, AC14 and AC15 hold for every phase; each phase names them because each can break them. Phase 1 touches only
Agent requests and can go before, after or beside Phases 2 and 3. Phase 4 comes last: it gives both screens the
accepted look (D15), so everything the earlier phases put on them has to be there.

### Phase 1: Agent requests says whose it is and when requests arrive

- User-visible: yes
- Depends on: none
- Covers: AC12, AC13, AC6, AC14, AC15
- Done when: on a test site an Editor and an Administrator each open the empty page and read the right
  explanation with Publishing set to Off and to Approval, and with the "Published posts" switch on and off; only
  the Administrator sees the settings link; the new checks pass together with the whole validation gate.

### Phase 2: The settings screen opens with its warnings, its status and a copy button

- User-visible: yes
- Depends on: none
- Covers: AC1, AC2, AC3, AC4, AC10, AC6, AC14, AC15
- Done when: on a test site switching to Direct, giving an administrator an application password and deactivating
  the MCP Adapter each bring up their warning and removing the cause removes it; Copy puts the configuration on the
  clipboard; the status and warning checks pass with the whole gate. The rest of the screen is still in today's
  order.

### Phase 3: Tools in groups with the off ones shown, and Save right after the last field

- User-visible: yes
- Depends on: Phase 2
- Covers: AC5, AC7, AC8, AC9, AC6, AC14, AC15
- Done when: turning each switch off and on moves exactly its tools between "on" and "Off" with the right reason;
  on a site with the other plugin active none of its tools is listed; the switches stand under
  "Permissions" and Save follows the media address; the status summary shows the tool totals; the tool-list checks
  and the new render check pass with the whole gate.

### Phase 4: The final arrangement, shorter help texts, documents and screenshots

- User-visible: yes
- Depends on: Phase 1, Phase 3
- Covers: AC11, AC16, AC6, AC14, AC15
- Done when: the settings screen matches the accepted mockup (tabs, D3; look, D15) and the Agent requests page,
  cards and empty states included, matches its mockup in look, both at 375, 768 and 1440 px on a real site,
  every tab is reachable by keyboard, another admin page (the posts list) carries none of the plugin's style
  rules, README and readme.txt describe it, and screenshots 6 and 7 are retaken.

## Risks

| Risk | What the user would see | How we notice it or limit it |
|---|---|---|
| A field ends up outside the form, or in a second form, while the screen is rearranged | After Save a switch is off that nobody touched, and a tool disappears from agents | D2 keeps one form; the render check in Phase 3 counts the fields inside it; at QA each field is saved once and read back |
| The screen's own tool list drifts from the plugin when a tool is added later | A new tool missing from the screen, or shown as off while agents have it | The test that compares the list with what the plugin registers fails; the project's agent instructions get one line: a new tool is also added to the list |
| A new file is added after all and is missing from the release script's lists | Copy does nothing after the update, or, for a PHP file, the site shows a fatal error | D4: no new file. If one is added, both lists get it in the same pull request, and both archives are built and installed once before merging |
| The administrator warning is permanent for an owner who keeps such a password for other tooling | A warning on every visit that stops being read | D9 is the owner's decision (2026-12-05); the notice names the account, so it is at least specific; a per-account mark is a separate issue |
| The look cannot be checked where the code is written | Overlapping or cut-off parts at narrow widths, found after merge | The layout is accepted as a mockup first; every pull request carries `needs-qa` with screenshots at three widths from a real site |
| The plugin's own style rules meet WordPress's admin styles, which the mockup was never placed next to | A tile, badge or tab that looks different from the mockup, or a WordPress control on the screen that changes its look | D15: every rule is limited to the plugin's wrapper; Phase 4 is checked on a real site with the oldest supported WordPress (6.9) and the current one, at three widths. The mockup's colours were read from WordPress 7.1 |
| Somebody looks for the other plugin's tools on this screen after the update | 19 rows that were in the table are gone | The changelog entry says that the list now shows this plugin's tools only, and why (D8) |
| A WordPress call added where the screens are hooked up breaks the settings test, which stubs very little | The local gate fails with a fatal error | The gate is run before every merge; the test gains the stand-in it needs in the same pull request |
| Copying is refused by the browser on a site without HTTPS | A click with no effect | The script WordPress ships has a fallback; QA tries a plain-HTTP site; the text stays selectable by hand |

## How this ships

Merging to `main` changes no site, and there is no CI: before each merge the author runs the validation gate
locally (the commands in the pipeline configuration, with a WordPress checkout for the scripts that need one).
The gate needs PHP and that checkout; a phase written where they are missing is run through the gate on a machine
that has them, before the merge.

Each phase lands on `main` with an "Unreleased" changelog entry in README and readme.txt. Sites get the change
with the next release, which the owner decides on and runs:

the usual version bump and `bin/release.sh --publish` for the GitHub build, then Plugin Check and the SVN commit
for WordPress.org (README, "Updates and releases"). Specific to this change: screenshots 6 and 7 are retaken at
1280×800 on the local test site in English once Phase 4 is in and go to the SVN assets folder; if a release goes
out between Phase 2 and Phase 4, they are retaken for that release as well.

Nothing has to be migrated, rebuilt or purged: no stored data changes, and the tool list agents see is the same, so
MCP clients need no restart.

Rolling back: the settings saved in the meantime stay valid, because their format does not change. A GitHub-build
site only accepts a higher version, so going back means releasing the previous code under a new, higher number (or
installing the previous archive by hand on one site). On WordPress.org it is the same: a new tag with the previous
code.
