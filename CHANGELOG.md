# Changelog

This project adheres to [Semantic Versioning].

## [6.0.10] (2026-12-23)

**Fixed issues:**

- [#10742] Fix tooltips on keyboard input ([zoglo])
- [#10737] Fix loading the Contao legacy modules in Symfony 8.1 ([zoglo])
- [#10727] Do not show the native tooltip on tooltip targets ([zoglo])
- [#10697] Read the search keywords from the request ([zoglo])

## [6.0.9] (2026-12-15)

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
- [CVE-2026-152641]: Stored cross-site scripting via the CSV import
- [GHSA-fj86-px8h-j53h]: Insufficient permission checks when copying pages in the backend
- [GHSA-h847-8r25-q6xj]: Insufficient permission checks when restoring previous versions

## [6.0.8] (2026-12-11)

**Fixed issues:**

- [#10674] Make the ALTCHA challenge consumption atomic ([lukasbableck])

## [6.0.7] (2026-12-01)

**Fixed issues:**

- [#10646] Make the manager bundle compatible with Symfony 8.2 ([leofeyer])
- [#10591] Fix the default file uploader not being used ([zoglo])
- [#10596] Fix the double encoded `email_url` insert tag ([ausi])
- [#10595] Adjust the Turbo E2E tests for Contao `6.0` ([zoglo])
- [#10571] Remove leftover `.html5` template handling ([leofeyer])
- [#10573] Remove table locking from cron ([ausi])
- [#10568] Fix the comment of the `allowedAttributes` configuration ([ausi])

## [6.0.6] (2026-11-11)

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

## [6.0.5] (2026-11-06)

**Fixed issues:**

- [#10547] Add `aria-describedby` to the back end tooltips ([zoglo])
- [#10489] Fix the CSS class names in the two-factor Twig templates ([mdollde])
- [#10455] Replace a leftover `&nbsp;` with the actual character ([m-vo])
- [#10453] Skip missing table columns in the `OutputEncodingMigration` ([ausi])

## [6.0.4] (2026-10-09)

## [6.0.3] (2026-10-09)

## [6.0.2] (2026-09-29)

**Fixed issues:**

- [#10305] Replace `TinyMCE` with `HugeRTE` ([zoglo])
- [#10303] Remove obsolete IP from user objects ([aschempp])
- [#10275] Remove obsolete `specialchars()` calls ([ausi])

## [6.0.1] (2026-09-24)

**Fixed issues:**

- [#10119] Replace the `BackendUser::navigation()` method and deprecate the `getUserNavigation` hook ([aschempp])
- [#10251] Remove `Backend.enableImageSizeWidgets()` ([fritzmg])
- [#10227] Improve the default configuration of the HTML sanitizer ([ausi])
- [#10245] Change the priorites of the `CsrfTokenCookieSubscriber` and `MakeResponsePrivateListener` ([fritzmg])
- [#10231] Fix appending records to parent tables without sorting ([Toflar])
- [#10211] Remove `StringUtil::specialchars()` from language strings ([leofeyer])
- [#10212] Remove two unused language string assignments ([leofeyer])
- [#10213] Fix the invalid HTML `lang` attribute format ([ausi])
- [#10208] Move translations to the `be_csv_import.html.twig` template ([leofeyer])
- [#10200] `AbstractPublicUriProvider::getVersionParameter()` never returns `null` ([leofeyer])
- [#10209] Use `app.locale` instead of `$GLOBALS['TL_LANGUAGE']` in Twig templates ([leofeyer])
- [#10197] Update `vstelmakh/url-highlight` to v4 ([vstelmakh])
- [#10205] Re-add the password field to the registration module ([leofeyer])
- [#10201] Use `random_bytes()` instead of `mt_rand()` ([leofeyer])
- [#10196] Clean up the `TRBL` widget leftovers ([zoglo])
- [#10192] Upgrade to Dropzone 6 ([leofeyer])
- [#10193] Fix the Dropzone folder upload ([zoglo])
- [#10171] Restore the tooltip title before `AjaxRequest.toggleField()` runs ([zoglo])

## [6.0.0] (2026-08-26)

**Fixed issues:**

- [#10144] Support `allowHtml` on only the `caption` field in the meta wizard ([zoglo])
- [#10152] Skip JSON values in the output encoding migration ([ausi])
- [#10148] Remove redundant entity decoding ([Toflar])
- [#10143] Remove usage of the obsolete `$strTagEnding` ([ausi])
- [#10141] Fix double encoded values in the calendar and news bundle ([zoglo])
- [#10133] Move the `backendWidth` field into the back end settings ([zoglo])
- [#10114] Do not double encode the page title and description ([ausi])
- [#10099] Do not deprecate `Input::get()` for dynamic URL parameters like `auto_item` ([ausi])
- [#10096] Use the existing close and chevron icons in the form stylesheets ([leofeyer])
- [#10098] Replace the `doctrine/orm` conflict with `symfony/doctrine-bridge` ([ausi])

## [6.0.0-RC2] (2026-08-06)

**Fixed issues:**

- [#10092] Replace the remaining `|insert_tag_raw` with `|insert_tag_html` ([leofeyer])
- [#10087] Use the "correct" TinyMCE package ([leofeyer])
- [#10085] Upgrade to ALTCHA v3 ([leofeyer])
- [#10082] Ensure a minimum stroke width for SVG icons ([leofeyer])
- [#10056] Add `insert_tag_raw` to the `UPGRADE.md` file ([ausi])
- [#10069] Store the page name in the `HtmlHeadBag` and use it in the breadcrumbs module ([ausi])
- [#10066] Increase the size of `tl_log.browser` ([ausi])
- [#10042] Use a higher priority for the output encoding migration ([zoglo])
- [#10041] Use a Twig template for the `{{news::*}}`, `{{event::*}}` and `{{faq::*}}` insert tag ([ausi])
- [#10038] Deprecate the obsolete `HtmlDecoder::inputEncodedToPlainText()` method ([ausi])
- [#10037] Rename the `insert_tag_raw` Twig filter to `insert_tag_html` ([ausi])
- [#10035] Drop `ChunkedText` and pre-escape `insert_tag_raw` instead ([ausi])
- [#10032] Fix the permission check of the `pasteinto` operation ([lukasbableck])
- [#10034] Fix output encoding in insert tags, newsletters and templates ([ausi])

## [6.0.0-RC1] (2026-07-17)

**New features:**

- [#10018] Add a reusable "column to virtual" migration ([leofeyer])
- [#9584] Improve the UX of the tooltip controller ([zoglo])
- [#10013] Return the default values from the schema in models ([ausi])
- [#9999] Add ARIA labels where there is no `<label>` element ([leofeyer])
- [#10006] Remove the `Input` class from the `DcaUrlAnalyzer`, operations, the palette builder, and several listeners ([ausi])
- [#9983] Allow Symfony 8 ([Toflar])
- [#10001] Remove the deprecated `Backend.Theme` scripts that already have Stimulus alternatives ([zoglo])
- [#9997] Autolink URLs in comments and make them plain text ([ausi])
- [#9992] Add a simple token filter for Twig ([ausi])
- [#8349] Add a "paste into" operation to the `DC_Table` parent view ([lukasbableck])
- [#9990] Move to a newer DBAFS hashing algorithm ([m-vo])
- [#9548] Remove the legacy migrations from the Stimulus controllers ([zoglo])
- [#9540] Remove the deprecations from the calendar bundle ([zoglo])
- [#9981] Only add custom form field classes to the outer container ([leofeyer])
- [#9966] Add a `RecordLabel` object for the label callback ([ausi])
- [#9565] Allow adding a primary image to a page and use it in the JSON-LD ([lukasbableck])
- [#9962] Remove the deprecated child record callback ([ausi])
- [#9944] Deprecate `Input::get('language')` ([ausi])
- [#9947] Remove obsolete widget attributes ([ausi])
- [#9557] Add the output encoding migration ([ausi])
- [#9576] Add an option to change news JSON-LD type ([lukasbableck])
- [#9946] Convert basic entities to Unicode for non-HTML fields ([ausi])
- [#9945] Remove the `Input::setPost()` usages ([ausi])
- [#9943] Remove `Input::setGet()` from `DC_Table` ([ausi])
- [#9942] Deprecate most methods of the `Input` class ([ausi])
- [#9930] Do not include country codes in `tl_member.language` ([ausi])
- [#9941] Do not use `Input::setGet()` in the search module ([ausi])
- [#9938] Enable double encoding ([ausi])
- [#7430] Replace more `$GLOBALS['objPage']` with the page finder service ([leofeyer])
- [#7014] Replace `$GLOBALS['objPage']` with the page finder ([leofeyer])
- [#9582] Use the `manifest.json` file in the `Image::getHtml()` method ([zoglo])
- [#9534] Deprecate extending from `Module`, `ContentElement` and `Hybrid` ([Toflar])
- [#9541] Remove the deprecations from the comments bundle ([zoglo])
- [#9542] Remove the deprecations from the FAQ bundle ([zoglo])
- [#9543] Remove the deprecations from the manager bundle ([zoglo])
- [#9544] Remove the deprecations from the news bundle ([zoglo])
- [#9545] Remove the deprecations from the newsletter bundle ([zoglo])
- [#9572] Remove the deprecated `customSchemaOptions` support ([fritzmg])
- [#9577] Implement a proper `{{file::*}}` insert tag based on the VFS ([Toflar])
- [#9551] Rename the user templates namespace to `@Contao_User` ([m-vo])
- [#9536] Drop the deprecated `FilterPageTypeEvent` service ([Toflar])
- [#9599] Rename `var/logs` to `var/log` ([leofeyer])
- [#9566] Remove the Symfony bundle templates ([m-vo])
- [#9546] Remove the bundle migrations ([zoglo])
- [#9556] Remove Swift Mailer support ([bytehead])
- [#9558] Drop support for `doctrine/dbal` v3 ([Toflar])
- [#9535] Drop the deprecated `EntityCacheTags` service ([Toflar])
- [#9533] Add VFS public Uri handling capability to the player ([fritzmg])
- [#9498] Rework the public file handling in the VFS ([Toflar])
- [#9524] Drop the `RenderPageEvent` ([Toflar])
- [#9505] Remove input encoding in the `Widget` class ([ausi])
- [#9485] Move the `flexible` theme into the build chain ([zoglo])
- [#9484] Remove the legacy template system ([m-vo])
- [#9332] Use PHP native lazy objects ([fritzmg])
- [#9414] Change all SQL definitions to array notation ([fritzmg])
- [#9482] Remove merging legacy headers ([Toflar])
- [#9480] Remove the global request token for templates ([aschempp])
- [#9483] Drop the deprecated message priority interfaces ([Toflar])
- [#9479] Remove support for service annotations ([aschempp])

**Fixed issues:**

- [#10030] Replace the remaining `Input` usages ([ausi])
- [#10029] Encode user properties in the backend header menu ([ausi])
- [#10027] Update the `DEPRECATED.md` and `UPGRADE.md` ([leofeyer])
- [#10023] Stop using the deprecated Doctrine DBAL methods ([leofeyer])
- [#10022] Remove the `generate()` method from frontend form widgets ([ausi])
- [#10020] Add more output encoding ([ausi])
- [#10021] Remove unused `Backend` methods ([ausi])
- [#10019] Do not return `null` for non-null columns in models ([ausi])
- [#9977] Change "Contao 6" to "Contao 7" in the deprecation messages ([leofeyer])
- [#9988] Remove old configuration nodes deprecated since Contao 4 ([leofeyer])
- [#9989] Wrap the active breadcrumb item in `<strong>` tags ([leofeyer])
- [#9994] Remove BBCode ([ausi])
- [#9986] Prevent changing the password in the "personal data" module ([leofeyer])
- [#9987] Deprecate `$strIp` in user classes ([fritzmg])
- [#9980] Generate the form data XML file using `DOMDocument` ([leofeyer])
- [#9979] Remove the setters from the `RecordLabel` class ([ausi])
- [#9969] Encode and sanitize widgets and options ([ausi])
- [#9974] Ensure that ampersands in URLs are correctly encoded ([leofeyer])
- [#9968] Do not encode ampersands in the back button URL ([leofeyer])
- [#9965] Use `findById()` instead of `getRelated()` ([leofeyer])
- [#9967] Encode labels in the "show" modal ([ausi])
- [#9963] Encode the group header in the parent view ([ausi])
- [#9952] Correctly encode the content label ([ausi])
- [#9954] Properly encode member group labels ([ausi])
- [#9892] Fix the missing `$objPage` in `FrontendTemplate::setCacheHeaders` ([aschempp])
- [#9628] Use a delegate template when rendering Twig components ([m-vo])
- [#9578] Fix the `FigureRenderer` default template ([m-vo])
- [#9568] Remove all usages of `StringUtil::ampersand()` ([m-vo])
- [#9506] Use the response context to generate the nonce ([bytehead])
- [#9497] Increase the minimum Doctrine ORM version ([fritzmg])

[Semantic Versioning]: https://semver.org/spec/v2.0.0.html
[6.0.10]: https://github.com/contao/contao/releases/tag/6.0.10
[6.0.9]: https://github.com/contao/contao/releases/tag/6.0.9
[6.0.8]: https://github.com/contao/contao/releases/tag/6.0.8
[6.0.7]: https://github.com/contao/contao/releases/tag/6.0.7
[6.0.6]: https://github.com/contao/contao/releases/tag/6.0.6
[6.0.5]: https://github.com/contao/contao/releases/tag/6.0.5
[6.0.4]: https://github.com/contao/contao/releases/tag/6.0.4
[6.0.3]: https://github.com/contao/contao/releases/tag/6.0.3
[6.0.2]: https://github.com/contao/contao/releases/tag/6.0.2
[6.0.1]: https://github.com/contao/contao/releases/tag/6.0.1
[6.0.0]: https://github.com/contao/contao/releases/tag/6.0.0
[6.0.0-RC2]: https://github.com/contao/contao/releases/tag/6.0.0-RC2
[6.0.0-RC1]: https://github.com/contao/contao/releases/tag/6.0.0-RC1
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
[CVE-2026-152641]: https://github.com/contao/contao/security/advisories/GHSA-mrxc-hhfq-r2qm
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
[aschempp]: https://github.com/aschempp
[ausi]: https://github.com/ausi
[bytehead]: https://github.com/bytehead
[fritzmg]: https://github.com/fritzmg
[leofeyer]: https://github.com/leofeyer
[lukasbableck]: https://github.com/lukasbableck
[m-vo]: https://github.com/m-vo
[mdollde]: https://github.com/mdollde
[Toflar]: https://github.com/Toflar
[vstelmakh]: https://github.com/vstelmakh
[zoglo]: https://github.com/zoglo
[#7014]: https://github.com/contao/contao/pull/7014
[#7430]: https://github.com/contao/contao/pull/7430
[#8349]: https://github.com/contao/contao/pull/8349
[#9332]: https://github.com/contao/contao/pull/9332
[#9414]: https://github.com/contao/contao/pull/9414
[#9479]: https://github.com/contao/contao/pull/9479
[#9480]: https://github.com/contao/contao/pull/9480
[#9482]: https://github.com/contao/contao/pull/9482
[#9483]: https://github.com/contao/contao/pull/9483
[#9484]: https://github.com/contao/contao/pull/9484
[#9485]: https://github.com/contao/contao/pull/9485
[#9497]: https://github.com/contao/contao/pull/9497
[#9498]: https://github.com/contao/contao/pull/9498
[#9505]: https://github.com/contao/contao/pull/9505
[#9506]: https://github.com/contao/contao/pull/9506
[#9524]: https://github.com/contao/contao/pull/9524
[#9533]: https://github.com/contao/contao/pull/9533
[#9534]: https://github.com/contao/contao/pull/9534
[#9535]: https://github.com/contao/contao/pull/9535
[#9536]: https://github.com/contao/contao/pull/9536
[#9540]: https://github.com/contao/contao/pull/9540
[#9541]: https://github.com/contao/contao/pull/9541
[#9542]: https://github.com/contao/contao/pull/9542
[#9543]: https://github.com/contao/contao/pull/9543
[#9544]: https://github.com/contao/contao/pull/9544
[#9545]: https://github.com/contao/contao/pull/9545
[#9546]: https://github.com/contao/contao/pull/9546
[#9548]: https://github.com/contao/contao/pull/9548
[#9551]: https://github.com/contao/contao/pull/9551
[#9556]: https://github.com/contao/contao/pull/9556
[#9557]: https://github.com/contao/contao/pull/9557
[#9558]: https://github.com/contao/contao/pull/9558
[#9565]: https://github.com/contao/contao/pull/9565
[#9566]: https://github.com/contao/contao/pull/9566
[#9568]: https://github.com/contao/contao/pull/9568
[#9572]: https://github.com/contao/contao/pull/9572
[#9576]: https://github.com/contao/contao/pull/9576
[#9577]: https://github.com/contao/contao/pull/9577
[#9578]: https://github.com/contao/contao/pull/9578
[#9582]: https://github.com/contao/contao/pull/9582
[#9584]: https://github.com/contao/contao/pull/9584
[#9599]: https://github.com/contao/contao/pull/9599
[#9628]: https://github.com/contao/contao/pull/9628
[#9892]: https://github.com/contao/contao/pull/9892
[#9930]: https://github.com/contao/contao/pull/9930
[#9938]: https://github.com/contao/contao/pull/9938
[#9941]: https://github.com/contao/contao/pull/9941
[#9942]: https://github.com/contao/contao/pull/9942
[#9943]: https://github.com/contao/contao/pull/9943
[#9944]: https://github.com/contao/contao/pull/9944
[#9945]: https://github.com/contao/contao/pull/9945
[#9946]: https://github.com/contao/contao/pull/9946
[#9947]: https://github.com/contao/contao/pull/9947
[#9952]: https://github.com/contao/contao/pull/9952
[#9954]: https://github.com/contao/contao/pull/9954
[#9962]: https://github.com/contao/contao/pull/9962
[#9963]: https://github.com/contao/contao/pull/9963
[#9965]: https://github.com/contao/contao/pull/9965
[#9966]: https://github.com/contao/contao/pull/9966
[#9967]: https://github.com/contao/contao/pull/9967
[#9968]: https://github.com/contao/contao/pull/9968
[#9969]: https://github.com/contao/contao/pull/9969
[#9974]: https://github.com/contao/contao/pull/9974
[#9977]: https://github.com/contao/contao/pull/9977
[#9979]: https://github.com/contao/contao/pull/9979
[#9980]: https://github.com/contao/contao/pull/9980
[#9981]: https://github.com/contao/contao/pull/9981
[#9983]: https://github.com/contao/contao/pull/9983
[#9986]: https://github.com/contao/contao/pull/9986
[#9987]: https://github.com/contao/contao/pull/9987
[#9988]: https://github.com/contao/contao/pull/9988
[#9989]: https://github.com/contao/contao/pull/9989
[#9990]: https://github.com/contao/contao/pull/9990
[#9992]: https://github.com/contao/contao/pull/9992
[#9994]: https://github.com/contao/contao/pull/9994
[#9997]: https://github.com/contao/contao/pull/9997
[#9999]: https://github.com/contao/contao/pull/9999
[#10001]: https://github.com/contao/contao/pull/10001
[#10006]: https://github.com/contao/contao/pull/10006
[#10013]: https://github.com/contao/contao/pull/10013
[#10018]: https://github.com/contao/contao/pull/10018
[#10019]: https://github.com/contao/contao/pull/10019
[#10020]: https://github.com/contao/contao/pull/10020
[#10021]: https://github.com/contao/contao/pull/10021
[#10022]: https://github.com/contao/contao/pull/10022
[#10023]: https://github.com/contao/contao/pull/10023
[#10027]: https://github.com/contao/contao/pull/10027
[#10029]: https://github.com/contao/contao/pull/10029
[#10030]: https://github.com/contao/contao/pull/10030
[#10032]: https://github.com/contao/contao/pull/10032
[#10034]: https://github.com/contao/contao/pull/10034
[#10035]: https://github.com/contao/contao/pull/10035
[#10037]: https://github.com/contao/contao/pull/10037
[#10038]: https://github.com/contao/contao/pull/10038
[#10041]: https://github.com/contao/contao/pull/10041
[#10042]: https://github.com/contao/contao/pull/10042
[#10056]: https://github.com/contao/contao/pull/10056
[#10066]: https://github.com/contao/contao/pull/10066
[#10069]: https://github.com/contao/contao/pull/10069
[#10082]: https://github.com/contao/contao/pull/10082
[#10085]: https://github.com/contao/contao/pull/10085
[#10087]: https://github.com/contao/contao/pull/10087
[#10092]: https://github.com/contao/contao/pull/10092
[#10096]: https://github.com/contao/contao/pull/10096
[#10098]: https://github.com/contao/contao/pull/10098
[#10099]: https://github.com/contao/contao/pull/10099
[#10114]: https://github.com/contao/contao/pull/10114
[#10119]: https://github.com/contao/contao/pull/10119
[#10133]: https://github.com/contao/contao/pull/10133
[#10141]: https://github.com/contao/contao/pull/10141
[#10143]: https://github.com/contao/contao/pull/10143
[#10144]: https://github.com/contao/contao/pull/10144
[#10148]: https://github.com/contao/contao/pull/10148
[#10152]: https://github.com/contao/contao/pull/10152
[#10171]: https://github.com/contao/contao/pull/10171
[#10192]: https://github.com/contao/contao/pull/10192
[#10193]: https://github.com/contao/contao/pull/10193
[#10196]: https://github.com/contao/contao/pull/10196
[#10197]: https://github.com/contao/contao/pull/10197
[#10200]: https://github.com/contao/contao/pull/10200
[#10201]: https://github.com/contao/contao/pull/10201
[#10205]: https://github.com/contao/contao/pull/10205
[#10208]: https://github.com/contao/contao/pull/10208
[#10209]: https://github.com/contao/contao/pull/10209
[#10211]: https://github.com/contao/contao/pull/10211
[#10212]: https://github.com/contao/contao/pull/10212
[#10213]: https://github.com/contao/contao/pull/10213
[#10227]: https://github.com/contao/contao/pull/10227
[#10231]: https://github.com/contao/contao/pull/10231
[#10245]: https://github.com/contao/contao/pull/10245
[#10251]: https://github.com/contao/contao/pull/10251
[#10275]: https://github.com/contao/contao/pull/10275
[#10303]: https://github.com/contao/contao/pull/10303
[#10305]: https://github.com/contao/contao/pull/10305
[#10453]: https://github.com/contao/contao/pull/10453
[#10455]: https://github.com/contao/contao/pull/10455
[#10489]: https://github.com/contao/contao/pull/10489
[#10547]: https://github.com/contao/contao/pull/10547
[#10568]: https://github.com/contao/contao/pull/10568
[#10571]: https://github.com/contao/contao/pull/10571
[#10573]: https://github.com/contao/contao/pull/10573
[#10591]: https://github.com/contao/contao/pull/10591
[#10595]: https://github.com/contao/contao/pull/10595
[#10596]: https://github.com/contao/contao/pull/10596
[#10646]: https://github.com/contao/contao/pull/10646
[#10674]: https://github.com/contao/contao/pull/10674
[#10697]: https://github.com/contao/contao/pull/10697
[#10727]: https://github.com/contao/contao/pull/10727
[#10737]: https://github.com/contao/contao/pull/10737
[#10742]: https://github.com/contao/contao/pull/10742
