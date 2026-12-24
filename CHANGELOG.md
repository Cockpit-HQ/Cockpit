# Release Notes

## Unreleased

- REST and GraphQL: only expand published linked content from models readable by the API caller
- Content API: restrict aggregation to supported read-only stages and enforce model permissions for lookups
- REST and GraphQL: enforce publish permissions when creating and updating content
- Content Admin: require POST and CSRF validation when saving model items, reordering trees, or removing tree nodes
- Users, Roles & API Keys: prevent delegated managers from assigning or managing roles beyond their own permissions
- API authentication: reject personal API keys belonging to inactive users

## 2.14.2 (2026-12-08)

- Upgrade TipTap to v3.32.1
- Richtext: fix spurious update on load, linkifyjs duplicate init warnings, and dropped custom link schemes
- Richtext: add settings for disabled features, heading levels, custom `blockStyles`, and bubble/floating menus
- Buckets: restrict `cmd` to built-in actions and add `buckets/permissions` (case-insensitive bucket names, `'*'` also inside a permission list), `buckets/strict`, `buckets/allowed_uploads`, and `buckets/max_upload_size`
- Buckets: harden upload/rename filename sanitization, temp file cleanup, lazy folder creation, and picker error handling
- SVG sanitizer: sanitize `.svgz` and SVG uploads/renames (Buckets, Assets) and block animated `href`/event-handler XSS
- Assets: align blocked upload extensions with Buckets (`php3`–`php8`, `pht`, `shtml`, `xht`, `xhtm`)
- Assets: validate `mode`, `mime`, and `quality` before thumbnail hashing and reject `.`/`..` path segments in `Asset::image()` (symlinked folders inside uploads keep working)
- Async helper: require per-worker tokens for HTTP fallback, clean up expired worker scripts, and add `async/url` option
- `.htaccess` & Docker: block PHP under `storage/`, SQLite WAL/SHM/journal and `.idx` files, trailing-path PHP execution, enable `mod_headers` (also in the Apache image), and add SVG/XML sandbox CSP, also for any other XML/HTML content type served from `storage/` (Apache & FrankenPHP)
- Lime: block magic/underscore/protected controller actions in `Lime\App::invoke()`; such names still reach `__catchall` (e.g. Detektivo indexes like `_posts`)
- i18n: validate locale identifiers and enforce `realpath` containment on translation loading and user saves
- Install & Spaces: display a security notice during installation when the default `sec-key` is in use, write `storage/data/.htaccess`, and validate space names as a single path segment (dotted names like `example.com` and symlinked space folders keep working; removing a symlinked space only removes the link)
- CSRF: replace stored tokens that no longer verify (e.g. after the installer set a new `sec-key`) instead of failing every login
- Spaces: remove `DotEnv` expansion from DB connection tests, require `mongodb://` URIs, and fix the `datastorage` pre-check
- API keys: require `POST` + CSRF on `Api::save()` and block non-super-admins from managing or listing `admin`-role keys
- Users & Roles: enforce super-admin boundaries, resolve role `appid` from storage on delete, hide other users' `apiKey`/`twofa.secret`, and restrict `Users::load()` filter fields, sorting and projections
- ACL: strict super-admin check; reject non-string roles and non-string `_id` values (query operators) when saving/removing users, roles and API keys
- ScriptLite: string index reads (`s[0]`, `s[i]`, `s["1"]`) return the character instead of `undefined`, and spread / rest destructuring of strings work by code point (`[..."hé"]`, `const [a, ...r] = "abc"`); stringifying or joining self-referencing arrays no longer exhausts memory (cycles become `''` as in JS, deep nesting throws a catchable `RangeError`); transpiler: fix in-place array methods on computed receivers (`a[i].push()`, `pop`, `shift`, `unshift`, `splice`, `sort`, `fill`), writes and `delete` through nested object members, multi-argument `push`, `null` elements in array-to-string, and string indexing (code points, no negative offsets, `undefined` past the end), `for…of` and array destructuring over strings
- System Utils: enforce ACL checks on `revisions()` and CSRF validation on `flushCache()` and `resetOpcache()`
- Updater: require master super-admin, `POST`, and CSRF; enforce HTTPS downloads, SHA-256 verification when a checksum file is published (required with `updater/requireChecksum`), optional Ed25519 signatures (`updater/publicKey`), Zip Slip/symlink protection, temp cleanup, and show failure reasons in the UI

## 2.14.1 (2026-08-26)

