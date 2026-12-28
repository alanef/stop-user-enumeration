# Tests Passed: 1.9.0

**Date:** 2026-12-28T10:06:01Z
**Commit:** 7fce36e894a8b982b68b567065ddbf9f54858b90
**Tracked changes at run time:** 0

| Gate | Result |
|---|---|
| composer install | pass |
| composer validate --strict | pass |
| composer run check | pass |
| version consistency | pass |
| build (composer run build) | pass |
| Plugin Check | not run locally (no plugin-check script); CI runs it on the built zip |
| WordPress version | tests site 7.2; current WordPress release 7.2; Tested up to 7.2 |
| PHPUnit (npm test) | pass |

PHPUnit summaries:

    OK (97 tests, 259 assertions)

Full output: tests.log (not committed).
