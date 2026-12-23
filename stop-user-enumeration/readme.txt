=== Stop User Enumeration ===
Contributors: alanfuller, fullworks
Donate Link: https://www.buymeacoffee.com/wpdevalan
Tags: User Enumeration, Security, WPSCAN, fail2ban, security
Requires at least: 6.3
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.8.0
Type: free
License: GPLv2 or later
License URI: http://www.gnu.org/licenses/gpl-2.0.html

Makes it harder for visitors to find your users' login names, and logs attempts so you can block them.

== Description ==

Stop User Enumeration makes it harder for visitors to find the login names of your users.

Finding login names is often the first step of a password guessing attack. Tools such as WPScan and ARTEX try several ways to list the users of a WordPress site. This plugin closes the common ones for visitors who are not logged in, and logs the attempts. If you run fail2ban on your server, it can use that log to block the address at your firewall. You can use the plugin without fail2ban, for example on shared hosting.

= What it does =

For visitors who are not logged in:

* Blocks author lookups by user number, and logs them
* Blocks the REST API list of users, and logs attempts
* Removes the author sitemap that WordPress has made since version 5.5
* Removes the author link from oEmbed responses
* Removes numbers from the name field of the comment form
* Can remove author names from page and comment HTML classes (on for new installs; existing sites can turn it on in settings)

Each of these, except blocking author lookups, is a setting you can turn off. Logging is a setting too.

For your users:

* Lists users whose display name, nickname or author URL shows their username, or whose username is easy to guess, with one-click fixes
* Adds a Site Health check that counts those users
* Gives new users a display name, nickname and author URL that do not show their username
* Warns when a new username is easy to guess

= What it does not change =

* Existing users. Their names and author URLs stay as they are until you fix them from the Usernames section in settings, the user's profile or the Users screen. New users only are changed automatically.
* Author URLs of existing users, unless you turn on "Allow author URL changes". This is off by default. When you change an author URL, the old author page address returns "not found". There is no redirect, so links to it stop working and search engines drop it over time.
* Page and comment HTML classes on sites that had the plugin before 1.9.0. Removing author names from them is off after the upgrade, so your theme looks the same. Turn it on in settings if your theme does not use them.
* What logged-in users can see. The blocking above only applies to visitors who are not logged in, whatever the role of a logged-in user.

= Where usernames can still show =

WordPress, your theme and other plugins can still show a username in places this plugin does not control:

* The login, password reset and registration forms. WordPress tells the visitor whether a username exists. This plugin does not change those messages. A login security plugin can make them less specific.
* Author page addresses of existing users, until you change them. Search engines and web archives may keep old addresses.
* Comments. A comment keeps the name it was posted under. Changing a user's display name does not change their old comments. You can edit them in Comments.
* Themes and plugins that print usernames or author URLs themselves, for example author boxes, membership plugins and forums. Check what yours show.
* Cached pages, until the cache is cleared.

= It is not a complete login defence =

Hiding usernames makes an attack harder. It does not stop one. Treat usernames as something an attacker may already know. Use strong passwords, two-factor login and a plugin or service that limits login attempts. This plugin does none of those.

= PHP 8.4 compatible =
Tested on PHP 8.4

== Installation ==

This section describes how to install the plugin and get it working.

