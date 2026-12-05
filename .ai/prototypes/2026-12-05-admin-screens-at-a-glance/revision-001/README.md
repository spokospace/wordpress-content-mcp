# Mockups: Settings → Spoko Content Editor: section menu, tabs or folds

Spec: .ai/specs/2026-12-05-admin-screens-at-a-glance.md
Decision: D3
Date: 2026-12-05
States: typical, first-visit, saved, tools
Verification: incomplete
Chosen: variant-b (owner, 2026-12-05: "B mi się podoba ze względu na tabs"; the look is reworked in revision-002)

## The question

How are the groups of the settings screen (Permissions, Media, Tools, Accounts, Connection) laid out under the
warnings and the status: on one page with a one-line section menu, in tabs, or on one page with the two reference
parts folded shut? The spec leaves it to the owner (D3) because the answer depends on how the page feels with the
real amount of content: 24 tools in six groups, two accounts, one warning. Words could not show how long the page
gets, what a phone shows first, and what one click costs in each layout.

## Variants: the first screen of each

| A: one page with a section menu | B: tabs under the status | C: one page with two folds |
|---|---|---|
| [![A](shots/variant-a-typical-1440-fold.png)](variant-a.html) | [![B](shots/variant-b-typical-1440-fold.png)](variant-b.html) | [![C](shots/variant-c-typical-1440-fold.png)](variant-c.html) |

**The first screens do not tell the variants apart.** A and C are the same picture, and B differs from them by
one line (tabs in place of the menu). The three layouts the spec names for D3 differ below Save: what follows it,
and how long the page is. The pictures that show the difference are the full pages under "Screenshots", rows
`typical` and `tools`.

All heights are whole pages from `shots/report.json`. They include the dark mockup bar (40 px at 768 and 1440 px,
70 px at 375 px), which the product does not have.

| Variant | What the person sees first | Better at | Worse at |
|---|---|---|---|
| [A](variant-a.html) | The warning, the status and a line of five links (Permissions, Media, Tools, Accounts, Connection), then the start of Permissions | Everything is on the page: one menu link (the 4th Tab stop) or one scroll reaches any group, the browser's search finds any tool name, and nothing typed into the form is lost on the way. No script, no new page address. | The longest page: 3973 px at 1440 px (about four and a half windows of 900 px), 5430 px at 375 px. Accounts and Connection start below about 1400 px of tool tables. The menu stays at the top, so the way back from Tools is a scroll. At 375 px the menu takes two lines. |
| [B](variant-b.html) | The warning, the status and four tabs (Settings, Tools, Accounts, Connection), then the start of Permissions; each tab is a page load | The shortest pages: the Settings tab is 1652 px at 1440 px and ends right after Save; the Tools tab is 2050 px. One thing per tab. The four tabs fit one line at 375 px. | Every tab is a page load that starts again at the title: at 375 px the warning, the status and the tabs take about 720 px before the tab's content. A switch changed and not yet saved is lost when another tab is opened. The browser's search does not find a tool from the Settings tab. The settings address gets a `tab` argument. |
| [C](variant-c.html) | The same first screen as A; further down, Tools and Connection are folded shut until opened (the browser's own fold) | Half the length of A while everything stays on one page: 2016 px at 1440 px, 2974 px at 375 px. Accounts is one short scroll after Save. No script, no new page address. | The tool list is one more step away: the menu link lands on the closed fold, and a second click or key press opens it (3453 px at 1440 px once open). On a first visit the status points to Connection, and that link also lands on a closed fold. Both folds are shut again after Save. |

The same in all three, so it does not decide anything (positions measured from the top of the mockup, its bar
included): at 1440 px the title, the warning and the five status lines end at 425 px, the menu at 470 px (A, C)
and the tabs at 484 px (B), so a 900 px window also shows Drafts, Categories and tags and the three Publishing
options. At 768 px the menu or tabs end at about 515 px. At 375 px the status ends at 725 px, which is 655 px
without the bar: a 667 px phone shows the title, the warning and the five status lines, and the menu or tabs
come with the first scroll. In the mockup the bar stays at the top while the page scrolls and takes 70 px of a
phone's screen; the product has no such bar. Save ends about 1570 px down at 1440 px in every variant (the 13th
Tab stop after the bar in A and C, the 12th in B).

