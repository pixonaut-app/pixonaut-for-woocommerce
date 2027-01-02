---
title: Templates
description: The plugin's templates, overriding them from a theme, their versions, and the outdated-override report.
sidebar:
  order: 7
---

All the plugin's markup comes from `templates/` in the plugin through
`wc_get_template()`, so a theme overrides a template the way it overrides a
WooCommerce one.

## Overriding a template

Copy the template to `woocommerce/pixonaut/` in your theme, keeping its path
below `templates/`: `templates/admin/notice.php` becomes
`yourtheme/woocommerce/pixonaut/admin/notice.php`. A child theme's copy wins
over its parent's. Each template's docblock lists the variables it receives
and says which ids, fields and `data-` attributes the plugin's scripts read;
keep those in your copy.

A plugin can also redirect a template with WooCommerce's
`woocommerce_locate_template` filter, which the status report below follows.

## Versions

Every template starts with an `@version` header. It changes, to the version
of the release that ships the change, whenever the template's markup or the
variables it receives change in a way a copy has to follow. A release that
leaves a template alone leaves its `@version` alone, so an override stays
current across releases until its template changes.

A `@version` is never past the next release: the next minor version while the
plugin is below 1.0.0, the next major version from then on. A unit test fails
on a template marked further ahead, because a theme's copy of it would not be
flagged when the template changed again before the plugin reached that
version. The release workflow is stricter: it builds no zip while a
template is newer than the version it releases (`pnpm release:check-templates`),
so a template changed in a patch release must say that patch version.

When you update your copy, carry the template's changes over and copy its new
`@version` with them.

## Outdated overrides

**WooCommerce > Status** lists, below WooCommerce's own report, a
*Pixonaut for WooCommerce templates* section with every template the active
theme overrides. A copy whose `@version` is older than the plugin's template,
or that has no `@version`, is flagged as out of date with both versions. The
section is part of the system report that **Get system report** copies.

## Reference

<!-- BEGIN GENERATED templates: from the @version and docblock of each file in templates/, run pnpm docs:generate -->

