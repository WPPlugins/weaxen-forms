# Weaxen Forms API

## Shortcode
`[weaxen_form id="1"]`

`[weaxen_form id="1" primary="#1E3A8A" radius="8" gap="20" label="#111" input_bg="#fff" input_text="#111" border="#ccc" btn_text="#fff" class="my-class"]` — colours must be hex; numbers are clamped; anything else is ignored.

## Block
`weaxen-forms/form` (dynamic, rendered by `Renderer`). Attributes: formId, primary, label, inputBg, inputText, border, btnText, radius, gap.

## Elementor
Widget `weaxen_form` (General category). Needs Elementor 3.5+. Styling writes the CSS variables below, so it overrides form defaults.

## Action: `weaxen_forms/submitted`
Fires after an entry is saved.

```php
add_action( 'weaxen_forms/submitted', function ( int $entry_id, int $form_id, array $data, array $form ) {
	// $data is field name => cleaned value (string, or array for checkbox fields).
}, 10, 4 );
```

## Functions
- `weaxen_forms_active()` returns true when the plugin is loaded.
- `weaxen_forms_get_forms()` returns `[ [ 'id', 'title', 'fields' => [ [ 'name', 'label', 'type' ] ] ] ]` for pickers (used by the Automator bridge).

## Filters
- `wxfo_capability` capability required for the admin screens (default `manage_options`).
- `wxfo_min_seconds` minimum seconds before a submission is accepted (default 2).

## REST
- `POST /wp-json/weaxen-forms/v1/submit/{id}` public, used by the front-end script.
- `GET|POST /wp-json/weaxen-forms/v1/forms/{id}` builder only; needs the capability and a REST nonce.

## CSS variables
`--wxfo-primary`, `--wxfo-radius`, `--wxfo-gap`, `--wxfo-label`, `--wxfo-input-bg`, `--wxfo-input-text`, `--wxfo-border`, `--wxfo-btn-text`, `--wxfo-error` on `.wxfo-form`.

## 0.4 additions
- Field logic: `logic = { match: all|any, rules: [ { field, op, value } ] }`, ops `is not contains filled empty gt lt`. Rules may only point at fields above.
- Field types added: `step` (breaks the form into steps), `file` (`types`, `max_mb`), `calc` (`formula`, `decimals`, `prefix`, `suffix`).
- `weaxen_forms/submitted` data: a file answer is `{ name, file, size }` (file is private; download from the entries screen). A calculation is a string number.
- Filters: `wxfo_captcha_fail_open` (default false) lets submissions through when the provider cannot be reached.
- Option `wxfo_captcha` = `{ provider: none|turnstile|recaptcha_v2|recaptcha_v3, site, secret, threshold }`.
- Per-form setting `captcha` (0/1) and `steps_progress`, `steps_next`, `steps_prev`.
- `weaxen_forms_get_forms()` leaves out file fields.

## 0.5 additions
- Field type `name`: `parts = { first|middle|last: { show, required, label, placeholder } }`. Saved as `{ first_name, middle_name, last_name }` (only the shown parts). `Entries::text()` and emails show it as one line. `weaxen_forms_get_forms()` lists the parts as `name.first_name` and so on.
- `tel`: `country` (two-letter start country; empty follows the site language). Saved as `+digits` when the visitor typed or picked an international number. Filter `wxfo_default_country`.
- `date`: `format` (display only), `no_past`, `min`, `max`. Always posted and saved as `YYYY-MM-DD`.