- Refactor session state management and event stream handling in admin module
- Replace `App.utils.$interpolate` / `App.utils.interpolate` `Function`-based evaluation with sandboxed JSLite execution to reduce browser-side code execution risk while preserving display template behavior
- Sanitize Set field and tree display template output to prevent stored XSS while preserving safe HTML formatting
- Sanitize asset titles on save and escape asset metadata when rendering Asset fields to prevent stored XSS
- Add manual admin account input on installation
- MongoLite: Refactor document encoding in Collection class to improve error handling
- Prevent users to update their active status without needed permissios
- Breaking: JWT HS256 signing now requires keys to be at least 32 bytes long; update short `sec-key` before upgrading
- Fix Set field options retaining fields from the previously created Set field
- Fix path traversal in PHP built-in server space storage file handler @geo-chen
- Harden bucket upload and rename filtering to block executable/HTML file types and PHP/HTML MIME types
- Add dummy password check to prevent timing attacks in login method
- Refactor URL construction in cron.php for better readability and security
- Enhance argument normalization and validation un Ffmpeg/Vips helpers
- Fix state validation for unpublished singleton items
  
## 2.14.0 (2026-03-30)

- Improve KISS components
- MongoLite: Restrict query callbacks (`$func`, `$fn`, `$f`, `$where`, direct criteria callbacks) to anonymous closures only
- Improve logging utility: validate log type and enhance context handling
- Add support for custom ACL permission expression (via ScriptLite)
- Content: Add `meta.computed` ScriptLite support for save-time computed fields
- Fix Bucket path traversal vulnerability
- Enhance SVG file handling during uploads
- Improve Thumbhash class with enhanced validation and error handling
- MongoLite: Optimize sorting performance
- Content: Validate and enforce ACL permissions on `$lookup` stages in aggregate pipeline
- Harden session cookie handling: enforce `HttpOnly`, auto-detect `Secure`, validate `SameSite`, and support configurable cookie params via `session.cookie`
- Sanitize display values in `field-select` and `field-tags` components to prevent XSS

## 2.13.5 (2026-03-09)

- Add support for PHP 8.5+ compatible custom SQLite functions (IndexLite lib)
- Add identi.callback.data event trigger
- MongoLite: Refactor equality checks with `matchesDirectValue` helper method
- Add ScriptLite lib to support run sandboxed ECMA Script subset code
- MongoLite Aggregation Optimizer: Escape identifiers and JSON paths to ensure safe usage in SQL queries
- Tower: Prevent shell injection by using Process array form
- Fix stored XSS vulnerability in user profile twofa.secret field

## 2.13.4 (2026-01-29)

- Remove ReflectionMethod::setAccessible() calls (deprecated since PHP >=v8.5)
- Fix deprecated non-canonical cast usage
- Add a dry-run option to the CLI update command and add logging to the update process
- Refactor MongoLite + add support for more MongoDB aggregation operators
- Fix the possibility to delete files outside of Cockpit as super admin
- Fix Async code generation

## 2.13.3 (2026-01-09)

- Micro performance improvements by explicitly marking global functions in a namespace context
- Add `--translate` option to `app:i18n:create` command and refactor string extraction
- Improve JSON viewer dialog
- Enhance DotEnv parsing to support quoted, multiline, and typed values, and improve variable resolution with circular reference detection.
- Improve SVG sanitization on upload
- Fix vulnerabilities in MongoLite QueryOptimizer and content aggregation api @DQH1

## 2.13.2 (2025-12-31)

- Fix Updater view
- Add support for multiple mailer accounts
- Add possibility to set parent folder for an asset folder
- Fix GraphQL error when field definition is missing `multiple` property
- Add `system:fix-mongolite-collection-json` command to fix malformed JSON entries in a MongoLite collection

## 2.13.1 (2025-12-26)

- Fix kiss-cover helper class #294

## 2.13.0 (2025-12-21)

- Add system mailer test functionality
- Clean up inactive worker PIDs
- Add query optimizer to MongoLite
- Make IndexLite more compatible with Meilisearch
- Add group filtering to app search results
- Upgrade TipTap to v3
- Add parallel job processing to worker using the `parallel` extension if available
- Fix App.utils.selectAsset causing MongoDB error with empty filter
- Add parallel batch execution method to Async helper
- Add FrankenPHP worker mode support
- Fix PHP v8.5 MongoLite database compatibility by using Pdo\Sqlite if available.
- Add initial RTL support