| Template | Version | Override in the theme | Description |
|---|---|---|---|
| `admin/attribute-query-name-field.php` | 1.12.0 | `woocommerce/pixonaut/admin/attribute-query-name-field.php` | The setting on a global attribute's add and edit screens naming the attribute in the shop's addresses, as in `?size=50x70-cm`. |
| `admin/blank-option-field.php` | 1.31.0 | `woocommerce/pixonaut/admin/blank-option-field.php` | The blank option a global attribute stands for, and the option value each of its values stands for, on the attribute's edit screen. |
| `admin/choice-price-field.php` | 1.29.0 | `woocommerce/pixonaut/admin/choice-price-field.php` | The setting on a global attribute's add and edit screens that chooses the price its options show on a product page. |
| `admin/connection-card.php` | 0.1.0 | `woocommerce/pixonaut/admin/connection-card.php` | The Pixonaut connection card on the settings page's Connection tab. |
| `admin/developer-tools.php` | 0.1.0 | `woocommerce/pixonaut/admin/developer-tools.php` | The hidden developer tools on the settings page's Connection tab. |
| `admin/low-resolution-warnings.php` | 1.4.0 | `woocommerce/pixonaut/admin/low-resolution-warnings.php` | Images of a product side's template that print below their recommended resolution at one of its print sizes, each with what the store manager can do about it. |
| `admin/notice.php` | 0.1.0 | `woocommerce/pixonaut/admin/notice.php` | An admin notice raised by Pixonaut for WooCommerce. |
| `admin/order-box.php` | 0.1.0 | `woocommerce/pixonaut/admin/order-box.php` | The Pixonaut box on the order screen: each personalised line, its proofs, where it stands and what can be done about it. |
| `admin/order-item-details.php` | 0.1.0 | `woocommerce/pixonaut/admin/order-item-details.php` | A personalised order line's details on the admin order screen: the values the customer chose for each design's fields, the line's state and its tracking, under WooCommerce's own meta. |
| `admin/page-text-box.php` | 1.53.0 | `woocommerce/pixonaut/admin/page-text-box.php` | The box in the editor of a product page's text: the page it is the text of, its own heading, and whether search engines list it. |
| `admin/picture-view-choices.php` | 1.4.0 | `woocommerce/pixonaut/admin/picture-view-choices.php` | The choices of what a product picture is drawn on: the photo the product page starts on, each photo of the side's placement, or the flat design, each a tile with its thumbnail. |
| `admin/price-example.php` | 1.23.0 | `woocommerce/pixonaut/admin/price-example.php` | The pricing rule's example under its fields on the settings page's Prices tab. |
| `admin/product-blank.php` | 1.4.0 | `woocommerce/pixonaut/admin/product-blank.php` | What the Pixonaut tab shows of a product's blank: the printshop it prints at, and which of its variants the product is. The panel draws it again when another blank is picked, before the product is updated. |
| `admin/product-fields.php` | 1.53.0 | `woocommerce/pixonaut/admin/product-fields.php` | One Pixonaut configuration's fields: the product's, in the Pixonaut tab, or a variation's, in its Pixonaut panel. |
| `admin/product-not-connected.php` | 0.1.0 | `woocommerce/pixonaut/admin/product-not-connected.php` | The next step in the product's Pixonaut tab while the store is not connected. |
| `admin/product-pages.php` | 1.53.0 | `woocommerce/pixonaut/admin/product-pages.php` | Pages, a section of the Pixonaut tab of a product that has pages: one row per page, with whether it is sold, whether search engines list it, its pin, its slug and its text. |
| `admin/product-panel.php` | 1.4.0 | `woocommerce/pixonaut/admin/product-panel.php` | The Pixonaut tab of the product data box. |
| `admin/product-picture.php` | 0.1.0 | `woocommerce/pixonaut/admin/product-picture.php` | Where a personalised product's or variation's image is set: a line on its Pixonaut picture, and beside an image of the store's own, the link that puts the picture back. |
| `admin/product-prices.php` | 1.27.0 | `woocommerce/pixonaut/admin/product-prices.php` | Prices, a section of the Pixonaut tab of a product printed on a blank: what the printshop charges for each variation, its price and margin, the parts of the store's pricing rule the product changes, whether its prices change by themselves, and the buttons that read the costs again and apply the rule. |
| `admin/product-regenerate.php` | 1.4.0 | `woocommerce/pixonaut/admin/product-regenerate.php` | The Regenerate in background and Regenerate now buttons in the Pixonaut tab, under Product images as Draw again, a spinner while the pictures are drawn in the background, and the line saying how the drawing went. Regenerate now asks for confirmation and shows its progress in a dialog (`admin/regenerate-now.php`); it stays on while the background drawing runs, so pictures stuck in the queue can be drawn right away. |
| `admin/product-showcase-images.php` | 1.4.0 | `woocommerce/pixonaut/admin/product-showcase-images.php` | The product images field in the Pixonaut tab: a card per picture the product can show, each with a thumbnail of it. The template's showcase sets are ticked to be the product's images, each drawn on a photo of the blank or as the design alone; the template's own picture, drawn with its defaults, is shown while none is ticked. |
| `admin/product-side.php` | 1.4.0 | `woocommerce/pixonaut/admin/product-side.php` | One side in the Pixonaut tab's sides repeater. |
| `admin/product-themes.php` | 1.53.0 | `woocommerce/pixonaut/admin/product-themes.php` | Themes, a section of the Pixonaut tab of a product whose templates have themes or layouts: each one, whether the product sells it, and a box to stop selling it or sell it again. |
| `admin/product-variant-pairing.php` | 1.4.0 | `woocommerce/pixonaut/admin/product-variant-pairing.php` | Which blank variant each variation of a variable product is, in the product's Pixonaut tab: one row per variation, unpaired ones first. |
| `admin/product-variant.php` | 1.4.0 | `woocommerce/pixonaut/admin/product-variant.php` | The blank variant field of a product or variation personalised on a blank. |
| `admin/product-variation-pictures.php` | 1.15.0 | `woocommerce/pixonaut/admin/product-variation-pictures.php` | The Picture for every variation choice in a variable product's Pixonaut tab, under Product images: as the store-wide setting, on or off. When it changes, the plugin's script asks the cost route what the change does to the shop's storage and shows it under the choice; past the warning, it shows the confirmation box, which must be ticked to save it on. |
| `admin/product-variation-plan.php` | 1.27.1 | `woocommerce/pixonaut/admin/product-variation-plan.php` | Variations from the blank, above a variable product's variations: the blanks its variations are printed on, the attribute value that picks each, the options of each no attribute offers, and Preview and Generate, with what they found or did. |
| `admin/product-variation.php` | 1.9.4 | `woocommerce/pixonaut/admin/product-variation.php` | A variation's Pixonaut panel, below its attributes in the Variations tab. |
| `admin/product-views.php` | 1.4.0 | `woocommerce/pixonaut/admin/product-views.php` | The views a product is shown in on its page, each a tile with its photo, and the one the designer opens on, as a closed section of the Pixonaut tab. The panel draws it again when another blank is picked, before the product is updated. |
| `admin/regenerate-now.php` | 0.1.0 | `woocommerce/pixonaut/admin/regenerate-now.php` | Regenerate now's dialog, on the products list and the product screen: the confirmation before the pictures are drawn, then each product's progress while they are. |
| `admin/split-attribute-field.php` | 1.12.0 | `woocommerce/pixonaut/admin/split-attribute-field.php` | The setting on a global attribute's add and edit screens choosing how the shop lists its values by default: a card per value always, a card per value only while a filter chooses one, or no card per value. |
| `admin/split-card-looks.php` | 1.12.0 | `woocommerce/pixonaut/admin/split-card-looks.php` | Each value's card in the shop, under the "Cards in the shop" menu on a global attribute's row in the product's Attributes tab: a title and an image of its own. Shown while the row's choice lists the attribute's values as their own products. A product listed by several attributes has a card per combination of their values, on the row of the combination's last value. |
| `admin/split-listing-control.php` | 1.53.0 | `woocommerce/pixonaut/admin/split-listing-control.php` | The control on a global attribute's row in the product's Attributes tab choosing how the shop lists the attribute's values: Auto (as the attribute does), a card per value always, a card per value only while a filter chooses one, or no card per value. |
| `admin/status-report.php` | 0.1.0 | `woocommerce/pixonaut/admin/status-report.php` | The Pixonaut for WooCommerce section of WooCommerce > Status: the plugin's templates the theme overrides. |
| `admin/swatch-names-field.php` | 1.4.0 | `woocommerce/pixonaut/admin/swatch-names-field.php` | The setting on a global attribute's add and edit screens that shows or hides its values' names beside its colour and picture swatches. |
| `admin/term-price-rule.php` | 1.27.0 | `woocommerce/pixonaut/admin/term-price-rule.php` | The pricing rule's parts on the screens that add and edit a value of a global product attribute: what the value changes for every variation with it, in every product. |
| `admin/theme-sales.php` | 1.53.0 | `woocommerce/pixonaut/admin/theme-sales.php` | Pixonaut → Sold by theme: what the shop sold in each theme over a period, and the addresses of the shopping feeds of the products' pages. |
| `admin/theme-screen.php` | 1.53.0 | `woocommerce/pixonaut/admin/theme-screen.php` | A theme's screen: the fields on the screens that add and edit a value of the Theme attribute (pa_tema), which names one of the workspace's themes, such as Havet. |
| `admin/upgrade-notice.php` | 0.1.0 | `woocommerce/pixonaut/admin/upgrade-notice.php` | The warning under a major update of Pixonaut for WooCommerce in the plugins list. |
| `admin/variation-picture-view.php` | 1.2.0 | `woocommerce/pixonaut/admin/variation-picture-view.php` | In a personalised variation's options, what its image is drawn on: as its product's image, or one of the photos of the blank for its side. |
| `admin/variation-price-rule.php` | 1.27.0 | `woocommerce/pixonaut/admin/variation-price-rule.php` | "Own price rule", a closed section on a variation of a product priced from its printshop cost: the parts of the pricing rule this variation changes. |
| `admin/variation-print-size.php` | 1.4.0 | `woocommerce/pixonaut/admin/variation-print-size.php` | In a personalised variation's options, the print size of each of its product's personalised sides: as the product sells it (on a blank whose print areas change with an option, the area of the variation's blank variant), or a size of the variation's own, without overriding the rest of its setup. |
| `cart/proof-thumbnail.php` | 0.1.0 | `woocommerce/pixonaut/cart/proof-thumbnail.php` | A personalised cart line's image: the customer's design on the product (its proof alone for a product on no blank), in place of the product's. |
| `emails/changes-link.php` | 0.1.0 | `woocommerce/pixonaut/emails/changes-link.php` | The "edit your design" email: a link that opens a design again for the changes the customer asked for on its proof. |
| `emails/changes-requested.php` | 0.1.0 | `woocommerce/pixonaut/emails/changes-requested.php` | Email to the store about a customer who asked for changes to a proof. |
| `emails/deadline-passed.php` | 0.1.0 | `woocommerce/pixonaut/emails/deadline-passed.php` | Email to the store about a proof whose deadline passed without the customer's answer. |
| `emails/design-approved.php` | 0.1.0 | `woocommerce/pixonaut/emails/design-approved.php` | The "design approved" email. |
| `emails/margin-floor.php` | 1.29.0 | `woocommerce/pixonaut/emails/margin-floor.php` | Email to the store naming prices whose margin fell below its lowest margin. |
| `emails/needs-attention.php` | 0.1.0 | `woocommerce/pixonaut/emails/needs-attention.php` | Email to the store about a personalised item that needs attention. |
| `emails/parcel.php` | 1.31.0 | `woocommerce/pixonaut/emails/parcel.php` | A parcel in an email to the customer: its items, how many of each, and its tracking. |
| `emails/part-shipped.php` | 1.31.0 | `woocommerce/pixonaut/emails/part-shipped.php` | Email to the customer about a parcel of personalised items that shipped before the rest of the order. |
| `emails/plain/changes-link.php` | 0.1.0 | `woocommerce/pixonaut/emails/plain/changes-link.php` | The "edit your design" email, as plain text. |
| `emails/plain/changes-requested.php` | 0.1.0 | `woocommerce/pixonaut/emails/plain/changes-requested.php` | Plain text email to the store about a customer who asked for changes to a proof. |
| `emails/plain/deadline-passed.php` | 0.1.0 | `woocommerce/pixonaut/emails/plain/deadline-passed.php` | Plain text email to the store about a proof whose deadline passed without the customer's answer. |
| `emails/plain/design-approved.php` | 0.1.0 | `woocommerce/pixonaut/emails/plain/design-approved.php` | The "design approved" email, as plain text. |
| `emails/plain/margin-floor.php` | 1.29.0 | `woocommerce/pixonaut/emails/plain/margin-floor.php` | Plain text email to the store naming prices whose margin fell below its lowest margin. |
| `emails/plain/needs-attention.php` | 0.1.0 | `woocommerce/pixonaut/emails/plain/needs-attention.php` | Plain text email to the store about a personalised item that needs attention. |
| `emails/plain/parcel.php` | 1.31.0 | `woocommerce/pixonaut/emails/plain/parcel.php` | A parcel in a plain text email to the customer: its items, how many of each, and its tracking. |
| `emails/plain/part-shipped.php` | 1.31.0 | `woocommerce/pixonaut/emails/plain/part-shipped.php` | Plain text email to the customer about a parcel of personalised items that shipped before the rest of the order. |
| `emails/plain/proof-expired.php` | 0.1.0 | `woocommerce/pixonaut/emails/plain/proof-expired.php` | The "cancelled after deadline" email, as plain text. |
| `emails/plain/proof-ready.php` | 0.1.0 | `woocommerce/pixonaut/emails/plain/proof-ready.php` | The "proof ready" email, as plain text. |
| `emails/plain/proof-reminder.php` | 0.1.0 | `woocommerce/pixonaut/emails/plain/proof-reminder.php` | The proof reminder email, as plain text. |
| `emails/plain/tracking-changed.php` | 1.31.0 | `woocommerce/pixonaut/emails/plain/tracking-changed.php` | Plain text email to the customer about tracking added or corrected after personalised items shipped. |
| `emails/proof-expired.php` | 0.1.0 | `woocommerce/pixonaut/emails/proof-expired.php` | The "cancelled after deadline" email: a line whose proof the customer did not approve by the deadline was cancelled. |
| `emails/proof-ready.php` | 0.1.0 | `woocommerce/pixonaut/emails/proof-ready.php` | The "proof ready" email: links to the proof pages of a line's designs. |
| `emails/proof-reminder.php` | 0.1.0 | `woocommerce/pixonaut/emails/proof-reminder.php` | The proof reminder email: links to the proof pages of a line's designs again, and on the last reminder, what happens at the deadline. |
| `emails/tracking-changed.php` | 1.31.0 | `woocommerce/pixonaut/emails/tracking-changed.php` | Email to the customer about tracking added or corrected after personalised items shipped. |
| `order/line-picture.php` | 0.1.0 | `woocommerce/pixonaut/order/line-picture.php` | A personalised order line's picture: the customer's design on the product, on the order received page, in My Account and in order emails. |
| `order/proof-links.php` | 0.1.0 | `woocommerce/pixonaut/order/proof-links.php` | Under a personalised order line waiting for the customer's approval, on the order received page and in My Account: a link to each of its proof pages, where the customer approves the design, rejects it or asks for changes. |
| `storefront/button.php` | 0.1.0 | `woocommerce/pixonaut/storefront/button.php` | The Personalise button, in a personalised product's add-to-cart form, directly before WooCommerce's add-to-cart button and in its classes, in its place. |
| `storefront/design-gallery.php` | 0.1.0 | `woocommerce/pixonaut/storefront/design-gallery.php` | The customer's design in the place of the product image, with one picture per side, in the classes of WooCommerce's gallery. |
| `storefront/form-placeholder.php` | 1.2.1 | `woocommerce/pixonaut/storefront/form-placeholder.php` | One side's form as the designer draws it, printed before the SDK runs. |
| `storefront/form.php` | 1.31.0 | `woocommerce/pixonaut/storefront/form.php` | The personalisation form, at the top of a personalised product's add-to-cart form. |
| `storefront/in-cart.php` | 0.1.0 | `woocommerce/pixonaut/storefront/in-cart.php` | An item that is in the cart, in place of the add-to-cart form on its product page: its options and quantity, a button changing its design, a button to the cart and a link to make another. |
| `storefront/personalised-notice.php` | 0.1.0 | `woocommerce/pixonaut/storefront/personalised-notice.php` | The soft note above the add-to-cart row saying this is the customer's design, with a button changing it. |
| `storefront/preview.php` | 1.17.0 | `woocommerce/pixonaut/storefront/preview.php` | The live preview of a personalised product, in place of its gallery. |

<!-- END GENERATED templates -->
