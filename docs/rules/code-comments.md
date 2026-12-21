---
description: When a code comment earns its place, and which comments must never be deleted.
---

# Code comments

<!-- canonical:start — synced from claude-workflow/docs/code-comments.md. Edit there, not here. -->

- **Default to no comment.** Code shows *how*. A comment earns its place only by carrying *why* — a
  non-obvious constraint, a deliberate deviation, a gotcha, a workaround, or the reason a simpler
  version is wrong.
- **Never narrate the code.** No "loop over the users", no restating a name, a type or a signature,
  no `} // end if`.
- **Never narrate the change.** No "updated to", "removed the old", "as requested", "fixed the
  off-by-one". A comment must read correctly to someone who opens the file fresh and never saw the
  diff. Change context belongs in the commit message.
- **Never point at a moving target.** A spec section, a requirements doc, a design doc — all get
  superseded. Encode the substance instead. A ticket number, an RFC, a permalink, or a maintained
  doc at a stable path stays fine as a breadcrumb.
- **A comment must stand on its own with its link cut.** The address survives. What sits behind it
  can change.
- **Apply the razor to every comment you keep, not only to the ones you cut.** "Carries a real
  *why*" and "is worded minimally" are separate judgements. A genuine *why* can still be three times
  too long. Cut the mechanism the code already shows, the consequence of the consequence, and the
  justification of the justification.
- **A block is at most 4 lines, or 8 on a file header or an export's doc.** Split a longer *why*
  beside the lines it governs, or put it in a maintained doc.
- **A one-line summary on a public function or endpoint is fine.** Restating a single clear line
  never is.
- **Never delete a tool directive, a `⚠` line, a cross-repo sync pointer, a `#NNN` breadcrumb, or
  a `shortcut:` marker.** Directives change what a compiler, linter or formatter does. `⚠` is
  this workspace's own load-bearing marker. Nothing but prose enforces the couplings between these
  five repos.
- **A limit you accept is `shortcut: <the limit>, <when to upgrade>`**, one line beside the code it
  limits. One with no trigger is the one that rots.
- **TODOs are fine and need no issue ID.** A TODO is a marker, not a substitute for the work.

<!-- canonical:end -->

## Carve-outs for this repo

⚠ **This repo's comments are its documentation.** `AGENTS.md` says to read the code and comments
first, and points at inline `⚠` comments for the full story behind each trap. The bar for deleting
anything here is far higher than in the TypeScript repos.

⚠ **A `⚠` trap block over the 4-line cap is split, never shortened.** 183 blocks here already run
past the cap, 117 of them `⚠` traps holding the only copy of a story `AGENTS.md` sends the next
reader to. So take the cap's own remedies — move the surplus beside the lines it governs, or into
`docs/implementation-plan.md` — and leave the block over the cap where neither fits. Compressing it
is the one answer that loses something.

- **Never touch `sahaj-atlas.php` lines 1-20.** WordPress core parses that block to register the
  plugin. It looks exactly like a bloated file header.
- **The `@package SahajAtlas` file headers** are a WordPress Coding Standards requirement.
- **The 21 `translators:` comments** in `includes/settings.php` and `includes/diagnostics.php` feed
  WP-CLI's i18n extractor, which reads the comment **immediately preceding** a gettext call and
  ships it into `languages/sahaj-atlas.pot`, built into the release zip by
  `.github/scripts/i18n.sh`. That template is the only context a translator ever gets. Delete one,
  or insert anything between it and its call, and the string ships with no explanation of its
  placeholders.
- **`assets/atlas-page.css` line 4 is a cross-repo contract in a CSS comment.** That the widget
  sizes `<sahaj-atlas>` itself, and overrides a page's height (SahajAtlasWeb#466), lives in
  SahajAtlasWeb's `docs/embedding.md` and in this plugin. CSS has no type system to carry it.

Nothing here catches a mistake for you. There is no formatter, no phpcs and no ESLint — `pnpm lint`
is a syntax check only.
