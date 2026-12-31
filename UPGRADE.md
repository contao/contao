# API changes

## Version 6.0 to 6.1

### Virtual filesystems

If you call `FilesystemConfiguration::addVirtualFilesystem()` with named arguments, replace `name:` with `identity:`.

Register the canonical filesystem before its DBAFS. Pass the filesystem name as the second argument to
`FilesystemConfiguration::registerDbafs()` (previously the mount prefix). If you call `DbafsManager::register()`
directly, pass the canonical filesystem instance as the third argument. Calls to `addDefaultDbafs()` stay unchanged.

Use `addVirtualFilesystemView()` to register another view of the same filesystem. Views share the root and identity.
Configure decorators, permission checks and `readonly` separately for each view. A new view allows writes by
default even when the canonical service is read-only, provided the adapter permits writes.

The File API now uses a separate permission-checked view. Decorate that service too if your decorator must
also apply to API requests.
When deserializing a filesystem reference for a user, pass the intended view explicitly. Without a view,
the serializer selects the canonical filesystem. Stored references carry no permissions.

On permission-checked views of `files`, metadata writes require the general file, module and table permissions
and a grant for each changed logical field, including deletions. Core maps the MetaWizard fields to
`tl_files::meta` and checks all associated DCA fields for `importantPart` and `textTrack`.

Use `ContaoCorePermissions::USER_CAN_EDIT_FILE_METADATA_FIELD` to check a field before editing.
Core abstains for fields outside the legacy mappings. Implement a voter for the same permission
and limit it to the filesystem identities and logical fields your extension handles.

Before granting access, check `USER_CAN_EDIT_FILE_METADATA` with the supplied token and path reference.
This includes file mount access and the general editing permissions. For example, in `voteOnAttribute()`:

```php
if (!$this->accessDecisionManager->decide($token, [ContaoCorePermissions::USER_CAN_EDIT_FILE_METADATA], $subject->reference)) {
    return false;
}
```

### File metadata

`VirtualFilesystemInterface::setExtraMetadata()` now replaces all mapped metadata for a file across all matching
DBAFS instances. **Omitted fields and translations are deleted.** To update a single value, start with the current
metadata:

```php
$metadata = $filesystem->getExtraMetadata($path);
$filesystem->setExtraMetadata($path, $metadata->withLocalized('title', 'en', 'Munich'));
```

Declare new localized fields for `tl_files.meta` in the DCA's `metaFields` configuration or register them with
`LocalizedMetadataMapper::addField()`. Undeclared fields can only be updated on files that already contain them.

`RetrieveDbafsMetadataEvent` and `StoreDbafsMetadataEvent` are deprecated and will be removed in Contao 7.
Move the conversion logic to `MetadataMapperInterface::fromDatabase()` and `toDatabase()`, respectively.
Tag the mapper service with `contao.filesystem.dbafs_metadata_mapper` and specify the target DBAFS (e.g. `dbafs: files`).

`StoreDbafsMetadataEvent` is skipped for unchanged records. Listeners can still write custom columns, but writes
to mapped columns such as `meta` and `importantPartX` are ignored. Set translations and the important part on
the `ExtraMetadata` object before calling `setExtraMetadata()`.

Custom implementations of `DbafsInterface` must replace `setExtraMetadata()` with `getMetadataFields()`,
`computeExtraMetadataChangeSet()` and `applyExtraMetadataChangeSet()`.

### File metadata validation

`setExtraMetadata()` now validates logical changes on all filesystem views, including those without permission
checks. All permission checks complete before validation. If validation fails, no matching DBAFS writes its
changes. Catch `Contao\CoreBundle\Filesystem\InvalidMetadataException` and call `getViolations()` to inspect
the Symfony violations. The File API reports these violations with HTTP 422.

On the `files` filesystem, deriving validation rules from `rgxp` and HTML `maxlength` attributes in
`tl_files.fields.meta.eval.metaFields` is deprecated and will stop working in Contao 7. Keep presentation
settings in the DCA and register Symfony constraints in a compiler pass. For example, to limit each
translation of an existing `credit` field to 100 characters:

