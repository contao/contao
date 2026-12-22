# Changelog

This project adheres to [Semantic Versioning].

## [5.3.57] (2026-12-22)

**Fixed issues:**

- [#10751] Correctly update the newsletter subscriptions in "edit multiple" mode ([leofeyer])
- [#10747] Allow more than 255 characters in the listing module details fields ([pawell67])
- [#10720] Remove listeners that rely on the missing search indexer ([bytehead])
- [#10677] Fix the synchronization of newsletter subscriptions when editing members ([dennisbohn])
- [#10745] Create the two-factor firewall config with the Scheb factory ([zoglo])
- [#10717] Fix the MySQL 5.7 compatibility ([ausi])
- [#10721] Fall back to plain text if the code element language is unknown ([zoglo])
- [#10706] Respect the configured Doctrine naming strategy ([bytehead])
- [#10705] Speed up cold frontend search indexing ([Toflar])

## [5.3.56] (2026-12-15)

**Security fixes:**

- [GHSA-v3pq-98cc-pwcr]: Remember-me tokens are not revoked when enabling two-factor authentication
- [GHSA-98hm-58c9-9jx6]: Login link disclosure in the back end preview
- [GHSA-488c-h59c-mrf9]: Improper session invalidation when the activation period of a user expires
- [GHSA-4jw6-456m-3gw3]: Trusted devices are not revoked when enabling two-factor authentication
- [GHSA-qh4m-xxcv-qmc4]: Stored cross-site scripting in the backend picker
- [GHSA-g7g5-3m7j-hqh3]: Comment subscription tokens can be leaked via 404 pages
- [GHSA-wm32-jj66-325j]: Filemount restrictions not enforced in the FileTree widget
- [GHSA-rq8m-jwpr-x4mr]: Improper access control in the file editor
- [GHSA-4q9r-hfqg-jm43]: Information disclosure in the frontend search index
- [GHSA-fjx8-48jf-r2vp]: Insufficient permission check in the CSV import
- [GHSA-mrxc-hhfq-r2qm]: Stored cross-site scripting via the CSV import
- [GHSA-h847-8r25-q6xj]: Insufficient permission checks when restoring previous versions

## [5.3.55] (2026-12-11)

**Fixed issues:**

- [#9728] Increase the size of the remove button for multiSrcSortables ([zoglo])
- [#10614] Prevent circular forward page resolution ([Toflar])
- [#10695] Preserve DBAFS parent UUIDs when moving folders ([Toflar])
- [#10692] Prevent Twig exceptions with `is defined` ([leofeyer])
- [#10688] Limit DBAFS row loading for single-path syncs ([Toflar])
- [#10690] Skip parent directory listings when syncing an existing file ([Toflar])
- [#10664] Keep the "copy multiple" clipboard when creating or moving records ([Lars-])
- [#10686] Make the permission warnings more specific ([leofeyer])
- [#10641] Use CSP on the pretty error screen ([fritzmg])
- [#10666] Integrate the upstream changes to `NoPrivateNetworkExceptRootPagesHttpClient` ([ausi])
- [#10656] Make the field IDs of the login module unique ([tonsinn])
- [#10671] Move the CAPTCHA validation before the newsletter channel check ([lukasbableck])
- [#10669] Encode HTML content in the theme import view ([ausi])
- [#10660] Fix content element previews not working for very large HTML comments ([fritzmg])
- [#10647] Simplify the `cross_env` cache definition ([leofeyer])
- [#10639] Throw a recursion exception in `InsertTagParser` ([fritzmg])
- [#10638] Remove search index tables and maintenance tasks when disabled ([fritzmg])
- [#10629] Use `datetime_immutable` everywhere ([fritzmg])
- [#10618] Fix a deprecation in `BackendMain::compileTemplateData()` ([fritzmg])
- [#10613] Use the correct variable in `System::loadLanguageFile()` ([leofeyer])
- [#10586] Fix the default file uploader not being used ([zoglo])
- [#10587] Show the error message if the 2FA verification code is invalid ([zoglo])
- [#10581] Use `source_attr` from figure options ([ausi])
- [#10567] Remove table locking from cron ([ausi])
- [#10569] Fix the cron scheduler auto mode argument ([Toflar])
- [#10552] Only pass string values to `Input::setGet()` ([aschempp])
- [#10124] Use a shared app cache for cron and web worker ([fritzmg])
- [#10558] Use the Escargot factory to get the crawl queue schema ([aschempp])

## [5.3.54] (2026-11-11)

**Security fixes:**

- [GHSA-xh3r-77ch-frm3]: Stored cross-site scripting in the file manager via crafted filenames
- [GHSA-wvj5-rchg-986m]: NoPrivateNetworkExceptRootPagesHttpClient does not pin the checked IP of cached hosts
- [GHSA-6m74-9w88-r3fh]: Insert tag injection in the breadcrumb module on 404 pages
- [GHSA-5mg3-mv6j-57wc]: Session invalidation upon enabling or disabling 2FA
- [GHSA-pc2r-hvrc-f4v6]: Cross-site scripting in the figure insert tag
- [GHSA-rgq4-cg48-xjxj]: Insufficient CSRF protection for backend login
- [GHSA-26h3-f97j-vj85]: Contao crawler leaks confidential headers
- [CVE-2026-126662]: Filemount access-control bypass in DC_Folder::editAll
- [CVE-2026-126663]: Path traversal via decode-after-check in the image insert tag
- [GHSA-4mx5-xq7q-77cm]: Server-side request forgery via unvalidated RSS feed URLs in the legacy module
- [GHSA-58r4-2p86-jp4x]: HTML sanitizer is vulnerable to DOM clobbering

## [5.3.53] (2026-11-06)

**Fixed issues:**

- [#10545] Add `aria-describedby` to the back end tooltips ([zoglo])
- [#10542] Complete the 2FA provider for valid backup codes as well ([zoglo])
- [#10539] Do not use autoconfiguration for shared listeners ([leofeyer])
- [#10537] Migrate `feedBase` from legacy feeds ([fritzmg])
- [#10499] Add the base URL for news feeds ([fritzmg])
- [#10533] Fix the base path in two templates ([leofeyer])
- [#10473] Backport checking for the theme slug when rendering Twig surrogate templates ([zoglo])
- [#10525] Fix a potential `undefined array key` warning in the `Dbafs` service ([qzminski])
- [#10409] Do not use the `asset` function for theme files ([aschempp])
- [#10490] Render fragments always inline in the back end ([fritzmg])
- [#10488] Handle fragment response exceptions in preview ([fritzmg])
- [#10461] Fix non-transitive route sorting ([ausi])
- [#10452] Prevent an error when editing a missing module ([aschempp])
- [#10449] Support Escargot 2.0 while retaining 1.x compatibility ([Toflar])
- [#10446] Remove leftover logout stuff ([aschempp])

## [5.3.52] (2026-10-09)

**Fixed issues:**

- [#10427] Require `enshrined/svg-sanitize` in version `^1.0` ([zoglo])
- [#10406] Ensure file extensions are checked in lowercase when searching for files ([qzminski])
- [#10408] Fix division by zero in the pagination menu if no limit is set ([zoglo])
- [#10368] Rollback all changes if an undo operation fails ([lukasbableck])
- [#10372] Also use a file content hash in the combiner ([fritzmg])
- [#10390] Keep an explicit link title on a figure with a lightbox ([developerjillur])
- [#10385] CAPTCHA replay protection can be bypassed ([leofeyer])
- [#10373] Correctly prepend the assets URL ([lukasbableck])
- [#10336] Do not swallow the error responses of download requests ([bytehead])
- [#10337] Fix a warning in the indexer when multiple types are specified in JSON-LD ([lukasbableck])
- [#10327] Prevent forms from being submitted multiple times by sending the POST request again ([lukasbableck])
- [#10352] Handle predefined image sizes without densities in the preview factory ([developerjillur])
- [#10332] Remove the parameters of previous download URLs when generating new ones ([bytehead])
- [#10350] Fix the `CrawlCommandTest` when console window is narrow ([fritzmg])
- [#10320] Fix the regex boundary check ([ausi])
- [#10323] Remove an obsolete `$user->save()` call ([aschempp])
- [#10290] Fix `LocaleUtil` for older ICU versions ([ausi])
- [#10288] Check for pcre.jit in PCRE backtrack limit test ([ausi])
- [#10268] Preserve stripped query parameters in redirects ([Toflar])
- [#10264] Fix incorrectly removed tags in labels ([lukasbableck])
- [#10284] Validate the table name in `getCurrentRecord()` ([ausi])
- [#10259] Add a table alias in the listing count query ([shoaib0300])
- [#10255] Remove known limitation for moving content elements into different parent types ([zoglo])
- [#10228] Do not unset the `$_FILES` array in the `FormUpload` class ([leofeyer])
- [#10198] Do not cast column values for aliases to binary ([lukasbableck])
- [#10191] Suppress warnings from failed DNS lookups ([Toflar])
- [#10188] Add additional type checks in the `PickerConfig` class ([bytehead])
- [#10189] Ignore the LinkedIn click identifier in the HTTP cache ([eki89])
- [#10183] Backport the HTML5-to-Twig template override order ([ausi])
- [#10185] Do not return from `finally` blocks ([ausi])
- [#10181] Prevent saving inherited backend user permissions ([Toflar])
- [#10179] Remove the deprecated `xss_protection` option ([leofeyer])
- [#10172] Ignore dates that cannot be converted when loading a widget ([aschempp])
- [#10176] Exclude `+intl-icu` from being a Contao translation domain ([bytehead])

## [5.3.51] (2026-08-31)

**Fixed issues:**

- [#10111] Use consistent `datim` field definitions ([fritzmg])
- [#10158] Check for the main request in more listeners ([fritzmg])
- [#10157] Do not set the translator locale for subrequests ([Toflar])
- [#10138] Process JSON-LD data for figures ([fritzmg])
- [#10059] Merge the module CSS classes for root page dependent modules ([bennyborn])
- [#10123] Backport the `BackendHelperRuntime` ([zoglo])
- [#10122] Optimize file counting in the maintenance module ([Toflar])
- [#10101] Use `Uuid::fromString()` for UUIDs with an unknown format ([ausi])

## [5.3.50] (2026-08-25)

**Security fixes:**

- [CVE-2026-107842]: Exposure of sensitive information through a stale search index
- [CVE-2026-107843]: Unrestricted activation email resending
- [CVE-2026-107848]: Cross-site request forgery in custom backend actions
- [CVE-2026-107844]: Path traversal in the images controller
- [CVE-2026-107845]: Cross-site scripting in the comments bundle
- [CVE-2026-104884]: Cross-site scripting in the frontend search results
- [CVE-2026-104883]: Non-admin users can self-grant permissions that implicitly make them administrators
- [CVE-2026-104882]: Improper access control in the CSV import wizard
- [CVE-2026-104881]: Improper access control in the newsletter module

## [5.3.49] (2026-08-06)

**Fixed issues:**

- [#10086] Use `NodeCaptureInterface` for `AddNode` ([fritzmg])
- [#10080] Support string UUIDs for `posterSRC` in the player element ([qzminski])
- [#10076] Prevent array-to-string warnings in JSON-LD context definitions ([Toflar])
- [#10063] Fix the cache settings inheritance ([fritzmg])
- [#10067] Add default values for the `content_element` and `frontend_module` Twig functions ([ausi])
- [#10065] Increase the size of `tl_log.browser` ([ausi])
- [#10046] Add the new element CSS classes in addition to the old ones ([leofeyer])
- [#9931] Fix the blank label for the root page dependent module ([zoglo])
- [#10007] Fix `VideoObject` JSON-LD as per Google Schema Validator requirements ([lukasbableck])

## [5.3.48] (2026-07-13)

**Security fixes:**

- [CVE-2026-57232]: Server-side request forgery via unvalidated RSS feed URLs

**Fixed issues:**

- [#10004] Resolve insert tags in the accordion header ([dennisbohn])
- [#9996] Only consider items from the same `ptable` for sorting ([lukasbableck])
- [#9926] Fix compatibility with ICU version 78 ([ausi])
- [#9920] Handle invalid database values in the `InputUnit` widget ([aschempp])
- [#9940] Remove the obsolete `Input::setGet()` from the event list ([ausi])
- [#9915] Handle file errors in the Twig filesystem loader ([aschempp])
- [#9927] Delete `OptIn` tokens if the model does not exist anymore ([fritzmg])
- [#9911] Complete the contao 2FA provider on the `code_valid` event ([zoglo])

## [5.3.47] (2026-06-18)

**Security fixes:**

- [CVE-2026-55824]: Contao crawler leaks auth credentials to external hosts

**Fixed issues:**

- [#9894] Support  the `form` attribute in widgets ([aschempp])
- [#9900] Fix an issue with adding multiple `ptable` conditions to `$strWhere` ([lukasbableck])
- [#9903] Use the correct sitemap namespace identifier ([lukasbableck])
- [#9888] Convert binary UUIDs in user insert tag ([fritzmg])
- [#8688] Remove newsletter deny list entries upon activation ([de-es])
- [#9879] Generate `panel` in `DC_Folder` before adding messages ([lukasbableck])
- [#9878] Check `ptable` when fetching child records ([lukasbableck])
- [#9880] Enable cache invalidation in `dev` ([fritzmg])
- [#9875] Simplify converting the backend headline to the page title ([leofeyer])
- [#9848] Restrict web-triggered cron/worker execution to the Contao scope ([Toflar])
- [#9868] Allow version 4 of `spatie/schema-org` ([leofeyer])
- [#9850] Fix non-DBAFS images not appearing in the search results ([qzminski])
- [#9847] Simplify the search index listener ([Toflar])
- [#9841] Remove `<style>` and `<script>` content when converting HTML to plain text ([lukasbableck])
- [#9844] Do not enforce 2FA when impersonated ([aschempp])
- [#9819] Support self-closing tags in the `Input::stripAttributes()` method ([leofeyer])
- [#9823] Add a trace to the maximum insert tag nesting level exception ([Toflar])
- [#9812] Allow a lower `--time-limit` for messenger workers ([fritzmg])
- [#9811] Add an `attributes` variable to the `player.html.twig` template ([fritzmg])
- [#9795] Correctly set the poster URL in the `PlayerController` ([leofeyer])
- [#9783] Fix setting integer properties on models to invalid types ([ausi])
- [#9779] Improve the support and documentation of `sizes=auto` in images ([ausi])
- [#9787] Use the null-safe operator for `getBaseUrl()` and `getBasePath()` ([Toflar])

## [5.3.46] (2026-04-24)

**Fixed issues:**

- [#9756] Conflict with `league/flysystem-bundle` 3.7 ([ausi])
- [#9730] Show infinitely repeating events only once if the list is open-ended ([ausi])
- [#9736] Require `symfony/polyfill-php84` and update the usage of `Mysql::ATTR_MULTI_STATEMENTS` ([zoglo])
- [#9711] Support JSON-LD multiple types ([koertho])
- [#9717] Fix the missing `Vary` header in the CAPTCHA controller ([Toflar])
- [#9701] Cast bigint columns to integer ([ausi])
- [#9704] Add the charset to the news feed content type ([fritzmg])
- [#9694] Normalize paths in the `generateScriptTag()` and `generateStyleTag()` methods ([fritzmg])
- [#9665] Add the missing aspect ratios for Reels, Shorts and TikTok videos ([fritzmg])
- [#9656] Add text overflow handling to the `tl_tip` class ([Tastaturberuf])
- [#9625] Move the template editor check to a `save_callback` ([fritzmg])
- [#9638] Check for nested parent tables in the picker ([aschempp])
- [#9635] Encode invalid and disallowed URL protocols in BBCode ([ausi])

## [5.3.45] (2026-03-04)

**Fixed issues:**

- [#9617] Fix the active status assignment when synchronizing newsletter recipients ([zonky2])
- [#9308] Always allow pages to be copied to clipboard ([fritzmg])
- [#9611] Remove `@charset` and BOM from the compiled SCSS files ([fritzmg])
- [#9597] Trigger the `InteractiveLoginEvent` for the back end login ([falkgeist])
- [#9591] Remove `preserveTags` for password fields ([fritzmg])
- [#9574] Reset the globals and the response context on error pages ([fritzmg])
- [#9571] Use `platformOptions` instead of `customSchemaOptions` ([fritzmg])
- [#9564] Add the missing migration service definitions ([Toflar])
- [#9509] Fix the boolean return types of the validator ([ausi])
- [#9489] Do not dispatch search index messages in debug mode ([lukasbableck])
- [#9486] Remove the `value` field from the `password` palette ([fritzmg])
- [#9467] Add the missing `basicEntities` conversion for form fields ([fritzmg])
- [#9419] Allow to enable basic entities for the `MetaWizard` ([fritzmg])
- [#9395] Purge `tl_cron_job` records older than 1 year ([fritzmg])
- [#9418] Remove HTML in the tooltip of `fileTree` preview images ([fritzmg])
- [#9425] Fix an error in the profiler ([fritzmg])
- [#9416] Delete old XML files when migrating news feeds ([fritzmg])
- [#9415] Normalize the URL field length ([fritzmg])
- [#9400] Always use the `contao.listener.image_size_options` service ([fritzmg])
- [#9396] Normalize the `imageSize` fields ([fritzmg])
- [#9387] Do not show an error for unexpected subsequent migrations ([ausi])
- [#9345] Fix the line height for select and input fields ([fritzmg])
- [#9354] Add a BC comment for `doctrine/dbal < 4.5.0` ([ausi])
- [#9339] Do not run migrations that were not previously pending ([ausi])
- [#9328] Prevent circular references when nesting records ([patrickjDE])
- [#9285] Check for `FORM_SUBMIT` in `ModuleLogin::generate()` ([fritzmg])
- [#9213] Fix the Contao icon color in the profiler ([lukasbableck])

## [5.3.44] (2026-01-12)

**Fixed issues:**

- [#9200] Fix inconsistent hashes for schema changes ([lukasbableck])
- [#9182] Fix the tooltip flickering in the header bar ([zoglo])
- [#9168] Use `break-word` in listings ([fritzmg])
- [#9166] Improve the CAPTCHA script ([ausi])
- [#9121] Use the image UUID in search results ([fritzmg])
- [#9112] Fix the "Loading data …" box styling issues ([fritzmg])
- [#9089] Improve the `NewsFeedListenerTest` ([fritzmg])
- [#9090] Use `MockHttpClient` in `FactoryTest` ([fritzmg])
- [#9092] Fix a missing host in the `be_conflict` template ([aschempp])
- [#9059] Fix various PHP 8.5 issues ([aschempp])
- [#9061] Skip cron jobs in maintenance mode (again) ([aschempp])

## [5.3.43] (2025-11-26)

**Fixed issues:**

- [#9045] Fix the legacy accordion templates ([zoglo])

## [5.3.42] (2025-11-25)

**Security fixes:**

- [CVE-2025-65960]: Remote code execution in template closures
- [CVE-2025-65961]: Cross-site scripting in templates

**Fixed issues:**

- [#9032] Also delete the dev cache in `contao-setup` ([fritzmg])
- [#8997] Fix `isHidden()` for `ContentProxy` ([fritzmg])
- [#9023] Fix a PHP8 issue in the module wizard ([aschempp])
- [#9024] Fix rendering member fields without label ([aschempp])
- [#9011] Only load disabled images in `AjaxRequest.toggleField` if they exist ([zoglo])
- [#8945] Use the original Swiper markup ([leofeyer])
- [#9015] Ignore web profiler requests in the search index and fix the back end request regex ([fritzmg])
- [#8991] Move the try/catch block only around the insert statement ([bytehead])
- [#8993] Fix a bug with HTML encoded styles in `HtmlAttributes` ([ausi])
- [#8996] Fix a typo for `addBefore` in `ModuleFaqReader` ([fritzmg])

## [5.3.41] (2025-11-13)

**Fixed issues:**

- [#8969] Correctly set the table on fake DC in copy callback ([aschempp])
- [#8986] Fix a bug with float values in the `HtmlAttributes` class ([ausi])
- [#8959] Fix the widget description if the label is not an array ([aschempp])
- [#8946] Fix an error when trying to render a deleted CE/FM via Twig function ([lukasbableck])
- [#8601] Change the response `Content-Type` for feeds in debug mode ([fritzmg])
- [#8941] Do not render the SERP preview on POST requests ([aschempp])
- [#8798] Correctly filter disabled groups in the front end ([bright-cloud-studio])
- [#8936] Do not check the publishing state for content URL results ([aschempp])
- [#8937] Do not check the parent page type when moving pages ([aschempp])
- [#8916] Pass through the `ImageInterface` instance in the figure builder ([fritzmg])
- [#8731] Replace insert tags in link titles in the hyperlink controller ([dennisbohn])
- [#8738] Ensure a correct cron job return value ([kuestenweb])
- [#8903] Do not preload reader modules if there are no articles in the layout ([zoglo])

## [5.3.40] (2025-09-30)

**Fixed issues:**

- [#8853] Use a pointer cursor for the preview toolbar toggle ([fritzmg])
- [#8879] Update `paragonie/constant_time_encoding` ([paragonie-security])
- [#8881] Handle directories in the file image preview ([aschempp])
- [#8859] Fix the `undefined method named "shouldPreload"` error ([ausi])
- [#8819] Do not hardcode the file preview ([aschempp])
- [#8751] Fix the template module class ([aschempp])
- [#8814] Do not check the page type when adding child pages ([aschempp])
- [#8805] Fix the permission check on pages in article view ([aschempp])
- [#8085] Preload the reader modules ([ausi])
- [#8795] Remove the deprecation from `Input::stripTags()` ([ausi])
- [#8780] Move the preview toolbar into the shadow DOM ([zoglo])
- [#8787] Handle infinite recursion in the insert tag parser ([ausi])
- [#8779] Check if the `Content-Type` header exists before using it in the `PreviewToolbarListener` ([lukasbableck])

## [5.3.39] (2025-09-04)

**Fixed issues:**

- [#8717] Only duplicate fragment services if needed ([Toflar])
- [#8759] Restore the "empty event list" message ([fritzmg])
- [#8754] Additionally check the `disablePermissionsChecks` flag for back end modules ([fritzmg])
- [#8730] Ignore empty styles in `HtmlAttributes::addStyle()` ([ausi])
- [#8755] Use a 16:9 aspect ratio in translations ([fritzmg])
- [#8746] Fix the default size of video elements ([aschempp])
- [#8752] Backup the response context ([aschempp])

## [5.3.38] (2025-08-28)

**Security fixes:**

- [CVE-2025-57758]: Improper access control in the back end voters
- [CVE-2025-57759]: Improper privilege management for page and article fields
- [CVE-2025-57757]: Information disclosure in the news module
- [CVE-2025-57756]: Information disclosure in the front end search index

**Fixed issues:**

- [#8741] Add an ID to the CAPTCHA in the registration form ([fritzmg])
- [#8727] Deprecate some user variables ([fritzmg])
- [#8729] Do not use the request locale in the `Countries` and `Locales` classes ([ausi])
- [#8726] Allow to create a user without a request ([aschempp])
- [#8580] Add the group index and count to events ([fritzmg])
- [#8708] Add a higher priority to the `BooleanFieldsMigration` ([fritzmg])
- [#8701] Check undefined global `objPage` ([bytehead])
- [#8698] Fix the invalid permission check in `tl_content` ([aschempp])
- [#8694] Fix the compatibility with `php-feed-io/feed-io` 6.1.1 ([ausi])
- [#8681] Only vote on `pid` and `ptable` for parent mode ([aschempp])
- [#8675] Check for main request in the `PreviewToolbarListener` ([fritzmg])

## [5.3.37] (2025-08-13)

**Fixed issues:**

- [#8665] Initialize the clock in the 2FA authenticator ([zoglo])

## [5.3.36] (2025-08-13)

**Fixed issues:**

- [#8660] Update `enshrined/svg-sanitize` to version 0.22 ([bytehead])
- [#8652] Update `spomky-labs/otphp` to version 11 ([bytehead])

## [5.3.35] (2025-08-12)

**Fixed issues:**

- [#8654] Allow version 2 of `guzzlehttp/promises` ([bytehead])
- [#8582] Change the newsletter recipient icon according to the start/stop date ([fritzmg])
- [#8622] Do not use load callbacks to set default values ([fritzmg])
- [#8627] Improve the root page error message ([aschempp])
- [#8358] Fix an undefined index error for `href` in the news menu template ([Tastaturberuf])
- [#8602] Rename the `attr()` function to `attrs()` ([zoglo])
- [#8609] Remove the `ClipboardManager` class constant ([aschempp])
- [#8648] Fix an SQL error when disabling subscribed members ([fritzmg])
- [#8600] Add `aria-current="page"` to the active navigation item ([zoglo])
- [#8597] Add the missing autowiring alias for `FileDownloadHelper` ([fritzmg])
- [#8592] Switch to `php-feed-io/feed-io` ([fritzmg])
- [#8579] Reset `$blnDetailsLoaded` in `PageModel` when setting a new row ([fritzmg])
- [#8572] Correctly check permissions to create a new clipboard ([aschempp])
- [#8032] Disable the `asFragment` option of the `#[AsInsertTag]` attribute ([ausi])
- [#8527] Add a PROCESS_CONSUMER_NAME env variable to all initiated subprocesses ([richardhj])
- [#8526] Add number format validation for slider settings ([de-es])
- [#8466] Use `::` to reference fragment methods  ([dmolineus])
- [#8515] Use `Backend::addToUrl()` for `DataContainer::switchToEdit()` ([aschempp])

## [5.3.34] (2025-06-30)

**Fixed issues:**

- [#8499] Remove `noSearch` from `news_feed` and use permission for `newsArchives` options ([fritzmg])
- [#8373] Correctly resolve the preview URL inside content elements ([aschempp])
- [#8379] Fix absolute path URLs not enabling the lightbox ([fritzmg])
- [#8463] Use `::` to reference controller methods (Symfony 6+ compatibility) ([dmolineus])
- [#8455] Fix side-effects in `Document::getContentCrawler()` ([Toflar])
- [#8457] Catch parse errors in the auto service registration ([Toflar])
- [#8405] Fix multiple issues with referrers in the back end ([Toflar])
- [#8419] Encode URLs in the preview link controller ([fritzmg])
- [#8439] Remove the `title` attribute from the breadcrumb elements ([fritzmg])
- [#8436] Remove the `popstate` listener for table revision ([fritzmg])
- [#8433] Do not override `error_reporting` in `contao-api` ([fritzmg])
- [#8416] Correctly check if the core modules are installed for comments ([aschempp])
- [#8420] Do not show the Swiper buttons in the back end preview ([fritzmg])
- [#8417] Add the fieldset legend IDs again ([aschempp])
- [#8361] Correctly support the default callback on tagged services ([aschempp])
- [#8409] Remove leftover language strings from the CSS editor ([aschempp])
- [#8407] Prevent deep merging of `contao.messenger.web_worker.transports` ([md-netdesign])
- [#8406] Fix the permission check when copying elements ([aschempp])
- [#8389] Handle empty news feed items in the news feed controller ([fritzmg])
- [#8392] Always tag the news archives in the news feed controller ([fritzmg])
- [#8388] Check if articles exist in the `FetchArticlesForFeedEvent` listener ([fritzmg])
- [#8385] Also embed SVG images in emails ([fritzmg])
- [#8381] Add the missing autowiring alias for the `DcaUrlAnalyzer` ([aschempp])
- [#8376] Use `Path::join` instead of `Path::makeAbsolute` ([fritzmg])
- [#8363] Check the member groups before excluding content from indexing ([aschempp])
- [#8365] Drop the `guests` column after migration ([aschempp])
- [#8367] Handle union and intersection types when autoloading app services ([aschempp])
- [#8295] Exclude folders from valid file name check ([fritzmg])

## [5.3.33] (2025-05-14)

**Fixed issues:**

- [#8319] Recursively run `StringUtil::decodeEntities()` on arrays ([aschempp])
- [#8274] Add search listeners for news, events and FAQs ([CMSworker])
- [#8330] Mention basic entities in the `UPGRADE.md` file ([fritzmg])
- [#8221] Add workers to the functional tests ([fritzmg])
- [#8342] Catch exceptions in the `DelegatingIndexer` ([Toflar])
- [#8269] Fix the back end layout for mobile devices ([fritzmg])
- [#8286] Unify the `.cte_preview` styles ([fritzmg])
- [#8324] Remove the `tableless` leftovers ([aschempp])
- [#8327] Make `tl_newsletter_subscriptions.email` nullable ([fritzmg])
- [#8334] Correctly support the `:collapsed` keyword in the palette manipulator ([zoglo])
- [#8336] Make the Dropzone overlay in the file tree fixed ([fritzmg])
- [#8322] Allow absolute URLs in DCA backlinks ([aschempp])
- [#8341] Strip more irrelevant query parameters ([Toflar])
- [#8344] Remove `error_reporting` from `contao-setup` ([fritzmg])
- [#8328] Add `alwaysSave` to `tl_calendar_feed.feedBase` ([fritzmg])
- [#8304] Render the QR code margin directly in the image ([Tastaturberuf])
- [#8307] Throw an exception on backup errors ([fritzmg])
- [#8309] Use the module ID for flash bag variables in the newsletter modules ([fritzmg])

## [5.3.32] (2025-04-17)

**Fixed issues:**

- [#8180] Fix ESI support for fragment elements ([aschempp])
- [#8270] Fix page sorting with same languages across domains ([aschempp])
- [#8275] Remove redundant code ([leofeyer])
- [#8265] Show all search results in tree mode ([aschempp])
- [#8267] Make the `badge-title` mobile friendly ([zoglo])
- [#8262] Fix the metadata for breadcrumbs ([fritzmg])
- [#8240] Do not use the title attribute in the download content elements ([fritzmg])
- [#8263] Do not override page requirements and defaults ([aschempp])
- [#8233] Make the `OrderFieldMigration` available for third-party developers ([aschempp])
- [#8258] Do not redirect if the two-factor page is the current page ([zoglo])
- [#7678] Unify the autoloader in CLI scripts ([aschempp])
- [#8256] Fix the fallback `FormCaptcha` namespace ([fritzmg])

## [5.3.31] (2025-03-25)

**Fixed issues:**

- [#8232] Make the maintenance tasks in the user profile configurable ([Toflar])
- [#8211] Skip cron jobs in maintenance mode ([aschempp])
- [#8190] Handle arrays when converting basic entities ([leofeyer])
- [#8219] Add a missing database connection argument ([fritzmg])
- [#8201] Prevent useless database connections ([Toflar])
- [#8198] Disable pasting data images by default in tinyMCE ([Toflar])
- [#8162] Do not remove request tokens from the HTML response anymore ([richardhj])

## [5.3.30] (2025-03-18)

**Security fixes:**

- [CVE-2025-29790]: Cross-site scripting through SVG uploads

## [5.3.29] (2025-03-12)

**Fixed issues:**

- [#8186] Correctly set the tree root if `showRootTrails` is not enabled ([aschempp])
- [#8176] Replace newsletter insert tags in front end scope ([ausi])
- [#8173] Only add the `pid` and `sorting` fields in edit/override multiple mode for admins ([leofeyer])
- [#8172] Also show the edit-all operation if a table is only sortable ([aschempp])
- [#8179] Add the missing `scroll-offset#store` action to the `all` button ([zoglo])
- [#8181] Show errors for failed elements in the back end ([ausi])

## [5.3.28] (2025-03-05)

**Fixed issues:**

- [#8175] Fix an SQL error if there are no pages at all ([aschempp])
- [#8167] Handle array values in the `form_session_data` insert tag ([leofeyer])
- [#8165] Check the default table options in the `RememberMeMigration` ([leofeyer])

## [5.3.27] (2025-03-04)

**Fixed issues:**

- [#8146] Reintroduce "Show to guests only" for pages ([fritzmg])
- [#8161] Always fetch root IDs in the correct order ([aschempp])
- [#8159] Ignore tokens from Contao 4 in the `RememberMeMigration` ([leofeyer])
- [#8150] Fix duplicate text in the search results context ([ausi])
- [#8151] Also import SQL dumps from `var/backups` when importing a theme ([ausi])
- [#8143] Fix row size too large error ([ausi])
- [#8139] Only assume a self-referencing table in mode 5 when deleting records ([leofeyer])
- [#8130] Add body template and attributes callback to the maker bundle ([aschempp])
- [#8131] Add `spellcheck="false"` to the search input field ([fritzmg])
- [#8128] Modernize the maker bundle ([fritzmg])
- [#8093] Change `Template` to `FragmentTemplate` in the maker bundle ([christianbarkowsky])
- [#8123] Improve the language cache warmer performance ([fritzmg])

## [5.3.26] (2025-02-17)

**Fixed issues:**

- [#8087] Generate the correct path when adding Contao components as assets ([pressi])
- [#8086] Log all sent and failed email messages ([fritzmg])
- [#8088] Prevent useless messages in the search listener ([Toflar])
- [#8068] Handle Contao 5.5 operation keys (forward compatibility) ([leofeyer])
- [#8078] Make sure `Request.Contao` options are always initialized ([fritzmg])

## [5.3.25] (2025-02-11)

**Fixed issues:**

- [#8053] Use table lock for the `contao.cron` service again ([fritzmg])
- [#8036] Fix the Mootools request URL ([aschempp])
- [#8026] Replace the deprecated global variable `request_token` ([bytehead])
- [#8022] Add the request token to Ajax request changing the sorting ([leofeyer])
- [#8016] Enable `enableKeyboardAccessibility` for the ace editor ([zoglo])
- [#8005] Remove `el.blur()` from all scripts ([leofeyer])
- [#8001] Use Symfony locks instead of DB locks for the `Cron` service ([fritzmg])
- [#7991] Sort the news feed in descending order ([zoglo])
- [#7990] Unset the default `UriSigner` parameters when generating download URLs ([fritzmg])
- [#7951] Update the `.draft` styles ([zoglo])
- [#7995] Allow using basic entities in TinyMCE fields ([ausi])
- [#7975] Add breadcrumb separators to the back end title ([ausi])
- [#7986] Add missing `ref` for edit profile redirect ([fritzmg])
- [#7988] Set `defaultSearchField` for `tl_page` to `title` ([fritzmg])
- [#7977] Fix using numeric theme/identifier names in the `ContaoFilesystemLoader` ([m-vo])
- [#7982] Prevent useless DB queries in the `CommandSchedulerListener` ([Toflar])
- [#7920] Improve the `TemplateLocator` performance ([fritzmg])
- [#7945] Fix the download mime type ([ausi])
- [#7942] Remove background from regular `MODE_PARENT` listings ([fritzmg])
- [#7943] Fix a bug with unknown insert tag end names ([ausi])
- [#7939] Do not use `DC_Table::generateRecordLabel()` for breadcrumbs ([ausi])

## [5.3.24] (2025-01-22)

**Fixed issues:**

- [#7930] Fix a permission error in non-tree views ([aschempp])
- [#7915] Adjust the `:hover` of the limit-toggler ([zoglo])

## [5.3.23] (2025-01-20)

**Fixed issues:**

- [#7899] Fix tree rendering with filters and trails ([aschempp])
- [#7904] Add custom template settings for the feed reader module ([de-es])
- [#7898] Fix variadic parameters with string keys ([aschempp])

## [5.3.22] (2025-01-16)

**Fixed issues:**

- [#7889] Also persist theme slugs in the Twig hierarchy cache ([m-vo])
- [#7762] Show an error message when copying newsletter recipient records ([fritzmg])
- [#7843] Fix dynamic Twig inheritance when in a theme context ([m-vo])
- [#7882] Fix a PHP 8 issue in the `tl_user_group::getExcludedFields()` method ([leofeyer])
- [#7793] Unwrap Twig exceptions ([aschempp])
- [#7880] Ensure that `Widget::$arrOptions` is always an array ([leofeyer])
- [#7801] Correctly render nested fragments with the `allowedTypes` option in the debug view ([bytehead])
- [#7874] Handle query parameters when generating download URLs ([fritzmg])
- [#7415] Fix an error if a record in the clipboard is deleted before pasting ([lukasbableck])
- [#7865] Add `no-store` to back end responses ([fritzmg])
- [#7800] Increase the blob size for `tl_user.session` ([fritzmg])
- [#7815] Correctly handle fragment priority ([aschempp])
- [#7856] Fix an SQL syntax error in the `FileExtensionMigration` ([lukasbableck])
- [#7860] Set `$dc->table` and `$dc->id` in the `FallbackRecordLabelListener` ([lukasbableck])

## [5.3.21] (2025-01-03)

**Fixed issues:**

- [#7832] Use the correct `_store_referrer` request attribute ([fritzmg])
- [#7827] Do not overwrite the current referrer with the table referrer ([ausi])
- [#7795] Remove empty locales in the meta wizard and add the primary language ([Toflar])
- [#7797] Ignore pages in maintenance mode when generating the sitemap ([qzminski])
- [#7799] Introduce constants for paste into/after ([fritzmg])
- [#7798] Do not force HTTP method parameter override ([fritzmg])
- [#7789] Consider the `addImage` checkbox when collecting RSS enclosures ([CMSworker])
- [#7821] Add `chosen` to `tl_form_field.type` ([zoglo])
- [#7010] Handle nested content elements in the back end breadcrumb menu ([ausi])
- [#7822] Backport the record labeler service ([ausi])

## [5.3.20] (2024-12-10)

**Fixed issues:**

- [#7785] Use `CAST(… AS BINARY)` instead of `BINARY` ([leofeyer])
- [#7690] Fix the help wizard ([bytehead])
- [#7773] Add the missing relations to the DCAs ([aschempp])
- [#7732] Add the domain to the "root page dependent module" configuration ([aschempp])
- [#7757] Disallow creating or updating elements with invalid parent record ([aschempp])
- [#7755] Handle ampersands in the alt attribute of the picture insert tag ([markocupic])
- [#7772] Use the correct session bag in the preview link listener ([leofeyer])
- [#7758] Make the default (global) operations more consistent ([aschempp])
- [#7765] Disable `overlayClick` for SimpleModal ([zoglo])
- [#7767] Fix the base path for canonical URLs ([fritzmg])
- [#7778] Do not normalize the `resampling-filter` array key ([ausi])
- [#7751] Make sure the correct test-case package is installed in Contao ([aschempp])

## [5.3.19] (2024-11-28)

**Fixed issues:**

- [#7752] Fix the sorting when copying multiple form fields as a non-admin user ([qzminski])
- [#7753] Replace insert tags in Twig surrogate parent templates ([ausi])
- [#7556] Enable double encoding for JSON in Twig ([ausi])
- [#7750] Handle null result in 404 router provider ([aschempp])
- [#7749] Make Contao 5.3 compatible with PHP 8.4 ([bytehead])
- [#7744] Fix the "lost password" module ([leofeyer])

## [5.3.18] (2024-11-20)

**Fixed issues:**

- [#7730] Show section headlines in the back end preview ([leofeyer])
- [#7729] Allow basic entities in section headlines ([leofeyer])
- [#7727] Make the abstract entities migration case-sensitive ([leofeyer])
- [#7670] Prevent possible type error in `DC_Table::getClipboardPermission` ([fritzmg])
- [#7699] Do not load the CAPTCHA script in the back end preview ([leofeyer])
- [#7698] Skip fragments which inherit legacy modules in debug:fragments ([bytehead])
- [#7682] Remove superfluous domain encoding ([falkgeist])
- [#7720] Cache hot path in model ([Toflar])
- [#7631] Allow page controllers to create the response context ([fritzmg])
- [#7715] Consider the `doNotDeleteRecords` setting when deleting child records ([patrickjDE])
- [#7716] Fix login redirect and session usage ([fritzmg])
- [#7712] Fix the permissions check for "save and duplicate" ([aschempp])
- [#7708] Decode entities for favorites labels ([fritzmg])
- [#7717] Use the `RateLimiter` component to limit password reset requests ([bytehead])
- [#7674] Flag deprecated Twig functions as deprecated  ([m-vo])
- [#7667] Harden CSP header parsing ([bytehead])

## [5.3.17] (2024-10-23)

**Fixed issues:**

- [#7665] Fix the `ContentElementTypeListener` ([Toflar])

## [5.3.16] (2024-10-22)

**Fixed issues:**

- [#7617] Deprecate `Controller::sendFileToBrowser()` and add the `postDownload` hook to the `UPGRADE.md` file ([Toflar])
- [#7637] Check permissions on all operations in the `PermissionCheckingVirtualFilesystem` decorator ([m-vo])
- [#7516] Use a listener to set the allowed element types ([aschempp])
- [#7650] Enable `pauseOnMouseEnter` in the Swiper template by default ([fritzmg])
- [#7660] Fix a type error in `CalendarContentVoter` ([fritzmg])
- [#7639] Improve the template DX when overwriting variables ([m-vo])
- [#7626] Improve the VFS extra metadata handling ([m-vo])
- [#7012] Do not redefine existing fragments ([bytehead])
- [#7622] Replace newlines in CSP headers ([bytehead])
- [#7623] Fix an invalid array access in the `Model::cloneOriginal()` method ([Toflar])
- [#7618] Add the missing `root--dark` icon ([zoglo])
- [#7583] Fix tooltips on mobile devices ([fritzmg])
- [#7570] Do not save long file extensions during filesync ([fritzmg])
- [#7555] Use the resource finder in the Twig template locator ([aschempp])
- [#7527] Move fieldset legend padding to button ([fritzmg])
- [#7553] Remove PDF remnants ([fritzmg])
- [#7561] Fix a type error in `NewsContentVoter` ([fritzmg])
- [#7537] Add a null check for a possible empty array ([bytehead])

## [5.3.15] (2024-09-17)

**Security fixes:**

- [CVE-2024-45398]: Remote command execution through file uploads
- [CVE-2024-45612]: Insert tag injection via canonical URLs

## [5.3.14] (2024-09-12)

**Fixed issues:**

- [#7509] Handle string IDs in the article content voter ([aschempp])
- [#7525] Only add the `galleryTpl` field to the legacy gallery element ([fritzmg])
- [#7467] Correctly handle news feed URLs in the page routing listener ([leofeyer])
- [#7513] Fix the parent record loading in the dynamic parent table voter ([aschempp])
- [#7489] Fix the description list markup for `template` templates ([fritzmg])
- [#7484] Fix type error in `downloads` content element ([fritzmg])
- [#7485] Fix the name of symlinked filesystem adapters ([fritzmg])
- [#7477] Fix the line height of the ellipsis containers ([leofeyer])
- [#7472] Consider subfolders and Twig templates within the theme export ([zoglo])

## [5.3.13] (2024-08-23)

**Fixed issues:**

- [#7465] Fix the content element player start time ([kllmanu])
- [#7443] Show a warning if a personal data module allows to change the password ([leofeyer])
- [#7088] Add voters for content elements ([aschempp])
- [#7440] Generate a new session ID after a member has changed their password ([leofeyer])
- [#7235] Allow toggling fieldset states with keyboard actions (A11Y) ([zoglo])
- [#7428] Improve the web worker time limit ([ausi])
- [#7435] Restore the previous messages order in `DC_Table` ([fritzmg])
- [#7439] Use `ERR.submit` in all DC forms ([fritzmg])
- [#7367] Improve the visibility of the `.limit_toggler` in the back end ([lukasbableck])
- [#7416] Encode mailto addresses in the Markdown element ([Toflar])
- [#7407] Add the `DataContainer::getActiveRecord()` method ([Toflar])
- [#7422] Prevent endless recursion when copying elements with children ([ausi])

## [5.3.12] (2024-08-06)

**Fixed issues:**

- [#7385] Clone content elements with all data ([aschempp])
- [#7411] Make sure to add the assets/files context to all image paths ([leofeyer])
- [#7397] Use `maxLines: Infinity` to automatically resize the ACE editor ([leofeyer])
- [#7398] Make the theme icons forward compatible ([leofeyer])
- [#7382] Fix the double form submission script ([leofeyer])
- [#7376] Skip database backups if the remaining migrations will not be executed ([fritzmg])
- [#7381] Fix the padding of the main content area on mobile devices ([leofeyer])
- [#7374] Fix the z-index of the limit height toggle ([leofeyer])
- [#7364] Use the modified element when cloning ([aschempp])
- [#7358] Use the widget attributes to generate the DCA row ([aschempp])
- [#7348] Cleanup a leftover service argument ([Toflar])
- [#7343] Do not limit the number of download items ([mpitz])
- [#7327] Add the `:never` return type to methods that never return ([aschempp])
- [#7319] Generate public URIs for automatically mounted adapters replacing symlinks ([m-vo])
- [#7320] Handle `.<ext>.twig` file extensions in DC_Folder ([m-vo])

## [5.3.11] (2024-06-28)

**Fixed issues:**

- [#7315] Fix the priority of the web worker and improve memory handling ([Toflar])
- [#7317] Fix missing submitter in form data ([ausi])
- [#7309] Fix infinite loop in `encore dev --watch` ([zoglo])

## [5.3.10] (2024-06-25)

**Fixed issues:**

- [#7300] Remove two leftover clearing DIVs ([leofeyer])
- [#7293] Prevent double form submission ([ausi])
- [#7294] Fix symlinked file not inside root directory ([ausi])
- [#7292] Evaluate scripts in Ajax form responses ([ausi])
- [#7296] Fix toggling nodes if there is no global operation ([leofeyer])
- [#7291] Fix drag and drop in the file manager ([leofeyer])
- [#7289] Skip sleeping in messenger web worker ([ausi])
- [#7055] Return to the list view after adding items to the clipboard ([aschempp])
- [#7287] Fix missing query parameters in the file insert tag ([ausi])
- [#7283] Use the translator language instead of the request language for the `iflng` and `ifnlng` insert tags ([Toflar])
- [#7282] Check CSRF and private response after the session ([ausi])
- [#7270] Replace non-routable URLs with an empty string for the `{{link*}}` insert tags ([fritzmg])
- [#7268] Initialize the Contao framework when working with opt-in tokens ([aschempp])
- [#7253] Rework the messenger integration ([Toflar])
- [#7262] Remove the process timeout in the `SuperviseWorkersCommand` ([md-netdesign])
- [#6985] Undeprecate using `$model->classes` ([aschempp])
- [#6991] Cache relative paths in the ContaoFilesystemLoader  ([m-vo])
- [#7244] Replace insert tags when parsing widget templates ([fritzmg])
- [#7241] Use the original ID for nested fragments if available ([aschempp])
- [#7239] Fix more edge cases in the `HtmlAttributes` class ([ausi])
- [#7228] Overwrite the page metadata before parsing the news article ([lukasbableck])
- [#7237] Fix an endless loop in the `DC_Folder::getParentFilemounts()` method ([leofeyer])
- [#7225] Do not trigger the PHP `header()` deprecation for certain headers ([fritzmg])

## [5.3.9] (2024-05-24)

**Fixed issues:**

- [#7102] Invalidate the pagemounts cache in the back end access voter when duplicating a page ([lukasbableck])
- [#7197] Remove a redundant `strlen()` check ([leofeyer])
- [#7223] Correctly set the status code of the fallback route to 404 ([veronikaplenta])
- [#7214] Make Twig 3.10.2 the minimum requirement ([leofeyer])
- [#7202] Fix the CSS class of legacy templates in new elements and modules ([veronikaplenta])

## [5.3.8] (2024-05-07)

**Fixed issues:**

- [#7195] Handle quoted columns names in the boolean fields migration ([ausi])
- [#7133] Skip permissions checks for child records ([aschempp])
- [#7192] Hide migrated news feeds in the navigation menu ([leofeyer])
- [#7189] Fix the `ParsedSequence::serialize()` method ([ausi])
- [#7186] Allow `contao.insert_tag` tags without method and priority ([fritzmg])
- [#7164] Do not use the deprecated `replaceInsertTags` hook ([ausi])
- [#7175] Check access to `fieldsOfTable` for the file edit operation ([aschempp])
- [#7149] Show all page types in the help wizard ([leofeyer])
- [#7145] Allow hyphens in custom legacy template names ([fritzmg])
- [#7151] Add the component style sheets before the user style sheets ([leofeyer])
- [#7049] Implode arrays recursively when showing undo records ([leofeyer])
- [#7168] Allow to move an error page within its root ([aschempp])
- [#7173] Correctly set the `defer` attribute for combined deferred scripts ([ReneLuecking])
- [#7170] Use the new `onpalette_callback` to unset fields in the file manager ([aschempp])
- [#7165] Fix invalid HTML markup in splash screens ([bennyborn])
- [#7154] Store enum fields in the DCA extractor cache ([SeverinGloeckle])
- [#7153] Fix non-existent "contao.image.image_factory" in FeedItem.php ([stefansl])
- [#7148] Disable the search index listener in the back end ([Toflar])
- [#7144] Fix the PHP subprocess call once again ([Toflar])
- [#7147] Catch the URL generator exception in the news insert tag ([qzminski])
- [#7146] Test the `deserialize` Twig filter ([ausi])
- [#7139] Add a `deserialize` Twig filter ([leofeyer])

## [5.3.7] (2024-04-19)

**Fixed issues:**

- [#7089] Make the member group voter cacheable ([aschempp])
- [#7129] Make the `PhpTemplateProxyNode` class compatible with Twig 3.9 ([ausi])
- [#7130] Fix the elements check in the `sectionwizard.js` script ([qzminski])
- [#7127] Use `PhpSubprocess` instead of `Process` in the `ProcessUtil` class ([Toflar])

## [5.3.6] (2024-04-17)

**Fixed issues:**

- [#7122] Ensure compatibility with Twig 3.9 ([leofeyer])
- [#7112] Handle empty strings in the `StringResolver` class ([qzminski])

## [5.3.5] (2024-04-16)

**Fixed issues:**

- [#7113] Fix the order of the media block in the text element markup ([ausi])
- [#7107] Use Encore to minify the SVG icons ([leofeyer])
- [#7071] Add the missing styles to the new table element ([zoglo])
- [#7106] Enable the `sortAttrs` option in the SVGO configuration ([leofeyer])
- [#7017] Fix the elements check in the `modulewizard.js` script ([qzminski])
- [#7073] Use `display: grid` in the image gallery preview ([zoglo])
- [#7074] Initialize Handorgel on the element ([zoglo])
- [#7081] Add the missing `WysiwygStyleProcessor ` autowiring alias ([Toflar])
- [#7064] Also unset the `disable`, `start` and `stop` fields when an admin edits themselves ([aschempp])
- [#7057] Cache SQL queries in the page type voter ([aschempp])
- [#7046] Fix some edge cases when parsing HTML style attributes ([ausi])

## [5.3.4] (2024-04-09)

**Security fixes:**

- [CVE-2024-28235]: Session cookie disclosure in the crawler
- [CVE-2024-28190]: Cross-site scripting in the file manager
- [CVE-2024-28191]: Insert tag injection via the form generator
- [CVE-2024-28234]: Insufficient BBCode sanitization

## [5.3.3] (2024-03-22)

**Fixed issues:**

- [#7045] Fix a bug in `setIfExists()` with Stringable objects ([ausi])
- [#7044] Fix double encoding/decoding in the `HtmlAttributes` class ([ausi])

## [5.3.2] (2024-03-21)

**New features:**

- [#7037] Add the `csp_unsafe_inline_style` Twig filter ([ausi])

**Fixed issues:**

- [#7039] Revert the changes to the "file uploaded" check ([fritzmg])
- [#7032] Harden mime type handling in the `FilesystemItem` class ([m-vo])
- [#7026] Show headlines in article teasers again ([zoglo])
- [#7006] Use the fragment registry in the `debug:fragments` command ([bytehead])
- [#7031] Allow version 5 of lcobucci/jwt ([leofeyer])
- [#7027] Register theme templates in the global namespace, too ([ausi])
- [#7028] Enable collapsible fieldsets without storage ([aschempp])
- [#7021] Override the access decision strategy instead of the manager ([aschempp])
- [#7016] Fix a PHP 8 warning in the `tl_article.getActiveLayoutSections()` method ([qzminski])
- [#7008] Fix the traceable access decision manager ([aschempp])
- [#7007] Return to the list view after adding items to the clipboard ([aschempp])
- [#6996] Use voters for theme permissions ([aschempp])
- [#7002] Add the user access voter ([aschempp])
- [#6993] Fix the front end module permissions ([aschempp])
- [#7005] Make the `ParentAccessTrait::hasAccessToParent()` method private ([aschempp])
- [#7003] Improve permission error message for DCA actions ([aschempp])
- [#6968] Set the email message priority to "high" ([Toflar])
- [#6995] Disable background workers if they are not supported ([Toflar])
- [#6952] Convert protocol-relative URLs in the string resolver ([aschempp])

## [5.3.1] (2024-03-08)

**New features:**

- [#6954] Register the `dotenv:dump` command by default in the Contao managed edition ([Toflar])

**Fixed issues:**

- [#6982] Cache `Image::getHtml()` to speed up the tree view ([Toflar])
- [#6963] Fix the newsfeed migration ([aschempp])
- [#6916] Use `Model::findById()` instead of `Model::findByPk()` ([leofeyer])
- [#6960] Show the route configuration in the news feed page ([aschempp])
- [#6969] Fix the `dotenv:dump` command ([aschempp])
- [#6979] Allow using insert tags in image `alt` and `title` attributes ([leofeyer])
- [#6975] Deprecate inheriting CSS classes in nested elements ([aschempp])
- [#6978] Use `UrlUtil::makeAbsolute()` when converting relative URLs ([leofeyer])
- [#6961] Fix a type error in the login module ([aschempp])
- [#6956] Use `attrs().mergeWith()` in Twig templates ([leofeyer])
- [#6962] Make sure the `.env.local.php` is loaded correctly ([Toflar])
- [#6953] Fix double inheritance of legacy templates in Twig ([ausi])
- [#6950] Correctly register the `AutoRefreshTemplateHierarchyListener` ([m-vo])
- [#6951] Fix that the guests migration only migrates one field at a time ([aschempp])
- [#6943] Correctly generate the URLs to subscribe to comments ([leofeyer])
- [#6946] Improve the performance of the database dumper ([Toflar])
- [#6944] Correctly check if a "jump to" page is set when generating event feeds ([leofeyer])
- [#6919] Make full authentication optional in the personal data module ([leofeyer])
- [#6941] Handle Unicode strings in insert tag flags ([ausi])
- [#6938] Add a button to the "invalid request token" template ([leofeyer])
- [#6939] Correctly implement the `ImageFactoryInterface` ([leofeyer])
- [#6936] Fix the Twig loader infrastructure ([m-vo])
- [#6927] Use files instead of `data:` resources to avoid breaking CSP ([leofeyer])
- [#6925] Only make string URL absolute if it does not have a scheme ([aschempp])
- [#6917] Fix two CSS issues ([leofeyer])

## [5.3.0] (2024-02-16)

**Fixed issues:**

- [#6854] Handle routing exceptions during news and event URL generation ([fritzmg])
- [#6900] Improve logging of request parameters ([aschempp])
- [#6898] Add `type="button"` to the accordion toggler ([fritzmg])
- [#6895] Fix the column name in the "remember me" migration ([aschempp])
- [#6893] Move adding the schema.org data to the `_download.html.twig` component ([leofeyer])
- [#6889] Correctly cache Contao translations that only exist as Symfony translations ([fritzmg])
- [#6890] Always allow the "read" action in the front end modules voter ([bezin])
- [#6880] Correctly handle dark icons in `data-icon` and `data-icon-disabled` ([zoglo])

## [5.3.0-RC4] (2024-02-12)

**New features:**

- [#6814] Allow adding a source to multiple CSP directives at once ([aschempp])
- [#6858] Remove the `@internal` flag from the backup manager ([Toflar])

**Fixed issues:**

- [#6882] Make the commands lazy again ([leofeyer])
- [#6852] Fix the `TemplateOptionsListener` ([fritzmg])
- [#6867] Correctly initialize multiple accordions on the same page ([leofeyer])
- [#6861] Hide the trail in the SERP preview if no URL can be generated ([leofeyer])
- [#6856] Add the "toggle visibility" button for articles and content elements again ([aschempp])
- [#6857] Fix the "remember me" migration ([leofeyer])
- [#6855] Cast the template identifier to string ([leofeyer])

## [5.3.0-RC3] (2024-02-05)

**New features:**

- [#6819] Focus the first input/textarea after duplicating a wizard row ([leofeyer])
- [#6436] Add a global Twig variable with Contao state ([aschempp])
- [#6742] Add a basic entity for zero-width whitespaces ([aschempp])

**Fixed issues:**

- [#6851] Rewrite `Controller::getParentEntries()` ([ausi])
- [#6833] Handle dynamic parent tables in the `Controller::getParentEntries()` method ([leofeyer])
- [#6843] Fix relative front end preview links ([aschempp])
- [#6840] Keep login module errors ([aschempp])
- [#6838] Fix the article content voter ([aschempp])
- [#6841] Remove obsolete hardcoded configuration in the page registry ([aschempp])
- [#6835] Do not require full authentication in the "change password" module ([leofeyer])
- [#6803] Fix the referrer URL if elements are moved inside a nested element ([leofeyer])
- [#6839] Fix routes with parameters in the SERP widget ([aschempp])
- [#6831] Correctly set the target path in the login module ([leofeyer])
- [#6830] Fix the order of the content elements ([aschempp])
- [#6805] Correctly handle denied access in the firewall ([aschempp])
- [#6815] Drop the custom "remember me" implementation ([aschempp])
- [#6807] Improve the debug message for `FigureBuilder` link attributes ([aschempp])
- [#6809] Mark `$secret` as sensitive parameter ([aschempp])
- [#6794] Fix ptable for copyAll and cutAll ([ausi])

## [5.3.0-RC2] (2024-01-26)

**New features:**

- [#6738] Add a Twig function to generate content URLs ([aschempp])
- [#6719] Support CSP on WYSIWYG editors like TinyMCE ([Toflar])

**Fixed issues:**

- [#6788] Use the content URL generator in the redirect page controller ([aschempp])
- [#6775] Remove the `@internal` flag from the HTTP cache subscribers ([leofeyer])
- [#6758] Improve how headlines can be adjusted in Twig ([m-vo])
- [#6747] Increase the `z-index` of the jump targets ([zoglo])
- [#6767] Use the `inputUnit` widget for the section headline field ([leofeyer])
- [#6743] Use autoconfiguration where possible ([leofeyer])
- [#6761] Limit the CSP header size to avoid server errors ([Toflar])
- [#6760] Correctly set the link title and text in the downloads controller ([fritzmg])
- [#6759] Normalize the Twig CSP method names ([fritzmg])
- [#6744] Fix the "delete files" button in the file manager ([aschempp])
- [#6740] Add the `TemplateTrait::inlineStyle()` method ([fritzmg])
- [#6737] Properly assign parameters to `contao.crawl.escargot.factory` ([zoglo])
- [#6736] Unify the deprecation messages ([leofeyer])

## [5.3.0-RC1] (2024-01-18)

**New features:**

- [#6606] Generate newsletter URLs using the content URL generator ([aschempp])
- [#6597] Generate FAQ URLs using the content URL generator ([aschempp])
- [#6604] Generate news URLs using the content URL generator ([aschempp])
- [#6607] Generate event URLs using the content URL generator ([aschempp])
- [#6596] Implement the content URL generator ([aschempp])
- [#6631] Add the ability to set Content Security Policies ([fritzmg])
- [#6672] Add a Stimulus controller to handle scrolling in the back end ([zoglo])
- [#6392] Implement the redirect page as page controller ([fritzmg])
- [#5424] Add a description list content element ([aschempp])
- [#6215] Add canonical links to news and events ([aschempp])
- [#6675] Add the page permission voters ([aschempp])
- [#6232] Implement front end module permissions ([bezin])
- [#6646] Add an image size voter ([aschempp])
- [#6584] Add enum support for DCAs and models ([SeverinGloeckle])
- [#6683] Add more database indexes ([Toflar])
- [#6650] Decouple the calendar, FAQ and news bundles from the comments bundle ([zoglo])
- [#6639] Allow adding a "lost password" page to the login module ([zoglo])
- [#6529] Add the DNS mapping migration ([fritzmg])
- [#5810] Add a VFS decorator that supports user permissions ([m-vo])
- [#6605] Optimize the MySQL indexes ([leofeyer])
- [#6652] Sort options by key if they use language references ([leofeyer])
- [#6558] Inline the CSS from a newsletter template before sending ([leofeyer])
- [#6626] Add a modern content slider element ([leofeyer])
- [#6673] Properly name the worker supervision cron ([Toflar])
- [#6669] Use the `attributes_callback` to make the logout redirect mandatory ([aschempp])
- [#6661] Add a z-index to the limit toggler ([zoglo])
- [#6668] Sync the logic to generate multiple aliases ([aschempp])
- [#6516] Implement worker supervision ([Toflar])
- [#6651] Do not load style sheets lazily by default ([leofeyer])
- [#6648] Add a modern accordion element ([leofeyer])
- [#6615] Automatic login for cross-domain preview links ([aschempp])
- [#6643] Add a voter for tl_newsletter_recipients ([aschempp])
- [#6642] Add a voter for tl_undo ([aschempp])
- [#6638] Add the onpalette_callback ([aschempp])
- [#6553] Automatically enable the Strict Transport Security (HSTS) header ([Toflar])
- [#6620] Rename "childs" to "children" ([leofeyer])
- [#6521] Nested content elements ([ausi])
- [#6469] Add more security voters ([leofeyer])
- [#6614] Sort the tables in the database backup ([de-es])
- [#6603] Unify the deprecation messages ([leofeyer])
- [#6594] Remove column from articles URL ([aschempp])
- [#6353] Add a tab menu to jump to palette sections ([leofeyer])
- [#6583] Make Symfony 6.4 the minimum version ([leofeyer])
- [#6569] Show the back end header on scroll-up ([leofeyer])
- [#6557] Make the back end header sticky on all devices ([leofeyer])
- [#6551] Use the picker to select article target in news and calendar ([aschempp])
- [#6518] Populate `contao_` Symfony translations into `$GLOBALS['TL_LANG']` ([fritzmg])
- [#6527] Rewrite tree mode toggling to Stimulus controller ([aschempp])
- [#6303] Implement a global "expand/collapse elements" button ([aschempp])
- [#6533] Register a web processor to add log extras ([aschempp])
- [#6528] Automatically generate the global operations ([aschempp])
- [#6206] Make the downloads controller more flexible for own sources ([Toflar])
- [#6494] Automatically translate the default maintenance template ([Toflar])
- [#6515] Log failed messages in the back end ([Toflar])
- [#6485] Add schema.org support to the virtual file system ([Toflar])
- [#6513] Automatically load routes in app controllers ([aschempp])
- [#6465] Allow to re-use the ProcessUtil data ([Toflar])
- [#6496] Add the event end date to the schema.org data ([leofeyer])
- [#6506] Add a maximum duration for the back end crawler ([leofeyer])
- [#6495] Make the back end crawler configurable ([leofeyer])
- [#6497] Wrap the news date and author in a template block ([leofeyer])
- [#6498] Replace insert tag flags based on the context ([leofeyer])
- [#6477] Clean up a TODO ([Toflar])
- [#6429] Deprecate the `MergeHttpHeadersListener` class ([leofeyer])
- [#6446] Rename the `templates/_new` folder to `templates/twig` ([leofeyer])
- [#6404] Remove the BC layers in the `ContaoCache` class ([fritzmg])
- [#6386] Deprecate the `System::setCookie()` method ([Toflar])
- [#6236] Allow array for page parameters ([aschempp])
- [#6337] Upgrade the Symfony contracts ([leofeyer])
- [#6338] Remove the "roave/better-reflection" dependency ([leofeyer])
- [#6336] Make doctrine/dbal 3.6 the minimum version ([leofeyer])
- [#6339] Upgrade doctrine/collections and doctrine/persistence ([leofeyer])
- [#6335] Make Symfony 6.3 the minimum version ([leofeyer])
- [#6289] Set auto password hasher for all user classes ([fritzmg])
- [#6324] Always set the `JSON_THROW_ON_ERROR` flag ([leofeyer])
- [#6157] Use createElementNS for namespaced XML elements ([ausi])

**Fixed issues:**

- [#6723] Introduce `TemplateTrait` to fix missing method in `Widget` ([fritzmg])
- [#6718] Fix edit-all operation if records can only be deleted ([aschempp])
- [#6714] Fix the missing icon for DCA operations again ([aschempp])
- [#6708] Remove the `contao.downloadable_files` parameter ([leofeyer])
- [#6707] Correctly set the ptable for copy and cut actions ([ausi])
- [#6676] Use the `_attributes` suffix in the accordion template ([leofeyer])
- [#6670] Fetch visible root trail record from database ([aschempp])
- [#6665] Only check the first record to be restored ([aschempp])
- [#6645] Move ptable logic from tl_content to DC_Table ([ausi])
- [#6641] Fix missing `ptabe` for `saveNcreate` and `saveNduplicate` ([ausi])
- [#6636] Vote on the current token in the voters ([aschempp])
- [#6628] Fix DCA voters not checking module and parent update access ([aschempp])
- [#6627] Fix favorites voter not voting on current record ([aschempp])
- [#6595] Deprecate the `PageModel::getPreviewUrl()` method ([aschempp])
- [#6600] Check for parameter existence ([Toflar])
- [#6590] Move the `ModelMetadataTrait` to the correct namespace ([leofeyer])
- [#6598] Do not smooth-scroll on devices with reduced motion ([aschempp])
- [#6530] Also remove global operations in bundles ([aschempp])

[Semantic Versioning]: https://semver.org/spec/v2.0.0.html
[5.3.57]: https://github.com/contao/contao/releases/tag/5.3.57
[5.3.56]: https://github.com/contao/contao/releases/tag/5.3.56
[5.3.55]: https://github.com/contao/contao/releases/tag/5.3.55
[5.3.54]: https://github.com/contao/contao/releases/tag/5.3.54
[5.3.53]: https://github.com/contao/contao/releases/tag/5.3.53
[5.3.52]: https://github.com/contao/contao/releases/tag/5.3.52
[5.3.51]: https://github.com/contao/contao/releases/tag/5.3.51
[5.3.50]: https://github.com/contao/contao/releases/tag/5.3.50
[5.3.49]: https://github.com/contao/contao/releases/tag/5.3.49
[5.3.48]: https://github.com/contao/contao/releases/tag/5.3.48
[5.3.47]: https://github.com/contao/contao/releases/tag/5.3.47
[5.3.46]: https://github.com/contao/contao/releases/tag/5.3.46
[5.3.45]: https://github.com/contao/contao/releases/tag/5.3.45
[5.3.44]: https://github.com/contao/contao/releases/tag/5.3.44
[5.3.43]: https://github.com/contao/contao/releases/tag/5.3.43
[5.3.42]: https://github.com/contao/contao/releases/tag/5.3.42
[5.3.41]: https://github.com/contao/contao/releases/tag/5.3.41
[5.3.40]: https://github.com/contao/contao/releases/tag/5.3.40
[5.3.39]: https://github.com/contao/contao/releases/tag/5.3.39
[5.3.38]: https://github.com/contao/contao/releases/tag/5.3.38
[5.3.37]: https://github.com/contao/contao/releases/tag/5.3.37
[5.3.36]: https://github.com/contao/contao/releases/tag/5.3.36
[5.3.35]: https://github.com/contao/contao/releases/tag/5.3.35
[5.3.34]: https://github.com/contao/contao/releases/tag/5.3.34
[5.3.33]: https://github.com/contao/contao/releases/tag/5.3.33
[5.3.32]: https://github.com/contao/contao/releases/tag/5.3.32
[5.3.31]: https://github.com/contao/contao/releases/tag/5.3.31
[5.3.30]: https://github.com/contao/contao/releases/tag/5.3.30
[5.3.29]: https://github.com/contao/contao/releases/tag/5.3.29
[5.3.28]: https://github.com/contao/contao/releases/tag/5.3.28
[5.3.27]: https://github.com/contao/contao/releases/tag/5.3.27
[5.3.26]: https://github.com/contao/contao/releases/tag/5.3.26
[5.3.25]: https://github.com/contao/contao/releases/tag/5.3.25
[5.3.24]: https://github.com/contao/contao/releases/tag/5.3.24
[5.3.23]: https://github.com/contao/contao/releases/tag/5.3.23
[5.3.22]: https://github.com/contao/contao/releases/tag/5.3.22
[5.3.21]: https://github.com/contao/contao/releases/tag/5.3.21
[5.3.20]: https://github.com/contao/contao/releases/tag/5.3.20
[5.3.19]: https://github.com/contao/contao/releases/tag/5.3.19
[5.3.18]: https://github.com/contao/contao/releases/tag/5.3.18
[5.3.17]: https://github.com/contao/contao/releases/tag/5.3.17
[5.3.16]: https://github.com/contao/contao/releases/tag/5.3.16
[5.3.15]: https://github.com/contao/contao/releases/tag/5.3.15
[5.3.14]: https://github.com/contao/contao/releases/tag/5.3.14
[5.3.13]: https://github.com/contao/contao/releases/tag/5.3.13
[5.3.12]: https://github.com/contao/contao/releases/tag/5.3.12
[5.3.11]: https://github.com/contao/contao/releases/tag/5.3.11
[5.3.10]: https://github.com/contao/contao/releases/tag/5.3.10
[5.3.9]: https://github.com/contao/contao/releases/tag/5.3.9
[5.3.8]: https://github.com/contao/contao/releases/tag/5.3.8
[5.3.7]: https://github.com/contao/contao/releases/tag/5.3.7
[5.3.6]: https://github.com/contao/contao/releases/tag/5.3.6
[5.3.5]: https://github.com/contao/contao/releases/tag/5.3.5
[5.3.4]: https://github.com/contao/contao/releases/tag/5.3.4
[5.3.3]: https://github.com/contao/contao/releases/tag/5.3.3
[5.3.2]: https://github.com/contao/contao/releases/tag/5.3.2
[5.3.1]: https://github.com/contao/contao/releases/tag/5.3.1
[5.3.0]: https://github.com/contao/contao/releases/tag/5.3.0
[5.3.0-RC4]: https://github.com/contao/contao/releases/tag/5.3.0-RC4
[5.3.0-RC3]: https://github.com/contao/contao/releases/tag/5.3.0-RC3
[5.3.0-RC2]: https://github.com/contao/contao/releases/tag/5.3.0-RC2
[5.3.0-RC1]: https://github.com/contao/contao/releases/tag/5.3.0-RC1
[GHSA-v3pq-98cc-pwcr]: https://github.com/contao/contao/security/advisories/GHSA-v3pq-98cc-pwcr
[GHSA-98hm-58c9-9jx6]: https://github.com/contao/contao/security/advisories/GHSA-98hm-58c9-9jx6
[GHSA-488c-h59c-mrf9]: https://github.com/contao/contao/security/advisories/GHSA-488c-h59c-mrf9
[GHSA-4jw6-456m-3gw3]: https://github.com/contao/contao/security/advisories/GHSA-4jw6-456m-3gw3
[GHSA-qh4m-xxcv-qmc4]: https://github.com/contao/contao/security/advisories/GHSA-qh4m-xxcv-qmc4
[GHSA-g7g5-3m7j-hqh3]: https://github.com/contao/contao/security/advisories/GHSA-g7g5-3m7j-hqh3
[GHSA-wm32-jj66-325j]: https://github.com/contao/contao/security/advisories/GHSA-wm32-jj66-325j
[GHSA-rq8m-jwpr-x4mr]: https://github.com/contao/contao/security/advisories/GHSA-rq8m-jwpr-x4mr
[GHSA-4q9r-hfqg-jm43]: https://github.com/contao/contao/security/advisories/GHSA-4q9r-hfqg-jm43
[GHSA-fjx8-48jf-r2vp]: https://github.com/contao/contao/security/advisories/GHSA-fjx8-48jf-r2vp
[GHSA-mrxc-hhfq-r2qm]: https://github.com/contao/contao/security/advisories/GHSA-mrxc-hhfq-r2qm
[GHSA-h847-8r25-q6xj]: https://github.com/contao/contao/security/advisories/GHSA-h847-8r25-q6xj
[GHSA-xh3r-77ch-frm3]: https://github.com/contao/contao/security/advisories/GHSA-xh3r-77ch-frm3
[GHSA-wvj5-rchg-986m]: https://github.com/contao/contao/security/advisories/GHSA-wvj5-rchg-986m
[GHSA-6m74-9w88-r3fh]: https://github.com/contao/contao/security/advisories/GHSA-6m74-9w88-r3fh
[GHSA-5mg3-mv6j-57wc]: https://github.com/contao/contao/security/advisories/GHSA-5mg3-mv6j-57wc
[GHSA-pc2r-hvrc-f4v6]: https://github.com/contao/contao/security/advisories/GHSA-pc2r-hvrc-f4v6
[GHSA-rgq4-cg48-xjxj]: https://github.com/contao/contao/security/advisories/GHSA-rgq4-cg48-xjxj
[GHSA-26h3-f97j-vj85]: https://github.com/contao/contao/security/advisories/GHSA-26h3-f97j-vj85
[CVE-2026-126662]: https://github.com/contao/contao/security/advisories/GHSA-9jfh-v443-w3fj
[CVE-2026-126663]: https://github.com/contao/contao/security/advisories/GHSA-r7cf-mfp4-r23h
[GHSA-4mx5-xq7q-77cm]: https://github.com/contao/contao/security/advisories/GHSA-4mx5-xq7q-77cm
[GHSA-58r4-2p86-jp4x]: https://github.com/contao/contao/security/advisories/GHSA-58r4-2p86-jp4x
[CVE-2026-107842]: https://github.com/contao/contao/security/advisories/GHSA-x2rp-9qf7-2fmq
[CVE-2026-107843]: https://github.com/contao/contao/security/advisories/GHSA-mfxh-vp55-7gc6
[CVE-2026-107848]: https://github.com/contao/contao/security/advisories/GHSA-9ff2-p842-45wq
[CVE-2026-107844]: https://github.com/contao/contao/security/advisories/GHSA-mrvp-7wmx-5m4h
[CVE-2026-107845]: https://github.com/contao/contao/security/advisories/GHSA-628f-v4f6-p37r
[CVE-2026-104884]: https://github.com/contao/contao/security/advisories/GHSA-h57j-5f5m-789v
[CVE-2026-104883]: https://github.com/contao/contao/security/advisories/GHSA-r9qp-pqx5-8369
[CVE-2026-104882]: https://github.com/contao/contao/security/advisories/GHSA-23w9-4pg3-xwm3
[CVE-2026-104881]: https://github.com/contao/contao/security/advisories/GHSA-3r9g-pfhv-3228
[CVE-2026-57232]: https://github.com/contao/contao/security/advisories/GHSA-87mg-5grr-rhwh
[CVE-2026-55824]: https://github.com/contao/contao/security/advisories/GHSA-3mr9-p497-58f6
[CVE-2025-65960]: https://github.com/contao/contao/security/advisories/GHSA-98vj-mm79-v77r
[CVE-2025-65961]: https://github.com/contao/contao/security/advisories/GHSA-68q5-78xp-cwwc
[CVE-2025-57758]: https://github.com/contao/contao/security/advisories/GHSA-7m47-r75r-cx8v
[CVE-2025-57759]: https://github.com/contao/contao/security/advisories/GHSA-qqfq-7cpp-hcqj
[CVE-2025-57757]: https://github.com/contao/contao/security/advisories/GHSA-w53m-gxvg-vx7p
[CVE-2025-57756]: https://github.com/contao/contao/security/advisories/GHSA-2xmj-8wmq-7475
[CVE-2025-29790]: https://github.com/contao/contao/security/advisories/GHSA-vqqr-fgmh-f626
[CVE-2024-45398]: https://github.com/contao/contao/security/advisories/GHSA-vm6r-j788-hjh5
[CVE-2024-45612]: https://github.com/contao/contao/security/advisories/GHSA-2xpq-xp6c-5mgj
[CVE-2024-28235]: https://github.com/contao/contao/security/advisories/GHSA-9jh5-qf84-x6pr
[CVE-2024-28190]: https://github.com/contao/contao/security/advisories/GHSA-v24p-7p4j-qvvf
[CVE-2024-28191]: https://github.com/contao/contao/security/advisories/GHSA-747v-52c4-8vj8
[CVE-2024-28234]: https://github.com/contao/contao/security/advisories/GHSA-j55w-hjpj-825g
[aschempp]: https://github.com/aschempp
[ausi]: https://github.com/ausi
[bennyborn]: https://github.com/bennyborn
[bezin]: https://github.com/bezin
[bright-cloud-studio]: https://github.com/bright-cloud-studio
[bytehead]: https://github.com/bytehead
[christianbarkowsky]: https://github.com/christianbarkowsky
[CMSworker]: https://github.com/CMSworker
[de-es]: https://github.com/de-es
[dennisbohn]: https://github.com/dennisbohn
[developerjillur]: https://github.com/developerjillur
[dmolineus]: https://github.com/dmolineus
[eki89]: https://github.com/eki89
[falkgeist]: https://github.com/falkgeist
[fritzmg]: https://github.com/fritzmg
[kllmanu]: https://github.com/kllmanu
[koertho]: https://github.com/koertho
[kuestenweb]: https://github.com/kuestenweb
[Lars-]: https://github.com/Lars-
[leofeyer]: https://github.com/leofeyer
[lukasbableck]: https://github.com/lukasbableck
[m-vo]: https://github.com/m-vo
[markocupic]: https://github.com/markocupic
[md-netdesign]: https://github.com/md-netdesign
[mpitz]: https://github.com/mpitz
[paragonie-security]: https://github.com/paragonie-security
[patrickjDE]: https://github.com/patrickjDE
[pawell67]: https://github.com/pawell67
[pressi]: https://github.com/pressi
[qzminski]: https://github.com/qzminski
[ReneLuecking]: https://github.com/ReneLuecking
[richardhj]: https://github.com/richardhj
[SeverinGloeckle]: https://github.com/SeverinGloeckle
[shoaib0300]: https://github.com/shoaib0300
[stefansl]: https://github.com/stefansl
[Tastaturberuf]: https://github.com/Tastaturberuf
[Toflar]: https://github.com/Toflar
[tonsinn]: https://github.com/tonsinn
[veronikaplenta]: https://github.com/veronikaplenta
[zoglo]: https://github.com/zoglo
[zonky2]: https://github.com/zonky2
[#5424]: https://github.com/contao/contao/pull/5424
[#5810]: https://github.com/contao/contao/pull/5810
[#6157]: https://github.com/contao/contao/pull/6157
[#6206]: https://github.com/contao/contao/pull/6206
[#6215]: https://github.com/contao/contao/pull/6215
[#6232]: https://github.com/contao/contao/pull/6232
[#6236]: https://github.com/contao/contao/pull/6236
[#6289]: https://github.com/contao/contao/pull/6289
[#6303]: https://github.com/contao/contao/pull/6303
[#6324]: https://github.com/contao/contao/pull/6324
[#6335]: https://github.com/contao/contao/pull/6335
[#6336]: https://github.com/contao/contao/pull/6336
[#6337]: https://github.com/contao/contao/pull/6337
[#6338]: https://github.com/contao/contao/pull/6338
[#6339]: https://github.com/contao/contao/pull/6339
[#6353]: https://github.com/contao/contao/pull/6353
[#6386]: https://github.com/contao/contao/pull/6386
[#6392]: https://github.com/contao/contao/pull/6392
[#6404]: https://github.com/contao/contao/pull/6404
[#6429]: https://github.com/contao/contao/pull/6429
[#6436]: https://github.com/contao/contao/pull/6436
[#6446]: https://github.com/contao/contao/pull/6446
[#6465]: https://github.com/contao/contao/pull/6465
[#6469]: https://github.com/contao/contao/pull/6469
[#6477]: https://github.com/contao/contao/pull/6477
[#6485]: https://github.com/contao/contao/pull/6485
[#6494]: https://github.com/contao/contao/pull/6494
[#6495]: https://github.com/contao/contao/pull/6495
[#6496]: https://github.com/contao/contao/pull/6496
[#6497]: https://github.com/contao/contao/pull/6497
[#6498]: https://github.com/contao/contao/pull/6498
[#6506]: https://github.com/contao/contao/pull/6506
[#6513]: https://github.com/contao/contao/pull/6513
[#6515]: https://github.com/contao/contao/pull/6515
[#6516]: https://github.com/contao/contao/pull/6516
[#6518]: https://github.com/contao/contao/pull/6518
[#6521]: https://github.com/contao/contao/pull/6521
[#6527]: https://github.com/contao/contao/pull/6527
[#6528]: https://github.com/contao/contao/pull/6528
[#6529]: https://github.com/contao/contao/pull/6529
[#6530]: https://github.com/contao/contao/pull/6530
[#6533]: https://github.com/contao/contao/pull/6533
[#6551]: https://github.com/contao/contao/pull/6551
[#6553]: https://github.com/contao/contao/pull/6553
[#6557]: https://github.com/contao/contao/pull/6557
[#6558]: https://github.com/contao/contao/pull/6558
[#6569]: https://github.com/contao/contao/pull/6569
[#6583]: https://github.com/contao/contao/pull/6583
[#6584]: https://github.com/contao/contao/pull/6584
[#6590]: https://github.com/contao/contao/pull/6590
[#6594]: https://github.com/contao/contao/pull/6594
[#6595]: https://github.com/contao/contao/pull/6595
[#6596]: https://github.com/contao/contao/pull/6596
[#6597]: https://github.com/contao/contao/pull/6597
[#6598]: https://github.com/contao/contao/pull/6598
[#6600]: https://github.com/contao/contao/pull/6600
[#6603]: https://github.com/contao/contao/pull/6603
[#6604]: https://github.com/contao/contao/pull/6604
[#6605]: https://github.com/contao/contao/pull/6605
[#6606]: https://github.com/contao/contao/pull/6606
[#6607]: https://github.com/contao/contao/pull/6607
[#6614]: https://github.com/contao/contao/pull/6614
[#6615]: https://github.com/contao/contao/pull/6615
[#6620]: https://github.com/contao/contao/pull/6620
[#6626]: https://github.com/contao/contao/pull/6626
[#6627]: https://github.com/contao/contao/pull/6627
[#6628]: https://github.com/contao/contao/pull/6628
[#6631]: https://github.com/contao/contao/pull/6631
[#6636]: https://github.com/contao/contao/pull/6636
[#6638]: https://github.com/contao/contao/pull/6638
[#6639]: https://github.com/contao/contao/pull/6639
[#6641]: https://github.com/contao/contao/pull/6641
[#6642]: https://github.com/contao/contao/pull/6642
[#6643]: https://github.com/contao/contao/pull/6643
[#6645]: https://github.com/contao/contao/pull/6645
[#6646]: https://github.com/contao/contao/pull/6646
[#6648]: https://github.com/contao/contao/pull/6648
[#6650]: https://github.com/contao/contao/pull/6650
[#6651]: https://github.com/contao/contao/pull/6651
[#6652]: https://github.com/contao/contao/pull/6652
[#6661]: https://github.com/contao/contao/pull/6661
[#6665]: https://github.com/contao/contao/pull/6665
[#6668]: https://github.com/contao/contao/pull/6668
[#6669]: https://github.com/contao/contao/pull/6669
[#6670]: https://github.com/contao/contao/pull/6670
[#6672]: https://github.com/contao/contao/pull/6672
[#6673]: https://github.com/contao/contao/pull/6673
[#6675]: https://github.com/contao/contao/pull/6675
[#6676]: https://github.com/contao/contao/pull/6676
[#6683]: https://github.com/contao/contao/pull/6683
[#6707]: https://github.com/contao/contao/pull/6707
[#6708]: https://github.com/contao/contao/pull/6708
[#6714]: https://github.com/contao/contao/pull/6714
[#6718]: https://github.com/contao/contao/pull/6718
[#6719]: https://github.com/contao/contao/pull/6719
[#6723]: https://github.com/contao/contao/pull/6723
[#6736]: https://github.com/contao/contao/pull/6736
[#6737]: https://github.com/contao/contao/pull/6737
[#6738]: https://github.com/contao/contao/pull/6738
[#6740]: https://github.com/contao/contao/pull/6740
[#6742]: https://github.com/contao/contao/pull/6742
[#6743]: https://github.com/contao/contao/pull/6743
[#6744]: https://github.com/contao/contao/pull/6744
[#6747]: https://github.com/contao/contao/pull/6747
[#6758]: https://github.com/contao/contao/pull/6758
[#6759]: https://github.com/contao/contao/pull/6759
[#6760]: https://github.com/contao/contao/pull/6760
[#6761]: https://github.com/contao/contao/pull/6761
[#6767]: https://github.com/contao/contao/pull/6767
[#6775]: https://github.com/contao/contao/pull/6775
[#6788]: https://github.com/contao/contao/pull/6788
[#6794]: https://github.com/contao/contao/pull/6794
[#6803]: https://github.com/contao/contao/pull/6803
[#6805]: https://github.com/contao/contao/pull/6805
[#6807]: https://github.com/contao/contao/pull/6807
[#6809]: https://github.com/contao/contao/pull/6809
[#6814]: https://github.com/contao/contao/pull/6814
[#6815]: https://github.com/contao/contao/pull/6815
[#6819]: https://github.com/contao/contao/pull/6819
[#6830]: https://github.com/contao/contao/pull/6830
[#6831]: https://github.com/contao/contao/pull/6831
[#6833]: https://github.com/contao/contao/pull/6833
[#6835]: https://github.com/contao/contao/pull/6835
[#6838]: https://github.com/contao/contao/pull/6838
[#6839]: https://github.com/contao/contao/pull/6839
[#6840]: https://github.com/contao/contao/pull/6840
[#6841]: https://github.com/contao/contao/pull/6841
[#6843]: https://github.com/contao/contao/pull/6843
[#6851]: https://github.com/contao/contao/pull/6851
[#6852]: https://github.com/contao/contao/pull/6852
[#6854]: https://github.com/contao/contao/pull/6854
[#6855]: https://github.com/contao/contao/pull/6855
[#6856]: https://github.com/contao/contao/pull/6856
[#6857]: https://github.com/contao/contao/pull/6857
[#6858]: https://github.com/contao/contao/pull/6858
[#6861]: https://github.com/contao/contao/pull/6861
[#6867]: https://github.com/contao/contao/pull/6867
[#6880]: https://github.com/contao/contao/pull/6880
[#6882]: https://github.com/contao/contao/pull/6882
[#6889]: https://github.com/contao/contao/pull/6889
[#6890]: https://github.com/contao/contao/pull/6890
[#6893]: https://github.com/contao/contao/pull/6893
[#6895]: https://github.com/contao/contao/pull/6895
[#6898]: https://github.com/contao/contao/pull/6898
[#6900]: https://github.com/contao/contao/pull/6900
[#6916]: https://github.com/contao/contao/pull/6916
[#6917]: https://github.com/contao/contao/pull/6917
[#6919]: https://github.com/contao/contao/pull/6919
[#6925]: https://github.com/contao/contao/pull/6925
[#6927]: https://github.com/contao/contao/pull/6927
[#6936]: https://github.com/contao/contao/pull/6936
[#6938]: https://github.com/contao/contao/pull/6938
[#6939]: https://github.com/contao/contao/pull/6939
[#6941]: https://github.com/contao/contao/pull/6941
[#6943]: https://github.com/contao/contao/pull/6943
[#6944]: https://github.com/contao/contao/pull/6944
[#6946]: https://github.com/contao/contao/pull/6946
[#6950]: https://github.com/contao/contao/pull/6950
[#6951]: https://github.com/contao/contao/pull/6951
[#6952]: https://github.com/contao/contao/pull/6952
[#6953]: https://github.com/contao/contao/pull/6953
[#6954]: https://github.com/contao/contao/pull/6954
[#6956]: https://github.com/contao/contao/pull/6956
[#6960]: https://github.com/contao/contao/pull/6960
[#6961]: https://github.com/contao/contao/pull/6961
[#6962]: https://github.com/contao/contao/pull/6962
[#6963]: https://github.com/contao/contao/pull/6963
[#6968]: https://github.com/contao/contao/pull/6968
[#6969]: https://github.com/contao/contao/pull/6969
[#6975]: https://github.com/contao/contao/pull/6975
[#6978]: https://github.com/contao/contao/pull/6978
[#6979]: https://github.com/contao/contao/pull/6979
[#6982]: https://github.com/contao/contao/pull/6982
[#6985]: https://github.com/contao/contao/pull/6985
[#6991]: https://github.com/contao/contao/pull/6991
[#6993]: https://github.com/contao/contao/pull/6993
[#6995]: https://github.com/contao/contao/pull/6995
[#6996]: https://github.com/contao/contao/pull/6996
[#7002]: https://github.com/contao/contao/pull/7002
[#7003]: https://github.com/contao/contao/pull/7003
[#7005]: https://github.com/contao/contao/pull/7005
[#7006]: https://github.com/contao/contao/pull/7006
[#7007]: https://github.com/contao/contao/pull/7007
[#7008]: https://github.com/contao/contao/pull/7008
[#7010]: https://github.com/contao/contao/pull/7010
[#7012]: https://github.com/contao/contao/pull/7012
[#7016]: https://github.com/contao/contao/pull/7016
[#7017]: https://github.com/contao/contao/pull/7017
[#7021]: https://github.com/contao/contao/pull/7021
[#7026]: https://github.com/contao/contao/pull/7026
[#7027]: https://github.com/contao/contao/pull/7027
[#7028]: https://github.com/contao/contao/pull/7028
[#7031]: https://github.com/contao/contao/pull/7031
[#7032]: https://github.com/contao/contao/pull/7032
[#7037]: https://github.com/contao/contao/pull/7037
[#7039]: https://github.com/contao/contao/pull/7039
[#7044]: https://github.com/contao/contao/pull/7044
[#7045]: https://github.com/contao/contao/pull/7045
[#7046]: https://github.com/contao/contao/pull/7046
[#7049]: https://github.com/contao/contao/pull/7049
[#7055]: https://github.com/contao/contao/pull/7055
[#7057]: https://github.com/contao/contao/pull/7057
[#7064]: https://github.com/contao/contao/pull/7064
[#7071]: https://github.com/contao/contao/pull/7071
[#7073]: https://github.com/contao/contao/pull/7073
[#7074]: https://github.com/contao/contao/pull/7074
[#7081]: https://github.com/contao/contao/pull/7081
[#7088]: https://github.com/contao/contao/pull/7088
[#7089]: https://github.com/contao/contao/pull/7089
[#7102]: https://github.com/contao/contao/pull/7102
[#7106]: https://github.com/contao/contao/pull/7106
[#7107]: https://github.com/contao/contao/pull/7107
[#7112]: https://github.com/contao/contao/pull/7112
[#7113]: https://github.com/contao/contao/pull/7113
[#7122]: https://github.com/contao/contao/pull/7122
[#7127]: https://github.com/contao/contao/pull/7127
[#7129]: https://github.com/contao/contao/pull/7129
[#7130]: https://github.com/contao/contao/pull/7130
[#7133]: https://github.com/contao/contao/pull/7133
[#7139]: https://github.com/contao/contao/pull/7139
[#7144]: https://github.com/contao/contao/pull/7144
[#7145]: https://github.com/contao/contao/pull/7145
[#7146]: https://github.com/contao/contao/pull/7146
[#7147]: https://github.com/contao/contao/pull/7147
[#7148]: https://github.com/contao/contao/pull/7148
[#7149]: https://github.com/contao/contao/pull/7149
[#7151]: https://github.com/contao/contao/pull/7151
[#7153]: https://github.com/contao/contao/pull/7153
[#7154]: https://github.com/contao/contao/pull/7154
[#7164]: https://github.com/contao/contao/pull/7164
[#7165]: https://github.com/contao/contao/pull/7165
[#7168]: https://github.com/contao/contao/pull/7168
[#7170]: https://github.com/contao/contao/pull/7170
[#7173]: https://github.com/contao/contao/pull/7173
[#7175]: https://github.com/contao/contao/pull/7175
[#7186]: https://github.com/contao/contao/pull/7186
[#7189]: https://github.com/contao/contao/pull/7189
[#7192]: https://github.com/contao/contao/pull/7192
[#7195]: https://github.com/contao/contao/pull/7195
[#7197]: https://github.com/contao/contao/pull/7197
[#7202]: https://github.com/contao/contao/pull/7202
[#7214]: https://github.com/contao/contao/pull/7214
[#7223]: https://github.com/contao/contao/pull/7223
[#7225]: https://github.com/contao/contao/pull/7225
[#7228]: https://github.com/contao/contao/pull/7228
[#7235]: https://github.com/contao/contao/pull/7235
[#7237]: https://github.com/contao/contao/pull/7237
[#7239]: https://github.com/contao/contao/pull/7239
[#7241]: https://github.com/contao/contao/pull/7241
[#7244]: https://github.com/contao/contao/pull/7244
[#7253]: https://github.com/contao/contao/pull/7253
[#7262]: https://github.com/contao/contao/pull/7262
[#7268]: https://github.com/contao/contao/pull/7268
[#7270]: https://github.com/contao/contao/pull/7270
[#7282]: https://github.com/contao/contao/pull/7282
[#7283]: https://github.com/contao/contao/pull/7283
[#7287]: https://github.com/contao/contao/pull/7287
[#7289]: https://github.com/contao/contao/pull/7289
[#7291]: https://github.com/contao/contao/pull/7291
[#7292]: https://github.com/contao/contao/pull/7292
[#7293]: https://github.com/contao/contao/pull/7293
[#7294]: https://github.com/contao/contao/pull/7294
[#7296]: https://github.com/contao/contao/pull/7296
[#7300]: https://github.com/contao/contao/pull/7300
[#7309]: https://github.com/contao/contao/pull/7309
[#7315]: https://github.com/contao/contao/pull/7315
[#7317]: https://github.com/contao/contao/pull/7317
[#7319]: https://github.com/contao/contao/pull/7319
[#7320]: https://github.com/contao/contao/pull/7320
[#7327]: https://github.com/contao/contao/pull/7327
[#7343]: https://github.com/contao/contao/pull/7343
[#7348]: https://github.com/contao/contao/pull/7348
[#7358]: https://github.com/contao/contao/pull/7358
[#7364]: https://github.com/contao/contao/pull/7364
[#7367]: https://github.com/contao/contao/pull/7367
[#7374]: https://github.com/contao/contao/pull/7374
[#7376]: https://github.com/contao/contao/pull/7376
[#7381]: https://github.com/contao/contao/pull/7381
[#7382]: https://github.com/contao/contao/pull/7382
[#7385]: https://github.com/contao/contao/pull/7385
[#7397]: https://github.com/contao/contao/pull/7397
[#7398]: https://github.com/contao/contao/pull/7398
[#7407]: https://github.com/contao/contao/pull/7407
[#7411]: https://github.com/contao/contao/pull/7411
[#7415]: https://github.com/contao/contao/pull/7415
[#7416]: https://github.com/contao/contao/pull/7416
[#7422]: https://github.com/contao/contao/pull/7422
[#7428]: https://github.com/contao/contao/pull/7428
[#7435]: https://github.com/contao/contao/pull/7435
[#7439]: https://github.com/contao/contao/pull/7439
[#7440]: https://github.com/contao/contao/pull/7440
[#7443]: https://github.com/contao/contao/pull/7443
[#7465]: https://github.com/contao/contao/pull/7465
[#7467]: https://github.com/contao/contao/pull/7467
[#7472]: https://github.com/contao/contao/pull/7472
[#7477]: https://github.com/contao/contao/pull/7477
[#7484]: https://github.com/contao/contao/pull/7484
[#7485]: https://github.com/contao/contao/pull/7485
[#7489]: https://github.com/contao/contao/pull/7489
[#7509]: https://github.com/contao/contao/pull/7509
[#7513]: https://github.com/contao/contao/pull/7513
[#7516]: https://github.com/contao/contao/pull/7516
[#7525]: https://github.com/contao/contao/pull/7525
[#7527]: https://github.com/contao/contao/pull/7527
[#7537]: https://github.com/contao/contao/pull/7537
[#7553]: https://github.com/contao/contao/pull/7553
[#7555]: https://github.com/contao/contao/pull/7555
[#7556]: https://github.com/contao/contao/pull/7556
[#7561]: https://github.com/contao/contao/pull/7561
[#7570]: https://github.com/contao/contao/pull/7570
[#7583]: https://github.com/contao/contao/pull/7583
[#7617]: https://github.com/contao/contao/pull/7617
[#7618]: https://github.com/contao/contao/pull/7618
[#7622]: https://github.com/contao/contao/pull/7622
[#7623]: https://github.com/contao/contao/pull/7623
[#7626]: https://github.com/contao/contao/pull/7626
[#7631]: https://github.com/contao/contao/pull/7631
[#7637]: https://github.com/contao/contao/pull/7637
[#7639]: https://github.com/contao/contao/pull/7639
[#7650]: https://github.com/contao/contao/pull/7650
[#7660]: https://github.com/contao/contao/pull/7660
[#7665]: https://github.com/contao/contao/pull/7665
[#7667]: https://github.com/contao/contao/pull/7667
[#7670]: https://github.com/contao/contao/pull/7670
[#7674]: https://github.com/contao/contao/pull/7674
[#7678]: https://github.com/contao/contao/pull/7678
[#7682]: https://github.com/contao/contao/pull/7682
[#7690]: https://github.com/contao/contao/pull/7690
[#7698]: https://github.com/contao/contao/pull/7698
[#7699]: https://github.com/contao/contao/pull/7699
[#7708]: https://github.com/contao/contao/pull/7708
[#7712]: https://github.com/contao/contao/pull/7712
[#7715]: https://github.com/contao/contao/pull/7715
[#7716]: https://github.com/contao/contao/pull/7716
[#7717]: https://github.com/contao/contao/pull/7717
[#7720]: https://github.com/contao/contao/pull/7720
[#7727]: https://github.com/contao/contao/pull/7727
[#7729]: https://github.com/contao/contao/pull/7729
[#7730]: https://github.com/contao/contao/pull/7730
[#7732]: https://github.com/contao/contao/pull/7732
[#7744]: https://github.com/contao/contao/pull/7744
[#7749]: https://github.com/contao/contao/pull/7749
[#7750]: https://github.com/contao/contao/pull/7750
[#7751]: https://github.com/contao/contao/pull/7751
[#7752]: https://github.com/contao/contao/pull/7752
[#7753]: https://github.com/contao/contao/pull/7753
[#7755]: https://github.com/contao/contao/pull/7755
[#7757]: https://github.com/contao/contao/pull/7757
[#7758]: https://github.com/contao/contao/pull/7758
[#7762]: https://github.com/contao/contao/pull/7762
[#7765]: https://github.com/contao/contao/pull/7765
[#7767]: https://github.com/contao/contao/pull/7767
[#7772]: https://github.com/contao/contao/pull/7772
[#7773]: https://github.com/contao/contao/pull/7773
[#7778]: https://github.com/contao/contao/pull/7778
[#7785]: https://github.com/contao/contao/pull/7785
[#7789]: https://github.com/contao/contao/pull/7789
[#7793]: https://github.com/contao/contao/pull/7793
[#7795]: https://github.com/contao/contao/pull/7795
[#7797]: https://github.com/contao/contao/pull/7797
[#7798]: https://github.com/contao/contao/pull/7798
[#7799]: https://github.com/contao/contao/pull/7799
[#7800]: https://github.com/contao/contao/pull/7800
[#7801]: https://github.com/contao/contao/pull/7801
[#7815]: https://github.com/contao/contao/pull/7815
[#7821]: https://github.com/contao/contao/pull/7821
[#7822]: https://github.com/contao/contao/pull/7822
[#7827]: https://github.com/contao/contao/pull/7827
[#7832]: https://github.com/contao/contao/pull/7832
[#7843]: https://github.com/contao/contao/pull/7843
[#7856]: https://github.com/contao/contao/pull/7856
[#7860]: https://github.com/contao/contao/pull/7860
[#7865]: https://github.com/contao/contao/pull/7865
[#7874]: https://github.com/contao/contao/pull/7874
[#7880]: https://github.com/contao/contao/pull/7880
[#7882]: https://github.com/contao/contao/pull/7882
[#7889]: https://github.com/contao/contao/pull/7889
[#7898]: https://github.com/contao/contao/pull/7898
[#7899]: https://github.com/contao/contao/pull/7899
[#7904]: https://github.com/contao/contao/pull/7904
[#7915]: https://github.com/contao/contao/pull/7915
[#7920]: https://github.com/contao/contao/pull/7920
[#7930]: https://github.com/contao/contao/pull/7930
[#7939]: https://github.com/contao/contao/pull/7939
[#7942]: https://github.com/contao/contao/pull/7942
[#7943]: https://github.com/contao/contao/pull/7943
[#7945]: https://github.com/contao/contao/pull/7945
[#7951]: https://github.com/contao/contao/pull/7951
[#7975]: https://github.com/contao/contao/pull/7975
[#7977]: https://github.com/contao/contao/pull/7977
[#7982]: https://github.com/contao/contao/pull/7982
[#7986]: https://github.com/contao/contao/pull/7986
[#7988]: https://github.com/contao/contao/pull/7988
[#7990]: https://github.com/contao/contao/pull/7990
[#7991]: https://github.com/contao/contao/pull/7991
[#7995]: https://github.com/contao/contao/pull/7995
[#8001]: https://github.com/contao/contao/pull/8001
[#8005]: https://github.com/contao/contao/pull/8005
[#8016]: https://github.com/contao/contao/pull/8016
[#8022]: https://github.com/contao/contao/pull/8022
[#8026]: https://github.com/contao/contao/pull/8026
[#8032]: https://github.com/contao/contao/pull/8032
[#8036]: https://github.com/contao/contao/pull/8036
[#8053]: https://github.com/contao/contao/pull/8053
[#8068]: https://github.com/contao/contao/pull/8068
[#8078]: https://github.com/contao/contao/pull/8078
[#8085]: https://github.com/contao/contao/pull/8085
[#8086]: https://github.com/contao/contao/pull/8086
[#8087]: https://github.com/contao/contao/pull/8087
[#8088]: https://github.com/contao/contao/pull/8088
[#8093]: https://github.com/contao/contao/pull/8093
[#8123]: https://github.com/contao/contao/pull/8123
[#8128]: https://github.com/contao/contao/pull/8128
[#8130]: https://github.com/contao/contao/pull/8130
[#8131]: https://github.com/contao/contao/pull/8131
[#8139]: https://github.com/contao/contao/pull/8139
[#8143]: https://github.com/contao/contao/pull/8143
[#8146]: https://github.com/contao/contao/pull/8146
[#8150]: https://github.com/contao/contao/pull/8150
[#8151]: https://github.com/contao/contao/pull/8151
[#8159]: https://github.com/contao/contao/pull/8159
[#8161]: https://github.com/contao/contao/pull/8161
[#8162]: https://github.com/contao/contao/pull/8162
[#8165]: https://github.com/contao/contao/pull/8165
[#8167]: https://github.com/contao/contao/pull/8167
[#8172]: https://github.com/contao/contao/pull/8172
[#8173]: https://github.com/contao/contao/pull/8173
[#8175]: https://github.com/contao/contao/pull/8175
[#8176]: https://github.com/contao/contao/pull/8176
[#8179]: https://github.com/contao/contao/pull/8179
[#8180]: https://github.com/contao/contao/pull/8180
[#8181]: https://github.com/contao/contao/pull/8181
[#8186]: https://github.com/contao/contao/pull/8186
[#8190]: https://github.com/contao/contao/pull/8190
[#8198]: https://github.com/contao/contao/pull/8198
[#8201]: https://github.com/contao/contao/pull/8201
[#8211]: https://github.com/contao/contao/pull/8211
[#8219]: https://github.com/contao/contao/pull/8219
[#8221]: https://github.com/contao/contao/pull/8221
[#8232]: https://github.com/contao/contao/pull/8232
[#8233]: https://github.com/contao/contao/pull/8233
[#8240]: https://github.com/contao/contao/pull/8240
[#8256]: https://github.com/contao/contao/pull/8256
[#8258]: https://github.com/contao/contao/pull/8258
[#8262]: https://github.com/contao/contao/pull/8262
[#8263]: https://github.com/contao/contao/pull/8263
[#8265]: https://github.com/contao/contao/pull/8265
[#8267]: https://github.com/contao/contao/pull/8267
[#8269]: https://github.com/contao/contao/pull/8269
[#8270]: https://github.com/contao/contao/pull/8270
[#8274]: https://github.com/contao/contao/pull/8274
[#8275]: https://github.com/contao/contao/pull/8275
[#8286]: https://github.com/contao/contao/pull/8286
[#8295]: https://github.com/contao/contao/pull/8295
[#8304]: https://github.com/contao/contao/pull/8304
[#8307]: https://github.com/contao/contao/pull/8307
[#8309]: https://github.com/contao/contao/pull/8309
[#8319]: https://github.com/contao/contao/pull/8319
[#8322]: https://github.com/contao/contao/pull/8322
[#8324]: https://github.com/contao/contao/pull/8324
[#8327]: https://github.com/contao/contao/pull/8327
[#8328]: https://github.com/contao/contao/pull/8328
[#8330]: https://github.com/contao/contao/pull/8330
[#8334]: https://github.com/contao/contao/pull/8334
[#8336]: https://github.com/contao/contao/pull/8336
[#8341]: https://github.com/contao/contao/pull/8341
[#8342]: https://github.com/contao/contao/pull/8342
[#8344]: https://github.com/contao/contao/pull/8344
[#8358]: https://github.com/contao/contao/pull/8358
[#8361]: https://github.com/contao/contao/pull/8361
[#8363]: https://github.com/contao/contao/pull/8363
[#8365]: https://github.com/contao/contao/pull/8365
[#8367]: https://github.com/contao/contao/pull/8367
[#8373]: https://github.com/contao/contao/pull/8373
[#8376]: https://github.com/contao/contao/pull/8376
[#8379]: https://github.com/contao/contao/pull/8379
[#8381]: https://github.com/contao/contao/pull/8381
[#8385]: https://github.com/contao/contao/pull/8385
[#8388]: https://github.com/contao/contao/pull/8388
[#8389]: https://github.com/contao/contao/pull/8389
[#8392]: https://github.com/contao/contao/pull/8392
[#8405]: https://github.com/contao/contao/pull/8405
[#8406]: https://github.com/contao/contao/pull/8406
[#8407]: https://github.com/contao/contao/pull/8407
[#8409]: https://github.com/contao/contao/pull/8409
[#8416]: https://github.com/contao/contao/pull/8416
[#8417]: https://github.com/contao/contao/pull/8417
[#8419]: https://github.com/contao/contao/pull/8419
[#8420]: https://github.com/contao/contao/pull/8420
[#8433]: https://github.com/contao/contao/pull/8433
[#8436]: https://github.com/contao/contao/pull/8436
[#8439]: https://github.com/contao/contao/pull/8439
[#8455]: https://github.com/contao/contao/pull/8455
[#8457]: https://github.com/contao/contao/pull/8457
[#8463]: https://github.com/contao/contao/pull/8463
[#8466]: https://github.com/contao/contao/pull/8466
[#8499]: https://github.com/contao/contao/pull/8499
[#8515]: https://github.com/contao/contao/pull/8515
[#8526]: https://github.com/contao/contao/pull/8526
[#8527]: https://github.com/contao/contao/pull/8527
[#8572]: https://github.com/contao/contao/pull/8572
[#8579]: https://github.com/contao/contao/pull/8579
[#8580]: https://github.com/contao/contao/pull/8580
[#8582]: https://github.com/contao/contao/pull/8582
[#8592]: https://github.com/contao/contao/pull/8592
[#8597]: https://github.com/contao/contao/pull/8597
[#8600]: https://github.com/contao/contao/pull/8600
[#8601]: https://github.com/contao/contao/pull/8601
[#8602]: https://github.com/contao/contao/pull/8602
[#8609]: https://github.com/contao/contao/pull/8609
[#8622]: https://github.com/contao/contao/pull/8622
[#8627]: https://github.com/contao/contao/pull/8627
[#8648]: https://github.com/contao/contao/pull/8648
[#8652]: https://github.com/contao/contao/pull/8652
[#8654]: https://github.com/contao/contao/pull/8654
[#8660]: https://github.com/contao/contao/pull/8660
[#8665]: https://github.com/contao/contao/pull/8665
[#8675]: https://github.com/contao/contao/pull/8675
[#8681]: https://github.com/contao/contao/pull/8681
[#8688]: https://github.com/contao/contao/pull/8688
[#8694]: https://github.com/contao/contao/pull/8694
[#8698]: https://github.com/contao/contao/pull/8698
[#8701]: https://github.com/contao/contao/pull/8701
[#8708]: https://github.com/contao/contao/pull/8708
[#8717]: https://github.com/contao/contao/pull/8717
[#8726]: https://github.com/contao/contao/pull/8726
[#8727]: https://github.com/contao/contao/pull/8727
[#8729]: https://github.com/contao/contao/pull/8729
[#8730]: https://github.com/contao/contao/pull/8730
[#8731]: https://github.com/contao/contao/pull/8731
[#8738]: https://github.com/contao/contao/pull/8738
[#8741]: https://github.com/contao/contao/pull/8741
[#8746]: https://github.com/contao/contao/pull/8746
[#8751]: https://github.com/contao/contao/pull/8751
[#8752]: https://github.com/contao/contao/pull/8752
[#8754]: https://github.com/contao/contao/pull/8754
[#8755]: https://github.com/contao/contao/pull/8755
[#8759]: https://github.com/contao/contao/pull/8759
[#8779]: https://github.com/contao/contao/pull/8779
[#8780]: https://github.com/contao/contao/pull/8780
[#8787]: https://github.com/contao/contao/pull/8787
[#8795]: https://github.com/contao/contao/pull/8795
[#8798]: https://github.com/contao/contao/pull/8798
[#8805]: https://github.com/contao/contao/pull/8805
[#8814]: https://github.com/contao/contao/pull/8814
[#8819]: https://github.com/contao/contao/pull/8819
[#8853]: https://github.com/contao/contao/pull/8853
[#8859]: https://github.com/contao/contao/pull/8859
[#8879]: https://github.com/contao/contao/pull/8879
[#8881]: https://github.com/contao/contao/pull/8881
[#8903]: https://github.com/contao/contao/pull/8903
[#8916]: https://github.com/contao/contao/pull/8916
[#8936]: https://github.com/contao/contao/pull/8936
[#8937]: https://github.com/contao/contao/pull/8937
[#8941]: https://github.com/contao/contao/pull/8941
[#8945]: https://github.com/contao/contao/pull/8945
[#8946]: https://github.com/contao/contao/pull/8946
[#8959]: https://github.com/contao/contao/pull/8959
[#8969]: https://github.com/contao/contao/pull/8969
[#8986]: https://github.com/contao/contao/pull/8986
[#8991]: https://github.com/contao/contao/pull/8991
[#8993]: https://github.com/contao/contao/pull/8993
[#8996]: https://github.com/contao/contao/pull/8996
[#8997]: https://github.com/contao/contao/pull/8997
[#9011]: https://github.com/contao/contao/pull/9011
[#9015]: https://github.com/contao/contao/pull/9015
[#9023]: https://github.com/contao/contao/pull/9023
[#9024]: https://github.com/contao/contao/pull/9024
[#9032]: https://github.com/contao/contao/pull/9032
[#9045]: https://github.com/contao/contao/pull/9045
[#9059]: https://github.com/contao/contao/pull/9059
[#9061]: https://github.com/contao/contao/pull/9061
[#9089]: https://github.com/contao/contao/pull/9089
[#9090]: https://github.com/contao/contao/pull/9090
[#9092]: https://github.com/contao/contao/pull/9092
[#9112]: https://github.com/contao/contao/pull/9112
[#9121]: https://github.com/contao/contao/pull/9121
[#9166]: https://github.com/contao/contao/pull/9166
[#9168]: https://github.com/contao/contao/pull/9168
[#9182]: https://github.com/contao/contao/pull/9182
[#9200]: https://github.com/contao/contao/pull/9200
[#9213]: https://github.com/contao/contao/pull/9213
[#9285]: https://github.com/contao/contao/pull/9285
[#9308]: https://github.com/contao/contao/pull/9308
[#9328]: https://github.com/contao/contao/pull/9328
[#9339]: https://github.com/contao/contao/pull/9339
[#9345]: https://github.com/contao/contao/pull/9345
[#9354]: https://github.com/contao/contao/pull/9354
[#9387]: https://github.com/contao/contao/pull/9387
[#9395]: https://github.com/contao/contao/pull/9395
[#9396]: https://github.com/contao/contao/pull/9396
[#9400]: https://github.com/contao/contao/pull/9400
[#9415]: https://github.com/contao/contao/pull/9415
[#9416]: https://github.com/contao/contao/pull/9416
[#9418]: https://github.com/contao/contao/pull/9418
[#9419]: https://github.com/contao/contao/pull/9419
[#9425]: https://github.com/contao/contao/pull/9425
[#9467]: https://github.com/contao/contao/pull/9467
[#9486]: https://github.com/contao/contao/pull/9486
[#9489]: https://github.com/contao/contao/pull/9489
[#9509]: https://github.com/contao/contao/pull/9509
[#9564]: https://github.com/contao/contao/pull/9564
[#9571]: https://github.com/contao/contao/pull/9571
[#9574]: https://github.com/contao/contao/pull/9574
[#9591]: https://github.com/contao/contao/pull/9591
[#9597]: https://github.com/contao/contao/pull/9597
[#9611]: https://github.com/contao/contao/pull/9611
[#9617]: https://github.com/contao/contao/pull/9617
[#9625]: https://github.com/contao/contao/pull/9625
[#9635]: https://github.com/contao/contao/pull/9635
[#9638]: https://github.com/contao/contao/pull/9638
[#9656]: https://github.com/contao/contao/pull/9656
[#9665]: https://github.com/contao/contao/pull/9665
[#9694]: https://github.com/contao/contao/pull/9694
[#9701]: https://github.com/contao/contao/pull/9701
[#9704]: https://github.com/contao/contao/pull/9704
[#9711]: https://github.com/contao/contao/pull/9711
[#9717]: https://github.com/contao/contao/pull/9717
[#9728]: https://github.com/contao/contao/pull/9728
[#9730]: https://github.com/contao/contao/pull/9730
[#9736]: https://github.com/contao/contao/pull/9736
[#9756]: https://github.com/contao/contao/pull/9756
[#9779]: https://github.com/contao/contao/pull/9779
[#9783]: https://github.com/contao/contao/pull/9783
[#9787]: https://github.com/contao/contao/pull/9787
[#9795]: https://github.com/contao/contao/pull/9795
[#9811]: https://github.com/contao/contao/pull/9811
[#9812]: https://github.com/contao/contao/pull/9812
[#9819]: https://github.com/contao/contao/pull/9819
[#9823]: https://github.com/contao/contao/pull/9823
[#9841]: https://github.com/contao/contao/pull/9841
[#9844]: https://github.com/contao/contao/pull/9844
[#9847]: https://github.com/contao/contao/pull/9847
[#9848]: https://github.com/contao/contao/pull/9848
[#9850]: https://github.com/contao/contao/pull/9850
[#9868]: https://github.com/contao/contao/pull/9868
[#9875]: https://github.com/contao/contao/pull/9875
[#9878]: https://github.com/contao/contao/pull/9878
[#9879]: https://github.com/contao/contao/pull/9879
[#9880]: https://github.com/contao/contao/pull/9880
[#9888]: https://github.com/contao/contao/pull/9888
[#9894]: https://github.com/contao/contao/pull/9894
[#9900]: https://github.com/contao/contao/pull/9900
[#9903]: https://github.com/contao/contao/pull/9903
[#9911]: https://github.com/contao/contao/pull/9911
[#9915]: https://github.com/contao/contao/pull/9915
[#9920]: https://github.com/contao/contao/pull/9920
[#9926]: https://github.com/contao/contao/pull/9926
[#9927]: https://github.com/contao/contao/pull/9927
[#9931]: https://github.com/contao/contao/pull/9931
[#9940]: https://github.com/contao/contao/pull/9940
[#9996]: https://github.com/contao/contao/pull/9996
[#10004]: https://github.com/contao/contao/pull/10004
[#10007]: https://github.com/contao/contao/pull/10007
[#10046]: https://github.com/contao/contao/pull/10046
[#10059]: https://github.com/contao/contao/pull/10059
[#10063]: https://github.com/contao/contao/pull/10063
[#10065]: https://github.com/contao/contao/pull/10065
[#10067]: https://github.com/contao/contao/pull/10067
[#10076]: https://github.com/contao/contao/pull/10076
[#10080]: https://github.com/contao/contao/pull/10080
[#10086]: https://github.com/contao/contao/pull/10086
[#10101]: https://github.com/contao/contao/pull/10101
[#10111]: https://github.com/contao/contao/pull/10111
[#10122]: https://github.com/contao/contao/pull/10122
[#10123]: https://github.com/contao/contao/pull/10123
[#10124]: https://github.com/contao/contao/pull/10124
[#10138]: https://github.com/contao/contao/pull/10138
[#10157]: https://github.com/contao/contao/pull/10157
[#10158]: https://github.com/contao/contao/pull/10158
[#10172]: https://github.com/contao/contao/pull/10172
[#10176]: https://github.com/contao/contao/pull/10176
[#10179]: https://github.com/contao/contao/pull/10179
[#10181]: https://github.com/contao/contao/pull/10181
[#10183]: https://github.com/contao/contao/pull/10183
[#10185]: https://github.com/contao/contao/pull/10185
[#10188]: https://github.com/contao/contao/pull/10188
[#10189]: https://github.com/contao/contao/pull/10189
[#10191]: https://github.com/contao/contao/pull/10191
[#10198]: https://github.com/contao/contao/pull/10198
[#10228]: https://github.com/contao/contao/pull/10228
[#10255]: https://github.com/contao/contao/pull/10255
[#10259]: https://github.com/contao/contao/pull/10259
[#10264]: https://github.com/contao/contao/pull/10264
[#10268]: https://github.com/contao/contao/pull/10268
[#10284]: https://github.com/contao/contao/pull/10284
[#10288]: https://github.com/contao/contao/pull/10288
[#10290]: https://github.com/contao/contao/pull/10290
[#10320]: https://github.com/contao/contao/pull/10320
[#10323]: https://github.com/contao/contao/pull/10323
[#10327]: https://github.com/contao/contao/pull/10327
[#10332]: https://github.com/contao/contao/pull/10332
[#10336]: https://github.com/contao/contao/pull/10336
[#10337]: https://github.com/contao/contao/pull/10337
[#10350]: https://github.com/contao/contao/pull/10350
[#10352]: https://github.com/contao/contao/pull/10352
[#10368]: https://github.com/contao/contao/pull/10368
[#10372]: https://github.com/contao/contao/pull/10372
[#10373]: https://github.com/contao/contao/pull/10373
[#10385]: https://github.com/contao/contao/pull/10385
[#10390]: https://github.com/contao/contao/pull/10390
[#10406]: https://github.com/contao/contao/pull/10406
[#10408]: https://github.com/contao/contao/pull/10408
[#10409]: https://github.com/contao/contao/pull/10409
[#10427]: https://github.com/contao/contao/pull/10427
[#10446]: https://github.com/contao/contao/pull/10446
[#10449]: https://github.com/contao/contao/pull/10449
[#10452]: https://github.com/contao/contao/pull/10452
[#10461]: https://github.com/contao/contao/pull/10461
[#10473]: https://github.com/contao/contao/pull/10473
[#10488]: https://github.com/contao/contao/pull/10488
[#10490]: https://github.com/contao/contao/pull/10490
[#10499]: https://github.com/contao/contao/pull/10499
[#10525]: https://github.com/contao/contao/pull/10525
[#10533]: https://github.com/contao/contao/pull/10533
[#10537]: https://github.com/contao/contao/pull/10537
[#10539]: https://github.com/contao/contao/pull/10539
[#10542]: https://github.com/contao/contao/pull/10542
[#10545]: https://github.com/contao/contao/pull/10545
[#10552]: https://github.com/contao/contao/pull/10552
[#10558]: https://github.com/contao/contao/pull/10558
[#10567]: https://github.com/contao/contao/pull/10567
[#10569]: https://github.com/contao/contao/pull/10569
[#10581]: https://github.com/contao/contao/pull/10581
[#10586]: https://github.com/contao/contao/pull/10586
[#10587]: https://github.com/contao/contao/pull/10587
[#10613]: https://github.com/contao/contao/pull/10613
[#10614]: https://github.com/contao/contao/pull/10614
[#10618]: https://github.com/contao/contao/pull/10618
[#10629]: https://github.com/contao/contao/pull/10629
[#10638]: https://github.com/contao/contao/pull/10638
[#10639]: https://github.com/contao/contao/pull/10639
[#10641]: https://github.com/contao/contao/pull/10641
[#10647]: https://github.com/contao/contao/pull/10647
[#10656]: https://github.com/contao/contao/pull/10656
[#10660]: https://github.com/contao/contao/pull/10660
[#10664]: https://github.com/contao/contao/pull/10664
[#10666]: https://github.com/contao/contao/pull/10666
[#10669]: https://github.com/contao/contao/pull/10669
[#10671]: https://github.com/contao/contao/pull/10671
[#10677]: https://github.com/contao/contao/pull/10677
[#10686]: https://github.com/contao/contao/pull/10686
[#10688]: https://github.com/contao/contao/pull/10688
[#10690]: https://github.com/contao/contao/pull/10690
[#10692]: https://github.com/contao/contao/pull/10692
[#10695]: https://github.com/contao/contao/pull/10695
[#10705]: https://github.com/contao/contao/pull/10705
[#10706]: https://github.com/contao/contao/pull/10706
[#10717]: https://github.com/contao/contao/pull/10717
[#10720]: https://github.com/contao/contao/pull/10720
[#10721]: https://github.com/contao/contao/pull/10721
[#10745]: https://github.com/contao/contao/pull/10745
[#10747]: https://github.com/contao/contao/pull/10747
[#10751]: https://github.com/contao/contao/pull/10751
