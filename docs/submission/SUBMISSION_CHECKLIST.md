# Submission Checklist — COD Rulebook 1.0

## Before you upload (all done in-repo unless marked Manual)

- [x] Slug `cod-rulebook` free (re-checked 2026-12-14; re-check once more on upload day — slugs go fast).
- [x] `readme.txt`: Contributors filled (Q2), ≤5 tags, ≤150-char short description, FAQ incl. Smart COD migration, 4 screenshots, changelog.
- [x] `bash scripts/check-readme.sh` green (Stable tag == plugin version).
- [x] `bash scripts/sweep.sh` green (I7/I8/I9).
- [x] `npm run plugin-check` green — 0 errors, 0 warnings, Plugin Repo category (run before build-zip: the zip itself trips the compressed-files check).
- [x] `bash scripts/build-zip.sh` green — zip under 10MB with complete file list incl. `blocks/build/`.
- [x] `bash scripts/fresh-install-check.sh` green — clean-site activate + engine + HTTP smoke, no fatals.
- [x] [Readme validator](https://wordpress.org/plugins/developers/readme-validator/) run 2026-12-14 via the GitHub raw URL: **0 errors**; only warning is the `nitishagar` contributor not existing on WP.org yet (resolves with Q2), plus optional Upgrade-Notice/donate-link notes.
- [ ] Manual: eyeball `assets-src/` banner, icon, and 4 screenshots at full size.

## Account (Manual)

- WordPress.org account with **2FA enabled** (required for plugin committers).
- Username recorded in `readme.txt` Contributors: `________________`.
- SVN access uses the same account; the first commit needs the approval email's repo URL.

## Upload (DONE 2026-12-14, driven by agent with user credentials)

1. [x] Uploaded `cod-rulebook-1.0.0.zip` at https://wordpress.org/plugins/developers/add/ as `nitishagar`.
2. [x] Confirmation email sent by WP.org; queue position 558 awaiting first review.
3. [x] Slug change requested and granted: `cod-rulebook`.
4. [ ] Reviewer replies: answer within **7 days** (replies go to nitishagar@gmail.com, subject `[WordPress Plugin Directory] Review in Progress: COD Rulebook for WooCommerce` — check spam, whitelist plugins@wordpress.org).
5. [ ] After approval, check out the SVN repo and commit (see below). NOTE: SVN committing needs 2FA enabled on the account — enable it before approval lands.

## SVN first commit + assets (after approval)

```sh
svn checkout https://plugins.svn.wordpress.org/cod-rulebook wpsvn
cd wpsvn
# trunk/ gets the ZIP CONTENTS (not the zip, not the repo):
unzip -o ~/repos/learn/cod-rulebook/cod-rulebook-1.0.0.zip -d trunk/
# assets/ gets the listing visuals, renamed to directory names:
cp ~/repos/learn/cod-rulebook/assets-src/banner-1544x500.png assets/banner-1544x500.png
cp ~/repos/learn/cod-rulebook/assets-src/icon-256x256.png assets/icon-256x256.png
cp ~/repos/learn/cod-rulebook/assets-src/screenshot-1.png assets/screenshot-1.png
cp ~/repos/learn/cod-rulebook/assets-src/screenshot-2.png assets/screenshot-2.png
cp ~/repos/learn/cod-rulebook/assets-src/screenshot-3.png assets/screenshot-3.png
cp ~/repos/learn/cod-rulebook/assets-src/screenshot-4.png assets/screenshot-4.png
svn add trunk assets --force
svn commit -m "1.0.0: COD fee, hide-rules, Smart COD import"
```

## Tag / release flow (1.0.1+)

```sh
cd wpsvn
svn update
svn copy trunk tags/1.0.1
# Bump Stable tag in trunk/readme.txt AND tags/1.0.1/readme.txt,
# bump Version in both plugin headers, keep them equal, then:
svn commit -m "Tag 1.0.1"
```

Wait ~15 minutes for the directory + language packs to refresh, then verify
the listing page, the download, and one clean install.
