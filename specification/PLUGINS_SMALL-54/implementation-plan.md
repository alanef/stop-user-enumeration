# PLUGINS_SMALL-54: implementation plan

Follows the approved `design.md`. Target: SUE 1.9.0.

## Files

| File | Change |
|---|---|
| `includes/class-username-exposure.php` (new) | Pure logic, no hooks: `normalise()`, `exposes_login()`, `is_obvious_login()`, `user_exposure()`, `safe_slug()` (HM rule), `random_slug()`, `unique_slug()`, `display_name_for()`, `community_plugins_active()`, `scan_users()` (batched, capped). |
| `includes/class-user-names.php` (new) | Hooks: creation (`wp_pre_insert_user_data`, `insert_user_meta`), class filters, profile notice, `admin-post` fix handlers, users.php bulk action, user-new.php warning (script + after-create notice), Site Health test. |
| `admin/js/user-new.js` (new) | Live warning under Username on user-new.php. |
| `includes/class-core.php` | Wire `User_Names` hooks through the loader. |
| `admin/class-admin-settings.php` | Three toggles (defaults on/on/off) in Options; `sanitize_settings`; new "Usernames" audit meta box (links only, as the settings page is already a form). |
| `stop-user-enumeration.php`, `readme.txt`, `changelog.txt` | Version at release only; `= Unreleased =` entries now; readme features + FAQ. |
| `includes/vendor/composer/autoload_classmap.php` | Regenerated (`composer dump-autoload` in the plugin dir; classmap autoload). |
| `tests/test-username-exposure.php`, `tests/test-user-names.php` (new) | See Tests. |

## Rules settled while planning

- **Defaults on upgrade:** no migration. New keys are read with their own default
  (`sue_get_option( 'new_user_hide_login', 'on' )`), and the settings form renders missing keys
  with the same defaults. Saving the form writes explicit values, as for the existing keys.
- **Display name at creation:** first and last name when set **and** it does not expose the login;
  otherwise "Author". Login `alan` with "Alan Fuller" contains the login as a token, so it is
  replaced, consistent with the audit flagging it. A supplied display name or nickname that does
  not expose the login is kept.
- **Slug (HM rule):** lowercase; `.`, `_`, `-`, space are separators. The candidate
  (`sanitize_title( display name )`) is safe only when, with separators removed, it neither
  contains the login or email local part nor shares any 3-character substring with either. The
  neutral "Author" never becomes a slug. Otherwise `author-` + 8 random `[a-z0-9]`, rechecked
  against the same rule and for uniqueness.
- **BuddyPress / bbPress:** both resolve member/profile URLs from `user_nicename` at request time,
  so a slug chosen at insert should simply become their URL. Verified with both active in the dev
  site. If it breaks, the creation-time slug change skips when either is active (filter
  `stop_user_enumeration_change_slug_on_create`) and the audit says why. Display-name part always on.
- **Fix actions:** nonce'd links to `admin-post.php` (`sue_fix_user`, `what=name|slug`), nonce
  `sue_fix_user_<id>`, `current_user_can( 'edit_user', $id )`. Logic in a testable method that
  returns a result; the admin-post wrapper only redirects. `slug` refused unless
  `allow_slug_change` is on; it also fixes display name and nickname (issue item 5). Slug link has
  a JS confirm with the warning.
- **Bulk:** `bulk_actions-users` adds "Change author URL" when `allow_slug_change` is on; core
  checks the `bulk-users` nonce before `handle_bulk_actions-users`; each user checked for
  `edit_user`; changed and skipped counts in the redirect.
- **Scan cap:** audit and Site Health scan administrators, editors and authors first, then
  everyone else, up to 2,000 users, with selected fields only; when capped they say "checked
  2,000 of N".
- **Site Health:** direct test, counts only, never logins; nothing added to debug information.
- **user-new.php:** script localised with the obvious list (fixed words, site title, host labels)
  and compares live with the Email field; after creation a notice (via a short-lived user meta
  flag on the creating admin) if the login is obvious. No username in the notice.

## Tests (each seen RED first)

1. `test-username-exposure.php`: normalise; exposes equal / case / separators / token / short
   login equality-only; obvious logins (fixed word, site title, host label, email local part);
   `safe_slug`: `alan` + "Alan Fuller" → random; `jsmith` + "John Smith" → random (shared `smi`);
   `bob` + "Carol Jones" → `carol-jones`; email local part shared → random.
2. `test-user-names.php`:
   - creation on: display name, nickname, nicename don't expose; two colliding users get
     different nicenames; explicit safe display name kept;
   - creation off: core values (positive control on the same `wp_insert_user`);
   - update never changed;
   - body/comment classes removed when on, present when off; `byuser`, `bypostauthor` kept;
   - fix handler: bad nonce rejected; subscriber on another user rejected; admin succeeds on the
     same call; subscriber fixing self succeeds; `slug` refused when setting off;
   - after slug change: old `/author/<old>/` is 404 and `redirect_canonical` gives nothing, same as
     `/author/never-existed/`; new slug resolves (`is_author()`);
   - Site Health result text contains no login; status `recommended` vs `good`.

## Gate

`composer run check`, full PHPUnit on WP 7.2, Plugin Check, surface gate: admin pages (settings,
profile, user-edit, users.php, user-new.php, Site Health) and logged-out author archive / comments,
on PHP 7.4 and 8.4. BuddyPress and bbPress active check on the dev site.
