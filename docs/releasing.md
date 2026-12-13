# Releasing: rollback

Merging a version bump to `main` is the release (`.github/workflows/release.yml`). A site already
running a release that carries `sahaj_atlas_force_auto_update()` installs the new one by itself at
its next update check, within a day. A site on an older release takes one update by hand first,
and installs by itself from then on. There is no hold and no staging in the plugin: whatever is
published reaches all 13 sites. So the only gate is CI before the merge, which boots the zip it
builds (`pnpm test:zip`, `tests/zip.mjs`), and the only undo is a newer release.

## Rolling back a bad release

WordPress never offers a lower version, so the way back is a **newer** release that carries the
old code. Below, `<bad>` is the release being undone, `<previous>` the one before it, and `<next>`
the patch above `<bad>`. ⚠ Placeholders on purpose: this procedure named 0.3.5 until 0.3.5
became a real release, and step 1 then read as an instruction to draft a good one.

1. **Stop new sites picking it up.** Convert the bad release to a draft:
   `gh release edit v<bad> --draft`. A draft is never offered, and
   `releases/latest/download/sahaj-atlas.zip` goes back to the previous release. The tag stays, so
   the next version must still be higher than the bad one.
2. **Prepare the fix.** Branch from `main`. Either revert the bad change
   (`git revert <commit>`, leaving the `chore(release)` bump in place), or restore the previous
   release's files without its workflows:
   `git restore --source=v<previous> --staged --worktree -- . ':(exclude).github'`, then delete
   files `git diff --stat v<previous>` shows were added since.
3. **Bump the version** the way any release does, to `<next>`, in
   `sahaj-atlas.php` (twice), `blocks/embed/block.json`, and `readme.txt` (Stable tag and a
   changelog entry). The PR's package check tells you which one was missed.
4. **Merge the PR** once CI is green. The release publishes itself, and every
   site, including those that took the bad release, installs it at its next check.

Sites that never took the bad release install `<next>` and nothing else.

### One site, by hand

A site that cannot wait for the fix can go back to the previous version itself: download
`sahaj-atlas-<version>.zip` from that release, then on **Plugins > Add New > Upload Plugin**
choose "Replace current with uploaded". With WP-CLI:
`wp plugin install <zip-url> --force`. Its settings are kept.

Do this only once step 1 has drafted the bad release. A draft is not the latest release, so the
downgraded site is offered nothing, and it takes `<next>` by itself once that publishes. While
the bad release is still published, a downgraded site installs it again within a day: the
Plugins screen's auto-update toggle cannot hold a site back, only drafting the release can.
Going back past the release that added `sahaj_atlas_force_auto_update()` is the exception — that
site takes `<next>` by hand.
