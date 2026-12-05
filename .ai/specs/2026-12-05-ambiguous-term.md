# ambiguous_term: a term name that fits more than one term is refused

Issue: #71 (part of epic #67) · Status: implemented in one PR (`Closes #71`) · Plugin version at writing: 2.7.2 (unreleased changes on `main`)

## TLDR

`create-draft` and `update-draft` resolve `categories` / `tags` entries (name, slug or ID) to existing terms. A name
that fits more than one term (the same category name under two parents, found while testing `create-term`, #70) was
resolved to whichever term the database returned first, without a word. Now such a call is refused with the new
error code `ambiguous_term`, its `data` lists the candidates, and nothing is saved. An ID or a slug always names one
term and works as before; so does a name that fits exactly one term.

## Decision (taken by the owner, 2026-12-05): refuse, do not warn

The issue offered two ways: refuse with the candidates, or resolve and return a warning that names them.

- **Refuse.** A draft in the wrong category is a wrong result the agent will not notice: agents do not read warnings
  as reliably as they stop on an error, and `update-draft` would overwrite the right categories with the wrong
  ones. The cost of a refusal is one more call with an ID or a slug, which the error hands over. It is also the way
  the plugin treats every other term problem (`unknown_term`), and a refused call saves nothing, so no cleanup.
- Resolving with a warning would have been the additive, backward-compatible option; the owner chose the refusal.

## Behavior

- **Candidates of an entry.** For a string: if the entry already is a slug (`turbo-test`) and a term has that slug,
  that term is the only match (the slug is the exact way to say it). Otherwise the matches are the term whose slug is
  the entry as `sanitize_title()` makes it, plus every term whose name is the entry (compared as the database does,
  case-insensitive, `&` as stored). A name is looked up after the slug-form check, then an all-digit string as an ID
  (a tag may be called "2024", so a name still beats an ID). An integer is an ID.
- **One match** resolves. **More than one** is ambiguous. **None** is unknown (`unknown_term`, as before).
- **Polylang.** With `lang` (the draft's language, or the language of the post for `update-draft`), the terms of that
  language are looked at first and decide alone: one match resolves even if other languages have terms of the same
  name (the rule of #74: the draft-language term beats the translation of another language's term), two matches in
  that language are ambiguous (the language narrows, it does not pick). Only when the language has none, the terms of
  every language are looked at, each through its translation in the language (a term without one drops out). A term
  and its translations are one term, never an ambiguity (the first, by slug match then ID, stands for the group). Without
  `lang`, unpaired terms of one name in two languages are different terms, so ambiguous (before: the first one won).
- **Answer.** Code `ambiguous_term`, message names every ambiguous entry with its candidates and says to send the term
  ID or the slug. `data.ambiguous` is `{ categories: [ { name, candidates: [ { term_id, name, slug, parent, path,
  lang? } ] } ], tags: [...] }`: one row per entry sent, every ambiguous name of the call at once (as `unknown_term`
  lists every missing term). `path` is the names from the root down (`Silnik > Turbo`); `lang` only on Polylang
  sites. With Polylang and `lang`, the candidates are the terms that would be assigned.
- **Both unknown and ambiguous in one call.** The call is refused once. The code stays `unknown_term` (what such a call
  always returned), its `data` carries `ambiguous` as well and its message lists them, so one round trip tells the
  agent everything to fix.
- **Whole call.** The refusal comes from the same step as `unknown_term` (before the first write, in a dry run too), so
  nothing is inserted (`create-draft`) or changed (`update-draft`), whatever the other fields were.

## Impact search: other places that look a term up by name

- `resolve_draft_terms()` is the only place where `create-draft` and `update-draft` turn names into IDs; both go
  through it, so one change covers both. `find_term_in_language()` and the `term_exists()` / backslash branches of
  `find_term_id()` are replaced by `find_term_ids()` and `match_terms()` (one `get_terms()` query per slug and per
  name, the same way for every language).
- `create-term` (`find_existing_term()` after `term_candidates()`) does not have the problem: it only matches terms
  under the same parent (anywhere in a flat taxonomy), where core allows one term of a name, and it answers with the
  term it found (`term`, `matched_by`, `created: false`), not silently. With Polylang and no `lang` it can return the
  first of two unpaired twins, still visibly. Unchanged.
- `set-featured-image`, `find-media`, `link-images` and the rest do not resolve terms.

## Backward compatibility (`BACKWARD_COMPATIBILITY.md`)

- A new error code is additive (the table: "add fields freely"), and `ambiguous_term` is added to its list. No tool,
  field, filter, constant or option changes.
- The *behavior* of the released `create-draft` changes, but only for calls that were ambiguous already: they used to be
  saved with whichever term the database found first, silently; now they are refused. Calls with an ID, a slug, or a
  name of exactly one term behave as before. A caller that relied on the first match must send an ID or a slug.
  Also now ambiguous: a name sent without `lang` on a Polylang site that fits unpaired terms of two languages, and the
  same name when Polylang is switched off while its terms (`seo`, `seo-pl`) remain.
- One side effect in the other direction: a name with `&` (`Fish & Chips`) is found without Polylang too (the lookup
  encodes it as stored, as the Polylang lookup already did), where `term_exists()` missed it unless the slug matched.
- The README says so in the Changelog (Unreleased) and in both tools' `categories` / `tags` rows; `readme.txt` too.
  No version is raised here: the release is the owner's.

## Tests

`tests/create-draft.php` ("A name that fits more than one term is refused") and `tests/update-draft.php`: two categories
of one name under different parents (name → `ambiguous_term`, nothing inserted or written; ID and slug of each work);
names of one term still resolve; case-insensitive name; every ambiguous name listed in both fields; with an unknown name
(`unknown_term` carrying them); dry run; Polylang: a term and its translation are one, two matches in the draft language
are ambiguous, one match in the draft language decides, unpaired twins without `lang` are ambiguous. They fail on the
code before this change (15 and 4 checks). Not covered by the stubs, so checked once on real WordPress 7.1.5 with
MariaDB: `get_terms()` by name and slug, `get_ancestors()`, the `path` and a slug core made (`turbo-test-silnik`).