## 2.12.1 (2025-10-26)

- Fix Identi module usage with spaces
- Fix video preview in assets manager spotlight
- Improve RedisLite and ESQL lib
- Fix missing fixToHeight method for image api
- Add image assets preset support
- Fix nested _id filtering (mongodb)
- Enhance field-object component to support strict JSON mode
- Enhance field-boolean component with integer mode support
- Update Uppy.js from v4 to v5
- Fix missing _id on assets folder creation (mongodb)


## 2.12.0 (2025-08-01)

- Trigger additional `app.user.logout.after` on user logout
- Improve IndexLite lib
- Improve MongoLite compatibility with MongoDB
- Add chart.js lib + vue-chart component
- Add lightweight SQL pdo wrapper `ESQL` lib
- Add Identi module to enable OAuth based logins - sponsored by @unchainedshop
- Add custom folder icon support in assets manager
- Add `assets.before.remove` event
- Added an experimental feature to filter content based on the attributes of its linked items. This allows for more granular queries using the `@{fieldname.property}` syntax, such as `@author.name: 'Ozzy'`

## 2.11.4 (2025-07-01)

- Assets: add video transcoding helper function
- Assets: Improved HTTP caching when output parameter `o` is used (image api)
- Add color picker functionality to wysiwyg field
- Escape user-provided data to prevent XSS vulnerabilities in views (admin ui).
- Add config setting `tower.disabled` to disable tower in admin ui
- Update Vue to v3.5.17

## 2.11.3 (2025-05-01)

- Fix assets image api to support "original" value for width and height
- Fix nav field
- Fix memory leaks when using MongoLite (because of eval based filter process)
- Optimize video thumbnail creation using ffmpeg
- Optimize MongoLite Aggregation Implementation
- Initial (beta) lite job worker implementation

## 2.11.2 (2025-03-11)

- Update content dashboard widget to sort models by latest updated item
- Fix login dialog loading in spaces
- IndexLite fixes + improvements
- Fix MongoLite db options

## 2.11.1 (2025-02-25)

- Include filename in file editor header (finder)
- Add video duration meta info on asset upload (if ffmpeg is available)
- Refactor content model picker field
- Refactored Dashboard

## 2.11.0 (2025-02-17)

- Update PHP requirement to v8.3
- Add App.utils.selectAsset helper
- Add support for sorting content items in content item picker dialog
- Fix cache helper: ensure cache file existence before reading cache content
- Add assets:files:fixvisibility tower helper command
- Add password reset functionality
- Use fallback i18n root config path for spaces
- Add PHP version compatibility check during update
- Generate random admin password on initial installation
- Enhance view rendering flow with pre/post render hooks

## 2.10.3 (2024-12-30)

- Allow to send custom headers via mailer service
- Remove choices.js dependency
- Fix kiss-sticky z-index issue
- Fix IndexLite\Index::removeDocument

## 2.10.2 (2024-12-08)

- Fix $near filter for MongoLite
- Add content.index.side-panel and content.collection.items.side-panel triggers
- Add meta information field to accounts
- Improve user filtering (admin ui)
- Improve php 8.4 compatibility
- Add unique field value check configuration

## 2.10.1 (2024-11-17)

- Update Vue to v3.5.13
- Improve field condition behavior
- Fix avif output using image api
- Fix MongoLite edge error (table exists)
- Add more checks during Cockpit update
- Make field actions available for multiple values fields
- Locale data support for asset information
- Update GraphQL playground
- Add app:request:after event triggered after fastcgi_finish_request (if available)
- Improve tower terminal ux (admin ui)
- Add message filter to logs ui

## 2.10.0 (2024-11-05)

- Update Vue to v3.5.12
- Fix request param casting (array to string)
- Replace TinyMCE with Tiptap
- Fix verbose required field error messages
- Fix locale fields projection in content api
- Optimize admin assets loading
- Replace drag-n-drop lib (admin ui)

## 2.9.4 (2024-10-07)

- Update Vue to v3.5.11
- Fix debug error view
- Fix delayed field projection on populated fields
- Catch + debug warnings
- Add filter env vars
- VACUUM all sqlite dbs on clear cache
- Remove noty, lodash lib dependencies

## 2.9.3 (2024-09-20)

- Fix adding users error due to uncomplete 2FA lib

## 2.9.2 (2024-09-19)

