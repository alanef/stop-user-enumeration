# Combined Verification Report: PLUGINS_SMALL-82

**Issue:** SUE: enumeration log lines lost in containers without /dev/log; add-on action only fires when logging is on
**Date:** 2026-12-23
**Commit:** b12b16f

| Review | Status |
|--------|--------|
| Commit Integrity | not-applicable (ticket claims no commit) |
| Code Review | PASS |
| Acceptance Review | PASS |
| Browser-Test Gate | n-a: settings-page text only; rendered HTML checked on PHP 7.4 and 8.4 (strings present, Usernames box present, no fatal) |
| **Overall** | **APPROVED** |

## Acceptance
- No socket: error_log used, line text unchanged: PASS (test; and end to end on the dev container, which has no /dev/log: `?author=1` gave 403 and the line reached the PHP error log on 7.4 and 8.4)
- Socket present: syslog, nothing in error_log: PASS (test, temp file as socket)
- Destination filter overrides (error_log, both); unknown value falls back: PASS
- Action fires with log_auth off and on; nothing logged when off: PASS
- Readme/FAQ container line, hook list, changelog bullets: done

## Seen red (old code, b12b16f^)
Tests 11, Errors 5 (log_destination missing), Failures 3:
- line text: `Failed asserting that '' matches ... Attempted user enumeration from 203.0.113.5` (line went to syslog and was lost)
- forced error_log: `'' contains "Attempted user enumeration..."`
- action with logging off: `null is identical to '203.0.113.5'`
Passing on old code (legitimate controls): nothing logged when off; with socket nothing in error_log; action fires when on.

## Mutations at call sites (Test_Enumeration_Log)
- M1 action back inside the log_auth gate: 1 failed
- M2 socket file_exists check removed: survived first; added test_a_listed_socket_that_does_not_exist_means_error_log; then 1 failed
- M3 destination filter not applied: 2 failed
- M4 /dev/log dropped from default list: 1 failed
- M5 unknown value falls to syslog: 1 failed
Survivors under each mutation are the tests for other properties (one line per test not listed: each mutation touches one property and the remaining tests assert unrelated ones).

## Gates
- PHPUnit 95 tests OK on PHP 8.4.29 and 7.4.33 (7.4 via scripts/release/wp-env-php74.sh at be1f449, first run)
- composer run check: exit 0
- Binds 127.0.0.1:8800/8801

## Commit Range Covered
**Commit range covered:** `b12b16f..b12b16f`

| SHA | Subject |
|-----|---------|
| b12b16f | fix(PLUGINS_SMALL-82): log enumeration attempts where no syslog socket exists; attempt action fires regardless of logging |

No out-of-range commits.

---
Verified by: AI Assistant
Date: 2026-12-23
