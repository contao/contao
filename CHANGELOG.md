# Changelog

This project adheres to [Semantic Versioning].

## [5.7.20] (2026-12-22)

**Fixed issues:**

- [#10726] Do not show the native tooltip on tooltip targets ([zoglo])
- [#10723] Use a separate ARIA label for the accessible navigation toggle ([zoglo])
- [#10719] Fix the show operation modal ([zoglo])
- [#10708] Keep the configured pagination parameter in canonical URLs ([Toflar])

## [5.7.19] (2026-12-15)

**Security fixes:**

- [GHSA-v3pq-98cc-pwcr]: Remember-me tokens are not revoked when enabling two-factor authentication
- [GHSA-98hm-58c9-9jx6]: Login link disclosure in the back end preview
- [GHSA-488c-h59c-mrf9]: Improper session invalidation when the activation period of a user expires
- [GHSA-4jw6-456m-3gw3]: Trusted devices are not revoked when enabling two-factor authentication
- [GHSA-wrj2-r6hc-wp9j]: Insufficient permission check in the comments backend module
- [GHSA-qh4m-xxcv-qmc4]: Stored cross-site scripting in the backend picker
- [GHSA-g7g5-3m7j-hqh3]: Comment subscription tokens can be leaked via 404 pages
- [GHSA-qrwc-52hv-rq7c]: Filemount access-control bypass in DC_Folder::overrideAll
- [GHSA-wm32-jj66-325j]: Filemount restrictions not enforced in the FileTree widget
- [GHSA-rq8m-jwpr-x4mr]: Improper access control in the file editor
- [GHSA-4q9r-hfqg-jm43]: Information disclosure in the frontend search index
- [GHSA-fjx8-48jf-r2vp]: Insufficient permission check in the CSV import
- [GHSA-mrxc-hhfq-r2qm]: Stored cross-site scripting via the CSV import
- [GHSA-fj86-px8h-j53h]: Insufficient permission checks when copying pages in the backend
- [GHSA-h847-8r25-q6xj]: Insufficient permission checks when restoring previous versions

## [5.7.18] (2026-12-11)

**Fixed issues:**

- [#10589] Fix the version conflict not being shown ([zoglo])
- [#10694] Avoid `FIND_IN_SET` when preloading file models ([Toflar])
- [#10689] Add more layout blocks ([fritzmg])
- [#10685] Respect document IDs when reindexing backend search tables ([Toflar])
- [#10657] Make the field IDs of the Twig login templates unique ([tonsinn])
- [#10670] Make the ALTCHA challenge consumption atomic ([lukasbableck])
- [#10673] Do not add the filter toggle if a DCA does not have `panelLayout` set ([lukasbableck])
- [#10661] Add an autowiring alias for `contao.twig.studio.cache_invalidator` ([fritzmg])
- [#10645] Fix a type error in the content element list for very large HTML comments ([MikeFTV])
- [#10655] Add a default ARIA label to the burger button of the accessible navigation ([tonsinn])
- [#10628] Do not render `login_menu` twice ([fritzmg])
- [#10609] Remove expanded subpalettes in `Palette::removeField()` ([Toflar])
- [#10584] Fix several Turbo issues in the back end ([zoglo])
- [#10585] Fix an undefined array key warning when editing records without a PID ([zoglo])
- [#10588] Do not fire the domready event if a frame is rendered ([zoglo])
- [#10583] Fix the checked state of unknown options in the checkbox wizard ([patrickjDE])
- [#10576] Backport the E2E test foundation to Contao 5.7 ([zoglo])
- [#10578] Do not submit the newsletter send form with Turbo ([zoglo])
- [#10572] Remove table locking from cron ([ausi])
- [#10563] Do not validate the fields of a hidden row in the row wizard ([zoglo])
- [#10496] Prevent backup codes to be stored in Turbo's cache ([fritzmg])
- [#10475] Fix the `Save and new` and `Save and duplicate` permission checks for pages ([zoglo])
- [#10564] Fix nested row wizards after copying or moving a row ([zoglo])
- [#10560] Fix the checkbox `id` and `for` attributes in the module wizard template ([isihussain])
- [#10549] Keep adopted Turbo prefetch requests alive ([zoglo])
- [#10556] Add support for a save and load callback on individual row wizard fields ([aschempp])

## [5.7.17] (2026-11-11)

**Security fixes:**

- [GHSA-xh3r-77ch-frm3]: Stored cross-site scripting in the file manager via crafted filenames
- [GHSA-wvj5-rchg-986m]: NoPrivateNetworkExceptRootPagesHttpClient does not pin the checked IP of cached hosts
- [GHSA-6m74-9w88-r3fh]: Insert tag injection in the breadcrumb module on 404 pages
- [GHSA-5mg3-mv6j-57wc]: Session invalidation upon enabling or disabling 2FA
- [GHSA-pc2r-hvrc-f4v6]: Cross-site scripting in the figure insert tag
- [GHSA-rgq4-cg48-xjxj]: Insufficient CSRF protection for backend login
- [GHSA-5mw8-wv8h-h6hx]: Insufficient scope validation for passkey authentication
- [GHSA-26h3-f97j-vj85]: Contao crawler leaks confidential headers
- [CVE-2026-126662]: Filemount access-control bypass in DC_Folder::editAll
- [CVE-2026-126663]: Path traversal via decode-after-check in the image insert tag
- [GHSA-4mx5-xq7q-77cm]: Server-side request forgery via unvalidated RSS feed URLs in the legacy module
- [GHSA-58r4-2p86-jp4x]: HTML sanitizer is vulnerable to DOM clobbering

## [5.7.16] (2026-11-06)

**Fixed issues:**

- [#10546] Add `aria-describedby` to the back end tooltips ([zoglo])
- [#10501] Re-add the base URL field for feeds ([fritzmg])
- [#10277] Fix the backend badge title (again) ([zoglo])
- [#10529] Fix the `add_jump_targets` check ([ReneLuecking])
- [#10510] Replace the MooTools focus with the native autofocus attribute in the back end login templates ([zoglo])
- [#10508] Fix scrolling to the first widget error after a failed form submission ([zoglo])
- [#10509] Fix the edit preview wizard being initialized twice ([zoglo])
- [#10486] Restore the ACE editor position after saving ([zoglo])
- [#10485] Discard the scroll offset after the autofocus ([zoglo])
- [#10487] Prevent scrolling when focusing an opened toggle receiver ([zoglo])
- [#10476] Fix the backup restore command ignoring the name in non-interactive mode ([zoglo])

## [5.7.15] (2026-10-09)

**Fixed issues:**

- [#10430] Fix the backend search permission checks ([lukasbableck])
- [#10432] Fix the array check in the `DefaultLabelListener` ([aschempp])

## [5.7.14] (2026-10-09)

**Fixed issues:**

- [#10403] Fix the database reference name for the `RenameFrontendModuleVariantOperation` ([zoglo])
- [#10365] Introduce a template for the root page dependent modules fragment ([fritzmg])
- [#10378] Fix the row wizard select and checkbox states on copy ([zoglo])
- [#10399] Remove the forward compatibility layer for `symfony/security-core` ([leofeyer])
- [#10388] Add a comment regarding forward compatibility to the permission checking VFS ([leofeyer])
- [#10374] Use the `UserInterface` to check search document permissions instead of the firewall token ([aschempp])
- [#10380] Fix clipboard `PASTE_AFTER` when moving element groups into themselves ([zoglo])
- [#10359] Fix the filesystem permission checks ([aschempp])
- [#10351] Simplify the markup for passkey management ([fritzmg])
- [#10349] Add a block for the passkey login button ([fritzmg])
- [#10354] Add the missing backend search hit methods ([Toflar])
- [#10341] Fix default labels with null references ([ausi])
- [#10321] Check permissions on the paste buttons ([aschempp])
- [#10331] Fix the `ContaoCacheWarmerTest` on Windows ([fritzmg])
- [#10322] Fix passkeys not working due to missing `rp` ([lukasbableck])
- [#10307] Fix a Twig inspector cache race condition ([m-vo])
- [#10291] Fix minor issues with `WebauthnCredentials` ([fritzmg])
- [#10276] Fix invalid `ALTER TABLE ... ENGINE = ` when target has no explicit engine option ([rfay])
- [#10266] Move more Stimulus event handling into `data-action` attributes ([leofeyer])
- [#10267] Fix the Template Studio theme context selection ([zoglo])
- [#10258] Dump inline file references in `CombinedFileDumper` ([aschempp])
- [#10249] Fix several Stimulus issues ([leofeyer])
- [#10254] Fix resolving the dynamic ptable when loading the DCA ([zoglo])
- [#10253] Do not hide the app title between 600px and 767px ([leofeyer])
- [#10250] Deprecate `Backend.enableImageSizeWidgets()` retroactively ([fritzmg])
- [#10246] Do not use MooTools in the modal-selector-controller ([zoglo])
- [#9797] Allow `overrideAll` updates for page and file trees ([aschempp])
- [#10235] Dump origin file references in the `CombinedFileDumper` ([Toflar])
- [#10233] Ensure string UUIDs recursively ([fritzmg])
- [#10217] Correct the backend job polling time window ([Toflar])
- [#10229] Always decode entities in the `ContentRecordLabelListener` ([leofeyer])
- [#10218] Stop backend job polling after controller disconnect ([Toflar])
- [#10225] Correctly output `target` attributes in event templates ([fritzmg])
- [#10222] Fix wrong tag being used for link tags ([fritzmg])
- [#10219] Enable the reset button in the side panel on an active sort or limit ([zoglo])
- [#10220] Set `'required' => 'false'` on the legacy template type field callback ([zoglo])
- [#10207] Ensure that there is no whitespace before the `<DOCTYPE>` tag ([leofeyer])
- [#10214] Fix the invalid HTML `lang` attribute format in modern page layouts ([ausi])
- [#10146] Correctly resolve URLs of records with multiple parent tables in the same backend module ([zoglo])
- [#10186] Cast arguments for string functions ([aschempp])
- [#10187] Correctly load all filter panels ([aschempp])
- [#10195] Consider non-ASCII characters in virtual fields when creating backups ([zoglo])
- [#10168] Update the visibility of the backend passkey input field ([zoglo])
- [#10166] Fix the legacy template selection in `overrideAll` ([fritzmg])
- [#10190] Use the existing close and chevron icons in the form stylesheets ([leofeyer])
- [#10180] Do not check access twice when generating the backend navigation ([leofeyer])
- [#10120] Do not add user permissions for job fields ([aschempp])
- [#10174] Remove deprecated config values ([bytehead])
- [#10170] Restore the tooltip title before `AjaxRequest.toggleField()` runs ([zoglo])

## [5.7.13] (2026-08-31)

**Fixed issues:**

- [#10118] Introduce a config for the default range of pagination items ([fritzmg])
- [#10132] Fix the picker reload for row wizard fields and in edit multiple mode ([zoglo])
- [#10154] Reference CSS assets correctly in Twig templates ([fritzmg])
- [#10137] Fix a copy and paste error in `moo_tablesort.html.twig` ([fritzmg])
- [#10135] Fix a potential Twig error in the backend undo module ([qzminski])
- [#10131] Reset the intrinsic width of `tl_tip` in tables ([zoglo])
- [#10126] Remove the obsolete `contao.listener.insert_tags.*` listeners ([ausi])
- [#10125] Remove the obsolete `contao.repository.job` service ([ausi])

## [5.7.12] (2026-08-25)

**Security fixes:**

- [CVE-2026-107842]: Exposure of sensitive information through a stale search index
- [CVE-2026-107843]: Unrestricted activation email resending
- [CVE-2026-107848]: Cross-site request forgery in custom backend actions
- [CVE-2026-107844]: Path traversal in the images controller
- [CVE-2026-107845]: Cross-site scripting in the comments bundle
- [CVE-2026-107850]: Improper access control in the preview links module
- [CVE-2026-104884]: Cross-site scripting in the frontend search results
- [CVE-2026-104883]: Non-admin users can self-grant permissions that implicitly make them administrators
- [CVE-2026-104882]: Improper access control in the CSV import wizard
- [CVE-2026-104881]: Improper access control in the newsletter module
- [CVE-2026-107851]: Improper access control in the table access voter

## [5.7.11] (2026-08-06)

**Fixed issues:**

- [#10097] Replace the `doctrine/orm` conflict with `symfony/doctrine-bridge` ([ausi])
- [#10095] Fix the copy and delete permissions in the row wizard Stimulus controller ([zoglo])

## [5.7.10] (2026-08-06)

**Fixed issues:**

- [#9949] Replace insert tags in select and submit fields ([aschempp])
- [#10083] Ensure a minimum stroke width for SVG icons ([leofeyer])
- [#10077] Fix the element width in the undo preview ([zoglo])
- [#10072] Generalize the CSS for image dimensions ([zoglo])
- [#10074] Include `#tl_search` in the element count of the filter button ([zoglo])
- [#10073] Do not render an empty row in the row wizard if all values are `null` ([zoglo])
- [#10043] Fix the picker CSS ([zoglo])
- [#10070] Allow to create and rename legacy templates ([ausi])
- [#10068] Allow Loupe v1 ([Toflar])
- [#10050] Resolve insert tags in the ARIA labels of the navigation ([zoglo])
- [#10051] Use `element.id` as a fallback to disconnect the TinyMCE instance ([zoglo])
- [#10054] Fix the profile button styles for the `hover` and `active` state ([zoglo])
- [#10053] Use the dedicated WebAuthn Stimulus controllers ([zoglo])
- [#9116] Stop using `$request->get()` ([leofeyer])
- [#10047] Add the new element CSS classes in addition to the old ones ([leofeyer])
- [#9912] Check for copy and delete actions in the row wizard ([aschempp])
- [#10045] Backport 'Improve the UX of the tooltip controller' ([zoglo])
- [#10014] Do not reset the checkbox values when adding new rows in the row wizard ([zoglo])
- [#10012] Cache the theme slug in the filesystem loader per template group ([leofeyer])
- [#10003] Fix a foreign key issue in the `ValueFormatter` ([michb])

## [5.7.9] (2026-07-13)

**Security fixes:**

- [CVE-2026-57232]: Server-side request forgery via unvalidated RSS feed URLs

**Fixed issues:**

- [#10008] Apply cache tags for all iterable collections ([aschempp])
- [#9993] Do not sanitize content in the newsletter reader ([ausi])
- [#9985] Fix the Stimulus color picker preview and Turbo reconnect ([zoglo])
- [#9972] Do not add attributes twice in `Image::getHtml()` ([leofeyer])
- [#9975] Fix undefined array access when `getimagesize()` fails for invalid image uploads ([qzminski])
- [#9959] Fix output encoding migration for MariaDB ([ausi])
- [#9922] Safely replace insert tags in widget values ([aschempp])
- [#9527] Preparatory migration for output encoding ([ausi])

## [5.7.8] (2026-07-01)

**Fixed issues:**

- [#9937] Fix destroying an undefined `linkContainer` in the `jump-targets-controller` ([zoglo])
- [#9935] Fix incorrect pagination range in `ModuleSearch` ([fritzmg])
- [#9902] Make the VFS configuration helper compatible with Flysystem 3.7 ([m-vo])
- [#9928] Fix lazy-loaded list operations for tables without primary operations ([Toflar])
- [#9914] Fix root redirect not working for forward pages ([Toflar])

## [5.7.7] (2026-06-15)

**Security fixes:**

- [CVE-2026-55824]: Contao crawler leaks auth credentials to external hosts
- [CVE-2026-55825]: Possible path traversal in job download URIs

**Fixed issues:**

- [#9906] Only allow user templates to be modified in the Template Studio ([aschempp])
- [#9882] Prevent PHP object injection in `Document::__unserialize()` ([XananasX7])
- [#9890] Fix more ghost target functionality in the row wizard ([zoglo])
- [#9908] Fix job attachments not updating ([fritzmg])
- [#9898] Use `foreach` instead of `array_map` to preserve cross-table DCA field references ([qzminski])
- [#9864] Pass the correct DC when calling the parent table callback ([aschempp])

## [5.7.6] (2026-06-03)

**Fixed issues:**

- [#9843] Fix the initial state visibility and the missing reset support of the row wizard ([zoglo])
- [#9887] Do not open the context menu when text has been selected ([zoglo])
- [#9885] Ensure that there is only one `--time-limit` option ([leofeyer])
- [#9883] Fix the operations menu controller performance ([zoglo])
- [#9874] Show the translated slot names instead of `{% slot … %}` ([leofeyer])
- [#9873] Always use modern controllers ([aschempp])
- [#9872] Revert `pointerDown` preload for lazy operations ([zoglo])
- [#9855] Lazy-load secondary operations ([Toflar])
- [#9865] Do not load labels in `System::getReferer()` ([Toflar])
- [#9857] Queue the tooltips migration ([Toflar])
- [#9863] Also check for scalar values when formatting options ([aschempp])
- [#9859] Use ETag-based conditional polling for backend jobs ([Toflar])
- [#9854] Fix an error if a hidden form field is created without a value ([qzminski])
- [#9846] Improve the breadcrumb menu implementation ([leofeyer])
- [#9851] Ignore separators when checking whether to show the operations menu button or not ([qzminski])
- [#9860] Pass a `DataContainer` object instead of `null` in the `FallbackRecordLabelListener` ([leofeyer])
- [#9815] Support content elements in the root-page-dependent frontend module ([aschempp])
- [#9858] Negate the condition for auto-closing messages ([bytehead])
- [#9852] Add a class service alias for `VirtualFieldsHandler` ([aschempp])
- [#9836] Handle empty user when indexing protected pages ([aschempp])
- [#9840] Set the `picker` class in the listing attributes ([leofeyer])
- [#9834] Do not render the trail headline if there is a breadcrumb ([leofeyer])
- [#9837] Fix the facet alignment ([aschempp])
- [#9835] Add the `SORT_INITIAL_LETTER_BOTH` flags to the value formatter ([pressi])

## [5.7.5] (2026-05-12)

**Fixed issues:**

- [#9833] Use `grid-auto-flow` for the main headline ([leofeyer])
- [#9822] Make the dashboard version history mobile friendly ([fritzmg])
- [#9430] Patch `@hotwired/turbo` to cancel pending prefetch requests ([zoglo])
- [#9805] Fix the operation menu positioning and quirks ([zoglo])
- [#9792] Save some calls on `HtmlAttributes` ([Toflar])
- [#9780] Adjust the insufficient color contrasts in the back end ([zoglo])
- [#9828] Use the named import for the `WebauthnController` ([zoglo])
- [#9803] Fix the scroll offset controller behavior ([zoglo])
- [#9814] Support searching and filtering virtual fields in `DC_Table` ([Toflar])
- [#9825] Register the `textarea-autogrow` Stimulus controller on the meta caption field ([zoglo])
- [#9821] Remove the search for cache settings and add a filter for enabling instead ([fritzmg])
- [#9796] Fix the SERP preview styling ([leofeyer])
- [#9397] Improve the searchable content settings on DCAs ([Toflar])
- [#9820] Remove the deprecated `terminate_on_cache_hit` option ([fritzmg])
- [#9810] Support `dcaPicker` in the row wizard ([aschempp])
- [#9813] Fix the cancel URL in 2FA elements ([aschempp])
- [#9818] Fix the job owner display in the backend ([qzminski])
- [#9816] Add an autowiring alias for the record labeler ([aschempp])
- [#9798] Fix incorrect spacing for `#main_headline` on <768px viewport width ([lukasbableck])
- [#9791] Do not extend from the deprecated WebAuthn credential repository class ([fritzmg])
- [#9786] Replace breadcrumb insert tags for JSON-LD in the module and for HTML in the template ([lukasbableck])
- [#9784] Don't use `$this->framework` in `DC_Table` ([leofeyer])
- [#9785] Resolve insert tags in the redirect page URL in the breadcrumb module ([lukasbableck])
- [#9776] Support accessing and manipulating virtual fields in user objects ([fritzmg])
- [#9782] Fix the button styling in the Template Studio header ([lukasbableck])

## [5.7.4] (2026-04-24)

**Fixed issues:**

- [#9775] Restore the globals backup only if defined ([fritzmg])
- [#9773] Preload the models in the file manager to reduce the number of DB queries ([Toflar])
- [#9771] Also use the tree view limit in `DC_Folder` ([Toflar])
- [#9760] Check for `currentPid` in self referencing `table=ptable` DCAs ([ausi])
- [#9770] Use the `maxResultsPerPage` setting for the tree record limit ([Toflar])
- [#9768] Close the accessible navigation on same page anchor links ([zoglo])
- [#9692] Do not add request attributes to forward URLs ([lukasbableck])
- [#9765] Set the asset version strategy dynamically in the manager bundle ([fritzmg])
- [#9511] Add the missing permission check for theme content elements ([lukasbableck])
- [#9762] Prevent assets added during framework initialization from being cleared ([fritzmg])
- [#9604] Improve the `title_tag_callback` listeners ([fritzmg])
- [#9759] Remove the leftover `RenderPageEvent` class ([fritzmg])
- [#9721] Allow to delete jobs in the backend module ([qzminski])
- [#9754] Cache the Contao context in the `ContaoStrategy` class ([Toflar])
- [#9729] Show infinitely repeating events only once if the list is open-ended ([ausi])
- [#9758] Optimize the `operations-menu-controller.js` and `tooltips-controller.js` ([Toflar])
- [#9744] Improve the `HtmlAttributes` performance ([Toflar])
- [#9753] Add an escaped value cache in the `HtmlAttributes` class ([Toflar])
- [#9752] Optimize the `operations.html.twig` template ([Toflar])
- [#9747] Check for a successful response in `LegacyRouteParametersListener` ([fritzmg])
- [#9740] Introduce a hard limit for tree views ([Toflar])
- [#9734] Fix invalid HTML in the backend ([zoglo])
- [#9726] Increase the contrast of the `nav-group` color in light mode ([zoglo])
- [#9689] Extend the Stimulus controller for TinyMCE ([aschempp])
- [#9503] Do not hardcode the ID field for foreign keys ([aschempp])
- [#9707] Wrap the logo of the error layout template in a Twig block ([de-es])
- [#9709] Correctly initialize `DataContainer::$strField` ([aschempp])
- [#9714] Fix the `ArticleColumnListener` outside of edit views ([fritzmg])
- [#9715] Fix the missing autowiring alias for the jobs framework ([Toflar])
- [#9718] Fix the UI of the jobs backend module ([qzminski])
- [#9722] Add an `is_scalar` check in the `ValueFormatter` ([fritzmg])
- [#9723] Fix the view URL for pages in the `DcaUrlAnalyzer` ([fritzmg])
- [#9383] Introduce a `MtimeVersionStrategy` for the app ([fritzmg])
- [#9708] Correctly format recursive arrays in the value formatter ([aschempp])
- [#9702] Correctly redirect after deleting multiple elements ([ausi])
- [#9705] Change the calendar feed content type in debug mode and add the charset ([fritzmg])
- [#9697] Remove files of multiple uploads properly ([fritzmg])
- [#9693] Trim the grid view label to remove empty whitespace ([aschempp])
- [#9682] Fix the back button for child records in all data container modes ([ausi])
- [#9678] Handle fields with a foreign key and an array value in the value formatter ([aschempp])
- [#9676] Correctly show the tooltip of the "publish" icon in the module wizard ([leofeyer])
- [#9674] Add list attributes to the pagination template ([fritzmg])
- [#9673] Return `null` if a foreign key record does not exist ([leofeyer])
- [#9675] Add `insert_tag_raw` to the `mootools` variable ([leofeyer])
- [#9649] Pass the pagination instance to legacy templates ([fritzmg])
- [#9671] Do not add the `onclick` attribute if there is no href ([fritzmg])

## [5.7.3] (2026-03-19)

**Fixed issues:**

- [#9666] Add link tags to the default layout templates ([fritzmg])
- [#9663] Fix the inconsistent active pagination element ([fritzmg])
- [#9661] Fix nullable `html` variable being passed to the filter ([fritzmg])
- [#9562] Return 404 for unused path parameters in modern layouts ([fritzmg])
- [#9657] Add text overflow handling to the `tl_tip` class ([Tastaturberuf])
- [#9609] Replace insert tags in form labels ([fritzmg])
- [#9658] Ignore focus events when toggling ([fritzmg])
- [#9652] Replace insert tags in article teasers ([fritzmg])
- [#9637] Ensure that the minimum page count is `1` in the new pagination ([leofeyer])
- [#9642] Fix a Twig issue in the `form_html.html.twig` template ([zoglo])
- [#9641] Remove an obsolete `action` attribute ([bytehead])
- [#9623] Do not auto map if there is no `inputType` ([fritzmg])
- [#9615] Quote column identifiers in the `TableDataContainerProvider` ([alike03])
- [#9632] Use `currentTarget` to set the active state of the search facets ([zoglo])
- [#9627] Use a delegate template when rendering components ([m-vo])
- [#9624] Adjust the pagination component to support attributes extension ([bauer00])
- [#9439] Make the auto refresh of the template hierarchy configurable ([fritzmg])
- [#9621] Flatten array values in the `ValueFormatter` ([aschempp])
- [#9622] Escape backslashes in strings in Twig templates ([leofeyer])

## [5.7.2] (2026-03-04)

**Fixed issues:**

- [#9581] Implement the error pages as proper page controllers ([fritzmg])
- [#9580] Add the missing `Backend` JS deprecations ([zoglo])
- [#9619] Fix the `CsvImportController` service definition ([fritzmg])
- [#9590] Only use the VFS in `DC_Folder` when writing into "files" ([m-vo])
- [#9612] Fix the field order in the default palette of `make:contao:content-element` ([fritzmg])
- [#9606] Add `|default` to the `form_explanation` text variable ([lukasbableck])
- [#9598] Fix the version of the `customSchemaOptions` deprecation ([fritzmg])
- [#9594] Fix copying or moving multiple files ([qzminski])
- [#9593] Fix timestamp fields in breadcrumb do not get formatted as expected ([fiedsch])
- [#9585] Fix the current page appearing twice in the breadcrumb ([qzminski])
- [#9583] Add the missing `insert_tag_raw` in the form templates ([MarkejN])
- [#9579] Use `MockClock` for time sensitive tests ([bytehead])
- [#9575] Use the Symfony clock in the content composition listener ([bytehead])
- [#9569] Fix the Template Studio filter ([leofeyer])
- [#9555] Add an option to filter user modified templates in the Template Studio ([lukasbableck])
- [#9559] Fix the animation of the SVG arrow in the Template Studio ([lukasbableck])
- [#9561] Replace literal insert tags in insert tag parser ([ausi])

## [5.7.1] (2026-02-25)

**Fixed issues:**

- [#9552] Backport the `LegacyTemplateFunctionsRuntime` changes ([m-vo])
- [#9538] Add support for `TL_JAVASCRIPT` in modern page layouts ([fritzmg])
- [#9550] Fix editing legacy templates in theme contexts in the Template Studio ([m-vo])
- [#9553] Add the remaining deprecations in the `calendar-bundle` ([fritzmg])
- [#9487] Add RSS feeds to modern layouts ([fritzmg])
- [#9532] Set the correct enctype for the Template Studio editor form ([lukasbableck])
- [#9529] Fix overscroll and overflow of the Twig editor ([lukasbableck])
- [#9531] Only render the breadcrumb trail for instances of `DC_Table` ([zoglo])
- [#9471] Fix various small things in the Template Studio ([m-vo])
- [#9526] Cast timestamps to int in the `ValueFormatter` ([lukasbableck])
- [#9520] Change the remaining `clip` properties ([zoglo])
- [#9518] Fix the horizontal overflow in the back end ([zoglo])
- [#9465] Generate the breadcrumb from the page trail ([aschempp])
- [#9516] Fix an error when the form field placeholder is not defined ([lukasbableck])
- [#9517] Replace insert tags for password field placeholders ([lukasbableck])
- [#9513] Add tests for the logout controller ([aschempp])
- [#9512] Re-add `overflow: hidden` for `tl_left` in listings ([zoglo])
- [#9510] Use `overflow: visible` for the accessible navigation dropdown wrapper ([zoglo])
- [#9495] Replace insert tags in placeholders and help texts ([fritzmg])
- [#9504] Only render the pagination in `ModuleListing` if defined ([fritzmg])
- [#9500] Use the page finder to check page access ([aschempp])
- [#9496] Activate Turbo for the Template Studio if it is disabled on the outer element ([bytehead])
- [#9477] Remove the unused `_store_referrer` attribute ([fritzmg])
- [#9499] Fix the remaining page controllers ([aschempp])
- [#9490] Add an abstract page controller for content composition ([aschempp])
- [#9507] Fix an invalid query if `root` incorrectly contains non-numerical IDs ([lukasbableck])
- [#9460] Use the value formatter everywhere ([aschempp])
- [#9463] Fix the permission checks on preview links ([aschempp])
- [#9476] Replace insert tags for form field values ([fritzmg])
- [#9473] Change `<span>` to `<kbd>` for the search shortcut ([xchs])
- [#9468] Write the `DC_Folder` sources using the virtual filesystem ([m-vo])
- [#9466] Enforce the naming convention for `HtmlAttributes` variables in Twig templates ([m-vo])
- [#9464] Include the DC object when generating the row wizard fields ([aschempp])
- [#9462] Fix the border radius of fragments without preview ([leofeyer])
- [#9455] Make the preheader optional in the `mail_responsive` template ([fritzmg])
- [#9456] Make hyperlink embeds optional ([fritzmg])
- [#9452] Replace insert tags within custom head tags ([zoglo])
- [#9445] Reverse the supervisor provider array ([fritzmg])
- [#9446] Limit the width of the filter panel fields ([zoglo])
- [#9447] Update the TinyMCE skin to oxide ([Toflar])
- [#9441] Remove obsolete `>` in the `be_login_two_factor` template ([zoglo])
- [#9442] Fix the file upload operation ([aschempp])
- [#9440] Remove empty chains when filtering the hierarchy in the `ContaoFilesystemLoader` ([m-vo])

## [5.7.0] (2026-02-18)

**Fixed issues:**

- [#9437] Remove the `Theme::setupTextareaResizing()` call on domready ([zoglo])
- [#9433] Adjust the back end width styles ([zoglo])
- [#9429] Limit the header bar to the same width as the container ([bytehead])
- [#9426] Expand the `#main` width in popup modals ([zoglo])

## [5.7.0-RC4] (2026-02-17)

**New features:**

- [#9412] Implement a basic template search for the Template Studio ([m-vo])

**Fixed issues:**

- [#9428] Allow HTML messages in the security view ([zoglo])
- [#9408] Optimize the access time of `ContaoFilesystemLoader#getInheritanceChains()` ([m-vo])
- [#9405] Fix the remaining operation button callbacks ([aschempp])
- [#9362] Fix various permission checks ([aschempp])
- [#9427] Disable Turbo prefetching in `dev` ([fritzmg])
- [#9413] Add the missing translation prefix in the Template Studio language files ([m-vo])
- [#9422] Add `@internal` to the `RegularPageController` ([m-vo])
- [#9410] Add the `featured--dark.svg` icon ([leofeyer])
- [#9409] Fix the element count controller (again) ([fritzmg])
- [#9406] Always use the deferred renderer for the layout template ([m-vo])
- [#9391] Support using the asset component with VFS storages ([m-vo])
- [#9379] Fix unsetting the root permissions ([aschempp])

## [5.7.0-RC3] (2026-02-12)

**Fixed issues:**

- [#9389] Set the minimum line height to `18px` ([leofeyer])
- [#9399] Force identical UX for `panelLayout` ([Toflar])
- [#9388] Add the missing operation labels ([de-es])
- [#9367] Consider prefixed `for` attributes in the row wizard controller ([zoglo])
- [#9384] Use `DataContainer::PASTE_INTO` in the `DcaUrlAnalyzer` ([leofeyer])
- [#9393] Use callbacks instead of onload config for the element view ([aschempp])
- [#9373] Filter empty entries during validation for multi-file upload fields ([lukasbableck])
- [#9390] Use double-quoted strings for the Twig string interpolation ([zoglo])
- [#9259] Make the tree view template work with whitespaces ([m-vo])
- [#9377] Correctly toggle the group icons ([leofeyer])
- [#9376] Show a different message if no records match the filter settings ([leofeyer])
- [#9378] Correctly handle "paste into" in mode 4 in the `DcaUrlAnalyzer` ([ausi])
- [#9375] Decode entities in the content record label listener ([leofeyer])
- [#9374] Do not always add the `multiple` attribute to the upload field ([lukasbableck])
- [#9382] Normalize the layout template ([m-vo])
- [#9381] Set `globals $objPage` when building the layout template ([m-vo])
- [#9232] Improve the theme element list ([aschempp])
- [#9363] Add the missing `perPage` checks when adding the pagination ([fritzmg])
- [#9365] Fix the `ValueFormatter` return types ([aschempp])
- [#9340] Correctly hide empty facets in the back end search ([zoglo])
- [#9076] Generate the correct URL for root pages ([aschempp])
- [#9355] Check the page access in the `DcaUrlAnalyzer` ([ausi])
- [#9323] Replace the `AbstractLayoutPageController` with a content composition service ([m-vo])
- [#9361] Fix copying records with virtual fields ([fritzmg])
- [#9359] Disable CUD permissions for `tl_page` and `tl_article` ([aschempp])
- [#9343] Re-add the database fields for the login content element ([fritzmg])
- [#9353] Add the missing title field for the comments content element ([fritzmg])
- [#8737] Remove unnecessary conflict on `thecodingmachine/safe` ([zoglo])
- [#9357] Rename the "title" field to "internal title" ([leofeyer])
- [#9344] Replace insert tags in the body CSS class ([Toflar])
- [#9348] Allow READ access to the parent records of a page mount ([aschempp])
- [#9007] Prevent content overflow to the left of the drag handle ([aschempp])
- [#9334] Skip tree trail items without read permission in breadcrumbs ([ausi])
- [#9342] Do not toggle the checkbox when toggling a folder ([zoglo])
- [#9341] Cast the search image object to an array ([zoglo])
- [#9331] Fix the dragging element in the file tree ([fritzmg])
- [#9326] Close the file handlers after adding the log files as attachment ([leofeyer])
- [#9322] Handle null values for `cssClass` in the modern page layout ([zoglo])
- [#9324] Close the log handler after crawling ([fritzmg])
- [#9321] Do not pass the context when including Twig templates with specified data ([zoglo])

## [5.7.0-RC2] (2026-01-27)

**New features:**

- [#9243] Add the `check-all` controller to the CUD and CHMOD widget ([aschempp])
- [#9271] Cache the root parent calls for trail calculation ([Toflar])

**Fixed issues:**

- [#9317] Only add the border radius if the jump targets are not sticky ([leofeyer])
- [#9320] Check for the theme slug when rendering Twig surrogate templates ([zoglo])
- [#9318] Return early in the `ModuleCustomnav::generate()` method if there are no pages ([fritzmg])
- [#9258] Add the `toggle-sender` and `toggle-receiver` Stimulus controllers ([fritzmg])
- [#9319] Cast the column object in the legacy gallery to an array ([zoglo])
- [#9314] Fix the mobile menu layout for views without a Turbo frame ([zoglo])
- [#9312] Unify the gray shades of the light design ([leofeyer])
- [#9304] Only add the filter panel controller if there is a panel ([aschempp])
- [#9299] Fix a hierarchy styling issue in `DC_Folder` ([fritzmg])
- [#9091] Fix quoting database fields in the value formatter ([aschempp])
- [#9297] Allow to create and edit favorites ([aschempp])
- [#9295] Deep clone the textarea node in the Template Studio ([zoglo])
- [#9294] Increase the border radius of the content areas ([leofeyer])
- [#9284] Check for `FORM_SUBMIT` in `LoginController::getTargetPath()` ([fritzmg])
- [#9287] Use `NoLayoutSpecifiedException` in `AbstractLayoutPageController` ([fritzmg])
- [#9283] Add `|raw` to `recurring` in `event_full.html.twig` as it might contain HTML ([lukasbableck])
- [#9276] Fix a syntax error in the `be_tinyMCE.html.twig` language setting ([lukasbableck])
- [#9277] Fix the syntax in `news_short.html.twig` for the news archive ID CSS class ([lukasbableck])
- [#9274] Replace insert tags in headlines ([bytehead])
- [#9267] Prevent errors when teasers are null ([fritzmg])
- [#9266] Fix the legacy template editor ([aschempp])

## [5.7.0-RC1] (2026-01-20)

**New features:**

- [#9218] Cache the module access in the `TableAccessVoter` ([aschempp])
- [#8020] Add the `TwoFactorController` as content element ([bytehead])
- [#9268] Update the Node packages ([leofeyer])
- [#8816] Add the `ChangePasswordController` as content element ([bytehead])
- [#8801] Add the `CloseAccountController` as content element ([bytehead])
- [#9253] Refactor the `DC_Table` record listing templates ([m-vo])
- [#9147] Implement tree trail support for the back end breadcrumb navigation ([zoglo])
- [#9186] Add scroll buttons to the jump targets navigation ([zoglo])
- [#9192] Allow opening the back end search with keyboard shortcuts ([zoglo])
- [#9193] Improve the UX and UI for the filters ([zoglo])
- [#8865] Use ALTCHA's floating UI ([zoglo])
- [#9212] Add icons to the table picker ([de-es])
- [#9181] Show the current trail when opening the accessible navigation on mobile ([zoglo])
- [#9187] Show a warning in the SERP widget when using `noindex` ([zoglo])
- [#9184] Stop using prefixed properties for `appearance` ([zoglo])
- [#9171] Add templates for `DC_Table::generateTree()` ([diekatrin])
- [#9170] Add templates for `DC_Table::parentView()`  ([m-vo])
- [#9208] Introduce the `ForeignKeyParser` service ([Toflar])
- [#9217] Deprecate the `trbl` widget ([fritzmg])
- [#8838] Implement virtual field support with a JSON storage ([fritzmg])
- [#9215] Allow closing Template Studio tabs via middle click ([lukasbableck])
- [#9012] Add DCA permissions ([aschempp])
- [#9150] Dynamically update the job view ([m-vo])
- [#9195] Use a datalist for the crawl member ([aschempp])
- [#9173] Introduce a `$config['backendSearch']` DCA setting ([Toflar])
- [#9094] Drop support for `scheb/2fa-*` `^6.0` and allow `^8.0` ([bytehead])
- [#9130] Add templates for `DC_Table::treeView()` ([diekatrin])
- [#9086] Add templates for `DC_Table::listView()` ([diekatrin])
- [#9154] Autosubmit the filters in the back end ([Toflar])
- [#8808] Move the theme toggle into the profile dropdown and remove the user prefix ([zoglo])
- [#9151] Move the back end controllers into their respective directory ([m-vo])
- [#9135] Surrogate template interoperability in the Template Studio ([m-vo])
- [#9153] Improve the slot tag DX ([m-vo])
- [#9148] Fullscreen mode for the Template Studio ([m-vo])
- [#9021] Enable the "override all" mode if a `DC_Folder` is DB-assisted ([aschempp])
- [#9034] Improve the articles node operation ([aschempp])
- [#9134] Add a "block" operation to newsletter recipients ([de-es])
- [#8826] Migrate the legacy crawl logic to the new jobs framework ([Toflar])
- [#8778] Migrate the database when deleting variant templates in the Template Studio ([m-vo])
- [#8200] Improve how the `ide-twig.json` file is generated ([m-vo])
- [#8850] Move the filters to the right side ([zoglo])
- [#8802] Ace improvements for the Template Studio ([m-vo])
- [#8971] Add a "contao-main" Turbo frame and apply filters to it ([Toflar])
- [#9065] Add tree trails support to the `DcaUrlAnalyzer` ([ausi])
- [#9110] Add `contao/loupe-bridge` to the monorepo ([Toflar])
- [#9095] Style the jobs widget nicely ([Toflar])
- [#9099] Use the translator in `System::getFormattedNumber()` ([Toflar])
- [#9083] Integrate the message bus in the jobs framework for better DX ([Toflar])
- [#9103] Remove the schema configuration for messenger transports ([fritzmg])
- [#9026] Add templates for `DC_Table::searchMenu()`, `DC_Table::sortMenu()`, `DC_Table::limitMenu()` and `DC_Table::filterMenu()` ([diekatrin])
- [#9055] Add a CS linter/fixer for Twig ([m-vo])
- [#9016] Support downloading multiple job attachments ([Toflar])
- [#9030] Add a formatter for DCA values ([aschempp])
- [#9067] Add a cancel link to the password change dialog ([aschempp])
- [#9073] Add the request object(s) to the request stack in the constructor ([Toflar])
- [#9074] Upgrade the service linter to Symfony 7.4 ([Toflar])
- [#9071] Require Symfony `^7.4` ([Toflar])
- [#9046] Add a Twig equivalent for every template ([m-vo])
- [#8967] Add an option to limit the back end width in the user profile ([leofeyer])
- [#9018] Remove the `targetURLAfterRedirectFetch` hotfix ([zoglo])
- [#8890] Implement `multipleFiles` option in file upload form field ([lukasbableck])
- [#8357] Add an optional "path" argument to the `DebugDcaCommand` ([Tastaturberuf])
- [#8844] Add a diff button to the operations menu ([aschempp])
- [#9005] Add templates for `DC_Table::editAll()` and  `DC_Table::overrideAll()` ([m-vo])
- [#8834] Move the favorites button to the breadcrumb ([aschempp])
- [#8821] Introduce a simple, more modern pagination ([fritzmg])
- [#9013] Add progress for the back end search jobs ([Toflar])
- [#8781] Introduce the row wizard ([zoglo])
- [#9002] Apply the border radius to the preview images, too ([leofeyer])
- [#8849] Add a progress bar to the jobs framework ([Toflar])
- [#8981] Add templates for `DC_Table::edit()` ([m-vo])
- [#8804] Add facets to the back end search ([Toflar])
- [#8975] Add templates for `DC_Table::show()` and `DC_Table::showAll()` ([m-vo])
- [#7562] Add more default values to the autogenerated `.env` files ([fritzmg])
- [#8907] Deprecate the `child_record_callback` ([aschempp])
- [#8922] Add back end search data to the Contao data collector ([fritzmg])
- [#8955] Use a listener to filter member groups ([aschempp])
- [#8830] Add job status helpers ([Toflar])
- [#8606] Use private elements in Javascript ([aschempp])
- [#8818] Implement attachments for the jobs framework ([Toflar])
- [#8901] Add the `referrerpolicy` attribute to the `_video.html.twig` template ([bright-cloud-studio])
- [#8927] Add `|default` to `toolbar_attributes` to fix "Variable does not exist" error ([lukasbableck])
- [#8815] Upgrade to PHP 8.3 and PHPUnit 12.4 ([leofeyer])
- [#8658] Use the `password-visibility` Stimulus component in the `password` widgets ([zoglo])
- [#8646] Use the `textarea-autogrow` Stimulus component ([zoglo])
- [#8852] Add blocks to the toolbar templates ([fritzmg])
- [#8904] Make two `DC_Table` methods protected ([aschempp])
- [#8827] Remove the "save and back" button ([leofeyer])
- [#8584] Add file icons to the back end preview of the download elements ([fritzmg])
- [#8615] Rewrite the Stimulus `check-all-controller` ([zoglo])
- [#8831] Add links to the back end breadcrumb for views with a `key` parameter ([ausi])
- [#8860] Add `@stylistic/stylelint` and configuration to lint the CSS files ([zoglo])
- [#8840] Add Contao form type basics ([bytehead])
- [#8618] Introduce the Stimulus `toggle-state-controller` ([zoglo])
- [#8832] Remove the dark left column in light mode ([leofeyer])
- [#8836] Run the Webpack dev-server with HTTPS ([zoglo])
- [#8835] Bump the minimum Symfony version to 7.3 ([Toflar])
- [#8833] Bump `bacon-qr-code` to version 3 ([zoglo])
- [#8817] Switch to hierarchical back links in the back end ([ausi])
- [#8825] Add a helper method for the job progress based on amounts ([Toflar])
- [#8548] Move the drag handle in the file manager to the left side ([aschempp])
- [#8494] Re-add `webpack-dev-server` and configure hot module replacement ([zoglo])
- [#8799] Do not render empty labels in widgets ([zoglo])
- [#8785] Use the Imagine info provider for format detection ([ausi])
- [#8786] Add the new basic entities `[lsqb]` and `[rsqb]` ([ausi])
- [#8630] Implement searching by UUID in the file manager ([Toflar])
- [#8608] Add support for YouTube's `mute=1` parameter ([fritzmg])

**Fixed issues:**

- [#9269] Fix the title for the `close_account` element ([fritzmg])
- [#9262] Bump the `hotwired/turbo` version ([m-vo])
- [#9257] Apply the missing changes to the new Twig templates ([ausi])
- [#9256] Also test for `iPhone` and `iPad` in the deep link controller ([leofeyer])
- [#9247] Ignore DCAs whose tables are defined via a Doctrine entity ([lukasbableck])
- [#9252] Fix the missing virtual fields handler service argument ([Toflar])
- [#9248] Ignore `#tl_limit` for the filter count ([fritzmg])
- [#9251] Fix the submit button order in the data container panel ([m-vo])
- [#9236] Fix rendering empty DC views ([aschempp])
- [#9105] Fix the missing template fields for forms ([aschempp])
- [#9241] Fix the `enable` action for the row wizard ([zoglo])
- [#9197] Add `filePicker` and `pageTree` support to the row wizard ([zoglo])
- [#9233] Fix the row variable in parent mode ([aschempp])
- [#9230] Fix the popup for wildcard links ([aschempp])
- [#9223] Use the drag handle label from the current table ([de-es])
- [#9224] Rename the abstract form type to fit the Symfony naming schema ([bytehead])
- [#9227] Use virtual fields for the new `tl_content` fields ([fritzmg])
- [#9222] Remove autoconfigured tags ([aschempp])
- [#9221] Remove leftover permissions ([aschempp])
- [#9219] Add the request token to URLs with parent node parameter ([ausi])
- [#9096] Allow HTML in checkbox and radio labels ([aschempp])
- [#9210] Allow HTML in search headers ([aschempp])
- [#9160] Improve the button accessibility and the filter panel ([aschempp])
- [#9196] Fix the `be_two_factor.html.twig` template ([fritzmg])
- [#9185] Do not add a border radius to the pagination menu inside a form ([leofeyer])
- [#9178] Fix the breadcrumb in the tree view ([zoglo])
- [#9169] Disallow undo preview interaction ([fritzmg])
- [#9167] Update the color switch label on click ([zoglo])
- [#9164] Reintroduce the "check all" controller to the "edit multiple" view ([zoglo])
- [#9145] Also use a fieldset for filters in `DC_Folder` ([zoglo])
- [#9136] Do not style the pagination in the back end preview ([fritzmg])
- [#9156] Always render favorites from the templates ([m-vo])
- [#9157] Do not apply `width: 1%` in the row wizard if there is no drag handle ([zoglo])
- [#9117] Use POST requests for the back end pagination ([aschempp])
- [#9146] Check if the Stimulus targets exist before applying changes ([zoglo])
- [#9152] Rebuild the template hierarchy in the layout template migration ([m-vo])
- [#9139] Merge an existing `Vary` header ([fritzmg])
- [#9138] Remove surrogate template for previously removed original template ([m-vo])
- [#9137] Set the jump targets value in the edit mask ([zoglo])
- [#9118] Fix custom backend controllers ([aschempp])
- [#9131] Add a `Vary` header for back end responses ([fritzmg])
- [#9127] Restore the mobile menu behavior ([zoglo])
- [#9125] Fix some autofocus quirks ([zoglo])
- [#9124] Fix whitespace in listing layout caused by the operations menu ([zoglo])
- [#9115] Remove the `loupe-seal-adapter` from the manager bundle ([aschempp])
- [#9120] Fix using the deprecated `DependencyInjection` extension ([aschempp])
- [#9108] Show the loading box while saving the file and page tree ([aschempp])
- [#9109] Fix the missing favorites handle ([Toflar])
- [#9107] Make the optional services non-optional again ([leofeyer])
- [#9085] Improve the extension compatibility of `DC_Table` templates ([aschempp])
- [#9084] Use POST method for undo operation ([aschempp])
- [#9066] Remove the back button from Twig templates ([aschempp])
- [#9056] Add the missing `toggle-state-controller` to `be_main.html.twig` ([zoglo])
- [#9040] Set `nameValue` for widgets using the `row-wizard-controller` ([zoglo])
- [#9036] Fix the back end pagination ([fritzmg])
- [#9022] Fix the template migration ([aschempp])
- [#9006] Do not toggle disabled fields on row click ([zoglo])
- [#8999] Do not apply `overflow: clip` to `#main .content` ([leofeyer])
- [#8998] Do not check for the `noresize` class in the SERP preview controller ([zoglo])
- [#8980] Always generate `DC_Table::panel()` first ([m-vo])
- [#8962] Simplify the `contao_collector.html.twig` template ([leofeyer])
- [#8961] Fix HTML escaping for SQLite supported extensions ([stefansl])
- [#8910] Drop the experimental state for our Twig integration ([m-vo])
- [#8906] Fix the border radius of the legacy wrapper elements ([aschempp])
- [#8891] Load the form config ([bytehead])
- [#8896] Remove a superfluous `"` in the data-action attribute of the `be_main` template ([zoglo])

[Semantic Versioning]: https://semver.org/spec/v2.0.0.html
[5.7.20]: https://github.com/contao/contao/releases/tag/5.7.20
[5.7.19]: https://github.com/contao/contao/releases/tag/5.7.19
[5.7.18]: https://github.com/contao/contao/releases/tag/5.7.18
[5.7.17]: https://github.com/contao/contao/releases/tag/5.7.17
[5.7.16]: https://github.com/contao/contao/releases/tag/5.7.16
[5.7.15]: https://github.com/contao/contao/releases/tag/5.7.15
[5.7.14]: https://github.com/contao/contao/releases/tag/5.7.14
[5.7.13]: https://github.com/contao/contao/releases/tag/5.7.13
[5.7.12]: https://github.com/contao/contao/releases/tag/5.7.12
[5.7.11]: https://github.com/contao/contao/releases/tag/5.7.11
[5.7.10]: https://github.com/contao/contao/releases/tag/5.7.10
[5.7.9]: https://github.com/contao/contao/releases/tag/5.7.9
[5.7.8]: https://github.com/contao/contao/releases/tag/5.7.8
[5.7.7]: https://github.com/contao/contao/releases/tag/5.7.7
[5.7.6]: https://github.com/contao/contao/releases/tag/5.7.6
[5.7.5]: https://github.com/contao/contao/releases/tag/5.7.5
[5.7.4]: https://github.com/contao/contao/releases/tag/5.7.4
[5.7.3]: https://github.com/contao/contao/releases/tag/5.7.3
[5.7.2]: https://github.com/contao/contao/releases/tag/5.7.2
[5.7.1]: https://github.com/contao/contao/releases/tag/5.7.1
[5.7.0]: https://github.com/contao/contao/releases/tag/5.7.0
[5.7.0-RC4]: https://github.com/contao/contao/releases/tag/5.7.0-RC4
[5.7.0-RC3]: https://github.com/contao/contao/releases/tag/5.7.0-RC3
[5.7.0-RC2]: https://github.com/contao/contao/releases/tag/5.7.0-RC2
[5.7.0-RC1]: https://github.com/contao/contao/releases/tag/5.7.0-RC1
[GHSA-v3pq-98cc-pwcr]: https://github.com/contao/contao/security/advisories/GHSA-v3pq-98cc-pwcr
[GHSA-98hm-58c9-9jx6]: https://github.com/contao/contao/security/advisories/GHSA-98hm-58c9-9jx6
[GHSA-488c-h59c-mrf9]: https://github.com/contao/contao/security/advisories/GHSA-488c-h59c-mrf9
[GHSA-4jw6-456m-3gw3]: https://github.com/contao/contao/security/advisories/GHSA-4jw6-456m-3gw3
[GHSA-wrj2-r6hc-wp9j]: https://github.com/contao/contao/security/advisories/GHSA-wrj2-r6hc-wp9j
[GHSA-qh4m-xxcv-qmc4]: https://github.com/contao/contao/security/advisories/GHSA-qh4m-xxcv-qmc4
[GHSA-g7g5-3m7j-hqh3]: https://github.com/contao/contao/security/advisories/GHSA-g7g5-3m7j-hqh3
[GHSA-qrwc-52hv-rq7c]: https://github.com/contao/contao/security/advisories/GHSA-qrwc-52hv-rq7c
[GHSA-wm32-jj66-325j]: https://github.com/contao/contao/security/advisories/GHSA-wm32-jj66-325j
[GHSA-rq8m-jwpr-x4mr]: https://github.com/contao/contao/security/advisories/GHSA-rq8m-jwpr-x4mr
[GHSA-4q9r-hfqg-jm43]: https://github.com/contao/contao/security/advisories/GHSA-4q9r-hfqg-jm43
[GHSA-fjx8-48jf-r2vp]: https://github.com/contao/contao/security/advisories/GHSA-fjx8-48jf-r2vp
[GHSA-mrxc-hhfq-r2qm]: https://github.com/contao/contao/security/advisories/GHSA-mrxc-hhfq-r2qm
[GHSA-fj86-px8h-j53h]: https://github.com/contao/contao/security/advisories/GHSA-fj86-px8h-j53h
[GHSA-h847-8r25-q6xj]: https://github.com/contao/contao/security/advisories/GHSA-h847-8r25-q6xj
[GHSA-xh3r-77ch-frm3]: https://github.com/contao/contao/security/advisories/GHSA-xh3r-77ch-frm3
[GHSA-wvj5-rchg-986m]: https://github.com/contao/contao/security/advisories/GHSA-wvj5-rchg-986m
[GHSA-6m74-9w88-r3fh]: https://github.com/contao/contao/security/advisories/GHSA-6m74-9w88-r3fh
[GHSA-5mg3-mv6j-57wc]: https://github.com/contao/contao/security/advisories/GHSA-5mg3-mv6j-57wc
[GHSA-pc2r-hvrc-f4v6]: https://github.com/contao/contao/security/advisories/GHSA-pc2r-hvrc-f4v6
[GHSA-rgq4-cg48-xjxj]: https://github.com/contao/contao/security/advisories/GHSA-rgq4-cg48-xjxj
[GHSA-5mw8-wv8h-h6hx]: https://github.com/contao/contao/security/advisories/GHSA-5mw8-wv8h-h6hx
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
[CVE-2026-107850]: https://github.com/contao/contao/security/advisories/GHSA-q6wp-fr43-gm9v
[CVE-2026-104884]: https://github.com/contao/contao/security/advisories/GHSA-h57j-5f5m-789v
[CVE-2026-104883]: https://github.com/contao/contao/security/advisories/GHSA-r9qp-pqx5-8369
[CVE-2026-104882]: https://github.com/contao/contao/security/advisories/GHSA-23w9-4pg3-xwm3
[CVE-2026-104881]: https://github.com/contao/contao/security/advisories/GHSA-3r9g-pfhv-3228
[CVE-2026-107851]: https://github.com/contao/contao/security/advisories/GHSA-5974-gfqc-wrcm
[CVE-2026-57232]: https://github.com/contao/contao/security/advisories/GHSA-87mg-5grr-rhwh
[CVE-2026-55824]: https://github.com/contao/contao/security/advisories/GHSA-3mr9-p497-58f6
[CVE-2026-55825]: https://github.com/contao/contao/security/advisories/GHSA-grm4-wm43-9jh5
[alike03]: https://github.com/alike03
[aschempp]: https://github.com/aschempp
[ausi]: https://github.com/ausi
[bauer00]: https://github.com/bauer00
[bright-cloud-studio]: https://github.com/bright-cloud-studio
[bytehead]: https://github.com/bytehead
[de-es]: https://github.com/de-es
[diekatrin]: https://github.com/diekatrin
[fiedsch]: https://github.com/fiedsch
[fritzmg]: https://github.com/fritzmg
[isihussain]: https://github.com/isihussain
[leofeyer]: https://github.com/leofeyer
[lukasbableck]: https://github.com/lukasbableck
[m-vo]: https://github.com/m-vo
[MarkejN]: https://github.com/MarkejN
[michb]: https://github.com/michb
[MikeFTV]: https://github.com/MikeFTV
[patrickjDE]: https://github.com/patrickjDE
[pressi]: https://github.com/pressi
[qzminski]: https://github.com/qzminski
[ReneLuecking]: https://github.com/ReneLuecking
[rfay]: https://github.com/rfay
[stefansl]: https://github.com/stefansl
[Tastaturberuf]: https://github.com/Tastaturberuf
[Toflar]: https://github.com/Toflar
[tonsinn]: https://github.com/tonsinn
[XananasX7]: https://github.com/XananasX7
[xchs]: https://github.com/xchs
[zoglo]: https://github.com/zoglo
[#7562]: https://github.com/contao/contao/pull/7562
[#8020]: https://github.com/contao/contao/pull/8020
[#8200]: https://github.com/contao/contao/pull/8200
[#8357]: https://github.com/contao/contao/pull/8357
[#8494]: https://github.com/contao/contao/pull/8494
[#8548]: https://github.com/contao/contao/pull/8548
[#8584]: https://github.com/contao/contao/pull/8584
[#8606]: https://github.com/contao/contao/pull/8606
[#8608]: https://github.com/contao/contao/pull/8608
[#8615]: https://github.com/contao/contao/pull/8615
[#8618]: https://github.com/contao/contao/pull/8618
[#8630]: https://github.com/contao/contao/pull/8630
[#8646]: https://github.com/contao/contao/pull/8646
[#8658]: https://github.com/contao/contao/pull/8658
[#8737]: https://github.com/contao/contao/pull/8737
[#8778]: https://github.com/contao/contao/pull/8778
[#8781]: https://github.com/contao/contao/pull/8781
[#8785]: https://github.com/contao/contao/pull/8785
[#8786]: https://github.com/contao/contao/pull/8786
[#8799]: https://github.com/contao/contao/pull/8799
[#8801]: https://github.com/contao/contao/pull/8801
[#8802]: https://github.com/contao/contao/pull/8802
[#8804]: https://github.com/contao/contao/pull/8804
[#8808]: https://github.com/contao/contao/pull/8808
[#8815]: https://github.com/contao/contao/pull/8815
[#8816]: https://github.com/contao/contao/pull/8816
[#8817]: https://github.com/contao/contao/pull/8817
[#8818]: https://github.com/contao/contao/pull/8818
[#8821]: https://github.com/contao/contao/pull/8821
[#8825]: https://github.com/contao/contao/pull/8825
[#8826]: https://github.com/contao/contao/pull/8826
[#8827]: https://github.com/contao/contao/pull/8827
[#8830]: https://github.com/contao/contao/pull/8830
[#8831]: https://github.com/contao/contao/pull/8831
[#8832]: https://github.com/contao/contao/pull/8832
[#8833]: https://github.com/contao/contao/pull/8833
[#8834]: https://github.com/contao/contao/pull/8834
[#8835]: https://github.com/contao/contao/pull/8835
[#8836]: https://github.com/contao/contao/pull/8836
[#8838]: https://github.com/contao/contao/pull/8838
[#8840]: https://github.com/contao/contao/pull/8840
[#8844]: https://github.com/contao/contao/pull/8844
[#8849]: https://github.com/contao/contao/pull/8849
[#8850]: https://github.com/contao/contao/pull/8850
[#8852]: https://github.com/contao/contao/pull/8852
[#8860]: https://github.com/contao/contao/pull/8860
[#8865]: https://github.com/contao/contao/pull/8865
[#8890]: https://github.com/contao/contao/pull/8890
[#8891]: https://github.com/contao/contao/pull/8891
[#8896]: https://github.com/contao/contao/pull/8896
[#8901]: https://github.com/contao/contao/pull/8901
[#8904]: https://github.com/contao/contao/pull/8904
[#8906]: https://github.com/contao/contao/pull/8906
[#8907]: https://github.com/contao/contao/pull/8907
[#8910]: https://github.com/contao/contao/pull/8910
[#8922]: https://github.com/contao/contao/pull/8922
[#8927]: https://github.com/contao/contao/pull/8927
[#8955]: https://github.com/contao/contao/pull/8955
[#8961]: https://github.com/contao/contao/pull/8961
[#8962]: https://github.com/contao/contao/pull/8962
[#8967]: https://github.com/contao/contao/pull/8967
[#8971]: https://github.com/contao/contao/pull/8971
[#8975]: https://github.com/contao/contao/pull/8975
[#8980]: https://github.com/contao/contao/pull/8980
[#8981]: https://github.com/contao/contao/pull/8981
[#8998]: https://github.com/contao/contao/pull/8998
[#8999]: https://github.com/contao/contao/pull/8999
[#9002]: https://github.com/contao/contao/pull/9002
[#9005]: https://github.com/contao/contao/pull/9005
[#9006]: https://github.com/contao/contao/pull/9006
[#9007]: https://github.com/contao/contao/pull/9007
[#9012]: https://github.com/contao/contao/pull/9012
[#9013]: https://github.com/contao/contao/pull/9013
[#9016]: https://github.com/contao/contao/pull/9016
[#9018]: https://github.com/contao/contao/pull/9018
[#9021]: https://github.com/contao/contao/pull/9021
[#9022]: https://github.com/contao/contao/pull/9022
[#9026]: https://github.com/contao/contao/pull/9026
[#9030]: https://github.com/contao/contao/pull/9030
[#9034]: https://github.com/contao/contao/pull/9034
[#9036]: https://github.com/contao/contao/pull/9036
[#9040]: https://github.com/contao/contao/pull/9040
[#9046]: https://github.com/contao/contao/pull/9046
[#9055]: https://github.com/contao/contao/pull/9055
[#9056]: https://github.com/contao/contao/pull/9056
[#9065]: https://github.com/contao/contao/pull/9065
[#9066]: https://github.com/contao/contao/pull/9066
[#9067]: https://github.com/contao/contao/pull/9067
[#9071]: https://github.com/contao/contao/pull/9071
[#9073]: https://github.com/contao/contao/pull/9073
[#9074]: https://github.com/contao/contao/pull/9074
[#9076]: https://github.com/contao/contao/pull/9076
[#9083]: https://github.com/contao/contao/pull/9083
[#9084]: https://github.com/contao/contao/pull/9084
[#9085]: https://github.com/contao/contao/pull/9085
[#9086]: https://github.com/contao/contao/pull/9086
[#9091]: https://github.com/contao/contao/pull/9091
[#9094]: https://github.com/contao/contao/pull/9094
[#9095]: https://github.com/contao/contao/pull/9095
[#9096]: https://github.com/contao/contao/pull/9096
[#9099]: https://github.com/contao/contao/pull/9099
[#9103]: https://github.com/contao/contao/pull/9103
[#9105]: https://github.com/contao/contao/pull/9105
[#9107]: https://github.com/contao/contao/pull/9107
[#9108]: https://github.com/contao/contao/pull/9108
[#9109]: https://github.com/contao/contao/pull/9109
[#9110]: https://github.com/contao/contao/pull/9110
[#9115]: https://github.com/contao/contao/pull/9115
[#9116]: https://github.com/contao/contao/pull/9116
[#9117]: https://github.com/contao/contao/pull/9117
[#9118]: https://github.com/contao/contao/pull/9118
[#9120]: https://github.com/contao/contao/pull/9120
[#9124]: https://github.com/contao/contao/pull/9124
[#9125]: https://github.com/contao/contao/pull/9125
[#9127]: https://github.com/contao/contao/pull/9127
[#9130]: https://github.com/contao/contao/pull/9130
[#9131]: https://github.com/contao/contao/pull/9131
[#9134]: https://github.com/contao/contao/pull/9134
[#9135]: https://github.com/contao/contao/pull/9135
[#9136]: https://github.com/contao/contao/pull/9136
[#9137]: https://github.com/contao/contao/pull/9137
[#9138]: https://github.com/contao/contao/pull/9138
[#9139]: https://github.com/contao/contao/pull/9139
[#9145]: https://github.com/contao/contao/pull/9145
[#9146]: https://github.com/contao/contao/pull/9146
[#9147]: https://github.com/contao/contao/pull/9147
[#9148]: https://github.com/contao/contao/pull/9148
[#9150]: https://github.com/contao/contao/pull/9150
[#9151]: https://github.com/contao/contao/pull/9151
[#9152]: https://github.com/contao/contao/pull/9152
[#9153]: https://github.com/contao/contao/pull/9153
[#9154]: https://github.com/contao/contao/pull/9154
[#9156]: https://github.com/contao/contao/pull/9156
[#9157]: https://github.com/contao/contao/pull/9157
[#9160]: https://github.com/contao/contao/pull/9160
[#9164]: https://github.com/contao/contao/pull/9164
[#9167]: https://github.com/contao/contao/pull/9167
[#9169]: https://github.com/contao/contao/pull/9169
[#9170]: https://github.com/contao/contao/pull/9170
[#9171]: https://github.com/contao/contao/pull/9171
[#9173]: https://github.com/contao/contao/pull/9173
[#9178]: https://github.com/contao/contao/pull/9178
[#9181]: https://github.com/contao/contao/pull/9181
[#9184]: https://github.com/contao/contao/pull/9184
[#9185]: https://github.com/contao/contao/pull/9185
[#9186]: https://github.com/contao/contao/pull/9186
[#9187]: https://github.com/contao/contao/pull/9187
[#9192]: https://github.com/contao/contao/pull/9192
[#9193]: https://github.com/contao/contao/pull/9193
[#9195]: https://github.com/contao/contao/pull/9195
[#9196]: https://github.com/contao/contao/pull/9196
[#9197]: https://github.com/contao/contao/pull/9197
[#9208]: https://github.com/contao/contao/pull/9208
[#9210]: https://github.com/contao/contao/pull/9210
[#9212]: https://github.com/contao/contao/pull/9212
[#9215]: https://github.com/contao/contao/pull/9215
[#9217]: https://github.com/contao/contao/pull/9217
[#9218]: https://github.com/contao/contao/pull/9218
[#9219]: https://github.com/contao/contao/pull/9219
[#9221]: https://github.com/contao/contao/pull/9221
[#9222]: https://github.com/contao/contao/pull/9222
[#9223]: https://github.com/contao/contao/pull/9223
[#9224]: https://github.com/contao/contao/pull/9224
[#9227]: https://github.com/contao/contao/pull/9227
[#9230]: https://github.com/contao/contao/pull/9230
[#9232]: https://github.com/contao/contao/pull/9232
[#9233]: https://github.com/contao/contao/pull/9233
[#9236]: https://github.com/contao/contao/pull/9236
[#9241]: https://github.com/contao/contao/pull/9241
[#9243]: https://github.com/contao/contao/pull/9243
[#9247]: https://github.com/contao/contao/pull/9247
[#9248]: https://github.com/contao/contao/pull/9248
[#9251]: https://github.com/contao/contao/pull/9251
[#9252]: https://github.com/contao/contao/pull/9252
[#9253]: https://github.com/contao/contao/pull/9253
[#9256]: https://github.com/contao/contao/pull/9256
[#9257]: https://github.com/contao/contao/pull/9257
[#9258]: https://github.com/contao/contao/pull/9258
[#9259]: https://github.com/contao/contao/pull/9259
[#9262]: https://github.com/contao/contao/pull/9262
[#9266]: https://github.com/contao/contao/pull/9266
[#9267]: https://github.com/contao/contao/pull/9267
[#9268]: https://github.com/contao/contao/pull/9268
[#9269]: https://github.com/contao/contao/pull/9269
[#9271]: https://github.com/contao/contao/pull/9271
[#9274]: https://github.com/contao/contao/pull/9274
[#9276]: https://github.com/contao/contao/pull/9276
[#9277]: https://github.com/contao/contao/pull/9277
[#9283]: https://github.com/contao/contao/pull/9283
[#9284]: https://github.com/contao/contao/pull/9284
[#9287]: https://github.com/contao/contao/pull/9287
[#9294]: https://github.com/contao/contao/pull/9294
[#9295]: https://github.com/contao/contao/pull/9295
[#9297]: https://github.com/contao/contao/pull/9297
[#9299]: https://github.com/contao/contao/pull/9299
[#9304]: https://github.com/contao/contao/pull/9304
[#9312]: https://github.com/contao/contao/pull/9312
[#9314]: https://github.com/contao/contao/pull/9314
[#9317]: https://github.com/contao/contao/pull/9317
[#9318]: https://github.com/contao/contao/pull/9318
[#9319]: https://github.com/contao/contao/pull/9319
[#9320]: https://github.com/contao/contao/pull/9320
[#9321]: https://github.com/contao/contao/pull/9321
[#9322]: https://github.com/contao/contao/pull/9322
[#9323]: https://github.com/contao/contao/pull/9323
[#9324]: https://github.com/contao/contao/pull/9324
[#9326]: https://github.com/contao/contao/pull/9326
[#9331]: https://github.com/contao/contao/pull/9331
[#9334]: https://github.com/contao/contao/pull/9334
[#9340]: https://github.com/contao/contao/pull/9340
[#9341]: https://github.com/contao/contao/pull/9341
[#9342]: https://github.com/contao/contao/pull/9342
[#9343]: https://github.com/contao/contao/pull/9343
[#9344]: https://github.com/contao/contao/pull/9344
[#9348]: https://github.com/contao/contao/pull/9348
[#9353]: https://github.com/contao/contao/pull/9353
[#9355]: https://github.com/contao/contao/pull/9355
[#9357]: https://github.com/contao/contao/pull/9357
[#9359]: https://github.com/contao/contao/pull/9359
[#9361]: https://github.com/contao/contao/pull/9361
[#9362]: https://github.com/contao/contao/pull/9362
[#9363]: https://github.com/contao/contao/pull/9363
[#9365]: https://github.com/contao/contao/pull/9365
[#9367]: https://github.com/contao/contao/pull/9367
[#9373]: https://github.com/contao/contao/pull/9373
[#9374]: https://github.com/contao/contao/pull/9374
[#9375]: https://github.com/contao/contao/pull/9375
[#9376]: https://github.com/contao/contao/pull/9376
[#9377]: https://github.com/contao/contao/pull/9377
[#9378]: https://github.com/contao/contao/pull/9378
[#9379]: https://github.com/contao/contao/pull/9379
[#9381]: https://github.com/contao/contao/pull/9381
[#9382]: https://github.com/contao/contao/pull/9382
[#9383]: https://github.com/contao/contao/pull/9383
[#9384]: https://github.com/contao/contao/pull/9384
[#9388]: https://github.com/contao/contao/pull/9388
[#9389]: https://github.com/contao/contao/pull/9389
[#9390]: https://github.com/contao/contao/pull/9390
[#9391]: https://github.com/contao/contao/pull/9391
[#9393]: https://github.com/contao/contao/pull/9393
[#9397]: https://github.com/contao/contao/pull/9397
[#9399]: https://github.com/contao/contao/pull/9399
[#9405]: https://github.com/contao/contao/pull/9405
[#9406]: https://github.com/contao/contao/pull/9406
[#9408]: https://github.com/contao/contao/pull/9408
[#9409]: https://github.com/contao/contao/pull/9409
[#9410]: https://github.com/contao/contao/pull/9410
[#9412]: https://github.com/contao/contao/pull/9412
[#9413]: https://github.com/contao/contao/pull/9413
[#9422]: https://github.com/contao/contao/pull/9422
[#9426]: https://github.com/contao/contao/pull/9426
[#9427]: https://github.com/contao/contao/pull/9427
[#9428]: https://github.com/contao/contao/pull/9428
[#9429]: https://github.com/contao/contao/pull/9429
[#9430]: https://github.com/contao/contao/pull/9430
[#9433]: https://github.com/contao/contao/pull/9433
[#9437]: https://github.com/contao/contao/pull/9437
[#9439]: https://github.com/contao/contao/pull/9439
[#9440]: https://github.com/contao/contao/pull/9440
[#9441]: https://github.com/contao/contao/pull/9441
[#9442]: https://github.com/contao/contao/pull/9442
[#9445]: https://github.com/contao/contao/pull/9445
[#9446]: https://github.com/contao/contao/pull/9446
[#9447]: https://github.com/contao/contao/pull/9447
[#9452]: https://github.com/contao/contao/pull/9452
[#9455]: https://github.com/contao/contao/pull/9455
[#9456]: https://github.com/contao/contao/pull/9456
[#9460]: https://github.com/contao/contao/pull/9460
[#9462]: https://github.com/contao/contao/pull/9462
[#9463]: https://github.com/contao/contao/pull/9463
[#9464]: https://github.com/contao/contao/pull/9464
[#9465]: https://github.com/contao/contao/pull/9465
[#9466]: https://github.com/contao/contao/pull/9466
[#9468]: https://github.com/contao/contao/pull/9468
[#9471]: https://github.com/contao/contao/pull/9471
[#9473]: https://github.com/contao/contao/pull/9473
[#9476]: https://github.com/contao/contao/pull/9476
[#9477]: https://github.com/contao/contao/pull/9477
[#9487]: https://github.com/contao/contao/pull/9487
[#9490]: https://github.com/contao/contao/pull/9490
[#9495]: https://github.com/contao/contao/pull/9495
[#9496]: https://github.com/contao/contao/pull/9496
[#9499]: https://github.com/contao/contao/pull/9499
[#9500]: https://github.com/contao/contao/pull/9500
[#9503]: https://github.com/contao/contao/pull/9503
[#9504]: https://github.com/contao/contao/pull/9504
[#9507]: https://github.com/contao/contao/pull/9507
[#9510]: https://github.com/contao/contao/pull/9510
[#9511]: https://github.com/contao/contao/pull/9511
[#9512]: https://github.com/contao/contao/pull/9512
[#9513]: https://github.com/contao/contao/pull/9513
[#9516]: https://github.com/contao/contao/pull/9516
[#9517]: https://github.com/contao/contao/pull/9517
[#9518]: https://github.com/contao/contao/pull/9518
[#9520]: https://github.com/contao/contao/pull/9520
[#9526]: https://github.com/contao/contao/pull/9526
[#9527]: https://github.com/contao/contao/pull/9527
[#9529]: https://github.com/contao/contao/pull/9529
[#9531]: https://github.com/contao/contao/pull/9531
[#9532]: https://github.com/contao/contao/pull/9532
[#9538]: https://github.com/contao/contao/pull/9538
[#9550]: https://github.com/contao/contao/pull/9550
[#9552]: https://github.com/contao/contao/pull/9552
[#9553]: https://github.com/contao/contao/pull/9553
[#9555]: https://github.com/contao/contao/pull/9555
[#9559]: https://github.com/contao/contao/pull/9559
[#9561]: https://github.com/contao/contao/pull/9561
[#9562]: https://github.com/contao/contao/pull/9562
[#9569]: https://github.com/contao/contao/pull/9569
[#9575]: https://github.com/contao/contao/pull/9575
[#9579]: https://github.com/contao/contao/pull/9579
[#9580]: https://github.com/contao/contao/pull/9580
[#9581]: https://github.com/contao/contao/pull/9581
[#9583]: https://github.com/contao/contao/pull/9583
[#9585]: https://github.com/contao/contao/pull/9585
[#9590]: https://github.com/contao/contao/pull/9590
[#9593]: https://github.com/contao/contao/pull/9593
[#9594]: https://github.com/contao/contao/pull/9594
[#9598]: https://github.com/contao/contao/pull/9598
[#9604]: https://github.com/contao/contao/pull/9604
[#9606]: https://github.com/contao/contao/pull/9606
[#9609]: https://github.com/contao/contao/pull/9609
[#9612]: https://github.com/contao/contao/pull/9612
[#9615]: https://github.com/contao/contao/pull/9615
[#9619]: https://github.com/contao/contao/pull/9619
[#9621]: https://github.com/contao/contao/pull/9621
[#9622]: https://github.com/contao/contao/pull/9622
[#9623]: https://github.com/contao/contao/pull/9623
[#9624]: https://github.com/contao/contao/pull/9624
[#9627]: https://github.com/contao/contao/pull/9627
[#9632]: https://github.com/contao/contao/pull/9632
[#9637]: https://github.com/contao/contao/pull/9637
[#9641]: https://github.com/contao/contao/pull/9641
[#9642]: https://github.com/contao/contao/pull/9642
[#9649]: https://github.com/contao/contao/pull/9649
[#9652]: https://github.com/contao/contao/pull/9652
[#9657]: https://github.com/contao/contao/pull/9657
[#9658]: https://github.com/contao/contao/pull/9658
[#9661]: https://github.com/contao/contao/pull/9661
[#9663]: https://github.com/contao/contao/pull/9663
[#9666]: https://github.com/contao/contao/pull/9666
[#9671]: https://github.com/contao/contao/pull/9671
[#9673]: https://github.com/contao/contao/pull/9673
[#9674]: https://github.com/contao/contao/pull/9674
[#9675]: https://github.com/contao/contao/pull/9675
[#9676]: https://github.com/contao/contao/pull/9676
[#9678]: https://github.com/contao/contao/pull/9678
[#9682]: https://github.com/contao/contao/pull/9682
[#9689]: https://github.com/contao/contao/pull/9689
[#9692]: https://github.com/contao/contao/pull/9692
[#9693]: https://github.com/contao/contao/pull/9693
[#9697]: https://github.com/contao/contao/pull/9697
[#9702]: https://github.com/contao/contao/pull/9702
[#9705]: https://github.com/contao/contao/pull/9705
[#9707]: https://github.com/contao/contao/pull/9707
[#9708]: https://github.com/contao/contao/pull/9708
[#9709]: https://github.com/contao/contao/pull/9709
[#9714]: https://github.com/contao/contao/pull/9714
[#9715]: https://github.com/contao/contao/pull/9715
[#9718]: https://github.com/contao/contao/pull/9718
[#9721]: https://github.com/contao/contao/pull/9721
[#9722]: https://github.com/contao/contao/pull/9722
[#9723]: https://github.com/contao/contao/pull/9723
[#9726]: https://github.com/contao/contao/pull/9726
[#9729]: https://github.com/contao/contao/pull/9729
[#9734]: https://github.com/contao/contao/pull/9734
[#9740]: https://github.com/contao/contao/pull/9740
[#9744]: https://github.com/contao/contao/pull/9744
[#9747]: https://github.com/contao/contao/pull/9747
[#9752]: https://github.com/contao/contao/pull/9752
[#9753]: https://github.com/contao/contao/pull/9753
[#9754]: https://github.com/contao/contao/pull/9754
[#9758]: https://github.com/contao/contao/pull/9758
[#9759]: https://github.com/contao/contao/pull/9759
[#9760]: https://github.com/contao/contao/pull/9760
[#9762]: https://github.com/contao/contao/pull/9762
[#9765]: https://github.com/contao/contao/pull/9765
[#9768]: https://github.com/contao/contao/pull/9768
[#9770]: https://github.com/contao/contao/pull/9770
[#9771]: https://github.com/contao/contao/pull/9771
[#9773]: https://github.com/contao/contao/pull/9773
[#9775]: https://github.com/contao/contao/pull/9775
[#9776]: https://github.com/contao/contao/pull/9776
[#9780]: https://github.com/contao/contao/pull/9780
[#9782]: https://github.com/contao/contao/pull/9782
[#9784]: https://github.com/contao/contao/pull/9784
[#9785]: https://github.com/contao/contao/pull/9785
[#9786]: https://github.com/contao/contao/pull/9786
[#9791]: https://github.com/contao/contao/pull/9791
[#9792]: https://github.com/contao/contao/pull/9792
[#9796]: https://github.com/contao/contao/pull/9796
[#9797]: https://github.com/contao/contao/pull/9797
[#9798]: https://github.com/contao/contao/pull/9798
[#9803]: https://github.com/contao/contao/pull/9803
[#9805]: https://github.com/contao/contao/pull/9805
[#9810]: https://github.com/contao/contao/pull/9810
[#9813]: https://github.com/contao/contao/pull/9813
[#9814]: https://github.com/contao/contao/pull/9814
[#9815]: https://github.com/contao/contao/pull/9815
[#9816]: https://github.com/contao/contao/pull/9816
[#9818]: https://github.com/contao/contao/pull/9818
[#9820]: https://github.com/contao/contao/pull/9820
[#9821]: https://github.com/contao/contao/pull/9821
[#9822]: https://github.com/contao/contao/pull/9822
[#9825]: https://github.com/contao/contao/pull/9825
[#9828]: https://github.com/contao/contao/pull/9828
[#9833]: https://github.com/contao/contao/pull/9833
[#9834]: https://github.com/contao/contao/pull/9834
[#9835]: https://github.com/contao/contao/pull/9835
[#9836]: https://github.com/contao/contao/pull/9836
[#9837]: https://github.com/contao/contao/pull/9837
[#9840]: https://github.com/contao/contao/pull/9840
[#9843]: https://github.com/contao/contao/pull/9843
[#9846]: https://github.com/contao/contao/pull/9846
[#9851]: https://github.com/contao/contao/pull/9851
[#9852]: https://github.com/contao/contao/pull/9852
[#9854]: https://github.com/contao/contao/pull/9854
[#9855]: https://github.com/contao/contao/pull/9855
[#9857]: https://github.com/contao/contao/pull/9857
[#9858]: https://github.com/contao/contao/pull/9858
[#9859]: https://github.com/contao/contao/pull/9859
[#9860]: https://github.com/contao/contao/pull/9860
[#9863]: https://github.com/contao/contao/pull/9863
[#9864]: https://github.com/contao/contao/pull/9864
[#9865]: https://github.com/contao/contao/pull/9865
[#9872]: https://github.com/contao/contao/pull/9872
[#9873]: https://github.com/contao/contao/pull/9873
[#9874]: https://github.com/contao/contao/pull/9874
[#9882]: https://github.com/contao/contao/pull/9882
[#9883]: https://github.com/contao/contao/pull/9883
[#9885]: https://github.com/contao/contao/pull/9885
[#9887]: https://github.com/contao/contao/pull/9887
[#9890]: https://github.com/contao/contao/pull/9890
[#9898]: https://github.com/contao/contao/pull/9898
[#9902]: https://github.com/contao/contao/pull/9902
[#9906]: https://github.com/contao/contao/pull/9906
[#9908]: https://github.com/contao/contao/pull/9908
[#9912]: https://github.com/contao/contao/pull/9912
[#9914]: https://github.com/contao/contao/pull/9914
[#9922]: https://github.com/contao/contao/pull/9922
[#9928]: https://github.com/contao/contao/pull/9928
[#9935]: https://github.com/contao/contao/pull/9935
[#9937]: https://github.com/contao/contao/pull/9937
[#9949]: https://github.com/contao/contao/pull/9949
[#9959]: https://github.com/contao/contao/pull/9959
[#9972]: https://github.com/contao/contao/pull/9972
[#9975]: https://github.com/contao/contao/pull/9975
[#9985]: https://github.com/contao/contao/pull/9985
[#9993]: https://github.com/contao/contao/pull/9993
[#10003]: https://github.com/contao/contao/pull/10003
[#10008]: https://github.com/contao/contao/pull/10008
[#10012]: https://github.com/contao/contao/pull/10012
[#10014]: https://github.com/contao/contao/pull/10014
[#10043]: https://github.com/contao/contao/pull/10043
[#10045]: https://github.com/contao/contao/pull/10045
[#10047]: https://github.com/contao/contao/pull/10047
[#10050]: https://github.com/contao/contao/pull/10050
[#10051]: https://github.com/contao/contao/pull/10051
[#10053]: https://github.com/contao/contao/pull/10053
[#10054]: https://github.com/contao/contao/pull/10054
[#10068]: https://github.com/contao/contao/pull/10068
[#10070]: https://github.com/contao/contao/pull/10070
[#10072]: https://github.com/contao/contao/pull/10072
[#10073]: https://github.com/contao/contao/pull/10073
[#10074]: https://github.com/contao/contao/pull/10074
[#10077]: https://github.com/contao/contao/pull/10077
[#10083]: https://github.com/contao/contao/pull/10083
[#10095]: https://github.com/contao/contao/pull/10095
[#10097]: https://github.com/contao/contao/pull/10097
[#10118]: https://github.com/contao/contao/pull/10118
[#10120]: https://github.com/contao/contao/pull/10120
[#10125]: https://github.com/contao/contao/pull/10125
[#10126]: https://github.com/contao/contao/pull/10126
[#10131]: https://github.com/contao/contao/pull/10131
[#10132]: https://github.com/contao/contao/pull/10132
[#10135]: https://github.com/contao/contao/pull/10135
[#10137]: https://github.com/contao/contao/pull/10137
[#10146]: https://github.com/contao/contao/pull/10146
[#10154]: https://github.com/contao/contao/pull/10154
[#10166]: https://github.com/contao/contao/pull/10166
[#10168]: https://github.com/contao/contao/pull/10168
[#10170]: https://github.com/contao/contao/pull/10170
[#10174]: https://github.com/contao/contao/pull/10174
[#10180]: https://github.com/contao/contao/pull/10180
[#10186]: https://github.com/contao/contao/pull/10186
[#10187]: https://github.com/contao/contao/pull/10187
[#10190]: https://github.com/contao/contao/pull/10190
[#10195]: https://github.com/contao/contao/pull/10195
[#10207]: https://github.com/contao/contao/pull/10207
[#10214]: https://github.com/contao/contao/pull/10214
[#10217]: https://github.com/contao/contao/pull/10217
[#10218]: https://github.com/contao/contao/pull/10218
[#10219]: https://github.com/contao/contao/pull/10219
[#10220]: https://github.com/contao/contao/pull/10220
[#10222]: https://github.com/contao/contao/pull/10222
[#10225]: https://github.com/contao/contao/pull/10225
[#10229]: https://github.com/contao/contao/pull/10229
[#10233]: https://github.com/contao/contao/pull/10233
[#10235]: https://github.com/contao/contao/pull/10235
[#10246]: https://github.com/contao/contao/pull/10246
[#10249]: https://github.com/contao/contao/pull/10249
[#10250]: https://github.com/contao/contao/pull/10250
[#10253]: https://github.com/contao/contao/pull/10253
[#10254]: https://github.com/contao/contao/pull/10254
[#10258]: https://github.com/contao/contao/pull/10258
[#10266]: https://github.com/contao/contao/pull/10266
[#10267]: https://github.com/contao/contao/pull/10267
[#10276]: https://github.com/contao/contao/pull/10276
[#10277]: https://github.com/contao/contao/pull/10277
[#10291]: https://github.com/contao/contao/pull/10291
[#10307]: https://github.com/contao/contao/pull/10307
[#10321]: https://github.com/contao/contao/pull/10321
[#10322]: https://github.com/contao/contao/pull/10322
[#10331]: https://github.com/contao/contao/pull/10331
[#10341]: https://github.com/contao/contao/pull/10341
[#10349]: https://github.com/contao/contao/pull/10349
[#10351]: https://github.com/contao/contao/pull/10351
[#10354]: https://github.com/contao/contao/pull/10354
[#10359]: https://github.com/contao/contao/pull/10359
[#10365]: https://github.com/contao/contao/pull/10365
[#10374]: https://github.com/contao/contao/pull/10374
[#10378]: https://github.com/contao/contao/pull/10378
[#10380]: https://github.com/contao/contao/pull/10380
[#10388]: https://github.com/contao/contao/pull/10388
[#10399]: https://github.com/contao/contao/pull/10399
[#10403]: https://github.com/contao/contao/pull/10403
[#10430]: https://github.com/contao/contao/pull/10430
[#10432]: https://github.com/contao/contao/pull/10432
[#10475]: https://github.com/contao/contao/pull/10475
[#10476]: https://github.com/contao/contao/pull/10476
[#10485]: https://github.com/contao/contao/pull/10485
[#10486]: https://github.com/contao/contao/pull/10486
[#10487]: https://github.com/contao/contao/pull/10487
[#10496]: https://github.com/contao/contao/pull/10496
[#10501]: https://github.com/contao/contao/pull/10501
[#10508]: https://github.com/contao/contao/pull/10508
[#10509]: https://github.com/contao/contao/pull/10509
[#10510]: https://github.com/contao/contao/pull/10510
[#10529]: https://github.com/contao/contao/pull/10529
[#10546]: https://github.com/contao/contao/pull/10546
[#10549]: https://github.com/contao/contao/pull/10549
[#10556]: https://github.com/contao/contao/pull/10556
[#10560]: https://github.com/contao/contao/pull/10560
[#10563]: https://github.com/contao/contao/pull/10563
[#10564]: https://github.com/contao/contao/pull/10564
[#10572]: https://github.com/contao/contao/pull/10572
[#10576]: https://github.com/contao/contao/pull/10576
[#10578]: https://github.com/contao/contao/pull/10578
[#10583]: https://github.com/contao/contao/pull/10583
[#10584]: https://github.com/contao/contao/pull/10584
[#10585]: https://github.com/contao/contao/pull/10585
[#10588]: https://github.com/contao/contao/pull/10588
[#10589]: https://github.com/contao/contao/pull/10589
[#10609]: https://github.com/contao/contao/pull/10609
[#10628]: https://github.com/contao/contao/pull/10628
[#10645]: https://github.com/contao/contao/pull/10645
[#10655]: https://github.com/contao/contao/pull/10655
[#10657]: https://github.com/contao/contao/pull/10657
[#10661]: https://github.com/contao/contao/pull/10661
[#10670]: https://github.com/contao/contao/pull/10670
[#10673]: https://github.com/contao/contao/pull/10673
[#10685]: https://github.com/contao/contao/pull/10685
[#10689]: https://github.com/contao/contao/pull/10689
[#10694]: https://github.com/contao/contao/pull/10694
[#10708]: https://github.com/contao/contao/pull/10708
[#10719]: https://github.com/contao/contao/pull/10719
[#10723]: https://github.com/contao/contao/pull/10723
[#10726]: https://github.com/contao/contao/pull/10726