- Improve clean file name generation on upload
- Fix SQLSTATE[HY000] error on update items with newer SQLite versions
- Update Vue to v3.5.6
- Replace placeholders in preview urls (id, locale, field value)
- Mark unpublished linked content items
- Pass a list of checks to perform on system healthcheck route (db, memory, fs, redis, smtp, custom)
- Improve locale editing ui
- Update 2FA lib

## 2.9.1 (2024-08-26)

- Sort env variables by name
- Update Vue to v3.4.38
- Update Uppy to 4.2.0
- Fix late fields projection used on populated fields
- Add collection content views

## 2.9.0 (2024-08-08)

- Update Uppy to 4.0.4
- Update Vue to v3.4.36
- Add spaces.spaces.created event
- Fix SQLite double-quoted string literals issue #194
- Add content:index:list, content:index:create and content:index:remove tower commands
- Add $near operator support for MongoLite queries
- Fix App.storage.get call error

## 2.8.6 (2024-07-14)

- Add missing response schema to OpenApi config
- Update Vue to 3.4.31
- Change internal $route, $base to $routeUrl, $baseUrl
- Add /content/items endpoint to batch collect content from multiple models
- Fix publish state check on single content item api
- Add magiclink login option (if smtp config available)

## 2.8.5 (2024-05-31)

- Update Vue to 3.4.27
- Fix upload asset modal zIndex issue
- Fix Uppy init/creation/cleanup
- Fix Uppy init on drag'n drop
- Add color set option to color field type
- Fix GraphQL query error requesting select type fields with multiple option
- Add missing HTTP status codes
- Add api rate limits config
- Add api allowed origins config
- Fix modal zIndex layer issues (admin ui)

## 2.8.4 (2024-05-05)

- Fix Content model creation edge case
- Fix GraphQL queries with float values in number typed fields
- Update icon font
- make /api/system/healthcheck available without token
- Update Vue to 3.4.26
- Improve system health check
- Fix possible dialog, offcanvas and popup z-index conflicts

## 2.8.3 (2024-04-08)

- Fix: Reflected Cross-Site Scripting via GraphQL Viewer
- Fix: Stored Cross-Site Scripting in Content Item using text fields
- Fix: Arbitrary File Write through Path Traversal and Rename Functionality of Finder
- Fix: Static Cross-Site Request Forgery Csrf Token
- Fix session after account save
- Fix deprecation message on mime check (image api)
- Update TinyMCE to v7.0.0
- Update uppy.js to v.3.23.0
- Add finder.disabled setting
- Add error notification on failed asset upload

## 2.8.2 (2024-03-19)

- Update Vue to 3.4.21
- Support $regex filter on list of strings (MongoLite)
- Add more schema configuration support for Redis based MemoryStorage connection strings
- Update referenced asset items on content item save
- Add App.utils.isNumeric helper function
- Add default icon-set
- Add system update admin ui

## 2.8.1 (2024-02-11)

- Allow to configure thumbnail storage path via config
- Fix content preview #171
- Update Vue to 3.4.18

## 2.8.0 (2024-01-31)

- Lazy loading of asset preview images
- Update Vue to version 3.4.15
- Require PHP >=8.2
- Add vips config option for more performant thumbnail generation
- Add ffmpeg config option for more video thumbnail generation support
- Fix download file / folder (Finder)
- Add alt text info for image assets
- Render asset field with multiple values as grid
- Add support for ${ENV_VAR} in config values
- Allow custom database settings on space creation
- Spaces groups
- Add account verification before deleting a space
- Add assets sorting
- Add quick sort tree item (move first or last)

## 2.7.2 (2023-12-30)

- Refactor fields renderer to support custom actions on fields
- Update Vue to version 3.4.0
- Sort content models alphabetically on overview page
- Add config option to store content models in database
- Fix table field scrollposition jump on editing data
- Filter also assets folder on simple string based search queries
- Add assets view limit setting (assets manger view)
- Trigger upload dialog when dragging files into assets manager
- Upload assets one by one to overcome max upload size limit

## 2.7.1 (2023-10-08)

- Fix broken assets loading for asset field with multiple values
- Fix referenced assets updates for content tree items
- Fix mime type of generated thumbnails in assets manager
- Add tower web console availability check
- Add fields outline for better navigation

## 2.7.0 (2023-09-15)

