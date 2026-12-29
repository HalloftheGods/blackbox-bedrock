# Changelog

All notable changes to the BlackBOX Bedrock submodule will be documented in this file.

## [2026-12-29]

### Fixed
- `wp-admin` pages opened on `hallofthegods.com` now redirect (302) to `www.hallofthegods.com`. REST URLs always use `www`, so from the bare domain the WPMU DEV login lost its cookies and failed with "Cookie check failed". Form submissions, `admin-ajax.php`, `admin-post.php` and every other domain are left alone (`includes/Network/AdminHostRedirect.php`).

## [2026-12-24]

### Fixed
- The admin bar's Bedrock Dashboard link pointed at `page=blackbox`, which is not registered. It now opens the site-level `blackbox-plugins` page, from Network Admin too.
- The error screen sent HTTP 503 with `Retry-After` for every `wp_die()`. It now sends the real status code with no-cache headers. `Retry-After`, the "Scheduled Maintenance" title and "Maintenance in progress" are kept for real 503s. Drop-ins that load `error-template.php` directly keep the status and `Retry-After` they set themselves (500 for `php-error.php` and `db-error.php`). Other errors get their own default titles, and the PHP fatal error message no longer claims scheduled maintenance.

## [2026-12-01]

### Changed
- Folded the standalone `per-site-turnstile-keys.php` mu-plugin into Bedrock as `includes/PerSite/TurnstileKeys.php` (`BlackBOX\PerSite\TurnstileKeys`). Same Defender option, same stored map (`xophz_turnstile_site_keys`) and same Network Admin page, so no data moves. While the old file still exists in `mu-plugins/`, Bedrock leaves it in charge; delete that file to switch over.

## [2026-11-22]

### Added
- Frontend Compass Bar parity with admin bottom navigation:
  - Added YouMeOS registration slot for administrators using the rotating pi symbol and gradient text hover effect.
  - Added center Apps button and launch pad flyout displaying active Compass ecosystem applications with direct links.
  - Added categorized navigation structure in My Menu (`Create`, `Compass & Apps`, `Site & Customizer`, `Tools & Settings`, `Notifications & Alerts`, `WordPress Core`).
  - Added quick creation action pills inside My Menu, moving `+ New` off the primary dock into the flyout.
  - Formatted notifications with explicit labels (`Comments (N)`, `Updates (N)`) preventing raw numeric placeholders.
  - Added standalone floating pi trigger suppression when frontend Compass bar is active.

## [2026-11-18]

### Changed
- Hardened `error/error-template.php` for pre-boot WordPress drop-in environments:
  - Added `status_header()` existence guard and direct HTTP 503 fallback header emission.
  - Implemented `$escape_text`, `$escape_attr`, and `$escape_url` closure helpers with native `htmlspecialchars()` fallbacks when core formatting functions are uninitialized.
  - Resolved dynamic assets path via `WPMU_PLUGIN_URL` and `content_url()` with relative fallback, ensuring reliable logo rendering across deep admin sub-paths.
  - Synchronized `--compass-bg` radial slate gradient with `assets/css/login.css`.


### Fixed
- Fixed admin element coverage and legibility across WordPress core and plugins:
  - Exempted split-button menus, dropdowns, popovers, and inline edit panels from the universal background stripper in `assets/css/wp-admin.css`.
  - Added dark glass styling for split buttons, dropdown menus, and item controls (`.wpai-split-button`, `.wpai-split-button__dropdown`, `.wpai-dropdown-item`) with cyan borders, high-contrast light typography, and glowing hover states.
  - Implemented high-contrast glass containers for inline comment replies (`#replyrow`, `#replycontainer`, `#replycontent`) and quick/bulk edit rows (`.inline-edit-row`, `.bulk-edit-row`) with styled quicktags buttons, fieldsets, category checklists, and aligned action buttons.
  - Elevated contrast for table checkboxes and radio buttons with 1.5px visible borders, dark backgrounds, cyan checked states, and high-contrast dark checkmark icons (`#0d1117`).
  - Added semantic color coding for table row actions (Approve in green, Unapprove in amber, Reply in cyan, Quick Edit in blue, Spam/Trash in red) and highlighted unapproved comment rows (`tr.unapproved`) with gold borders.
  - Added tinted glass styling across all notice variants (`.notice-error`, `.notice-warning`, `.notice-success`, `.notice-info`, `.notice-alt`) and styled disabled buttons to prevent white flashes.