**Recommendation:** A. Its extra length lies entirely below Save, where it costs the two frequent visits nothing
(reading the status, changing a switch), and it is the only layout in which every answer is on the page without
a click, a page load or a lost unsaved change. C is the second choice if the long page bothers more than one
extra click on the tool list. This is also the spec's recommendation; the mockups did not turn up a reason against it.

## The same in every variant

- Every text: the warning, the five status lines, the labels and help texts of the six fields, both notices next
  to their fields, the tool groups with their counts, the accounts table, the connection steps and configuration.
- The order: warnings, status, then Permissions, Media and Save in one form, then Tools, Accounts, Connection.
- The data and the four states:
  - `typical`: the owner's site as the spec gives it (24 tools, `publish-post` off, two accounts with an
    application password, one of them an administrator, one warning, Approval, edits held, upload on).
  - `first-visit`: nothing saved and no application password. No warning; the status says that no client can
    connect and points to Connection; 20 of 24 tools are on, because holding edits and upload are off by default.
  - `saved`: `typical` after Save, with WordPress's "Settings saved." notice.
  - `tools`: the moment somebody looks up a tool. A: the same page, moved to the tool list. B: the Tools tab.
    C: the Tools fold opened.
- The look: colours, sizes and spacing of WordPress 7.1 admin, the simplified toolbar and menu around the page.

## Made up or left out

- Invented: the addresses (`blog.example.com`, `www.example.com`) and the logins (`marta`, `content-agent`,
  `pawel`). From the owner's site and the spec: the numbers above, MCP Adapter 0.7.2, the role name "MCP editor",
  the filter on the media address. The first-visit numbers follow from the plugin's defaults in the code.
- The sentences are proposals. The spec says what the status, the warnings, the notices and the shorter help
  texts must tell, not their words. They are equal in every variant and are not part of D3; Phases 2 to 4 settle
  them.
- Also not part of D3 and chosen only to have something to show: a warning notice for the risk of Direct and an
  information notice for the limit of holding edits; the tool list as six small tables with the columns Tool,
  Access and Now; "Off. Setting: …" as the wording for a tool that is off. A denser tool list would shorten A and
  the opened C by the same amount.
- The variants are the three the spec names for D3; none was chosen here. By the skill's rule that variants differ on
  the first screen, A and C count as one: they only differ after Save.
- `tools` is not a state of the data. It was added so that B's Tools tab and C's opened fold have a screenshot.
  B's Accounts and Connection tabs and C's Connection fold have none; they are one click away in the mockup.
- What a click does: Save shows the saved state and sends nothing. Copy really puts the configuration on the
  clipboard and writes "Copied". Links to a profile, to Users and to the settings show a dark note in a corner and go
  nowhere. Checkboxes and radio buttons can be changed; nothing else reacts, as in the product (D4).
- Variant A's menu is not sticky, as the spec describes it. Variant C's menu link goes to the fold itself, which
  every browser leaves closed. Some browsers open a fold when a link points at something inside it; the mockup
  does not rely on that and it was not tested.