- Fix mime type detection on asset upload
- Fix possible Cross-site Scripting (XSS) in Rest/GraphQL viewer
- Add src setting for slect and tag fields to load options from internal sources
- Sanitize space name during installation
- Multiselect & delete of assets
- Add thumbhash to image assets on upload
- Move buckets code to system module
- Add support for custom meta data for asset fields
- Support for multiple assets selection (eg asset field with multiple values)
- Add color field value render function to show color in items list
- Add table view to assets manager

## 2.6.3 (2023-08-15)

- Prevent uploading .phps + .(x)html files in assets manager
- Require verification for updating user data
- Support post field projection after content population (via ..{fieldname})
- Extract width + height and colors from uploaded svg files
- Implement HTTP caching when using response cache (via rspc parameter)
- Resolve `{field}:locale` in filter and sort parameters
- Optimize icon font size
- Add missing meta fields to GraphQL model definitions @filipmiik
- Fix long text expanding grid items

## 2.6.2 (2023-07-31)

- Add video frame preview (assets manager)
- Fix `$not` for MongoLite
- Add `app.system.install` event trigger on initial installation
- Add support for closing dialogs via `Escape`
- Add cached modules loading
- Update icon font
- Fix global error handler when using spaces
- Auto map :{space}/storage/* to .spaces/{space}/storage/* (Apache)

## 2.6.1 (2023-06-24)

- Fix api token checking

## 2.6.0 (2023-06-21)

- Try to auto-generate meaningful linked content preview if display setting is missing
- Update Vue to v3.3.4
- Add missing permission settings @raffaelj
- Improve role permissions UI
- Show locale value picker only if multiple locales are available
- Use `crypto.randomUUID()` only if available
- Populate only allowed models in content api (thanks @Ccamm)
- Fix possible content `models` permission naming collision (thanks @raffaelj)
- Fix internal content find/populate api exposing data to users without required rights (thanks @raffaelj)
- Fix empty settings screen
- Add csrf token validation to internal api calls to improve security (thanks @Ccamm)
- Add clone functionality to tree content items
- Add additional checks to `/api/system/healthcheck`
- Fix disabling asset picker in wysiwyg field
- Improve fields projection (eg nested fields) when using MongoLite as data storage
- Use AG Grid instead of Tabulator.js as a foundation for the table field
- Limit number of files to upload in admin ui based on php setting `max_file_uploads`

## 2.5.2 (2023-05-18)

- Fix link content item dialog
- Update vendor libs

## 2.5.1 (2023-05-15)

- Fix js error thrown in dialog component
- Remove 2FA info from internal users/load api
- Update icons
- Minor UI improvements
- add `content.remove.before` event
- Refactor `kiss-popoutmenu` component to `kiss-popout`
- Introduce `user-info` component
- Update Vue to v3.3.2
- Update vendor libs

## 2.5.0 (2023-04-15)

- Fix initial item position on tree item creation
- Add avif image type support (depending on used GD lib)
- Add experimental natural language to mongo query support (only for admin ui filtering collection items and assets)
- Add lightweight indexing library (for full-text search)
- Make logged login data configurable
- Add filter models feature on role permission page
- Fix populate option singleton data queries via GraphQL
- Clone / duplicate collection items
- Refactor admin ui language loading
- Add `content:field:remove` and `content:field:rename` tower cli commands to cleanup content data after model changes


## 2.4.1 (2023-03-20)

- Add field preview renderer for boolen field
- Fix tag field
- Add display meta property support for tree content models
- Add active property to field-nav items
- Add additional security check when uploading files
- Fix assets image cache check
- Add thumbnail api usage to internal bucket storage file previews
- Improve revisions display performance

## 2.4.0 (2023-03-08)

- Add additional security check editing php files in finder
- Fix base64 encoding data not in latin char range
- Add internal bucket storage container feature
- Add /content/tree/{model} api endpoint
- Batch edit content items
- Update vendor libs

## 2.3.9 (2023-02-13)

- Fix batch state update (when using MongoLite) #75
- Fix min/max settings for number fields #76
- Set X-Frame-Options to prevent possible clickjacking via iframe layer
- Allow to load linked content items in display previews #78
- Allow to load thumbnails from linked assets in display previews

## 2.3.8 (2023-02-04)

- Fix not allowed user role modification by intercepting request
- Fix tree item view #72
- Update Vue to v3.2.47
- Improve svg loading for <kiss-svg /> elements
- Update vendor libs

## 2.3.7 (2023-01-31)

- Batch update collection items state
- Add state filter to collection items view
- Fix possible infinite content population loop
- Fix filter option for collection link field
- Add content view aside event triggers
- Deep clone data object for preview interpolation
- Update vendor libs

## 2.3.6 (2023-01-03)

- Fix tree model nesting items
- Fix table preview for repeatable wysiwyg fields
- Fix clearing readonly fields
- Fix filter option for collection link field
- Update vendor libs

## 2.3.5 (2022-12-15)

- Fix getallheaders keys
- Improve assets api error message on missing parameters
- Add placeholder container if empty nav field
- Add autofocus to app search field on show
- Add current locale context to fields in fields renderer component
- Invalidate opcache for edited php files via finder
- Remove avif support due to unpredictable server configurations
- Fix PHP 8.2 related issues
- Fix `maxlevel` meta property if value is 0
- Define default sorting of items in collection model meta settings
- Auto-resolve $DATE() values in db queries

## 2.3.4 (2022-11-25)

- Fix user settings updating for users without admin role
- Update vendor libs
- Update Vue to 3.2.45
- Cache loaded icons in admin view
- Add drag'n drop upload of files support (finder module)
- Fix cross-origin error (content previews) @isemog

## 2.3.3 (2022-11-02)

- Add ESC + auto focus support for dialogs
- Update Vue to 3.2.41
- Add finder module (only for super admin users)
- Set default value to false for boolean fields
- Update vendor libs

## 2.3.2 (2022-10-24)

- Add clear cache action
- Fix spaces load error if spaces folder does not exists


## 2.3.1 (2022-10-21)

- Fix return type for Utils::parseSize
- Update Uppy.js to v3.0.1
- Resolve nested linked content items on content item population
- Auto-populate content item for content previews
- Fix response cache
- Fix time field error (list option)
- Refactor CORS preflight handling
- Add spaces feature (beta)

## 2.3.0 (2022-09-16)

- Update vendor libs
- Fix field-object js error
- Don't apply default content fields on update (saveItem)
- Fix GraphQL error when numeric field names are used
- Fix wysiwyg field (Safari) #24
- Fix enter on selected result in app search
- Update Vue to 3.2.39
- Improve custom api endpoint resolving
- Fix updating items via API #27 @o-


## 2.2.2 (2022-08-20)

- Add `./tower app:update` cli command to update Cockpit to the latest or specific version
- Fix exposing 2FA secret in JWT token on login
- Enable keyboard navigation in search modal #14 @raffaelj
- Prevent double loading of field-code.js #15 @raffaelj
- Fix 2fa for login modal #13 @raffaelj

## 2.2.1 (2022-08-10)

- Fix linked tree content item display resolver
- Refactor content models index page

## 2.2.0 (2022-08-08)

- Add create|update|delete endpoints content item to REST API
- Add GraphQL mutation saveContentItem to create|update content items
- Add GraphQL mutation deleteContentItem to delete content items
- Add app side panel (admin layout)
- Stop execution of code after redirecting

## 2.1.2 (2022-08-04)

- 🚨 Fix typo field-contentItemtLink -> Need to re-assign field type contentItemLink 🚨
- General cleanup + fix typos
- Add content tree items reorder permission
- Refactor app layout header
- Show more detailed error message if saving user settings fail
- Hide publish state configuration ui if missing permission to mange publish state
- Fix selected item link of tree model
- Fix missing assets folders permission checks

## 2.1.1 (2022-08-02)

- Fix tree model route in app search results
- Fix loosing nested level on saving tree item

## 2.1.0 (2022-08-01)

- Add initial global app search implementation (alt|option + f)
- Minor fixes on closing html tag + uninitialized variable #11 @remluben
- Update lib/vendor
- Update vendor assets sortablejs v1.15, uppy v2.13.1, tinyMCE v6.1.2
- Add model type tree - organize content items as tree

## 2.0.2 (2022-07-20)

- Fix select boxes in dark theme (chrome on windows) #8
- Change login (noun) to log in (verb)
- Fix required field check on nested repeatable items
- Enable picking item by clicking on empty placeholder area (Asset + Content Link field)
- Open api playground with preselected api key
- Enable clear field function also in nested fields
- Make fields-manger + fields-renderer component available by default
- Set content model icon

## 2.0.1 (2022-07-17)

- Refactor admin ui localization
- Object.freeze App._vars + App._paths
- Make logged in user information available on the client side (App.user)
- Update .htaccess file to deny public access to php files except router entry index.php
- Add visual hover state to content item tables

## 2.0.0 (2022-07-13)

- Initial release 🍾🥳
