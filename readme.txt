=== Weaxen Forms ===
Contributors: weaxen
Tags: forms, contact form, form builder, drag and drop, newsletter signup
Requires at least: 6.3
Tested up to: 7.1
Requires PHP: 7.4
Stable tag: 0.5.3
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

A fast drag-and-drop form builder. Contact, signup and enquiry forms with entries, email notifications and built-in spam protection.

== Description ==

Weaxen Forms lets you build a form by dragging fields into place, put it on any page with a shortcode, and read every submission in your dashboard.

* Drag-and-drop builder with live preview
* 17 field types: name, short text, email, phone, number, long text, date, dropdown, choose one, choose many, consent box, file upload, calculation, hidden value, heading, paragraph, divider, plus step breaks
* Name field with first and last name by default; add a middle name, or show just one part
* International phone field with a country flag list and numbers saved like +1 202 555 0123
* Calendar date picker with your choice of display format, earliest and latest dates
* Conditional logic: show a field only when earlier answers match (is, is not, contains, filled, empty, greater, less; all or any)
* Multi-step forms with a progress bar and Back and Next buttons
* Calculation fields for totals and quotes, worked out again on the server
* File uploads kept in a private folder, safe file types only, downloaded from the dashboard
* Optional human check: Cloudflare Turnstile or Google reCAPTCHA (off by default)
* Starter templates: contact, newsletter signup, enquiry
* Entries screen with search, read/unread, CSV export
* Email notification to you and an automatic reply to the visitor
* Spam protection with no CAPTCHA and no third-party service: honeypot, signed timing token and rate limiting
* Confirmation message or redirect
* Styling through CSS variables (--wxfo-primary, --wxfo-radius, --wxfo-gap) so your theme or page builder can restyle every form
* Works with page caching: no nonce is printed in the page
* Gutenberg block with colour, radius and spacing controls and a live preview
* Elementor widget with full style controls: typography, colours, borders, padding, button hover
* Shortcode style options, for example `[weaxen_form id="1" primary="#1E3A8A" radius="8"]`
* Developer hook `weaxen_forms/submitted` for integrations
* Any plugin can listen to a submission. Weaxen Automator, a separate plugin, uses this to start email automations
* No external services unless you switch on the optional human check (see External services).


== Installation ==

1. Upload the plugin and activate it.
2. Open Weaxen Forms, choose Add new and pick a template.
3. Drag fields, set the form to Published and save.
4. Add the Weaxen Form block (or Elementor widget), choose the form, or paste the shortcode `[weaxen_form id="1"]` into a page.

== Third-party libraries ==

All ship inside the plugin and run from your own site; nothing is loaded from another server. The files in assets/vendor are the unmodified distribution files; the source is at the links below.

* International Telephone Input 29.5.13 (MIT licence): https://github.com/jackocnr/intl-tel-input . Its bundled number data is Google's libphonenumber compiled with the Closure Compiler (Apache-2.0 licence, source: https://github.com/google/libphonenumber).
* flatpickr 4.6.13 (MIT licence): https://github.com/flatpickr/flatpickr

Their licence files sit next to them in assets/vendor.

== External services ==

Weaxen Forms contacts no outside service by default. If you choose a human check on the Settings screen and switch it on for a form, the following applies to the visitors of that form:

* Cloudflare Turnstile: the visitor's browser loads https://challenges.cloudflare.com/turnstile/v0/api.js, and your server sends the visitor's check token and your secret key to https://challenges.cloudflare.com/turnstile/v0/siteverify. Terms: https://www.cloudflare.com/website-terms/ and privacy policy: https://www.cloudflare.com/privacypolicy/
* Google reCAPTCHA v2 or v3: the visitor's browser loads https://www.google.com/recaptcha/api.js, and your server sends the check token and your secret key to https://www.google.com/recaptcha/api/siteverify. Terms: https://policies.google.com/terms and privacy policy: https://policies.google.com/privacy

Nothing is sent until a provider is chosen, keys are saved, and a form has the check switched on. Mention the provider in your privacy policy.

== Frequently Asked Questions ==

= Where do uploaded files go, and who can open them? =
To a private folder, wp-content/uploads/weaxen-forms, under random names with no real file extension, so no web server can run or display them whatever its settings. Only these types can ever be allowed: jpg, jpeg, png, gif, webp, pdf, doc, docx, xls, xlsx, ppt, pptx, odt, ods, csv, txt, zip, mp3, mp4. Files are downloaded from the entry screen by users who can manage forms. The folder also carries an Apache deny rule and an empty index file; if those cannot be written, no file is stored. On Nginx you can add `location ~* /uploads/weaxen-forms/ { deny all; }` as an extra layer.

= Is a hidden field validated? =
No. A field hidden by a condition is not checked and not saved, whatever the browser sent.


= Does it store IP addresses? =
Only if you switch that on per form. Rate limiting uses a hashed IP in a temporary record that expires after ten minutes.

= Are emails sent from my site? =
Yes, with wp_mail. For reliable delivery use an SMTP plugin.

= What happens on uninstall? =
Nothing is deleted unless you tick "Delete all forms and entries when this plugin is deleted" on the Settings screen. Uploaded files are removed then too.

= Does it work with page caching? =
Yes. No nonce is printed in the page. Public submissions are protected by a signed time token, a hidden honeypot field and rate limiting.

== Privacy ==

Entries (the answers people send) are stored in your database. IP addresses are saved only if you switch that on for a form. Uploaded files go to a private folder on your site. Weaxen Forms sends nothing to us or any other company. If you enable Cloudflare Turnstile or Google reCAPTCHA, see External services above.

== Screenshots ==

1. The drag-and-drop builder with the field settings panel.
2. A published form on the front end with the name, phone (country flags) and date (calendar) fields.
3. The entries screen with search, read and unread, and CSV export.

== Changelog ==

= 0.5.3 =
* Uploaded files are stored under random names with a neutral extension, so privacy no longer depends on an Apache rule. If the folder's guard files cannot be written, uploads are refused instead of continuing silently.

= 0.5.2 =
* Public forms now carry a WordPress nonce, checked on the server; a form on a cached page asks for a fresh one automatically.
* File uploads are stored with wp_handle_upload().
* Updated International Telephone Input to 29.5.13.

= 0.5.1 =
* Code-quality fixes from Plugin Check: database queries now use identifier placeholders, uploaded files use wp_chmod(), and nonce checks are explicit in every admin action.

= 0.5.0 =
* New Name field: first and last name by default, optional middle name, any single part on its own.
* Phone field now has a country flag list and saves the number in international form.
* Date field now opens a calendar, with format, earliest and latest date, and a no-past-dates option.
* Weaxen Automator adds the person with the right first and last name from a Name field.

= 0.4.0 =
* Conditional logic, multi-step forms, calculation fields, file uploads and an optional Turnstile or reCAPTCHA check. New Settings screen.

= 0.3.0 =
* Works with Weaxen Automator: a trigger "A Weaxen Form is submitted" with form picker and field mapping; one-click links from the forms list.

= 0.2.0 =
* Gutenberg block and Elementor widget with style controls; shortcode style attributes; more CSS variables.

= 0.1.0 =
* First release: builder, 14 field types, shortcode, entries, notifications, spam protection.
