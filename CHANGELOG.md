# Changelog

## [2026020306] - 2026-12-22

### Fixed

- Fix a rule's target address being shown unsafely in the warning that administrators see.

## [2026020305] - 2026-12-22

### Added

- Redirect rules can now reuse parts of the matched address in the new address, using $1, $2 and so on, for example `#^/old/(\d+)#=>/course/view.php?id=$1`.

### Fixed

- Fix a rule's pattern and target address being shown unsafely in the warning that administrators see.
- Fix redirects running while the site is being upgraded.
- Fix the redirect rules page not appearing in the admin menu for users who have permission to manage redirects but are not site administrators.
- Fix the session key being added to redirects that go to other websites. It is now only added to redirects within the site.