- Not shown, because it looks the same in all three: several warnings at once (adapter missing, Direct), a field
  locked in wp-config.php, a refused media address, a long accounts list (it lengthens A, C and B's Accounts tab),
  a Polish admin. The page for a single request is out of the spec's scope.
- The toolbar and menu of wp-admin are a picture with fewer entries than the owner's site and without icons.
  Checkboxes and radio buttons are the browser's own in WordPress's colour.
- The styles are new rules written with the values read from WordPress 7.1.5 (`wp-admin/css`,
  `wp-includes/css/buttons.css`); no WordPress stylesheet is copied, because WordPress is GPL and this
  repository is MIT.

## The extra page: Agent requests with nothing waiting

[agent-requests.html](agent-requests.html) is the one mockup of the empty Posts → Agent requests page that the
spec asks for, for the wording. It is not a variant and has no part in D3. Its states: `both-on` (the owner's
site), `publishing-off`, `both-off` (the page says that no request can arrive) and `no-settings-access` (an Editor:
no link to the settings). Made up here: the two headings, the order (publish requests first; today the held edits
come first) and every sentence.

| both-on | publishing-off | both-off | no-settings-access |
|---|---|---|---|
| ![Agent requests, both kinds on](shots/agent-requests-both-on-1440.png) | ![Agent requests, publishing off](shots/agent-requests-publishing-off-1440.png) | ![Agent requests, both kinds off](shots/agent-requests-both-off-1440.png) | ![Agent requests, no access to the settings](shots/agent-requests-no-settings-access-1440.png) |

`both-on` at [375 px](shots/agent-requests-both-on-375.png) and [768 px](shots/agent-requests-both-on-768.png).

## Screenshots

Every state at 1440 px; the first state also at 375 and 768 px. All of them: [shots/](shots/).

| | A | B | C |
|---|---|---|---|
| typical | ![A, typical](shots/variant-a-typical-1440.png) | ![B, typical](shots/variant-b-typical-1440.png) | ![C, typical](shots/variant-c-typical-1440.png) |
| typical, 768 px | ![A, typical, 768 px](shots/variant-a-typical-768.png) | ![B, typical, 768 px](shots/variant-b-typical-768.png) | ![C, typical, 768 px](shots/variant-c-typical-768.png) |
| typical, 375 px | ![A, typical, 375 px](shots/variant-a-typical-375.png) | ![B, typical, 375 px](shots/variant-b-typical-375.png) | ![C, typical, 375 px](shots/variant-c-typical-375.png) |
| first-visit | ![A, first-visit](shots/variant-a-first-visit-1440.png) | ![B, first-visit](shots/variant-b-first-visit-1440.png) | ![C, first-visit](shots/variant-c-first-visit-1440.png) |
| saved | ![A, saved](shots/variant-a-saved-1440.png) | ![B, saved](shots/variant-b-saved-1440.png) | ![C, saved](shots/variant-c-saved-1440.png) |
| tools | ![A, tools](shots/variant-a-tools-1440.png) | ![B, tools](shots/variant-b-tools-1440.png) | ![C, tools](shots/variant-c-tools-1440.png) |

## Checks

Done on 2026-12-05 in Chrome on Windows, from the files on disk.

- `Verification: incomplete`, for one reason: the skill asks that the first screens tell the variants apart, and
  these do not (see the top of this file). Everything below was checked and is clean.
- `check-prototype.mjs`: clean, for the three variants, `index.html` and `agent-requests.html`. `shots.mjs`:
  28 screenshots (21 of the variants, 7 of the extra page); axe (WCAG 2.0 and 2.1, A and AA, at 1440 px) reports no
  violation in any page and state. An
  earlier run reported `color-contrast` on the tool names inside grey help texts (eight places); they got a
  darker colour and the shots were taken again.
- The pages were built on the skill's first templates (yellow bar) and every screenshot of that build was opened
  and read, the tall ones in parts. Found and fixed then: the login `content-agent` broke over two lines in the
  accounts table. The pages were then rebuilt on the skill's current templates; only the mockup bar, its script
  and the note for outside links changed. Of this second build the three first screens and the measurements
  below were checked again; the other pictures were not opened a second time.
- Not changed: at 375 px the configuration wraps inside its box, and long tool names break at a hyphen. At
  1440 px the dark mockup bar sits directly on the dark WordPress toolbar and is hard to tell from it.
- Width: no page is wider than the screen at 375 px. Measured for the three variants in `typical`, for A in
  `first-visit` and `saved`, for B's Tools, Accounts and Connection tabs, for C with both folds open, for the four
  states of the extra page and for `index.html`.
- Heights and positions in this file are measured on the second build (`shots/report.json` for whole pages; the
  positions of the status, the menu or tabs and Save in windows of 375×667, 768×1024 and 1440×900 px).
- Keyboard only, at 1440 px, in each variant: Tab reaches the administrator's link (2 px outline measured there),
  the Tools menu link or tab, Save and Copy; the number of stops up to Save is one per link and field before it.
  Enter on the menu link moves to Tools (A, C); Enter on the Tools tab loads it and marks it as the current
  page (B); Enter opens the Tools fold and Space closes it (C). Enter on Save shows "Settings saved.". Enter and
  Space on Copy write "Copied", and the clipboard then holds the configuration. On a first visit the status link
  reaches Connection in A and B and stops at the closed fold in C.
- With JavaScript off each variant shows its whole content (B shows all four tab contents one after another; C's
  folds still open, they are the browser's own).
- Not checked: a screen reader (what is announced for the tabs, the folds, "Copied" and "Off"), Firefox and
  Safari, touch on a real phone, and the real WordPress styles next to these rewritten ones.

## How to look at it

Open `index.html` from this folder in a browser. Nothing is installed and nothing loads from the network.