```php
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\Validator\Constraints\Length;

$container->getDefinition('contao.filesystem.files_metadata_validator')
    ->addMethodCall('addField', ['credit', new Definition(Length::class, ['$max' => 100])])
;
```

`addField()` appends constraints. They apply to created and updated values, including explicit `null`.
Unchanged values and deleted fields or translations are skipped. Use `Valid` to validate a value object's
own constraints. When migrating a regular expression that rejects empty strings, also register
`NotBlank(allowNull: true)` because Symfony's `Regex` skips empty strings.

For rules that depend on the path, other fields or deletions, implement
`Contao\CoreBundle\Filesystem\MetadataValidatorInterface`. Tag the service with
`contao.filesystem.metadata_validator` and set `filesystem` to the canonical filesystem name (e.g. `files`).
Each call receives a `PathReference` and the non-empty `MetadataChangeSet` of one DBAFS. Use violation paths
such as `[rating]` or `[credit][de]` so editors can identify the field and translation.

If you instantiate `DbafsManager` directly, pass the `VirtualFilesystemRegistry` and a
`MetadataValidatorInterface` as the second and third constructor arguments.

## Version 5.* to 6.0

### Input encoding

Contao 6 no longer encodes user input. Instead, values are stored in their raw form in the database. This means you
must ensure that all output is properly encoded. The easiest way to do this is by using Twig templates.

If you send content directly to the browser or return HTML from a hook, callback, or event listener without using Twig
templates, use `StringUtil::specialchars()` or `htmlspecialchars()` to encode it.

If user input contains HTML, use the `sanitize_html('contao')` Twig filter or the `contao.html_sanitizer` service to
sanitize it.

In Twig templates, make sure that anything you output using `|raw` does not contain untrusted data. If you are not
absolutely sure, replace `|raw` with `|sanitize_html('contao')`.

### decodeEntities and useRawRequestData removed

Because input encoding is no longer used, the `decodeEntities` and `useRawRequestData` options have been removed. All
values are now stored decoded, using the raw data from the request.

You can still enable HTML sanitization by setting `allowHtml` to `true`. For fields with `rte` set, HTML sanitization
is enabled automatically. You can disable it by setting `preserveTags` to `true`.

### Double encoding enabled by default

Double encoding is now enabled by default in all core methods. If you need to escape a value without double encoding,
pass `false` as the third argument to `StringUtil::specialchars()`.

Double encoding has also been reenabled in Twig. The Contao escaper strategy, as well as the `contao_html` and
`contao_html_attr` escape filters, which previously prevented double encoding, have been removed.

### HTML5 templates

Contao 6 no longer supports `.html5` templates. Use Twig templates instead.

### Twig filter insert_tag_raw

The Twig filter `|insert_tag_raw` has been renamed to `|insert_tag_html`. The old name is deprecated. The new filter
expects pre-escaped input, so if you previously used something like `foo|insert_tag_raw|raw`, you need to change the
order to `foo|raw|insert_tag_html` now.

However, using `|raw` is generally discouraged. Use `foo|sanitize_html('contao')|insert_tag_html` instead.

### Twig namespace

The `@Contao_Global` Twig namespace has been renamed to `@Contao_User`. If you reference the namespace explicitly, update your template and controller references accordingly.

In almost all cases, you do not need to reference this namespace explicitly. Instead, use the managed `@Contao` namespace.

### Bundle templates

The remaining Symfony bundle templates have been removed. Use the corresponding Contao templates instead:

* `@ContaoCore/Error/layout.html.twig` → `@Contao/error/_layout.html.twig`
* `@ContaoCore/Image/Studio/_macros.html.twig` → `@Contao/component/_figure.html.twig`
* `@ContaoCore/Image/Studio/figure.html.twig` → `@Contao/component/_figure.html.twig`
* `@ContaoCore/blank.html.twig` → no replacement (empty template)

