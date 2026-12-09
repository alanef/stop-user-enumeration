# Combined Verification Report: PLUGINS_SMALL-54

**Issue:** SUE: username-exposure audit and fixes (display name, nickname, author slug)
**Date:** 2026-12-09
**Commit:** c10d316

## Executive Summary

| Review | Status |
|--------|--------|
| Commit Integrity | passed |
| Code Review | PASS after fixes |
| Acceptance Review | PASS (6 of 6 scope items, 4 of 4 acceptance criteria) |
| Browser-Test Gate | passed: HTTP surface gate, admin and logged-out, PHP 7.4.33 and 8.4.28 |
| Contract Sync | not-applicable |
| **Overall** | **APPROVED** |

## Commit Integrity

The design commit 8fc0aaf resolves and is reachable from `feature/PLUGINS_SMALL-54`. The implementation is one commit, f151110.

## Code Review Findings

An independent code review and an independent security scan were run before release. Between them they found:
- two issues in request handling and input sanitising;
- a 50-character slug limit not being respected for long non-Latin names;
- smaller robustness and usability items.

All were fixed before this commit, each with a test seen red and a call-site mutation caught by the suite. Detail is in YouTrack PLUGINS_SMALL-54.

Accepted, not changed:
- The audit runs on each settings and Site Health load. It is capped at 2,000 users, with user meta primed per batch.

## Can the evidence fail?

Positive controls on the same path:
- **Fix handler:** an administrator succeeds on the same call that fails for a bad nonce and for a subscriber.
- **Bulk action:** succeeds when the request is valid.
- **Old slug:** a positive control on the new slug.

Call-site mutations, against the full suite (79 tests; 83 after c10d316):
- each guard is caught by its own test: fix nonce, capability, the slug setting, the insert-only guard, Site Health warning, and the review fixes;
- in each run, the surviving tests cover unrelated behaviour.

## Acceptance Review

| Criterion | Evidence | Result |
|-----------|----------|--------|
| Audit lists every case | Dev site, one user per case: display name equal to or containing the login, nickname equal, slug equal, "administrator", site name, domain label, email local part. All are listed; a clean control is not | PASS |
| Fixes capability-checked and nonce-protected | Unit tests for each fix path, plus live HTTP checks | PASS |
| No new leak of the login | Site Health shows counts only (test and page check). No REST or redirect added. The old slug gives a 404 identical to an unknown slug. The user-new.php data holds no logins | PASS |
| Live WP major; surface gate on lowest and highest PHP | WP 7.2. HTTP gate (admin and logged-out) on PHP 8.4.28 and 7.4.33, debug.log empty. PHPUnit on 7.4.33 and 8.4.28. Plugin Check clean apart from `.distignore` (a dev file) | PASS |

**Upgrade and fresh install (c10d316):** on an existing install, the setting that removes author names from page and comment classes stays off after upgrade; on a fresh install it is on. New-user protection is on in both cases.
- **Unit tests:** an upgrade from 1.8.0-shaped options and a fresh install through the activator, plus the audit note. Four mutations, each caught.
- **Dev site over HTTP, upgrade shape:** classes kept, box unticked, the audit note shown.
- **Dev site over HTTP, fresh install:** options written with class removal on, classes removed, no note.
- **Gate:** the PHP 8.4 surface gate passes at c10d316. The PHP 7.4 HTTP gate ran at the earlier code and is re-run at release with `wp-env-php74.sh`.

**Settings-page fixes:** following a fix link from the Usernames audit returns to the settings page with the result notice.

**BuddyPress 14.5.7 and bbPress 2.6.23:** member and profile URLs follow the new slug. The old `/members/<login>/` returns a 404 identical to an unknown slug. No skip is needed.

**PHP 7.4 environment:** the wp-env PHP 7.4 image no longer builds, because the Debian bullseye security packages return 404. For this gate:
- the wp-env web container was stopped;
- the cached stock `wordpress:php7.4` image ran on port 8800 with the same mounts, network and database;
- the HTTP gate ran;
- the wp-env container was restarted.

The boilerplate fix belongs to PLUGINS Manager.

## Browser-Test Gate

passed. The rendered HTML was checked over HTTP on both PHP versions, admin and anonymous, for every surface: classes, notices, links and their confirm prompts, the script and Site Health.

## Commit Range Covered

**Commit range covered:** `8fc0aaf..c10d316` (on develop)

| SHA | Subject |
|-----|---------|
| 8fc0aaf | docs(PLUGINS_SMALL-54): approved design for username audit and fixes |
| bcd489d | docs(PLUGINS_SMALL-54): implementation plan |
| f151110 | feat(PLUGINS_SMALL-54): username audit, Site Health check and fixes |
| c10d316 | feat(PLUGINS_SMALL-54): author class removal on for new installs only |

No out-of-range commits. The evidence commit that follows changes only `.sdlc/`.

---
Verified by: AI Assistant
Date: 2026-12-09
