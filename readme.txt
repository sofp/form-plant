=== Form Plant ===
Contributors: reiji-sato
Tags: contact form, confirmation, mw wp form, csv export, recaptcha
Requires at least: 6.0
Tested up to: 7.2
Stable tag: 1.6.2
Requires PHP: 8.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

A WordPress contact form plugin with confirmation screen, submission storage, layered spam protection, and Japanese postal code auto-fill.

== Description ==

Form Plant is a WordPress contact form plugin built around three pillars: practical defaults, layered spam protection, and strong Japanese-locale support.

**Ready out of the box** — Confirmation screen, submission storage, and CSV export are standard features, not paid add-ons. Publish a working form in minutes.

**Spam protection in depth** — Combine honeypot, time-based validation, IP rate limiting, disposable email blocking, Google reCAPTCHA (v2/v3), and Cloudflare Turnstile. Start with the lightweight defaults that work without any account setup; add reCAPTCHA or Turnstile only when you need them.

**Built for Japanese sites** — Postal code lookup with address auto-fill, per-part name/kana validation, and Japan-specific address templates. Moving from MW WP Form? A built-in migration tool imports your existing forms — fields, validation rules, and mail settings — so you can switch without rebuilding from scratch.

Many form plugins require extra extensions for confirmation pages or data management. Form Plant includes these essentials from the start.

**Why Form Plant?**

* **Confirmation screen included** — Let users review their input before submitting. No extra plugin needed.
* **Submission data storage** — All form entries are saved in the database and manageable from the admin panel.
* **CSV export** — Download submission data anytime for reporting or backup.
* **Embed on external sites** — Display your forms on any website via iframe or JavaScript snippet, not just within WordPress.
* **Webhooks** — Send submissions to Zapier, Make, or your own API as signed JSON, with delivery logging and automatic retry.
* **Quick setup** — An intuitive ACF-style accordion editor lets you build forms without touching code.
* **Flexible customization** — Custom HTML templates, validation messages, and post-submission actions give you full control when you need it.

= Features =

* Intuitive ACF-style accordion UI for field configuration
* Block editor (Gutenberg) integration — pick a form from a dropdown using the dedicated "Form Plant" block
* MW WP Form migration tool — convert existing MW WP Form forms (fields, validation rules, admin and auto-reply mail settings, and merge tags) into Form Plant forms, with a warning report for items that need manual review (shown when MW WP Form is active)
* Email notifications (admin notification and auto-reply)
* Webhooks — send each submission as signed JSON (HMAC-SHA256) to external URLs, with automatic retry and per-submission delivery log
* Acceptance (consent) field with a linked label for privacy policy / terms agreement
* Custom HTML template support
* Confirmation screen before submission
* Custom validation messages
* Post-submission actions (message / custom HTML / redirect)
* Two types of date input (calendar / dropdown)
* Postal code lookup that auto-fills address fields (Japan)
* Multiple spam protection options: honeypot, time-based check, IP rate limit, disposable email blocking, Google reCAPTCHA v2/v3, Cloudflare Turnstile
* External site embedding via iframe / JavaScript
* Multiple custom CSS file uploads and design presets
* Submission data storage and management
* CSV export of submission data
* File upload support

= Supported Field Types =

* Text
* Textarea
* Email
* Phone
* Number
* URL
* Name (parts)
* Name (Kana)
* Postal Code (with address auto-fill)
* Address (Japan / international)
* Prefecture
* Date (Calendar)
* Date (Dropdown)
* Time
* Password (with optional strength meter)
* Select
* Checkbox
* Radio
* Acceptance (consent checkbox with a linked label, e.g. privacy policy)
* File Upload
* Hidden
* HTML

= External Services =

This plugin optionally integrates with Google reCAPTCHA (v2 Checkbox and v3 Score-based) for spam protection:

* Service: Google reCAPTCHA
* API Documentation (v2): https://developers.google.com/recaptcha/docs/display
* API Documentation (v3): https://developers.google.com/recaptcha/docs/v3
* Terms of Use: https://policies.google.com/terms
* Privacy Policy: https://policies.google.com/privacy

When reCAPTCHA is enabled in form settings, this plugin will:
- Load the reCAPTCHA JavaScript library from Google's servers (https://www.google.com/recaptcha/api.js)
- Send form submission data to Google for spam analysis
- Include user's IP address and browser information in the request

reCAPTCHA is disabled by default and requires explicit activation by the site administrator.

This plugin also optionally integrates with Cloudflare Turnstile for spam protection:

* Service: Cloudflare Turnstile
* API Documentation: https://developers.cloudflare.com/turnstile/
* Terms of Use: https://www.cloudflare.com/terms/
* Privacy Policy: https://www.cloudflare.com/privacy/

When Turnstile is enabled in form settings, this plugin will:
- Load the Turnstile JavaScript library from Cloudflare's servers
- Send form submission tokens to Cloudflare for verification
- Include user's IP address and browser information in the request

Turnstile is disabled by default and requires explicit activation by the site administrator.

This plugin also uses the zipcloud postal code lookup API to auto-fill Japanese addresses when a user enters a postal code in a Postal Code or Address (Japan) field:

* Service: zipcloud (郵便番号検索API)
* API Endpoint: https://zipcloud.ibsnet.co.jp/api/search
* Service Information: https://zipcloud.ibsnet.co.jp/doc/api
* Terms of Use: https://zipcloud.ibsnet.co.jp/rule/api

When the user types a 7-digit postal code, the form's JavaScript sends a request from the visitor's browser to the zipcloud API to retrieve the corresponding prefecture / city / town information and populate the address fields. Only the postal code is sent — no personal information is transmitted. The lookup runs only when a Postal Code or Address (Japan) field is present in the form, and runs in the visitor's browser, not from the server.

= Third Party Resources =

This plugin includes a list of disposable email domains for spam protection:

* Source: [disposable-email-domains](https://github.com/disposable-email-domains/disposable-email-domains)
* License: CC0 1.0 Universal (Public Domain)
* Usage: Emails from disposable/temporary email services are automatically blocked during form submission

The list is bundled with the plugin and does not make any external requests.

== Installation ==

1. Upload the plugin folder to the `/wp-content/plugins/` directory
2. Activate the plugin through the 'Plugins' menu in WordPress
3. Create a form from the 'Form Plant' menu

== Frequently Asked Questions ==

= How do I display a form? =

Use the shortcode `[fplant id="YOUR_FORM_ID"]` in your post or page content.

= Can I customize the form appearance? =

Yes, you can add custom CSS through the form settings, or use custom HTML templates for complete control over the layout.

= Does it support file uploads? =

Yes, the File Upload field type allows users to upload files with configurable size limits and file type restrictions.

== Screenshots ==

1. Intuitive accordion field editor — fields expand in place with Basic, Validation, and Advanced tabs.
2. Freely customizable confirmation screen layout.
3. Email notification settings for admin and auto-reply.
4. Submission data management with CSV export support.
5. Embed forms on external sites via iframe or JavaScript.
6. One-click migration from MW WP Form, with a report of converted fields and items that need manual review.
7. Icon-based field type picker for quick field creation.
8. Design adjustments with a live preview — customize colors and sizes from the admin screen without CSS.
9. Webhook integrations — send each submission as signed JSON to Zapier, Make, Google Apps Script or your own API, with a test-send button.

== Upgrade Notice ==

= 1.6.2 =
Full-width digits typed with Japanese input on are no longer dropped from postal code and phone number fields; they are saved half-width. Phones show the number keypad for these fields, and the kana field is no longer autofilled with the name in kanji.

= 1.6.1 =
Tags such as {name} now work in the sender name and Reply-To. Emails whose sender address is not an address are sent again. Forms migrated from MW WP Form before 1.6.0 show their real "Submission Data" setting; please review it. Fixes PHP 8.4/8.5 notices.

= 1.6.0 =
Format errors now appear under the field, not in a browser balloon. Fixes scrolling after errors, required messages in HTML-template forms, split, date, name and address values lost in JavaScript embeds, and addresses missing from emails, CSV and webhooks. Empty number fields are now sent as empty.

= 1.5.3 =
Fixes percent-encoded characters (e.g. a URL with Japanese text) being removed on save, clicks lost while a validation message appears, and uploaded files left behind after a submission is deleted. Re-enter any redirect URL that lost part of its address.

= 1.5.2 =
Fixes HTML fields not rendering in iframe / JavaScript embeds and hidden fields not being output with the default layout. Also adds extension APIs for add-ons. No settings change is needed.

= 1.5.1 =
Security fix for forms with a file upload field: a crafted submission could attach an arbitrary server-side file to the admin notification email. Also restores date (dropdown) fields, which lost their value, and the per-field file size limit. Updating is recommended.

== Changelog ==

= 1.6.2 =
* Fixed: Digits typed in full width — as they are with Japanese input on — were dropped from the split boxes of a postal code or phone number field. An optional postal code was lost without an error, a required one was reported as missing, and the address lookup did not run; in a single box, the value was rejected as invalid. Full-width digits are now read as digits in every postal code and phone number field and in the postal code of an address field, also in forms embedded with JavaScript, and the characters Japanese input types for a hyphen (such as "ー" and "－") are read as "-". The box shows the half-width value once you leave it, and the value is saved, emailed and exported half-width. This needs no setting. In the split boxes, the cursor now moves on to the next box only after Japanese input has committed the text.
* Fixed: The `inputmode="numeric"` of the postal code and phone number boxes and the `autocomplete` of the prefecture and country dropdowns were removed from the output. Phones now show the number keypad for these boxes.
* Fixed: The kana name field had the same `autocomplete` values as the name field (`name`, `family-name` and so on), which asks the browser to fill in the name itself, in kanji. The kana field no longer has an `autocomplete` attribute.

= 1.6.1 =
* Fixed: Tags in the "Sender Name" and "Reply-To" of the admin email and the auto-reply were not replaced. A sender name of `{name}` arrived as "{name}", and a Reply-To of `{email}` was dropped, so replying to an admin email went to the sender address instead of the visitor. Both now take the same tags as the subject and body. Line breaks and the characters `<`, `>` and `"` are removed from the resulting sender name, an empty result falls back to the site name, and a Reply-To that is not an email address is left out. If you add a Reply-To header with the `fplant_admin_email_headers` or `fplant_user_email_headers` filter, check that it is not added twice.
* Fixed: When the "Sender Email Address" was not an email address (for example a `{mail}` tag carried over from MW WP Form), the email was not sent at all. It is now sent from the WordPress default sender address.
* Fixed: In forms that had no stored "Submission Data" setting — forms migrated from MW WP Form before 1.6.0, and copies or exports of them — the form editor showed "Do not save anything" while every submission was saved, and saving the form in the editor then turned saving off. The editor now shows what the form actually does ("Save submission data including input data"). If you migrated forms from MW WP Form before 1.6.0, please review this setting: MW WP Form's own setting was not carried over then.
* Fixed: PHP 8.4 and 8.5 deprecation notices from file uploads and the CSV export. In the CSV export, a value containing a backslash followed by a double quote is now quoted the way Excel reads it (RFC 4180); other values are output as before.
* MW WP Form migration: Tags in the sender name and Reply-To are converted like those in the subject and body. A sender email address that contains a tag or is not an email address is left empty, so the WordPress default sender is used, and this and a Reply-To that is neither an email address nor a tag are reported in the migration log.

= 1.6.0 =
* Changed: Forms are now output with the `novalidate` attribute, so format errors — an invalid email address or URL, a number outside its minimum / maximum, a password that is too short — are shown under the field in the same style as the other messages, instead of in the browser's own balloon. The rules themselves are the same. Two checks that only the browser used to make are now made by Form Plant: the step of a number field (whole numbers when no step is set) and the year range of a calendar-type date field. Text the browser cannot read as a value (letters in a number field, a half-typed date or time) is reported under the field as well.
* Fixed: After a validation error, the confirmation screen or the completion message appeared, the page did not always scroll to it — the first error could be left above the visible area. The position is now set with `scroll-margin-top` (100px unless your theme sets its own), and in HTML-template forms the page scrolls to the field itself rather than to the message below it.
* Fixed: The "Validation message" of a required field was ignored in forms that use an HTML template; the default "… is required" was shown instead.
* Fixed: In HTML-template forms without an error placeholder, the error of a checkbox, radio or acceptance field was inserted inside the label of the last choice. It is now placed after the whole group.
* Fixed: An optional number field left empty was saved, emailed and sent to webhooks as `0`. It is now empty, as on the confirmation screen. If a webhook receiver or a script of yours relies on `0`, please adjust it.
* Fixed: A value of `0` was shown as "-" on the confirmation screen.
* Fixed: Opening a field in the form editor and saving it removed validation rules that have no input in the editor — the pattern and minimum length set by the MW WP Form migration tool, and the maximum length of text fields.
* Fixed: In forms embedded with JavaScript, the values of fields made of several inputs were not sent — phone numbers in three boxes, postal codes in two boxes, dates as year / month / day dropdowns, names and kana in separate boxes, and address fields. When such a field was required, the form could not be submitted at all. They are now sent, shown on the confirmation screen and saved as in forms placed on a page.
* Fixed: The value of an address field was missing from emails and completion messages: `{all_fields}` and the default email bodies showed the label with nothing after it, and the `{field:…}` tag of an address field was empty. The address is now output on one line, in the order shown on the confirmation screen. The tags of the individual parts (such as `{field:address_city}`) work as before.
* Fixed: The value of an address field was missing from the CSV export of a single form (its column was empty) and from webhook payloads (the field was not included). Both now carry the address on one line, as in emails. The number of CSV columns does not change.
* Fixed: In a confirmation screen HTML template, `[fplant_value name="…"]` for an address field showed the text for empty fields ("-") even when the address had been entered. It now shows the address as the standard confirmation screen does.
* New: "Text for Empty Fields" (confirmation screen settings): the text shown on the confirmation screen for fields left empty. The default stays "-"; leave it blank to show nothing.
* New: Select fields can turn off the empty first option ("Show an empty option at the top"). When turned off, the first option is selected initially.
* New: Text, email and URL fields can convert full-width alphanumeric characters (Ａ-Ｚ, ａ-ｚ, ０-９) to half-width as they are entered ("Convert full-width alphanumeric characters to half-width").
* New: "Format Error Message" for email, URL, phone number, postal code and number fields, and a minimum length with its own message for text and textarea fields.
* New: "Button Tag" (layout settings). Outputs the submit, back and confirmation-screen submit buttons as `<input type="submit">` instead of `<button>`, for themes whose CSS is written for `input[type="submit"]`.
* New: MW WP Form compatibility mode (layout settings), for forms migrated from MW WP Form. The form gets MW WP Form's class names — `mw_wp_form` with `mw_wp_form_input` / `mw_wp_form_confirm` / `mw_wp_form_complete` on the wrapper, `error` on messages, `mwform-checkbox-field`, `horizontal-item` and so on around choices — and the IDs of choices count from 1, so the CSS your theme has for MW WP Form keeps applying.
* MW WP Form migration: You can now choose the layout of the migrated form — Form Plant's standard design (as before), or "Keep the original layout", which turns on the converted HTML templates, sets the design to "None", turns on compatibility mode and keeps the button tag.
* MW WP Form migration: Fixed choices written as `value:label` being read the wrong way round (`children="1:Yes,2:No"` showed "1" and "2"). `post_raw` and `::` are handled as MW WP Form does.
* MW WP Form migration: Migrated fields now carry MW WP Form's own error messages. The "Save inquiry data in database" setting, the checkbox separator (`,`), the full-width to half-width conversion and the position of error messages (right after each field) are carried over, the `minlength` rule is migrated, and a hidden field's value is no longer shown on the confirmation screen. Rules and settings that cannot be migrated (the `eq` rule, checkboxes checked by default) are reported in the migration log. Forms that were already migrated are not changed.
* Developer: New `fplant_validation_message_date` filter. `fplant_validation_message_number` is also called with `type => 'step'`.

= 1.5.3 =
* Fixed: Percent-encoded characters were removed when a form or a submission was saved. A redirect URL such as `https://example.com/%e3%83%96%e3%83%ad%e3%82%b0/` (a page with a non-ASCII name) was stored as `https://example.com//`, and a URL pasted into a text or textarea field lost the same part. Password fields were affected too: a password containing `%` followed by two hexadecimal characters was stored and sent altered. Values that were already saved without those characters cannot be restored — please re-enter the redirect URL, the `[fplant_complete]` fallback URL and webhook URLs that contain such characters.
* Fixed: A click could be lost when a validation message appeared or disappeared at that moment — for example pressing the submit button while a required field above it was still empty, or right after correcting a field that showed an error. The message is now updated after the click has been delivered.
* Fixed: Deleting a submission left its uploaded files on the server. They are now deleted together with the submission. Use the `fplant_delete_submission_files` filter to keep them.
* Fixed: With "Mask value when saving data" enabled on a password field, the first webhook delivery still carried the password as typed, while the automatic retry sent the masked value. Both now send the masked value.
* Fixed: A form using an HTML template could not be saved when the tag of a required field carried another attribute, such as `[fplant_field name="email" class="my-input"]` — the editor recognized only the bare `[fplant_field name="email"]` and reported the field as missing. Attributes in any order, single quotes and unquoted values are now recognized.
* Fixed: When a postal code field filled a prefecture shown as radio buttons, no option was selected and the value of the first option was overwritten with the looked-up prefecture, so choosing that option afterwards submitted the wrong prefecture.
* Security: The folder that stores uploaded files now gets a 32-character random name (previously 6). Existing folders and files stay where they are; new uploads go to a new folder. On servers that do not read `.htaccess` (nginx), this name is what keeps the files private.
* Security: New Site Health test "Form Plant upload protection". It requests a test file and reports when uploaded files can be opened directly by URL, with the nginx rule that blocks it.
* Security: The `.htaccess` file protecting upload folders now uses both the Apache 2.4 and 2.2 syntax, and the download link in the submission screen checks the stored file path more strictly.
* Developer: New `fplant_submission_deleted` action (after a submission and its files are deleted) and `fplant_delete_submission_files` filter. New `fplant_form_list_columns` and `fplant_form_list_column_content` filters add a column to the form list.
* Developer: New front-end helpers `window.fplant.afterPress( callback )` — runs the callback right after the click in progress, for validation that changes the layout on blur — and `window.fplant.lookupAddress( postalCode )`, the address lookup the postal code field uses, returning a Promise.

= 1.5.2 =
* Fixed: HTML fields were not rendered in iframe and JavaScript embeds. With the default layout they appeared only when the form was placed with the shortcode or the block.
* Fixed: Hidden fields were not output at all with the default layout. They worked only when placed with `[fplant_field]` in an HTML template.
* Fixed: The `allow_html` option of a setting registered through `fplant_custom_settings_fields` had no effect when the form was saved from the editor — the tags were stripped before the setting was stored. The built-in HTML settings were not affected.
* Developer: New `fplant_form_output` filter (replace the rendered form HTML or add to it; `$context` is `shortcode`, `iframe` or `rest`), `fplant_form_unavailable_message` filter (the text shown when a form does not accept submissions), and `fplant_submission_gate` filter (reject a submission with a `WP_Error` after validation and right before it is saved — for capacity limits, duplicate entries, or a check against an external service).
* Developer: New `fplant_layout_field_types` filter with `FPLANT_Field_Manager::get_layout_field_types()` / `is_layout_type()`. A field type registered as a layout type holds no value, so it is skipped by validation, CSV export, emails, `{all_fields}`, webhooks and the email tag list, and is rendered without a label or error area — the treatment the built-in HTML field already had.
* Developer: New `fplant_html_setting_keys` filter with `FPLANT_Form_Manager::get_html_setting_keys()` — the form settings whose value may contain HTML. `fplant_form_is_submittable` now receives a third `$is_preview` argument, true for a validation-only submission from the form preview.
* Developer: New front-end API `window.fplant.validateField( formId, fieldName )` (validate a single field and show its error), and a new `fplant:validationError` event (`detail.source` is `client` or `server`) that fires even when the HTML template contains no `[fplant_errors]` element.
* Developer: New style-only class `fplant-submit-button-style`. A button carrying it gets the same appearance as the submit button, including the design presets and the Design adjustments settings. It adds no behavior.

= 1.5.1 =
* Security: Fixed an issue where a crafted submission to a form with an optional file upload field could attach an arbitrary server-side file to the admin notification email. File information is now produced only by the upload handler, and outgoing attachments are restricted to the plugin's own upload directory (`wp-content/uploads/fplant_uploads/`). Sites using a file upload field should update.
* Fixed: Date (dropdown) fields lost their value. The three selects never combined into the submitted value, so a required date dropdown could not be submitted at all and an optional one was saved empty. Existing forms work again after updating; no settings change is needed.
* Fixed: The file size limit checked in the browser was always 2MB regardless of the field's setting, so a file larger than 2MB was rejected before upload even when a larger limit was configured.
* Fixed: A file chosen in a disabled file field (for example one hidden by an add-on) is no longer uploaded.
* Fixed: Postal code fields with no address auto-fill configured no longer call the external postal code lookup service — the result was being discarded.
* Developer: Form output now keeps `data-*` and the common `aria-*` attributes on form controls, allows the `<template>` tag, and can be extended with the new `fplant_allowed_form_html` filter. The two Fixed items above were caused by these attributes being stripped.
* Developer: New `fplant_submission_detail_value_html` filter (replace one value cell in the submission detail) and `fplant_admin_email_attachments` filter (attach extra files, restricted to the plugin's upload directory). The submission file download endpoint accepts optional `row` / `sub` parameters for files inside structured values. `fplant_format_submission_value` now also receives the submission ID, and the all-forms CSV export passes field definitions.
* Developer: A field whose type is not registered — for example when the add-on that provided it is deactivated — is now skipped by validation and not saved, instead of blocking submissions, and the field editor keeps its type instead of clearing it. `FPLANT_Template_Loader::get_allowed_field_types()` returns the effective list.
* Developer: `FPLANT_Validator::validate_field_type()` / `validate_file()` and `FPLANT_Submission_Manager::upload_file_entry()` are now public so add-ons can reuse the built-in validation and upload handling for their own sub-fields.

= 1.5.0 =
* New: Completion screens now expand the same tags as emails — `{submission_id}` (use it as a reference number), `{field:field_name}`, `{all_fields}`, `{form_title}` and the other system tags work in the success message and the completion page HTML. Password values are always masked there.
* New: `[fplant_complete id="123"]` shortcode. Redirect to a thank-you page and still show the completion screen (reference number, submitted values) there. Enable "Use the completion shortcode on the redirect page" in the form's redirect settings. The completion screen appears only right after a submission (once; not on reload), and visitors who open the page directly are sent back to the page that contains the form (or a URL you specify), so conversion tags on the thank-you page fire only after a real submission. The Form Plant block offers it as "Form name (Completion)".
* New: The success message and completion page HTML settings now list the value tags of the form's own fields.
* Fixed: iframe and JavaScript embeds now render the same completion screen as the shortcode / block (template values, tags, and extension filters were skipped on the embed API).
* Fixed: The `{field_name}` shorthand tag now masks password values when "mask in emails" is enabled, the same as `{field:field_name}`.
* Developer: `fplant_submission_result` filter (switch the completion action based on the submitted data) and `fplant_display_fields` filter (drop fields from the confirmation screen and `{all_fields}` for a submission), both required by Form Plant Pro. `FPLANT_Email_Handler::replace_tags()` is now public static. New `fplant_complete_shortcode_html` and `fplant_complete_token_ttl` filters.

= 1.4.1 =
* New: WordPress shortcodes are now expanded in the confirmation screen HTML template, the same as in the input screen HTML template. Shortcodes typed into form fields by visitors are shown as plain text and never executed.
* New: The `fplant_template_values` filter (`{{key}}` placeholders) now also works in iframe and JavaScript embeds — previously it only worked for forms placed with the shortcode or block.
* New: Prefill fields from a post via URL. With "Allow initial values from URL parameters" enabled, open the form page with `?post_id=123` and a field whose default value is `{post_title}`, `{post_name}`, `{post_date}`, `{post_excerpt}`, `{post_content}`, `{ID}` or `{your_custom_field}` is prefilled from that post (equivalent of MW WP Form's querystring feature). Only publicly viewable posts are read, and protected meta (`_`-prefixed keys) is never exposed.
* Fixed: With "Allow initial values from URL parameters" enabled, an unresolved `{placeholder}` default value is no longer rendered as-is into the field.
* Fixed: Removed stray whitespace inside the submit / back / confirm button tags. On themes that style buttons with `white-space: pre-wrap` (or similar), it could shift the button label. If you have copied `templates/confirmation.php` or `templates/form-fields/submit.php` into your theme, update your copies as well.

= 1.4.0 =
* New: Webhooks. Send each submission as JSON to external services (Zapier, Make, Google Apps Script, or your own API) from the new Integrations tab. Up to 3 HTTPS URLs per form, an HMAC-SHA256 signature header (`X-FPlant-Signature`) for verification, one automatic retry on failure, delivery results shown with the saved submission, and a test-send button.
* New: Acceptance field — a consent checkbox with a linked label for privacy policy / terms agreement. Always required to submit; showing it on the confirmation screen, in emails, and in saved submissions is configurable (all off by default). When saved, the submission records the exact consent wording the user agreed to.
* Developer: Webhook customization filters — `fplant_webhook_should_send`, `fplant_webhook_payload`, `fplant_webhook_request_args`, and `fplant_webhook_allow_http`.
* Developer: Extension APIs for add-ons — new `fplant_sanitize_field_value` filter (custom field types keep array values; previously they were flattened on save), form configuration passed to `fplant_complete_message` / `fplant_redirect_url` / `fplant_success_html`, submission data passed to `fplant_admin_email_subject` / `fplant_user_email_subject`, a new front-end `fplant:fieldChange` event with public `window.fplant.getFieldValue()` / `getFormData()` accessors, and `fplant:success` now bubbles like other events.
* Developer: Structured field values for add-ons — bracket-style input names (`field[0][sub]`) are now collected as nested values on the front end (also returned by `getFormData()`), stored as JSON with the submission, and rendered as plain text through the new `fplant_format_submission_value` filter in confirmation screens, emails, CSV export, and the admin detail view.

= 1.3.0 =
* New: Redesigned field editor. Fields now open inline as an accordion with Basic / Validation / Advanced tabs, replacing the modal dialog.
* New: Field type picker with icons for faster field creation.
* New: Design adjustments. Customize the form frame, field labels, inputs, and buttons (colors, sizes, spacing, shadows) from the new Design tab with a live preview — no CSS required.
* New: Per-field descriptions. Show help text below the label, above the input, and below the input (HTML allowed), configurable on the field's Advanced tab. Text color and size are adjustable in Design adjustments.
* New: Form preview now renders in your theme context, with desktop / tablet / mobile viewport switching and zoom. Preview submissions run validation only and are never saved or emailed.
* Change: The submit button is rendered through a template and can be overridden from your theme (`form-plant/form-fields/submit.php`).
* Developer: Field types are filterable via `fplant_field_types`, and the field editor exposes an extension socket (`window.fplant.fields.registerTab`) for add-ons.

= 1.2.2 =
* Fix: The 3-part phone number and split postal code fields (added for MW WP Form migration) now follow the form's theme design. Previously the input boxes kept the plain default style and the field container's gray background and border leaked around them.
* Fix: Required phone number and postal code fields now show the red error border like other fields when submitted empty.

= 1.2.1 =
* Important: Forms now respect their publish status. Private, draft, and pending forms are no longer shown to or submittable by visitors; only users who can edit a form can preview and test-submit it. Published forms are unaffected. To restore the previous behavior, use the new `fplant_form_is_viewable` / `fplant_form_is_submittable` filters.
* New: The forms list now shows a colored status badge (published, private, draft, pending) next to each form title.
* Change: Migrating from MW WP Form now creates the new form as published with Form Plant's standard design, so it works right after placing the shortcode. The MW WP Form layout is still saved as an HTML template but is disabled by default; enable it from the layout settings to use the original layout.
* Fix: Forms embedded via iframe could not be submitted when the time-based spam check was enabled, because the form timestamp field was missing from the iframe template.
* Developer: Added `fplant_form_is_viewable`, `fplant_form_is_submittable`, and `fplant_preview_notice` filters to control front-end visibility, submission, and the editor preview notice per form.

= 1.2.0 =
* New: MW WP Form migration tool. Convert existing MW WP Form forms — fields, validation rules, admin and auto-reply mail settings, and merge tags — into Form Plant forms, with a warning report for items that need manual review. Available under Form Plant → Tools while MW WP Form is active.
* New: Custom Mail Tag field type. Embed a dynamic value (supplied via the `fplant_custom_mail_tag_value_*` filter) into the form, the saved submission, and the email body.
* New: Added rows/cols/maxlength settings for textarea fields and size/maxlength settings for email, url, and password fields in the form editor.
* Fix: Custom Mail Tag fields are now rendered on the front end so their value reaches the submission data and email.
* Fix: Validation errors are now displayed on forms that use an HTML template without a confirmation screen.
* Developer: Added filters and actions for MW WP Form-equivalent extensibility — dynamic field values/choices, custom validation, email subject/body/recipient customization and conditional skipping, post-submission integration, redirect and completion-page control, attachment save path/filename, custom form settings, and CSV export encoding.

= 1.1.1 =
* Fix: Changed the source strings in `block.json` (block description and keywords) from Japanese to English so that English-locale sites display the correct text.

= 1.1.0 =
* New: Layered spam protection — added time-based validation, IP rate limiting, disposable email domain blocking, Google reCAPTCHA v2 Checkbox, and Cloudflare Turnstile (in addition to existing honeypot and reCAPTCHA v3).
* New: Postal code lookup that auto-fills address fields for the Japanese locale, using the zipcloud API.
* New: JavaScript hook API (`window.fplant.addValidator`, `removeValidator`, and form lifecycle events) for custom validation and behavior.
* New: Password field type with optional strength meter.
* New: Form settings export/import for migration and backup.
* New: Added a Contact Form 7 style form selector block. From the block inserter, choose "Form Plant" and pick a form from the dropdown to embed it.
* New: Added REST API endpoint `GET /form-plant/v1/forms` (capability: edit_posts) used by the block editor to list available forms.
* New: Per-part required validation and custom error messages for the Name (parts) field.
* New: Unified form design settings; multiple custom CSS files can now be uploaded per form.
* New: Added design type presets and a customizable required-field marker.
* New: Split the address template into a Japanese locale version and an international version.
* New: Display a save-completion notice on the settings page.

= 1.0.0 =
* Initial release
