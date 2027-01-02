# Deprecated features

## Input class

The `Input` class will no longer work in Contao 7. Use the request object instead.

## Hybrid, ContentElement, Module

The `Hybrid`, `ContentElement` and `Module` classes will be removed in Contao 7. Use a fragment controller instead.

## Service annotations

All of Contao’s service annotations will be removed in Contao 7. Use PHP attributes instead, e.g. `#[AsCallback(…)]`
instead of `/** @Callback(…) */` etc.

## $GLOBALS['objPage']

Both `$GLOBALS['objPage']` and `global $objPage` will no longer work in Contao 7. Use the page finder service instead:

```php
$page = System::getContainer()->get('contao.routing.page_finder')->getCurrentPage();
```

## Base tag

Relying on the `<base>` tag will no longer work in Contao 7. Use absolute paths for links and assets instead.

## $GLOBALS['TL_LANGUAGE']

The global `$GLOBALS['TL_LANGUAGE']` variable will be removed in Contao 7. Use the request locale instead:

```php
$locale = System::getContainer()->get('request_stack')->getCurrentRequest()->getLocale();
```

## Twig filter insert_tag_raw

The Twig filter `|insert_tag_raw` will no longer work in Contao 7. Use `|insert_tag_html` instead.

## Twig filter input_encoded_to_plain_text

The Twig filter `|input_encoded_to_plain_text` and the corresponding `inputEncodedToPlainText()` methods of the
`StringRuntime` and `HtmlDecoder` classes will no longer work in Contao 7.

## Legacy modules

Legacy modules in the `system/modules` folder will no longer be loaded in Contao 7. Rewrite them as Contao bundles
instead.

## MooTools in the back end

MooTools, SimpleModal and the MooTools date picker will no longer be loaded in the back end in Contao 7. The JavaScript
objects `AjaxRequest` and `Backend` will be removed as well. Use the corresponding Stimulus controller instead:

* `AjaxRequest.toggleSubpalette` → `contao--toggle-subpalette`
* `AjaxRequest.toggleField` → `contao--toggle-field`
* `AjaxRequest.toggleCheckboxGroup` → `contao--toggle-checkbox-group`
* `Backend.autoSubmit` → `data-action="change->contao--auto-submit#submit"`
* `Backend.openModalIframe` → `contao--modal-selector`
* `Picker.Date` and `getDateString()` → `contao--date-picker`

Use the `contao--modal:open` event instead of `Backend.openModalSelector`, `Backend.openModalWindow`,
`Backend.openModalImage`, `Backend.openModalBrowser` and `SimpleModal`:

```js
document.dispatchEvent(new CustomEvent('contao--modal:open', {
    detail: { title: 'Image', content: '<img src="files/image.jpg" alt="">', dismissible: true },
}));
```

Use the Fetch API instead of `Request.Contao`. The methods `AjaxRequest.displayBox` and `AjaxRequest.hideBox` will be
removed without a replacement.