- Fixed mobile layout and interaction regressions for the WordPress admin bar and menu on screens under 782px:
  - Re-anchored `#wp-admin-bar-menu-toggle` to the far left with `order: -10 !important;` and restored the `\f228` Dashicon with proper font size (24px) and zero text indent.
  - Aligned mobile sidebar `#adminmenuwrap`, `#adminmenuback`, and `.auto-fold #adminmenu` `top` offset to 38px beneath the fixed mobile admin bar.
  - Fixed responsive drawer selectors to target `.wp-responsive-open` and `#wpwrap.wp-responsive-open` instead of `body.wp-responsive-open`, aligning with WordPress core markup.
  - Corrected drawer offset from 160px to standard 190px in `class-admin-theme-styler.php` and `compass-isolation.css`.
  - Added mobile responsive media queries to `menu-accordion.css` providing 44px tap targets for group headers, menu items, plus/minus indicators, and icon containers.
  - Disabled erratic acronym hover transformations on mobile touch screens to prevent stuck hover states.

## [2026-11-07]

### Fixed
- Fixed white-on-white text collision on WordPress administration email verification screen (`wp-login.php?action=confirm_admin_email`):
  - Expanded glass container selector in `assets/css/login.css` to `.login form:not(#language-switcher)` and `#admin_email_confirm_form`, eliminating solid white WordPress core background fallback.
  - Added responsive modal sizing for `body.login-action-confirm_admin_email #login` (480px width).
  - Explicitly styled `.login .admin-email__heading`, `.login form h1`, and `.login form h2` with `var(--text-main)` for clear contrast on dark glass.
  - Added dark glass container and gold text styling for inline `<code>` email addresses.
  - Added glassmorphic styling for secondary buttons (`.wp-core-ui .button:not(.button-primary)`), matching primary gold button design.
  - Styled `.admin-email__actions-primary` and `.admin-email__actions-secondary` layout blocks.

## [2026-11-02]

### Fixed
- Fixed mobile layout for WordPress Core Command Palette (`.commands-command-menu`) in `assets/css/sections/commands.css` and `assets/css/modal-overrides.css`:
  - Enforced responsive floating card layout on screens under 600px (`width: calc(100vw - 24px)`), eliminating full-width edge collisions and enabling tap-to-dismiss on surrounding backdrop.
  - Calculated top positioning relative to mobile admin bar height (`top: calc(var(--wp-admin--admin-bar--height, 46px) + 12px)`).
  - Set 16px search input font size to eliminate iOS Safari auto-zoom on field focus.
  - Constrained command list height to `calc(100dvh - 180px)` to avoid overflow when mobile virtual keyboards activate.
- Removed conflicting `margin: 1rem 0 1rem 1rem !important;` on `[cmdk-input]` in `assets/css/gutenberg.css` that pushed search input off screen boundaries.
- Fixed glass transparency bleed-through on Command Palette across WordPress admin and block editor:
  - Deepened backdrop overlay to 88% dark with 16px blur (`rgba(3, 6, 12, 0.88)`).
  - Hardened modal frame with solid `#0b1120` fallback and 98% dense obsidian glass (`linear-gradient(180deg, rgba(14, 21, 37, 0.98), rgba(8, 12, 22, 0.98))`) with 28px blur.
  - Added dedicated header surface background (`rgba(18, 28, 48, 0.8)`) and suggestion list backdrop (`rgba(8, 12, 22, 0.45)`).
  - Exempted `.commands-command-menu` from lower-opacity generic modal frame rules in `assets/css/gutenberg.css`.

## [2026-09-21]

