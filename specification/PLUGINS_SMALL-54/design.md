# PLUGINS_SMALL-54: username exposure audit and fixes (design)

Status: approved by PLUGINS Manager, 9 Dec 2026 (decisions at the end).

## Reality check (8-9 Dec 2026, SUE 1.8.0)

SUE already covers: the REST users endpoint (logged-out), `?author=<number>` for logged-out
visitors, author URLs in oEmbed, author sitemaps, and digits in comment author names (JS).

None of the six items in the issue exists yet:
- nothing reads or changes `display_name`, `nickname` or `user_nicename`;
- nothing filters `body_class` or `comment_class`;
- there is no Site Health test.

Every acceptance criterion currently **fails**.

## Components

### 1. Exposure checker (shared, no output of its own)

Used by the audit, the Site Health test, the profile notice and the new-user warning, so one
definition decides what "exposed" means.

**Login match.** A value exposes the login when its normalised form equals the normalised login,
or contains it as a whole token. Normalised means:
- lowercase;
- every run of non-alphanumeric characters becomes one `-`;
- leading and trailing `-` are trimmed.

So `john.smith`, `John Smith`, `john-smith` and `JohnSmith` are caught. A login of 3 characters
or fewer is checked for equality only, because `jo` "contained" in `Jonathan` is noise.

**Fields checked:**
- `display_name`
- `nickname`
- `user_nicename` (the author slug, and so the `/author/<slug>/` URL and the body class)

**Obvious login.** A login is obvious when its normalised form equals any of:
- `admin`, `administrator`, `root`, `webmaster`, `wordpress`;
- the normalised site title;
- each label of the site host without its TLD (`www` dropped: `fullworksplugins` for
  `www.fullworksplugins.com`), and the whole host;
- the user's own email local part (before `+` and `@`).

The list is filterable (`stop_user_enumeration_obvious_logins`), and so is the exposure result
(`stop_user_enumeration_user_exposure`).

### 2. Audit (settings section)

A new "Usernames" meta box on the SUE settings page.

- Shown only to users with `list_users`.
- One row per affected user: login, the exposing fields (display name / nickname / author
  slug), whether the login is obvious, and links to their profile and to the fixes below.
- Uses `get_users( fields => [ID, user_login, display_name, user_nicename, user_email] )` plus
  the nickname meta, in batches of 200, so large sites don't load full user objects.
- Above 2,000 users it stops and says so, linking to the Site Health test, which runs on demand.

### 3. Site Health test

A direct test in `site_status_tests`, status `recommended` when any user is exposed, otherwise
`good`.

- It reports **counts only** (for example "3 users show their username publicly"), plus a link
  to the SUE audit. It never lists logins.
- Reason: Site Health text gets pasted into support forums.
- It is not added to `debug_information` (the "Copy site info" data).

### 4. Prevent on creation (setting, on by default)

Only on creation, never on update:
- `wp_pre_insert_user_data` (when `$update` is false) sets `display_name` and `user_nicename`;
- `insert_user_meta` (when `$update` is false) sets `nickname`.

Values:
- **Display name and nickname:** first and last name; else first name; else the neutral,
  translatable "Author". Display names needn't be unique, and admins can change them later. A
  value supplied explicitly that doesn't expose the login is kept.
- **Author slug:** `sanitize_title( display name )` if that doesn't expose the login and is
  unused; else `author-` plus 8 random lowercase alphanumerics, regenerated until unique
  (`get_user_by( 'slug' )`).

Interacts with: user-new.php, `wp_create_user`, REST user creation, WooCommerce and
registration plugins. All of them go through `wp_insert_user`, so the hook covers them.

### 5. Remove the slug from CSS classes (setting, on by default)

- `body_class`: remove `author-<nicename>` and `author-<ID>` (both appear on author archives).
- `comment_class`: remove `comment-author-<nicename>`.
- `byuser` and `bypostauthor` stay, since themes style them.

### 6. Profile notice and one-click fix (display name and nickname only)

On profile.php and user-edit.php, when the display name or nickname exposes the login, show a
notice with a "Change display name" button.

The button posts to `admin-post.php?action=sue_fix_display_name`, which checks:
- a nonce per user (`sue_fix_display_name_<id>`);
- `current_user_can( 'edit_user', $id )`.

It sets display name and nickname by the rule in component 4. It never touches the author slug.

### 7. Change author slug (opt-in: setting off by default, with a warning)

When the setting is on, there are two ways to regenerate a user's slug by the rule in component 4:
- a "Change author URL" button on profile and user-edit;
- a bulk action on users.php.

Same nonce and `edit_user` checks per user. The bulk action checks each user separately, and
reports changed and skipped counts.

The warning (setting and confirm step): "Links to this author's old archive page will stop
working. Search engines will drop the old address."