### FigureRenderer

The `contao.image.studio.figure_renderer` service and the `figure` insert tag now render the generic `component/_figure` template by default.

### Password changes

Changing a password in the frontend with the "personal data" module is no longer possible. Use the "change password"
module instead.

### tl_member.language no longer contains country codes

The `tl_member.language` field no longer contains country codes. If you need locale codes with regions, such as
`de_AT`, you can restore the previous behavior by using a custom callback:

```php
#AsCallback('tl_member', target: 'fields.language.options')
```

### child_record_callback removed

Use the `label_callback` instead.

### label_callback return type changed

String values returned by the `label_callback` are now HTML-encoded. If you need to return HTML, return a
`Contao\CoreBundle\DataContainer\RecordLabel` object with `htmlLabel` set.

### BBCode removed

BBCode support in the comments bundle has been removed. Existing comments are migrated to plain text format.

### Model property types and default values

Model values are now automatically cast to the correct type. An exception is thrown if a value cannot be converted.

```php
$contentModel->id = '123'; // Cast to integer
$contentModel->id = 'not_an_int'; // Throws an exception
```

Missing values in models now return their default value instead of `null`.

### Widget::generate() removed from frontend form widgets

Frontend form widgets no longer implement the `Widget::generate()` method. Use `Widget::parse()` instead.

### TrblWidget

The TRBL widget has been removed. Use the `text` widget with `'size' => 4'` or the row wizard instead.

### Backend themes

It is no longer possible to have multiple backend themes. Use the `contao.backend.custom_css` and
`contao.backend.custom_js` configuration options to customize the backend instead.

### BackendUser::navigation() removed

The `BackendUser` class no longer generates the back end navigation. The `getUserNavigation` hook is still
supported but has been deprecated. Use the KnpMenu events instead.

### Merging native HTTP headers

Headers sent via `header()` are no longer merged into the final Symfony response. Work with the Symfony `Response`
object instead.

### Priority marker interfaces for Messenger integration

The priority marker interfaces `HighPriorityMessageInterface`, `NormalPriorityMessageInterface`, and
`LowPriorityMessageInterface` have been dropped. Use the `AsMessage` attribute instead:

```php
#[AsMessage('contao_prio_high|contao_prio_normal|contao_prio_low')]
```

### File hashes

The database-assisted filesystem (DBAFS) now uses a 128-bit `xxHash` as its default hashing algorithm. Make sure the
database and filesystem are in sync before upgrading, for example, by running `contao:filesync`. Existing `md5` hashes
will be removed from the database during a migration and rebuilt the first time the filesystem is synchronized.

### JavaScript backwards compatibility layers

The following JavaScript backwards compatibility layers have been removed. Use the corresponding Stimulus attributes
instead:

* `Backend.enableToggleSelect` → `data-contao--check-all-target="input"`
* `Theme.setupCtrlClick` → `data-contao--deeplink-target="primary"`
* `Backend.initScrollOffset` and `Backend.getScrollOffset` → `data-contao--scroll-offset-target="scrollTo"`

Use the `contao--toggle-fieldset` Stimulus controller instead of `AjaxRequest.toggleFieldset`:

```html
data-controller="contao--toggle-fieldset" data-contao--toggle-fieldset-id-value="your_value" data-contao--toggle-fieldset-table-value="your_table" data-contao--toggle-fieldset-collapsed-class="collapsed"
```

Use the `contao--textarea-autogrow` Stimulus controller instead of `Theme.setupTextareaResizing`.

Use the `contao--toggle-receiver` and `contao--toggle-sender` Stimulus controllers instead of `Theme.setupMenuToggle`,
`Theme.setupProfileToggle`, and `Theme.setupSplitButtonToggle`.

All remaining `Theme.*` methods have been removed.

### TinyMCE

TinyMCE has been replaced by [HugeRTE](https://hugerte.org/), either update your custom `be_tinyMCE.*` templates
accordingly or require the TinyMCE contao component yourself.
