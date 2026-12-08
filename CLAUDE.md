<!-- tooling:start (managed by wordpress-plugin-boilerplate/tooling - do not edit by hand) -->
# Stop User Enumeration - Development Guide

Tooling in this repository is standardised across the Fullworks free plugins. The master
description lives in
[wordpress-plugin-boilerplate/CLAUDE.md](https://github.com/alanef/wordpress-plugin-boilerplate/blob/main/CLAUDE.md).
**Fix tooling problems there first, then roll out** with its `bin/sync-tooling.sh`; never
hand-edit the managed files listed there.

## This repository

| | |
|---|---|
| Plugin directory | `stop-user-enumeration/` |
| Main file | `stop-user-enumeration/stop-user-enumeration.php` |
| Default branch | `main` |
| WordPress.org slug | `stop-user-enumeration` |
| wp-env ports | dev `8800`, tests `8801` |
| Version locations | plugin header `Version:`, `readme.txt` `Stable tag:` and `STOP_USER_ENUMERATION_PLUGIN_VERSION` in the main file |

CI fails when the version locations disagree.

## Commands

```bash
composer install && npm install   # first time
composer run check                # PHPCompatibility + WordPress security sniffs
npm run start                     # wp-env (dev :8800, tests :8801, admin/password)
npm test                          # PHPUnit inside the wp-env tests container
npm test -- --filter Foo          # pass PHPUnit args through
composer run build                # zipped/stop-user-enumeration-free.zip via wp dist-archive
```

## Changelog and versions

One changelog: `stop-user-enumeration/changelog.txt`, wp.org style, shipped in the zip and published
to the KB by `update-changelog.sh` where `.env.wordpress` exists. `readme.txt` may link to it
or repeat recent entries, but is not the source. Every user-visible change adds a typed bullet
under `= Unreleased =` at the top, in the same commit:

```
= Unreleased =
* Fixed: what was wrong, and for whom
* Added: / Changed: / Deprecated: / Removed: / Security:
```

**Never describe a vulnerability publicly** (Alan, 8 Nov 2026). The changelog, the KB page,
GitHub releases and anything else public must not say what a fixed vulnerability was or how
it worked, because sites that have not updated are still exposed. A security fix is only
`* Security: improved security`. A behaviour change the fix brings can have its own bullet,
worded without the security reason. The detail belongs in YouTrack and private evidence. In a
public repo, keep commit messages for security fixes neutral too. `/tk-deploy live` checks
the version's section before tagging.

While developing, carry a prerelease suffix (`1.4.0-alpha.1`, bump only the `N`); release.yml
refuses to publish one. Releasing drops it.

## Release

Always through the commands, never by hand:

```
/tk-release X.Y.Z    # scripts/release/bump-version.sh: every version location + changelog, read back
                     # scripts/release/check-dependencies.sh: shipped composer deps block, tooling warns
                     # then commit the release ("Release X.Y.Z") and push
                     # scripts/release/run-tests-and-mark.sh X.Y.Z: CI's gates locally (wp-env running)
                     # commit .sdlc/releases/X.Y.Z/ evidence and push
/tk-deploy live      # .claude/commands/deploy-live.md: preconditions, confirm, tag vX.Y.Z, watch CI
```

`/tk-release` runs the test hook before you commit, so run it **again after** the release
commit: its marker names the commit, and `/tk-deploy live` refuses it if plugin code changed
since. The tag runs `Build Release`,
which re-runs the checks, creates the GitHub release with the zip attached, then deploys to
whatever the plugin's `Type:` calls for.

## Where a release goes

`Build Release` reads a `Type:` header from the plugin's `readme.txt` and deploys
accordingly. Every plugin gets a GitHub release; `Type:` only decides what else:

| `readme.txt` | GitHub | WordPress.org | Freemius |
|---|---|---|---|
| *(no `Type:` header)* | yes | | |
| `Type: free` | yes | yes | |
| `Type: freemium` | yes | yes | yes |
| `Type: premium` | yes | | yes |

Omitting the header is the safe default -- a plugin is never published anywhere
public by accident. A header that is present but unrecognised **fails the
release**, because that is a typo rather than a choice, and silently falling back
to GitHub-only is how a plugin quietly stops reaching WordPress.org for months.
The resolved targets are echoed in the job log and the run summary.

With no `Type:` header the plugin also **updates itself from its GitHub releases** (managed
`includes/class-github-updater.php` and `Update URI:` header, both added by the sync). Adding a
`Type:` and re-syncing removes them, since WordPress.org forbids off-site updates.

WordPress.org deploys need the `SVN_USERNAME` and `SVN_PASSWORD` repository
secrets; the step fails loudly if they are missing or the SVN tag already exists.
<!-- tooling:end -->

# Stop User Enumeration - Development Guide

## Version Update Checklist

When updating the plugin version, the following files need to be modified:

1. **`stop-user-enumeration/stop-user-enumeration.php`**:
   - Line 6: Plugin header `Version: X.X.X`
   - Line 45: Constant `define( 'STOP_USER_ENUMERATION_PLUGIN_VERSION', 'X.X.X' );`

2. **`stop-user-enumeration/readme.txt`**:
   - Line 8: `Stable tag: X.X.X`

3. **`stop-user-enumeration/changelog.txt`**:
   - Add new version entry at the top with changes in the format:
     ```
     = X.X.X =
     * Change description 1
     * Change description 2
     ```

4. **Online WordPress Changelog**:
   - Update automatically using: `update-changelog.sh` (available in PATH)
   - Uses BasePress custom API (article ID: 10024)

Example command to verify all version references:
```bash
grep -n "1\.7\.5" stop-user-enumeration/stop-user-enumeration.php stop-user-enumeration/readme.txt
```

### Updating the Online Changelog

The online changelog at https://fullworksplugins.com/docs/stop-user-enumeration/usage-stop-user-enumeration/change-log-4/ is a BasePress knowledge base article that can be updated automatically.

1. **One-time Setup**:
   ```bash
   # Copy the example file
   cp .env.wordpress.example .env.wordpress
   
   # Edit .env.wordpress and add:
   # - WP_SITE_URL (https://fullworksplugins.com)
   # - WP_USERNAME (your WordPress username)
   # - WP_APP_PASSWORD (from WordPress Admin > Users > Your Profile > Application Passwords)
   # - WP_POST_ID (10024 for this plugin's changelog article)
   ```

2. **Update the Changelog**:
   ```bash
   # After updating changelog.txt, run:
   update-changelog.sh
   ```

The script (`update-changelog.sh`) is available globally in PATH from the dev_scripts project.

The script will:
- Load credentials from `.env.wordpress`
- Convert `changelog.txt` to HTML (uses pandoc if available)
- Update the BasePress article via custom API
- Display the URL to view changes

**Note**: The script uses the BasePress custom API endpoint (`/wp-json/basepress/v1/article/`) which is configured in the BasePress API plugin on the site.

## Build and Release Process

1. **Update version numbers** in all files listed above
2. **Update changelog.txt** with version changes
3. **Run build**:
   ```bash
   composer run build
   ```
4. **Commit changes**:
   ```bash
   git add .
   git commit -m "Version X.X.X"
   ```
5. **Create and push tag**:
   ```bash
   git tag vX.X.X
   git push origin main
   git push origin vX.X.X
   ```
6. **Update online changelog**:
   ```bash
   update-changelog.sh
   ```

The GitHub Actions workflow will automatically create a release and deploy to WordPress.org SVN.

## PHP Compatibility Testing

The plugin supports PHP 7.4 through 8.4. Test compatibility using:

```bash
# Test all supported versions
composer run check

# Test specific version
composer run compat:8.4
```

## Development Environment

- Use `wp-env` for local development: `npm run start`
- Run tests: `npm test`
- Stop environment: `npm run stop`