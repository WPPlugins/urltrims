=== URLTrims ===
Contributors: urltrims
Tags: url shortener, short links, qr code, permalink
Requires at least: 6.2
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.1.5
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Shorten public posts, share QR codes and see click analytics inside WordPress with an optional URLTrims account.

== Description ==

Paste a public web address or search published content. Copy a short link or preview and download a QR image. The last 50 pasted destinations and short codes are stored locally for site administrators. Do not paste private data.

Use the URLTrims column on All Posts or the URLTrims box in the editor, review the permalink and choose an optional alias. No URLTrims account is needed. Access is restricted to administrators who can edit the selected content.

The editor panel and the URLTrims dashboard compare the saved destination with the current permalink. If you move a post, the old short link remains unchanged. Review the old destination before generating a replacement. Existing printed QR codes will still use the old link.

Automatic creation is off by default. If an administrator opts in, WordPress schedules a background job on publication. It checks the post status and password again before sending. A delayed WP-Cron job or a service limit may delay or prevent creation. Use the manual action to check the result.

= External services =

Account approval sends your HTTPS site address and a temporary challenge to URLTrims. A single-use code is exchanged server to server. Saved credentials are encrypted locally. Editing sends the selected short code and, on save, the new destination and rules. Only links created with this site connection can be edited. External account edits are loaded when the editor opens. This requires a URLTrims server supporting site authorization and routing.

The plugin uses [URLTrims](https://urltrims.com/) to store public guest links and serve QR images. Review the [terms and privacy information, section 6](https://urltrims.com/terms). Do not use private sites, confidential URLs or access tokens.

On manual confirmation, or on publication after an administrator enables automatic creation, the WordPress server sends the public permalink and optional alias to https://urltrims.com/api/shorten over HTTPS. The service sees the server IP. No post body, WordPress login or visitor list is sent. A link slug and destination are saved in post metadata. Requesting a QR preview sends the short code from the WordPress server to https://urltrims.com/api/qr/. Following a short link contacts URLTrims and is subject to its redirect statistics policy.

Optional account connection requires HTTPS, PHP Sodium and the URLTrims WordPress service v1. Site keys expire after 180 days. The site address is sent when opening key setup. After verification WordPress stores the key encrypted using a key derived from WordPress salts. Keep backups and database access private. Changing salts or the site address requires reconnection. Revoke access from the original URLTrims account before moving or uninstalling.

Connected requests to https://urltrims.com/admin/wp-v1/ send the site URL and key, and the public URL and alias for creation or short codes for analytics. Aggregate reports are cached locally for five minutes. Disconnect revokes the key when reachable and removes the local connection. Previously issued links remain active. Guest links cannot be claimed or tracked with a site key. On connection changes automatic creation is switched off.

== Installation ==

1. Install and activate URLTrims.
2. Open URLTrims > My Links and select + New link. Paste the destination, optionally choose a custom short code, review the sharing notice and select Create link.
3. Copy your short link, download its QR code or select Create another. Posts & pages lists eligible published content.
4. Open Settings and choose Continue with URLTrims. Sign in and approve your site. Approval replaces the old key and pauses automation. For nonstandard admin paths use a manual key for creation and analytics only.
5. In My Links, select Edit link for a connected link. Changes affect the existing short URL and QR code. Country codes use two letters. Country shares can total up to 100% with the remainder going to the main destination. Split destinations must total 100%. Country rules take priority, then existing device rules, then the split. Account permissions apply.
6. In Posts > All Posts or the editor, choose a public post and confirm its URL.
7. Create the short link, then copy it or download its QR code.

Existing local /go/ and ?ut_go= aliases still work while active. New local aliases are no longer supported. Exclude legacy redirects from page caching.

== Frequently Asked Questions ==

= Can I edit or revoke a guest link? =

No. Removing the plugin, changing the permalink or unpublishing a post does not remove the remote link. Deactivation clears the automatic publishing preference and queued jobs. Local link records remain attached to posts.

= Does this change my theme or published content? =

No. Existing local aliases use the public post permalink.

= What happens when I delete the plugin? =

Disconnect or revoke site keys first. Deleting through WordPress clears local connections, history, legacy aliases, settings and scheduled tasks across this installation. Remote short links and remote data remain. External caches expire separately. Deactivation alone keeps connections and history.

== Changelog ==

= 1.1.5 =
* Strengthen account connection checks and isolate cache keys.

= 1.1.4 =
* Reject URLs containing embedded credentials and validate routing rows before processing.

= 1.1.3 =
* Share URL privacy checks across manual and automated links. Clean up local data on uninstall. Retire local alias creation. Report the current plugin version to the API.

= 1.1.2 =
* Partial country shares fall back to the main URL. Keep unchanged split weights.

= 1.1.1 =
* Review link names before deletion, clear selections and navigate advanced fields on smaller screens.

= 1.1.0 =
* Dashboard charts, CSV, automatic checks, Trash, advanced routing, password, expiry and campaign tags. Selected options including link passwords are sent via HTTPS to URLTrims.

= 1.0.1 =
* Check saved links, identify unavailable codes and create replacements. Clarify analytics and editing errors.

= 1.0 =
* Initial public release with guest short links, QR codes, post editor controls and optional account analytics.
