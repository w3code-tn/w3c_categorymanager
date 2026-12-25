# Changelog

All notable changes to this project will be documented in this file.

---

## [14.4.0] - 2026-12-25

### Added
- **Untranslated parents** When translating a category whose parents are not translated, choose whether to translate the parents too (created hidden) or only the category.
- **PHP 8.4** is supported.
- **Expand all / Collapse all** buttons above the tree.
- **Drag and drop** Drop a category before, after or into another one, also to change its parent. Its translations follow. In translated trees, categories can be sorted among their siblings.
- **Untranslated filter** Show only the categories not translated to a language, with their number.
- **Automated tests** Functional tests for the tree, moving, translating and user permissions (`composer test`), run by GitHub Actions together with the coding standards on every pull request.

### Changed
- **Translated tree** follows the hierarchy of the default language. Untranslated parents are shown greyed out, with a translate button, instead of moving their children to the root.
- **Module access (action required)** The module was open to every backend user. It now has to be granted to non-admin users in the module list of their backend group.
- **Tree layout** uses the full width of the module. Titles only wrap when needed and buttons stay aligned at any depth.
- **Filter** ignores accents and also shows the subcategories of matching categories. A message is shown when nothing matches.
- **Performance** The tree is loaded with a constant number of database queries (about 20 instead of 318 for 300 categories, or 555 for their translations).
- **Icons** match the ones TYPO3 14 uses for the same actions, and the module has its own icon. The buttons of the module header show the current language and sorting. The README screenshots are updated.
- **Extension metadata** `ext_emconf.php`, deprecated in TYPO3 14, is removed. The version and all required TYPO3 extensions are declared in `composer.json`.
- **Buttons** the user has no permission for are not shown anymore, and the visibility toggle is disabled.

### Removed
- **Move button** and its target arrows, replaced by drag and drop.

### Fixed
- **Expanded state** of the nodes is now restored in translated trees, and no longer lost when several nodes are toggled quickly. Filtering categories does not change it anymore.
- **Permissions** Toggling the visibility bypassed all permission checks. It now uses the DataHandler, which also records the change in the history. See [GHSA-6cpm-3p9f-qqxx](https://github.com/w3code-tn/w3c_categorymanager/security/advisories/GHSA-6cpm-3p9f-qqxx).
- **Move errors** A refused move is now reported instead of being silently ignored.
- **ViewHelper namespace** `ext_locaconf.php` was never loaded because of its name. It is now `ext_localconf.php` and registers the `w3c` namespace.
- **AJAX routes** are only available to users with access to the module, and only by POST.

## [14.3.0] - 2026-07-27

### Added
- **TYPO3 14 compatibility** version compatible with TYPO3 14

## [13.4.4] - 2026-12-25

Security release for TYPO3 12.4 and 13.4.

### Security
- **Permissions** Toggling the visibility of a category now checks the permissions of the backend user. See [GHSA-6cpm-3p9f-qqxx](https://github.com/w3code-tn/w3c_categorymanager/security/advisories/GHSA-6cpm-3p9f-qqxx).
- **AJAX routes** are only available to users with access to the module, and only by POST.

## [13.4.3] - 2025-09-01

### Added
- **Code Refactoring** Cleaned up and refactored functionality for improved readability and maintainability.
- **JS Notifications** Added notifications when a category’s visibility is toggled.
- **Code Standards + PHP Sniffer** Ensured code follows established coding standards and passed PHP CodeSniffer checks.
- **Keyword filter feature** Quickly find categories by typing part of their name.
- **Category ordering with cut and move** Reorganize categories within the same level using cut and move controls.

## [13.4.2] - 2025-08-29

### Added
- **TYPO3 v12 compatibility** this version is now compatible with TYPO3 v12 and v13.
- **hover on line** ui upgrade with hover background highlight.


## [13.4.1] - 2025-08-29

### Added
- **Sorting feature** in the category tree view (by title , or sorting field).
- **Persisted expand/collapse state** of categories in the tree view, stored in backend user preferences.

### Removed
- **"Add subcategory" button** when viewing categories in a non-default language.
  Creating subcategories without a corresponding record in the default language is not possible, so the button has been removed for consistency.

---

## [13.4.0] - 2025-08-28

### Added
- Initial stable release of the extension.
- Category management with tree view.
- Intuitive backend module navigation.
- Support for TYPO3 v13.4
