# Architecture
Prefix `wxfo`, namespace `WeaxenForms`, flat `includes/class-*.php` autoload.
Tables: `wxfo_forms` (fields and settings as JSON), `wxfo_entries` (data and labels as JSON).
Flow: Renderer -> front.js -> REST submit -> Submission::process (honeypot, token, rate limit, validate) -> Entries::add -> Notify -> `weaxen_forms/submitted`.
Admin: Admin (list, templates, builder host), builder.js (plain JS, REST save), Entries_Page.
Fields are the single definition of type, clean, validate and render.

## 0.4
`Logic` (clean, visible), `Calc` (tokenizer plus recursive descent, no eval; the same grammar in front.js), `Uploads` (private folder, allow list, random names, path check, clean-up), `Captcha` (settings, verify, widget; `wanted()` is the single decision used by both Renderer and Submission). `Submission::process()` walks fields in order keeping `$vals`, so a field hidden by logic counts as empty for later conditions and formulas, files are written only after everything validates, and a failed save removes them. `Renderer::steps()` splits at step breaks; without JavaScript every step shows. Downloads go through `admin-post.php?action=wxfo_file` (capability + nonce per entry).

## 0.5
`Countries` holds the valid country codes. Phone and calendar helpers (intl-tel-input, flatpickr) live in `assets/vendor` and are loaded by `Renderer::vendor_assets()` only on pages whose form has a phone or date field; the front script is made to wait for them. Without JavaScript the phone is a plain tel box and the date is a native date box; the server accepts both.
