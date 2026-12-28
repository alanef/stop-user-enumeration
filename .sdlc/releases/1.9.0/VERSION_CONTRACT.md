# Version Contract: 1.9.0

**Date:** 2026-12-28

## Canonical Source

The plugin header `Version:`, the constant `STOP_USER_ENUMERATION_PLUGIN_VERSION` and the readme.txt `Stable tag:`, plus package.json, package-lock.json, the .pot file and the changelog section. All of them are set by `scripts/release/bump-version.sh` and checked with `--check`.

## Expected State After Deploy

- main contains the version sources at 1.9.0
- Tag `v1.9.0` is on that HEAD; Build Release creates the GitHub release and the WordPress.org SVN tag 1.9.0
- wordpress.org/plugins/stop-user-enumeration shows 1.9.0 once the release is confirmed

## Required Deploy Command

```
/tk-deploy live
```
