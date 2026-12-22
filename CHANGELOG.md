# Changelog

## [2026020305] - 2026-12-22

### Added

- Redirect rules can now reuse parts of the matched address in the new address, using $1, $2 and so on, for example `#^/old/(\d+)#=>/course/view.php?id=$1`.

### Fixed

- Fix a rule's pattern being shown unsafely in the warning that administrators see.
- Fix redirects running while the site is being upgraded.