### Fixed
- Fixed triple-nested scrollbars, concentric borders, and hardcoded 280px viewport cutoffs in Gutenberg popovers and dropdown menus (such as the header 3-dots "More options" menu). Disentangled `.components-popover__content`, `.components-dropdown-menu__menu`, and `.components-dropdown__content` from the WooCommerce listbox selector in `assets/css/wp-admin.css`.
- Removed `.components-dropdown-menu__menu` and `.components-dropdown__content` from the universal background stripper whitelist in `assets/css/wp-admin.css`, ensuring intermediate dropdown containers render as transparent zero-box passthroughs.
- Eliminated panel border soup in `assets/css/gutenberg.css` by stripping blanket 1px borders from intermediate sidebar elements (`.components-panel__body-title`, `.components-panel__row`, `.components-base-control`, `.components-button-group`, `.components-grid`, `.components-tools-panel`, `.color-block-support-panel`), enforcing clean accordion bottom dividers and reserving borders strictly for genuine input controls and discrete cards.

### Added
- Established the Single Surface Authority and Single Scroll Authority architecture for Gutenberg popovers and dropdown menus in `assets/css/gutenberg.css`:
  - Single surface: `.components-popover__content` rendered with dark glass (`rgba(13, 18, 29, 0.96)`), 24px blur, subtle cyan border (`rgba(98, 201, 255, 0.25)`), dynamic viewport constraint (`max-height: calc(100vh - 80px)`), and a dedicated 6px slender scrollbar.
  - Zero-box passthroughs: Inner wrappers (`.components-dropdown__content`, `.components-dropdown-menu__menu`, `.components-dropdown-menu`) stripped of borders, shadows, backgrounds, and redundant scrollbars.
  - Menu group hierarchy: Clean 1px dividers between groups, uppercase gold headers (`.components-menu-group__label`), full-width item buttons with cyan hover states, checkmark icon styling, and muted secondary description and shortcut text.

## [2026-09-18]

### Added
- Created dedicated Command Palette section stylesheet `assets/css/sections/commands.css` and enhanced `assets/css/modal-overrides.css`, applying Starship glassmorphic styling, neon cyan/gold accents, dark blurred backdrop overlays, and unified dark input styling to WordPress Core Command Palette (`.commands-command-menu`, `[cmdk-root]`).
- Created dedicated WP Defender section stylesheet `assets/css/sections/defender.css`, applying Starship frosted glass styling to sticky headers (`.defender-row--header`, `.defender-header`), sidebar activity log (`.defender-side-content-wrapper`), dashboard cards, slide panels, and feature status indicators.

### Fixed
- Fixed solid white background on WP Defender and WPMU DEV Core UI pages (`admin.php?page=wp-defender`, `wdf-hardening`, `wdf-scan`, etc.). Narrowed universal background stripper exclusions in `assets/css/wp-admin.css` to prevent blanket bypass on `.wpmudev-core-ui`, `.wpmudev-ui-root`, and `.defender-page` wrappers, adding explicit container transparency rules.
- Expanded WPMU DEV design token mappings in `assets/css/sui.css` to cover `--wpmudev-color-*` variants (`--wpmudev-color-gray-150`, `--wpmudev-color-green-25`, `--wpmudev-color-white`, etc.) and high-contrast `.wpmudev-core-ui__mono` scopes.
- Inverted and recolored hardcoded `#1A1A1A` and `#000000` SVG fills and strokes across WPMU DEV Core UI elements in `assets/css/sui.css` to guarantee contrast against dark glass surfaces.
- Fixed WP Admin spark iframe background stripping in `admin/class-admin-theme-styler.php`. Replaced blanket `HTTP_SEC_FETCH_DEST === 'iframe'` check with dual detection: server-side query parameters (`compass_iframe=wp-admin` or `wp_admin_frame=1`) and client window name (`window.name === 'wp-admin-frame'`). Assigns `is-wp-admin-frame` to preserve the Bedrock dark matrix background while reserving `is-compass-iframe` transparency masking strictly for Compass sub-apps.
- Added `is-wp-admin-frame` selector rules to `assets/css/iframe-mask.css` to hide native WordPress admin bar and menu without removing dark theme background or resetting `color-scheme`.
- Guarded `assets/js/smoke-canvas.js` to ensure the smoke canvas animation and dark theme are not disabled when running inside `window.name === 'wp-admin-frame'` or with `compass_iframe=wp-admin`.
- Fixed fatal `TypeError` in `render_error_template` (`error/Error.php`) where WordPress core fatal handlers passed a `WP_Error` instance to `wp_die()`. Extracted and joined error messages to guarantee string input before passing to `error-template.php` and `wp_kses_post()`.
- Added defensive `is_string` type check in `error/error-template.php` before `wp_kses_post()` execution to prevent `preg_replace` parameter type errors on PHP 8+.

