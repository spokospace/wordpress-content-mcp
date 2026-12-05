# Mockups: Settings → Spoko Content Editor: tabs under the status, designed look

Spec: .ai/specs/2026-12-05-admin-screens-at-a-glance.md
Decision: D3
Date: 2026-12-05
Previous: .ai/prototypes/2026-12-05-admin-screens-at-a-glance/revision-001
States: typical, first-visit, saved, tools
Verification: passed
Chosen: variant-b (owner, 2026-12-05: the look is accepted; its rules are printed in the page, D15 in the spec)

## The question

Revision 1 answered the arrangement: the owner picked variant B, tabs under the status, because of the tabs. The
owner also asked for an established, consistent style in place of the bare markup of revision 1. This revision
keeps B's arrangement, texts, data and states and asks one thing: **is this the look?** One variant, so there is
nothing to compare side by side except before and after.

## The first screen: before and after

| Revision 1, variant B | Revision 2, variant B |
|---|---|
| ![Variant B in revision 1](extra/revision-001-variant-b-typical-1440-fold.png) | [![Variant B in revision 2](shots/variant-b-typical-1440-fold.png)](variant-b.html) |

| Part | Revision 1 | Revision 2 |
|---|---|---|
| Header | The title | Title, one line saying what the screen is for, and a badge with the adapter's state on the right |
| Warning | WordPress notice, one paragraph | Icon, the lead with the account's name on its own line, the sentence, and a link to the Accounts tab on the right |
| Status | A table of five lines | Five tiles: a small label, the value as the large line, one or two lines of detail, a coloured dot. The tile that needs attention (an administrator account) has a yellow edge and says so in words |
| Tabs | WordPress tab strip | Underlined tabs with counts: Tools 23/24, Accounts 2 |
| Settings | Two form tables | Two cards, Permissions and Media, one row per setting: name on the left; tick box and label, description and the tools it adds (as small code labels) on the right. Publishing is a list of three options with the chosen one tinted and Direct marked "No approval"; both risk texts are notices inside their rows. Save is a row of its own after the last field |
| Tools | Six tables, 2050 px tall | Six cards in three columns (two at 768 px, one on a phone), 1231 px tall: tool name, access as a badge (reads, writes, can replace or delete), On or Off as a badge; an Off tool names its setting underneath, in grey |
| Accounts | A table | A table in a card, the role as a badge, the abilities as a list; the administrator's row is tinted and says "Named in the warning above" |
| Connection | A paragraph and the configuration | The endpoint in a box with Copy, three numbered steps, the configuration in a dark block with its own Copy |

**Recommendation:** take this look for both screens, and decide the stylesheet question below before Phase 4. It
is one voice; the owner decides.

What the look costs, measured from `shots/report.json` (whole pages, the dark mockup bar included):

- The Settings tab is longer: 1920 px at 1440 px (revision 1: 1652), 2178 px at 768 px (1742), 3138 px at 375 px
  (2325). Cards and rows take more room than a form table. The Tools tab is shorter: 1231 px (2050).
- At 1440 px the tabs end 504 px from the top, so a 900 px window still shows Drafts, Categories and tags and the
  start of Publishing, as the spec asks. At 768 px the tabs end at 648 px.
- On a phone (375 px) the tiles take more room than five lines of text: the warning ends at 452 px, the tiles at
  951 px and the tabs at 1019 px from the top, 70 px of that being the mockup bar (revision 1: status at 725 px,
  tabs right under it). A 667 px phone shows the title, the warning and the first tile. If that is too far, the
  tiles could become a plain list below 600 px; not drawn.

## The same as in revision 1

- The arrangement: warnings, status, then four tabs (Settings with Permissions, Media and Save in one form; Tools;
  Accounts; Connection), each tab a page load with a `tab` argument in the address.
- The data and the four states: `typical` (the owner's site: 24 tools, `publish-post` off, two accounts with an
  application password, one of them an administrator), `first-visit` (nothing saved, no application password, 20 of
  24 tools on, no warning), `saved` (after Save) and `tools` (the Tools tab).
- The sentences, except where the new arrangement needed a different cut; those are listed below.
- The frame of wp-admin around the page (toolbar and menu), drawn as in revision 1.

## Made up or left out

- **The look needs a small stylesheet of the plugin's own, and the spec does not allow one today.** The spec says
  "Only WordPress's own admin styles and components (notices, form tables, list tables, the tab strip, buttons)"
  and, in D4, "no new file in the plugin". Tiles, cards, badges, tabs with counts and the option list are none of
  these. The mockup's rules for both screens are about 230 lines. They could be printed inline by the screen itself (no
  new file, so the release lists stay as they are) or shipped as one CSS file (then both lists in
  `bin/release.sh` get it). Either way the spec's "WordPress plugin" section and D4 need a decision before
  Phase 4; Phases 1 to 3 would also change, because they build the status, the tool list and the Agent requests
  texts that this look restyles.
