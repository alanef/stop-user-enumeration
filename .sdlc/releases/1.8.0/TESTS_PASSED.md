# Tests Passed: 1.8.0

**Date:** 2026-12-08T22:36:10Z
**Commit:** 387d8d3ad230c2640cdcaff234ea00f74352b77e
**Tracked changes at run time:** 1

| Gate | Result |
|---|---|
| composer install | pass |
| composer validate --strict | pass |
| composer run check | pass |
| version consistency | pass |
| build (composer run build) | pass |
| Plugin Check | not run locally (no plugin-check script); CI runs it on the built zip |
| WordPress version | tests site 7.2; live 7.2; Tested up to 7.2 |
| PHPUnit (npm test) | pass |

PHPUnit summaries:

    OK (30 tests, 74 assertions)

Full output: tests.log (not committed).