**Redirect behaviour (decision): no redirect from old slugs.** The old `/author/<old>/` returns
the normal 404, exactly as a slug that never existed.
- A redirect from the old slug, or any response that differs from a never-used slug, confirms the
  old slug was a real user, which reveals the login. That is the leak this feature removes.
- Core keeps no old author slugs (`_wp_old_slug` is posts only), so 404 is core behaviour and
  nothing extra is stored.
- No other route reaches the new slug:
  - `?author=<id>` canonical redirects stay blocked for logged-out visitors by SUE's existing
    check;
  - author sitemaps and oEmbed are already covered.
- An action `stop_user_enumeration_author_slug_changed( $user_id )` fires after a change, for site
  owners who want to log it. It passes no old slug.

### 8. Warning on user-new.php (no rename tool, no blocking)

- **Client-side:** a script on user-new.php only. It warns under the Username field when the
  value is obvious (component 1), using the localised list plus a live comparison with the
  Email field.
- **Server-side:** after creation, if the login is obvious, an admin notice on the redirect
  target: "This username is easy to guess. Usernames can't be changed later; consider deleting
  this user and choosing another."
- No rename tool, as the issue says.

## Settings added

Three toggles in the existing Options meta box:

| Key | Default |
|---|---|
| `new_user_hide_login` | on |
| `strip_author_classes` | on |
| `allow_slug_change` | off |

Existing installs get the defaults on upgrade through `option_defaults` merging. Today, missing
keys read as off, so the upgrade path has to merge defaults for these keys only. I'll verify this
on an upgraded install. Uninstall removes them with the existing option.

## Multisite

- Users and nicenames are network-wide, while SUE settings are per site.
- The fixes require `edit_user`, which on multisite means super admin for other users.
- The audit lists the users of the current site (`blog_id`).
- Creation-time prevention applies wherever the setting is on in the site doing the creating.
  This is documented, not solved, in v1.

## Leak review (acceptance: no new leak)

- **Audit output:** only for `list_users`, escaped.
- **Site Health:** counts only.
- **Notices:** shown only to someone who can edit that user.
- **REST:** nothing added; no new fields.
- **Redirects:** none added; old slugs 404 identically to unknown slugs. There is a test for this.
- **HTML:** no login, old slug or nicename is added to front-end markup. The class filters only
  remove.
- **JS on user-new.php:** the localised list contains site title and host labels, not logins.

## Tests (PHPUnit, wp-env)

1. **Exposure checker:** a table of login and value pairs, covering equal, case, separators,
   contained token, short-login equality-only, and obvious-login cases (site title, host label,
   email local part).
2. **Creation:**
   - with the setting on: display name, nickname and nicename don't expose the login; the
     nicename is unique when two users collide;
   - with the setting off: core behaviour (positive control on the same `wp_insert_user` call);
   - an explicit safe display name is kept.
3. **Classes:** `author-<nicename>`, `author-<id>` and `comment-author-<nicename>` are removed
   when on and present when off; `byuser` and `bypostauthor` are kept.
4. **Fix handlers:**
   - bad nonce: rejected;
   - user without `edit_user` for the target: rejected;
   - the same request from an editor of that user: succeeds (same path, differing only in
     capability).
5. **Slug change:**
   - new slug set, unique, not exposing the login;
   - the old `/author/<old>/` gives 404 with the same status as `/author/never-existed/`, with no
     redirect (`wp_redirect` not called, no Location header);
   - refused when `allow_slug_change` is off.
6. **Site Health:** the result text contains no login.

Each test is seen RED before its component exists (Phase 5.5).

**Release gate:**
- WordPress 7.2;
- admin and anonymous surfaces;
- PHP 7.4 and 8.4;
- Plugin Check.

## Public text

Changelog and readme describe features, for example:
- "Added: Usernames section listing users whose name or author URL shows their username, with
  one-click fixes";
- "Added: new users get a display name and author URL that don't show their username".

Not attacks. Version: 1.9.0 (minor: new features).

## Decisions (PLUGINS Manager, 9 Dec 2026): approved

1. **Fallback display name:** first and last name when set, otherwise "Author". Never the role
   (it names the account worth targeting), never a random suffix. The audit keeps prompting for a
   real name.
2. **New slug:** from the display name only when strictly safe. After lowercasing and treating
   `.`, `_`, `-` and space as separators, the candidate must not contain the login or the email
   local part, and must share no part of 3 or more characters with either. Otherwise `author-`
   plus 8 random lowercase alphanumerics. Example tested: login `alan`, display name
   `Alan Fuller` gets a random slug.
3. **Old slugs:** plain core 404. No site-wide redirect for unknown authors.
4. **Creation-time prevention on by default**, with a guard: BuddyPress and bbPress build member
   and profile URLs from `user_nicename`. Creation-time slug changes must work with them active,
   or skip when they are active, with the audit saying why. Tested with both. The display-name
   part stays on regardless.

Changelog wording: "Added: ..." for the new features, and "Changed: new users no longer get a
display name or author URL based on their username". Version 1.9.0.