- Colours and type are WordPress's: text `#1d2327`, secondary text `#50575e`, borders `#dcdcde`, page `#f0f0f1`,
  links `#2271b1`, the notice colours (green `#00a32a` on `#edfaef`, yellow `#dba617` edge on `#fcf9e8`), the
  system font stack, 14 px in the content area. Buttons, ticked boxes and the active tab use `#3858e9`, the
  admin colour of WordPress 7.1 (read from `wp-includes/css/buttons.css` of 7.1.5), not `#2271b1`: next to the
  blue of the current menu entry a `#2271b1` button would look like a second, different blue. On WordPress 6.9
  the same rules would follow that version's admin colour. Text on tints uses darker tones than the edge colours
  (`#007017`, `#755100`) so that it passes the contrast check. No WordPress stylesheet is copied.
- Texts that are new or cut differently, all proposals: the line under the title; the badge "MCP Adapter active";
  the link "Review accounts" in the warning; the tile values ("Active", "Approval", "Edits held" or "Not held",
  "2 accounts" or "None yet", "23 of 24 on") with the status sentences split into value and detail; the counts on
  the tabs; "Default" and "No approval" on the publishing options (revision 1: "(default)" in the sentence); the
  "Adds …" lines taken out of the descriptions; "Saves Permissions and Media together." next to Save; "can
  replace or delete" as the access of a tool (revision 1: "writes, can replace or delete content"); "Named in the
  warning above"; the empty Accounts tab ("No accounts yet"); "Endpoint" and "MCP client configuration" as labels,
  and the connection paragraph cut into three steps.
- A second Copy button, for the endpoint. D4 names one copy button; the same clipboard script serves both.
- Tick boxes, not switches: a switch reads as "applies at once", and these apply only after Save.
- Save is not sticky. A Save bar that stays at the bottom of the window was tried and taken out: it covered the
  row being read, and in a full-page picture it lands in the middle of the page. It is one CSS rule if wanted.
- The tint on the chosen publishing option follows the radio button through a CSS `:has()` rule, with no script.
  The option rows can be clicked anywhere.
- Invented: the addresses (`blog.example.com`, `www.example.com`) and the logins (`marta`, `content-agent`,
  `pawel`). From the owner's site and the spec: 24 tools in six groups, MCP Adapter 0.7.2, the role "MCP editor".
- What a click does: Save shows the saved state and sends nothing. Both Copy buttons put their text on the
  clipboard and write "Copied". Links to a profile, to Users and to the settings show a dark note in a corner and
  go nowhere. Tick boxes and radio buttons can be changed; nothing else reacts, as in the product (D4).
- `tools` is not a state of the data; it exists so that the Tools tab has a screenshot. The Accounts and Connection
  tabs are not states either; their pictures below were taken by hand with the same tool and are in `extra/`.
- Not drawn: the adapter missing or Direct in effect (a second and third warning, a red badge in the header), a
  field locked in wp-config.php, a refused media address, a long accounts list, a Polish admin, the page with
  requests waiting (their tables would stand under the two cards at full width).
- The pictures of revision 1 in `extra/` are copies of that revision's first screens.

## The extra page: Agent requests with nothing waiting

[agent-requests.html](agent-requests.html), in the same look: the title with the plugin's name and the settings
link under it, then the two kinds of request as two cards side by side (one under the other below 900 px). Each
card has an On or Off badge, says how a request arrives and what the person can do with it, and has its own
empty state ("Nothing waiting" and one line). A kind that is off is a grey card without an empty state. States as
in revision 1: `both-on`, `publishing-off`, `both-off` (a notice says that no request can arrive) and
`no-settings-access` (an Editor: no settings link, no Settings in the menu).

| Revision 1 | Revision 2 |
|---|---|
| ![Agent requests in revision 1](extra/revision-001-agent-requests-both-on-1440-fold.png) | [![Agent requests in revision 2](shots/agent-requests-both-on-1440-fold.png)](agent-requests.html) |

| publishing-off | both-off | no-settings-access |
|---|---|---|
| ![Agent requests, publishing off](shots/agent-requests-publishing-off-1440.png) | ![Agent requests, both kinds off](shots/agent-requests-both-off-1440.png) | ![Agent requests, no access to the settings](shots/agent-requests-no-settings-access-1440.png) |

