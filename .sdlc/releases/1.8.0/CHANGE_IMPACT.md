# Change Impact Assessment: 1.8.0

## Risk Level: Medium

### Factors Considered
- Number of issues: 1 (plus two small earlier changes)
- Security-sensitive changes: 1
- API changes: two new filters; one renamed internal action
- Database changes: no
- Breaking changes: yes, for sites behind a non-Cloudflare proxy (configuration needed) and for code hooked to the old action name

## Affected Areas

### Code Areas
- includes/class-client-ip.php (new): how the visitor address is determined
- frontend/class-frontend.php: uses it; the `stop_user_enumeration_ip` filter is applied in one place
- Comment-author script loading, and the settings meta box action name

### Configuration
- Optional: `stop_user_enumeration_trusted_proxies`, `stop_user_enumeration_cloudflare_ranges`

### Dependencies
- free_plugin_lib 1.3.3; composer/installers removed

## Rollback Plan

### Immediate Rollback
Release 1.7.10 again from tag v1.7.10 (WordPress.org SVN tag 1.7.10 stays available).

### Database Rollback
N/A

### Configuration Rollback
N/A

## Monitoring

- Support forum: reports of the wrong address in fail2ban or the logs from sites behind proxies
- PHP errors from the new class (none expected; it is covered by 13 unit tests)