[youtube https://youtu.be/jZxZFoYOGY0 ]

Either using the dashboard 'Add Plugin' feature to find, install and activate the plugin,  or
1. Download and the plugin from the download link
2. Upload the entire stop-user-enumeration directory to your website's /wp-contents/plugins/stop-user-enumeration using a file manager or FTP
3. Activate the plugin through the Plugins menu

== Frequently asked questions ==

= It doesn't seem to work! ==
Are you logged in? The blocking only applies to visitors who are logged out. This is by design. A common mistake is to test it while still logged in as admin.
= My username still seems to be leaked! ==
Themes and feeds show each user's display name. For users created before 1.9.0, or changed since, the display name can be the username. Open the Usernames section in settings. It lists users whose display name, nickname or author URL shows their username, with one-click fixes. Changing author URLs is off by default, because links to the old address stop working, with no redirect. Also see "Where usernames can still show" in the description.
= The Usernames section says a username is easy to guess. Can I change it? =
WordPress cannot change a username, but you can replace the user with a new one using WordPress's own screens. The Usernames section has the steps under "How to replace": add a new user with a hard-to-guess username, the same role and a strong password; log in as the new user; delete the old user and, under "Attribute all content to", pick the new user. Only posts and pages move across. Things other plugins store against the old user, such as shop orders, form entries or two-factor settings, do not, so check those first. Whatever the username, give every user a strong password. Full guide: [How to replace a user with an easy to guess username](https://fullworksplugins.com/docs/stop-user-enumeration/usage-stop-user-enumeration/how-to-replace-a-user-with-an-easy-to-guess-username/)
= Does it change my existing users? =
No. Existing users are only changed when you use a fix from the Usernames section, the user profile notice or the Users bulk action. New users get a display name, nickname and author URL that do not show their username. Untick "Hide usernames of new users" to keep the WordPress default.
= Does it replace a login security plugin? =
No. It makes usernames harder to find. It does not limit login attempts, add two-factor login or check passwords. Use those as well.
= Are there any settings? =
Yes. The defaults suit most sites.
= This doesn't work with PHP 5.6 or  7.1 ! =
This plugin does not support PHP less than 7.4. You really need to sort out your hosting, running version of software way past its supported end of life is a security risk.
= Will it work on Multisite? =
Yes. Users are shared across the network, so changing a user's display name or author URL from one site changes it on every site. The Usernames audit lists the current site's users.
= Why don't I just block with .htaccess =
A .htaccess solution is insufficient for several reasons, but most published posts on the subject do not cover POST blocking, REST API blocking and inadvertently block admin users access. And don't log the IP to a firewall, the major benefit!
= Does it break anything? =
* Commenters who are not logged in cannot use numbers in their name. The comment form removes them, and a comment sent with a number in the name is refused.
* If your site uses plain permalinks, author archive links do not work for logged-out visitors, because those links use the user number. Pretty permalinks are not affected.
* Logged-out visitors cannot read the REST API list of users. Other plugins that rely on it for logged-out visitors may need an exception. See the filters below.
= How can I change the Rest API match rules =
There are two filters. `stop_user_enumeration_rest_stop_match` sets which routes are blocked; by default, the WordPress users endpoint. `stop_user_enumeration_rest_allowed_match` sets exceptions; by default, the `simple-jwt-login` plugin's routes.

= Developer Hooks and Filters =
The following hooks and filters are available for developers:

**Filters:**
* `stop_user_enumeration_rest_stop_match` - Modify the pattern used to detect REST API user queries (default: the WordPress users endpoint)
* `stop_user_enumeration_rest_allowed_match` - Add exceptions to the REST API blocking rules (default: the `simple-jwt-login` plugin's routes)
* `stop_user_enumeration_ip` - Filter the detected IP address before logging or processing (useful for integration with CDNs or proxies)
* `stop_user_enumeration_trusted_proxies` - Addresses or CIDR ranges of your own proxies or load balancers; for requests from these, the visitor address is taken from `X-Forwarded-For` (default: none)
* `stop_user_enumeration_cloudflare_ranges` - The Cloudflare address ranges from which the `CF-Connecting-IP` header is used (default: Cloudflare's published list)
* `stop_user_enumeration_should_block` - Determine if a request should be blocked based on IP or other conditions (return false to allow the request)
* `stop_user_enumeration_obvious_logins` - The list of easy-to-guess usernames (default: admin, administrator, root, webmaster, wordpress, the site title and the site's domain names)
* `stop_user_enumeration_log_destination` - Where enumeration attempts are logged: `syslog`, `error_log` or `both` (default: syslog when a system log socket exists, otherwise error_log)
* `stop_user_enumeration_user_exposure` - Which of a user's display name, nickname and author URL count as showing their username
* `stop_user_enumeration_change_slug_on_create` - Return false to keep the WordPress author URL for new users (display names are still protected)

**Actions:**
* `stop_user_enumeration_attempt` - Triggered on every blocked enumeration attempt, whether or not logging is on (passes the IP address as parameter)
* `stop_user_enumeration_author_slug_changed` - Fires after a user's author URL is changed (passes the user ID)

Developers can use these hooks to connect the plugin to other tools, such as login limiting, block lists or a firewall.
= Do I need fail2ban for this to work? =
No, but fail2ban will allow you to block IP addresses at your VPS / Dedicated server firewall that attempt user enumeration.
= What is the fail2ban config?=
A fail2ban config file, wordpress-userenum.conf is found in the plugin directory stop-user-enumeration/fail2ban/filter.d
= What needs to go in the fail2ban jail.local?=
An example jail.local is found in plugin directory stop-user-enumeration/fail2ban. If your server logs to the systemd journal and has no /var/log/auth.log (Debian 12 and later, for example), use the `backend = systemd` lines given in that file instead of `logpath`.
= Where are attempts logged? =
To the system log, in the auth facility, as "Attempted user enumeration from" followed by the address. If the server has no system log socket, as in most Docker containers, or PHP's syslog function is not available, the plugin writes the same line to the PHP error log instead, which in a container usually reaches the container's log. The fail2ban filter reads only the system log. Developers can choose the destination with the `stop_user_enumeration_log_destination` filter (`syslog`, `error_log` or `both`).
= I use fail2ban and my site is behind a proxy or load balancer =
The plugin logs the address that connects to your server. Cloudflare is recognised automatically. For any other proxy or load balancer, add its addresses with the `stop_user_enumeration_trusted_proxies` filter, for example `add_filter( 'stop_user_enumeration_trusted_proxies', function () { return array( '10.0.0.0/8' ); } );`, so the visitor's own address is logged.
= I use fail2ban and my site is behind Cloudflare or another proxy or CDN =
The example jail blocks the address with iptables on your server. Behind Cloudflare, or any other proxy, CDN or load balancer, visitors reach your server through the proxy's addresses, so that block does not stop them. Block at the proxy instead. For Cloudflare, use fail2ban's `cloudflare-token` action (check that your fail2ban's action.d includes it) with a scoped API token that can only edit firewall access rules for your site's zone. Do not use your Global API Key. Alternatively, use Cloudflare's rate-limiting or WAF rules to challenge repeated requests to `?author=` and `/wp-json/wp/v2/users`; that works without the plugin's log. A block at Cloudflare only helps if your server accepts web traffic from Cloudflare alone; if it can be reached directly, a blocked visitor can go round Cloudflare. Keep ban times short, because one mobile or shared address can belong to many people.
= How can I report security bugs? =
You can report security bugs through the Patchstack Vulnerability Disclosure Program. The Patchstack team help validate, triage and handle any security vulnerabilities. [Report a security vulnerability.](https://patchstack.com/database/vdp/stop-user-enumeration)

== Privacy ==

This plugin includes an optional email feature for plugin news and updates. When enabled:

* Your email address may be sent to https://fullworksplugins.com for important plugin updates and security notices
* This is completely optional and requires your explicit consent via the opt-in form in the plugin settings
* No data is collected or transmitted without your permission
* You can opt-out at any time from the plugin settings
* No other personal data is collected or transmitted to external services

The plugin logs attempted user enumeration attacks locally using WordPress's standard logging system:
* IP addresses of potential attackers are logged locally for security monitoring
* These logs remain on your server and are not transmitted to any external service
* Logs can be used with fail2ban or similar tools for enhanced security

For more information about data handling, please visit https://fullworksplugins.com/privacy-policy/

== Upgrade Notice ==
= 1.9.0 =
New users get a display name and author URL that do not show their username. Existing users are not changed. See the new Usernames section in settings.
= 1.8.0 =
If your site is behind a proxy or load balancer other than Cloudflare, see the FAQ to keep logging visitors' own addresses.

== Changelog ==

[Change Log](https://fullworksplugins.com/docs/stop-user-enumeration/usage-stop-user-enumeration/change-log-4/)