`both-on` at [375 px](shots/agent-requests-both-on-375.png) and [768 px](shots/agent-requests-both-on-768.png).

## Screenshots

Full pages: every state at 1440 px, the first state also at 375 and 768 px, in [shots/](shots/). Page heights and
axe findings: [shots/report.json](shots/report.json).

| typical (Settings tab) | first-visit | saved | tools (Tools tab) |
|---|---|---|---|
| ![typical](shots/variant-b-typical-1440.png) | ![first-visit](shots/variant-b-first-visit-1440.png) | ![saved](shots/variant-b-saved-1440.png) | ![tools](shots/variant-b-tools-1440.png) |

| Accounts tab | Accounts tab, first visit | Connection tab |
|---|---|---|
| ![Accounts tab](extra/variant-b-tab-accounts-1440.png) | ![Accounts tab on a first visit](extra/variant-b-tab-accounts-first-visit-1440.png) | ![Connection tab](extra/variant-b-tab-connection-1440.png) |

| typical, 768 px | typical, 375 px | Tools tab on a first visit, 375 px | Accounts tab, 375 px | Connection tab, 375 px |
|---|---|---|---|---|
| ![typical at 768 px](shots/variant-b-typical-768.png) | ![typical at 375 px](shots/variant-b-typical-375.png) | ![Tools tab on a first visit at 375 px](extra/variant-b-tab-tools-first-visit-375.png) | ![Accounts tab at 375 px](extra/variant-b-tab-accounts-375.png) | ![Connection tab at 375 px](extra/variant-b-tab-connection-375.png) |

## Checks

Done on 2026-12-05 in Chrome on Windows (headless), from the files on disk.

- `check-prototype.mjs`: clean. `shots.mjs`: 14 screenshots; axe (WCAG 2.0 and 2.1, A and AA, at 1440 px) reports
  no violation in the four states of the variant and the four of the extra page. The same run on the Accounts tab
  (typical and first visit), the Connection tab and `index.html`: no violation.
- The pictures were opened after each of three rounds of changes (the first screen first, then the full pages,
  375 px too), and the changed ones again after the last small changes. Found and fixed:
  - Save as a bar stuck to the bottom of the window covered the publishing options, and in the full-page pictures
    it lay across the middle of the page. Now a row after the last field.
  - The dot of the wide tile sat in the middle of the tile at 768 px, and its label stood lower than the others at
    1440 px.
  - At 375 px the content kept its desktop margins and the Connection tab was cut off at the edge. Now 16 px
    margins, and the four tabs with their counts fit in one line.
  - The intro of the Accounts tab stood beside its heading instead of under it; the closing note of Connection
    touched the configuration; on a phone the configuration was squeezed beside the step numbers.
  - Lines were too long at 1440 px: 158 characters in the warning, 104 in a help text, and 114 on the Agent
    requests cards at 768 px. Text blocks are now narrower. Measured on the final files: the longest line on the
    settings screen (all states and tabs) has 97 characters at 1440 px and 96 at 768 px; on Agent requests it is
    the intro under the title with 104, kept in one line so that the settings link does not break.
  - On short pages the dark menu ended above the bottom of the window.
- Width: no page is wider than the screen at 320, 375, 768 and 1440 px. Measured on the final files for the four
  states, for the Accounts and Connection tabs in `typical` and `first-visit`, for the four states of the extra
  page and for `index.html`. The tab row does not scroll at 375 px.
- Keyboard only, at 1440 px: from the mockup bar, Tab reaches in this order the administrator's link, "Review
  accounts", the four tabs, Drafts, Categories and tags, the publishing options (arrow keys move between them),
  Published posts, Upload, the media address and Save: 13 stops, each with a 2 px outline. Enter on Save shows
  "Settings saved.". Enter on the endpoint's Copy and Space on the configuration's Copy write "Copied"; the
  clipboard then held the endpoint, and the configuration as valid JSON. That text was not byte-for-byte the
  block's text (not looked into; probably Windows line ends).
- Mouse: each tab loads its panel and is marked as the current page; "Review accounts" opens the Accounts tab; a
  click anywhere on a publishing option picks it; a link to a profile shows the mockup's note.
- Not checked: a screen reader (the tiles, the counts on the tabs, "Copied", the badges), Firefox and Safari,
  touch on a real phone, the pages with JavaScript off, Windows high-contrast mode, the Tools tab at 768 px (two
  columns by the rule; no picture was opened), and these rules next to the real WordPress styles inside wp-admin.

## How to look at it

Open `index.html` from this folder in a browser. Nothing is installed and nothing loads from the network.
