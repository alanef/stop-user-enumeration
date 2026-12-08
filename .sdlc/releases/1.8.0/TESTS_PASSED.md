# Tests Passed: 1.8.0

**Date:** 2026-12-08T14:16:04Z
**Commit:** 2120093290636d0e76c45886028709c27bf8d261
**Tracked changes at run time:** 0

| Gate | Result |
|---|---|
| composer install | pass |
| composer validate --strict | pass |
| composer run check | pass |
| version consistency | pass |
| build (composer run build) | pass |
| Plugin Check | not run locally (no plugin-check script); CI runs it on the built zip |
| PHPUnit (npm test) | pass |

PHPUnit summaries:

    OK (30 tests, 74 assertions)

Full output: tests.log (not committed).
