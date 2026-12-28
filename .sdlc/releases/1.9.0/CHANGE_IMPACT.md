# Change Impact Assessment: 1.9.0

## Risk Level: Medium

### Factors Considered
- Number of issues: 2
- Security-sensitive changes: 0 (hardening features, no security fix)
- API changes: new filters and one new action; existing hooks unchanged
- Database changes: no schema changes; new plugin options; one-click fixes edit user display name, nickname or nicename only when an admin clicks them
- Breaking changes: no (author URL changes are opt-in)

## Affected Areas

### Code Areas
- admin/class-admin-settings.php: Usernames section, replace-user help, settings notes
- Site Health check, profile notice, Add New User warning, Users screen bulk action
- frontend/class-frontend.php: log destination (syslog when a socket exists, else error_log)
- fail2ban/ example filter and jail

### Configuration
- Optional: the new filters; author URL change setting (off by default)

### Dependencies
- None changed in the shipped tree

## Rollback Plan

### Immediate Rollback
Release 1.8.0 again from tag v1.8.0 (WordPress.org SVN tag 1.8.0 stays available).

### Database Rollback
N/A. Names changed by the one-click fixes stay as the admin set them.

### Configuration Rollback
N/A

## Monitoring

- Support forum: reports about the Usernames section, author URLs, or log lines not appearing
- PHP errors on the settings, Users and profile screens