## [2026-09-08]

### Added
- Created `Admin\Bar_Toggle` module (`admin/class-admin-bar-toggle.php`) and registered it in `Admin` (`admin/class-blackbox-admin.php`). Implements a native WordPress Admin Bar menu item in `#wp-admin-bar-top-secondary` adjacent to `#wp-admin-bar-my-account`, featuring native Dashicon (`dashicons-admin-appearance`), standard typography, hover styling, and dropdown submenu options (`BlackBOX Bedrock`, `Classic WordPress`, and `Bedrock Dashboard`) with instant 1-click toggle and authenticated AJAX synchronization (`wp_ajax_blackbox_toggle_theme`).
- Comprehensive root design token takeover in `assets/css/sui.css` overriding `--wpmudev-*` and `--sui-*` CSS custom properties on `:root`, `html`, `body`, `.sui-wrap`, `.wpmudev-core-ui`, and `.wpmudev-ui-root`. Maps surface foundations, typography contrast, grays, and borders into the Starship glass aesthetic.
- Component surface rules in `assets/css/sui.css` for modern WPMU DEV Core UI and WP Defender cards, panels, lists, inputs, and toggles (`[class*="wpmudev-card"]`, `.wpmudev-setting-card`, `[class*="defender-ar-"]`, `.defender-schedule-scan-pill`, `.defender-pill-toggle-group`), preventing blinding white backgrounds across Defender alerts and reports.
- Added exclusions for `.wpmudev-core-ui`, `.wpmudev-ui-root`, `[class*="wpmudev-"]`, `[class*="defender-"]`, `.defender-schedule-scan-pill`, and `.defender-pill-toggle-group` to the Universal Background Stripper in `assets/css/wp-admin.css`.

## [2026-09-07]

### Fixed
- Fixed stacking context and z-index ordering for SUI modals (`.sui-modal`, `.sui-dialog`) in `modal-overrides.css` and `sui.css`, ensuring `.sui-modal-overlay` sits behind `.sui-modal-content` and preventing the blurred backdrop mask from rendering over the modal window.
- Added `.sui-modal.sui-active` and `.sui-dialog.sui-active` to the fixed viewport centering layout rules so SUI modals properly expand full screen and vertically center in WPMU DEV plugins (Branda, Forminator, Hustle).

## [2026-09-06]

### Added
- Native WordPress Site Editor detection in `BlackBOX.php` matching `site-editor.php`, `wp-admin/site-editor.php`, `gutenberg-edit-site`, and canvas editing (`canvas=edit`).
- Automatic activation of master kill toggle (`BLACKBOX_BEDROCK_DISABLE = true`) when navigating within the native WordPress Site Editor.
- Secondary defense-in-depth site editor and `BLACKBOX_BEDROCK_DISABLE` guards across `Theme_Styler`, `Editor_Support`, `Menu_Manager`, `Core`, `PublicFace`, and `Error` modules.
- Dark modal styling solution for WordPress core Theme Details dialog (`.theme-overlay`) in `modal-overrides.css`, featuring glassmorphism, blurred backdrop overlay, gold/accent CTA buttons, and responsive layouts.
- Exclusion of `.theme-overlay`, `.theme-backdrop`, and `.theme-wrap` from the universal background stripper in `wp-admin.css`.

### Fixed
- Enforced complete `display: none !important`, `pointer-events: none !important`, and `visibility: hidden !important` on `.theme-overlay` when inactive, preventing the overlay from capturing clicks across WP Admin pages when no modal is open.
- Restored hard blur glass effect to WordPress Settings Connectors list cards (`.connectors-page .components-item`) and excluded them from universal background stripping in `assets/css/wp-admin.css`.
