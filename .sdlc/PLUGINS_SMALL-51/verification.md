# Combined Verification Report: PLUGINS_SMALL-51

**Issue:** Visitor address resolution and trusted proxy filters
**Date:** 2026-12-08
**Commit:** d49a3a0

## Executive Summary

| Review | Status |
|--------|--------|
| Commit Integrity | passed (d49a3a0 on feature/PLUGINS_SMALL-51) |
| Code Review | PASS (0 critical, 1 warning, 2 suggestions) |
| Acceptance Review | PASS (8/8) |
| Contract Sync | not-applicable |
| Browser-Test Gate | not-applicable (no UI files) |
| **Overall** | **APPROVED WITH NOTES** |

## Code Review Findings
- Warning (accepted by design): on a site behind a proxy or load balancer other than Cloudflare, the logged address is the proxy's until the owner adds it with `stop_user_enumeration_trusted_proxies`. The readme FAQ covers this; an Upgrade Notice line is suggested.
- Suggestion: an IPv4-mapped IPv6 REMOTE_ADDR (`::ffff:a.b.c.d`) is not matched against IPv4 ranges, so the connecting address is used. This is conservative.
- Suggestion: the Cloudflare list is dated 8 Dec 2026, and the filter allows updates without a release.

## Acceptance Review
1. The connecting address is used by default: PASS.
2. The CF-Connecting-IP header is used only from Cloudflare's ranges; the list ships with a filter: PASS.
3. The trusted-proxy list is filterable (CIDR, IPv4 and IPv6); from a trusted proxy, the right-most entry that is not a known proxy is used: PASS.
4. `stop_user_enumeration_ip` is the final override, now applied in one place for logging, the action and the block filter: PASS.
5. Tests: headers from an unknown remote are ignored, and a Cloudflare remote's header is used: PASS. The positive control uses the same header and differs only in REMOTE_ADDR.
6. readme: FAQ entry and filter docs: PASS.
7. changelog: Security and Added lines, neutral: PASS.
8. PHPCompatibility 7.4 to 8.4 and the security sniffs (composer check): PASS.

## Tests and mutations
`npm test` (wp-env, PHP 8.x): OK, 30 tests, 74 assertions. 13 of the tests are new, in tests/test-client-ip.php.
Each mutation turned at least one test red:
- CF range check removed: 3 failures (unknown remote, positive control, ranges filter).
- Trusted-remote check removed: 1 failure (xff_ignored_until_proxy_is_trusted). Survivors are legitimate, because they do not configure proxies, or their remote is already trusted.
- Left-most instead of right-most entry: 2 failures (rightmost_untrusted, stops_at_invalid).
- Old lookup restored at the call site (FrontEnd::get_ip): 1 failure (frontend_uses_resolver_and_override_filter).

## Commit Range Covered

**Commit range covered:** `d49a3a0..d49a3a0`

| SHA | Subject |
|-----|---------|
| d49a3a0 | feat(PLUGINS_SMALL-51): trusted proxy filters for the visitor address |

No out-of-range commits. The branch is local and not yet pushed.

---
Verified by: AI Assistant
Date: 2026-12-08
