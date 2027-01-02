---
title: Product page
description: The inline designer's markup, template overrides, and its JavaScript hooks and events, and the Personalise button's round trip to the hosted designer.
sidebar:
  order: 8
---

On a product that personalises inline (see the merchant guide's
[Product page layouts](../../merchant/layouts/)), the plugin prints two templates and loads one script and one
stylesheet. A product on the Personalise button layout gets the button
described at the end of this page. Nothing is printed or loaded for any other
product.

## Markup

| Template | Printed | Holds |
| --- | --- | --- |
| `storefront/preview.php` | In place of the gallery: the classic `woocommerce_show_product_images`, or the output of the `woocommerce/product-image-gallery` or `woocommerce/product-gallery` block (product from the block's `postId` context) | `.pixonaut-preview` with a `.pixonaut-preview__frame` per side holding `#pixonaut-preview-<side>`, a `.pixonaut-spinner[role=status]` over it (label `designer_loading`), the mark target `#pixonaut-mark-<side>` under it and, on a blank whose views the page could read, the views strip `#pixonaut-views-<side>` (the script makes that element under the mark where the page printed none, so the views are always drawn under the preview); then `.pixonaut-preview__images`, hidden, holding the product's featured and gallery images (see [A designer that cannot load](#a-designer-that-cannot-load)), and `p.pixonaut-preview__note` (label `preview_note`). See [Server-rendered layout](#server-rendered-layout) |
| `storefront/form.php` | At `woocommerce_before_add_to_cart_button`, inside the add-to-cart form | `.pixonaut-form` with `#pixonaut-form-<side>` per side, the mount options in `data-pixonaut-mounts`, the blank variant in `data-pixonaut-variant` (see [Views and variants](#views-and-variants)) and a book's pages in `data-pixonaut-page-count` (see [Page count](#page-count)) or, on a variable product, `data-pixonaut-variations` (see [Variations](#variations)), a `.pixonaut-form__placeholder` (`storefront/form-placeholder.php`) in each `#pixonaut-form-<side>` and the server's reads in `script.pixonaut-reads` (see [Server-rendered layout](#server-rendered-layout)), and a hidden `pixonaut_designs[<side>]` field per side; in the checkbox approval mode, `.pixonaut-approval` with the `pixonaut_approve` box (`.pixonaut-approval__box`) in its `label` a `.pixonaut-approval__proof` button per side (`data-pixonaut-side`), the label's linked word (a label that links none has them after it instead, under a block theme with its button class, as the side tabs) and an empty, hidden `p.pixonaut-approval__error[role=alert]` (see [Checkbox approval](#checkbox-approval)); with more than one side, the side tabs (see [Sides](#sides)); the theme presets in `data-pixonaut-look` (see [Theme look](#theme-look)) and, on a page printed at its opening variation's price, the product's own price in `data-pixonaut-product-price` and the attribute values the printed price is for in `data-pixonaut-opening-choice` (see [Price](#price)) |

Override either by copying it to `yourtheme/woocommerce/pixonaut/storefront/`.
Keep the ids and the fields: the script mounts each side's preview into
`#pixonaut-preview-<side>` and its form into `#pixonaut-form-<side>`, and
writes each side's proof token into `pixonaut_designs[<side>]`, the field
add to cart reads (a side printed as pages into a field per page, see
[Page count](#page-count)). A theme with no gallery to replace gets the preview above
the form, and the views above the form too.

### Server-rendered layout

The page is printed at the layout the designer ends up with, so it does not
move when the designer starts. For each side the server reads what the SDK
opens with (`GET /v1/templates/{id}`, and with a blank
`GET /v1/templates/{id}/constraints`, `GET /v1/blanks/{id}/mockups` and
`GET /v1/blanks/{id}/variants`), with the integration key, cached for five
minutes like the product screen's catalogue reads. Past those minutes a copy
serves for up to an hour while a new answer is read after the page is sent,
and an Action Scheduler job (`pixonaut_wc_warm_server_reads`,
`Storefront\ServerReadsWarmUp`) reads each answer again 15 minutes before
its copy runs out, for as long as a page asked for it in the last three days,
so the first visitor after a quiet hour waits on no read. The template is read in
the mount's `locale` (`?lang=`), else in the workspace's default language,
as the designer would show it. The blank's reads name its options and views
in the designer's language (`?lang=`: the mount's `locale`, else the
template answer's `workspaceLanguage`, else the workspace's default
language as the store last read it). From them it prints:

- the preview at the aspect ratio of the photo the side opens on (each
  photo's `width` and `height`, for the product's variant and starting view;
  the template's ratio on the Design view or without a blank, the design's
  `printSize` on a page that edits a design, a square while none is known), set as `--pixonaut-preview-ratio` and
  `--pixonaut-preview-aspect` on `.pixonaut-preview__frame`;
- the views strip, under a `.pixonaut-views__count` heading counting the
  views, a `.pixonaut-views__view` per view of the side's placement the
  product is shown in, and the Design view, each a square 64px across on a
  row up to 520px wide and 84px on a wider one, as the SDK draws them; the
  row scrolls sideways once it is full. Only photos the
  SDK can draw count, those with a `mount`: a view whose photos are still
  uploading, or have no print area marked, is left out of the strip and of
  the starting ratio;
- the form as the SDK draws it, from `storefront/form-placeholder.php`, a
  side's arrangement (`formGroups`) applied: its groups renamed and in its
  order, as `ArrangedSteps` works them out; the
  print size picker (with more than one size, unless the side mounts with
  `showPickers: { size: false }`: see
  [Views and variants](#views-and-variants)), the steps, and each field as
  a `.pixonaut-placeholder__field` with the control the SDK picks for it in
  `data-pixonaut-type`, drawn as the SDK draws it, in its colours and at its
  size: `image` (the upload button, or the picture tiles with the upload
  tile after them, "No picture" first when the picture may be left out),
  `crop` (the zoom slider, Move picture and Reset), `tiles` (a font's, a
  fit's or a shape's choices, in `data-pixonaut-tiles`, "None" first for a
  shape the author allows none of), `select` (a menu holding every offered
  value with the default selected, or a stand-in for the SDK's drawn list of
  more than eight fonts or shapes),
  `gradient` (a colour control per colour along it), `color` and `palette`
  (round swatches, the chosen entry's name beside the label, and Custom…
  with the customer's own colour where the palette offers any colour),
  `number` (a slider at the default), `text` and `text-lines` (a box
  holding the default text, with the character count and its limit), and
  `scale` and `move` for a layer's size slider and the hint to drag it,
  which the SDK adds. The words the SDK writes in its own format (a
  slider's value and ends, but for a crop's zoom, and a CMYK colour's hex)
  are left out until it does; the rest are in the designer's language (the
  mount's `locale`, else the template's workspace's default language),
  whatever the page's. The form in steps prints the stepper on its first
  step, Back and Next, with the short counter ("1 of 2") and no step names
  where the stepper is narrower than 320px, as the SDK draws it; one that
  opens on the product's options (see
  [Options and the cart row in the form](#options-and-the-cart-row-in-the-form))
  prints that step, titled Options, and its print size picker alone.
  The side's accent colour, when the store sets one, is in
  `--pixonaut-accent` on `#pixonaut-form-<side>`.

A theme can hold the preview at a fixed height by setting
`--pixonaut-preview-height` on `.pixonaut-preview` (or any ancestor): the
SDK then draws the preview fitted and centred inside it, and switching
view, variant, side or photo never changes its size. Without it the
preview takes the photo's aspect ratio at the full width, at most as wide
as keeps its picture in the window: from 768px wide, `.pixonaut-preview__frame`
is held to the width that makes the picture as tall as the window below
`--pixonaut-preview-top` (where the script measures the preview starts, at
load, on resize and whenever the page's box changes, such as a web font
above it loading; where it rests in the page, so a theme may keep the
preview or its column in view beside a long form with `position: sticky`),
less 24px and at least 320px, and centred; under
768px, to the width that makes it 80vh tall, so a 5:7 design spans a phone's
width, and only a taller one narrows. Under 768px the preview stays at the top
of the screen (`position: sticky`) only while the whole `.pixonaut-preview`
takes at most 45% of the screen's height, which the script measures and marks
with `data-pixonaut-pinned`, against what an open keyboard leaves of the screen
(the visual viewport) too; a taller one scrolls away with the page, so the
form stays reachable with the keyboard open. The views strip under it may
run below the fold. Both take the shape the SDK drew once it has, which the
script sets as `--pixonaut-preview-drawn-aspect` on the frame and follows as
a view or variant of another shape is shown. The designer says that shape
itself (the first view's, kept until a view more than 10% from it is shown),
so a theme that holds previews at `--pixonaut-preview-height` has it on the
frame too, and can hold the frame at the picture's shape with it:
`--pixonaut-preview-height: calc( 100cqi / var( --pixonaut-preview-drawn-aspect, var( --pixonaut-preview-aspect, 1 ) ) )`
on a frame that is a size container. A side on no blank
(`data-pixonaut-shape="template"` on its `.pixonaut-preview__frame`) has no
photos and keeps its template's aspect ratio either way: under a fixed height
it is as wide as that height takes at the template's ratio, at most the full
width, and centred. A variation that moves the side onto no blank marks the
frame so, at its starting print size's ratio, and one that moves it back onto
a blank gives it the shape the page printed. Where the workspace shows
"Powered by Pixonaut", the SDK draws it into `#pixonaut-mark-<side>`
(`.pixonaut-preview__mark`, the designer's `markTarget`), under the
preview's element and outside any border or shadow a theme gives it:
unless the template read's `poweredBy` is `false`, the frame is marked
`data-pixonaut-mark` and the mark target keeps the mark's 26px
(`--pixonaut-preview-mark`) from the first paint. A theme's copy of the
template from before 0.5.0 has no mark target: the script makes one under
the side's `.pixonaut-preview__stage` when it mounts. Every height above counts
the mark in, so the picture is that much shorter. Once the preview is
drawn, the script marks or unmarks the frame by whether the SDK drew the
mark, where the page could not read the template and guessed. The views strip
keeps `--pixonaut-views-gap` (12px by default) above it, the SDK's own
custom property, which the printed strip follows too.

The answers go into the form as `script.pixonaut-reads` (JSON by side key,
each answer as Pixonaut sent it), stamped with when the page was made in
`data-pixonaut-read-at`. Where the SDK's global has `createDesigner`, the
script mounts each side from those reads with `createDesigner({
previewTarget, formTarget, viewsTarget, template, placement, blank, values,
ui })` (with `markTarget` too), which makes none of those reads again. SDK 0.7.0's script exposes
every export on its global; on 0.6.0's, which has no `createDesigner`, the
split `mount()` reads them in the browser. An SDK before 0.6.0 would ignore the form and views
targets of `createDesigner` rather than refuse them, so it is never used
there. Either way, each of the three targets holds a placeholder (the
preview's is an empty `.pixonaut-preview__placeholder`), so the SDK draws
into hidden layers and replaces them once it can: the form as soon as it is
built from the template, ahead of the preview (SDK 0.16.0 is the first to do
so), the preview and the views strip when the preview shows its photo and
design. An empty preview target would be
drawn into directly, its photo and credit moving as they load. A failed
mount leaves the placeholders in place.

Reads more than 30 minutes old, as a full-page cache can serve, are left to the browser too: the photo links in them expire. When a
read fails, the side is printed without them, and product pages make no
reads for a minute, so an outage does not hold every page up.

A variation that mounts a side on another template, blank or placement has
no reads in the page. Once the page's first side is shown and the page is
idle, the script asks `GET /wp-json/pixonaut/v1/storefront/reads-ahead?product=<id>`
(with `printed[]=<templateId>|<blankId>|<placementId>` for each target the
page printed reads for) for the server's reads of the others, at most six,
and a side mounted again on one of them starts from them as above. The
answer holds each of Pixonaut's answers once, under `parts`, and each of
its `targets` names its template, placement and blank reads by their index
there, as targets often share a template or a blank. It is compressed with
gzip when the browser takes it and carries a weak `ETag` with `Cache-Control:
public, no-cache`, so a browser holding it is answered `304`. The route
answers only a published product without a password, and the script lets
its reads go after the same 30 minutes, asking again at the next mount.

The spinner shows until the side's design is drawn, when the script marks
its `.pixonaut-preview__frame` `is-drawn` (once the SDK has replaced the
preview's placeholder, after the mount resolves), or its mount failed (or the SDK
did not load, which marks every side). A drawn side's preview drops the
printed ratio, so what the SDK draws sizes it from then on. While an add
to cart is under way, its button carries `.pixonaut-busy`, `aria-busy` and
`aria-disabled`, and is disabled once the form is sent on.

### Sides

A product with more than one side gets side tabs at the top of the form: a
`.pixonaut-tabs` element with `role="tablist"` (named by the `sides` label)
and a `.pixonaut-tabs__tab` button per side, `#pixonaut-tab-<side>`, named
after the side and carrying `data-pixonaut-side`. Each `#pixonaut-form-<side>`
is its tab's `tabpanel`. Every part of a side carries `data-pixonaut-side`:
its form, its preview and, in the checkbox approval mode, its proof button.
The script shows the selected side's parts and sets `hidden` on the others';
the templates print the first side shown and the rest hidden. The tabs
follow the WAI-ARIA tabs pattern: the arrow keys, Home and End move between
them and select the tab they reach, and only the selected tab is in the tab
order. Under a block theme the tabs carry its button class
(`wc_wp_theme_get_element_class_name( 'button' )`, `wp-element-button`), so
they and the proof buttons are drawn as the theme's buttons rather than left
to the browser.

Every side mounts its own designer, and add to cart approves each one. When
a side cannot be approved, nothing is sent, the form shows `design_failed`
and that side's tab is selected; a side approved meanwhile keeps its
approval until its design changes. The line in the cart holds one design
per side, and the printshop order carries one print per side, the first
side's leading.

A design refused for its fields shows `design_fields_to_change` instead,
with `%s` replaced by the labels of the fields to change, each once, joined
for the side's locale ("Photo, Name and Class"). The SDK refuses it before
sending anything when a field that must be changed still holds its default,
or a required field is empty, and Pixonaut refuses it with 422
`constraint_violation` for what the SDK could not tell; either way `approve()`
rejects with a `PixonautApiError` carrying `violations`, and the SDK marks
each field in the form. The fields are named by `getFieldTexts()`, as the
form heads them. A refusal of the print size itself, a violation of no
layer on `widthMm` or `placementId` (or under the rule `too_large`,
`wrong_ratio` or `print_size_not_area`), shows `design_size_refused` and logs
the refusal's body to the browser console. Any other refusal naming no field
the form heads shows `design_failed`.

A page shows one inline designer. The first personalised product whose
preview or form is printed claims the page; the script looks up each form
target inside that form and each preview target inside the
`.pixonaut-preview` of the same `data-pixonaut-product`. A form for another
personalised product on the same page (a second Single Product block, a
theme printing another form) shows `personalisation_unavailable` with no
targets, and a further gallery, of any product, is left as it is.

The preview is replaced only while the product can be personalised. When it
cannot (no connection, a paused one, a product flagged invalid), the gallery
stays and the form shows the `personalisation_unavailable` label.

The SDK loads when the designer comes within 200 px of the viewport, or on
the first pointer, focus or key event in it, from
`<CDN>/sdk/<version>/pixonaut.iife.js` with `integrity`, where `<CDN>` is
`https://cdn.pixonaut.app` unless the CDN base is set
([developer tools](../developer-tools/#pixonaut-addresses)),
`crossorigin="anonymous"` and no query string. See
[Content Security Policy](../csp/).

## Product pictures

While the `product_pictures` setting is on (the default), a personalised
product's or variation's image is its Pixonaut picture: a media-library
attachment written to the product's own `_thumbnail_id`, so anything that
reads the image shows it, `get_post_thumbnail_id()`, the featured-image
block, `wp_get_attachment_image`, the Store API and feeds alike. It is drawn
in the `pixonaut_wc_catalogue_picture` Action Scheduler job, from
`GET /t/{id}/mockup.png` (the first side's template on the first view of its
placement the product is shown in, with the variation's blank variant) or
`GET /t/{id}/preview.png` for a product with no blank. A variable product's
picture is drawn as one of its variations (`PicturedVariation`): the first
enabled variation WooCommerce offers that sells a variant of its blank and
agrees with the product's default attributes, else the first such
variation, with that variation's template, blank and variant, so the two
share one attachment; a product with no such variation is drawn with no
`variant`. Both take the store's
publishable key, sent with the site's origin. The product keeps the image it
has until the job ran, and while Pixonaut cannot draw it: one
`pixonaut_wc_catalogue_picture_retry` job per product queues it again after
an hour. A product in the trash or still a draft, and its variations, are not drawn: no page shows them, and publishing or restoring one draws it. One job draws a product at a time; a product that changed while it
drew is drawn again after it, and the picture drawn for what it was is not
set.

A drawing Pixonaut refuses for too many requests (`429 rate_limited`) is no
failure: every drawing of the store waits together for the `Retry-After` it
names (`PictureSlowdown`, kept in `pixonaut_wc_pictures_slowed_until`). The
drawing jobs waiting are moved to that time in one update of Action
Scheduler's table, so no job is queued again per refusal; a drawing queued
meanwhile is queued for that time; a runner sleeps through a wait shorter
than it runs and otherwise ends, and one `pixonaut_wc_catalogue_pictures_resume`
job at the end of the wait sends the runners again, or waits on when a
longer wait was noted since. The wait is read from the database each time,
not from a request's option cache, so a runner sees another's.

A product can show its template's showcase sets instead of its defaults:
`_pixonaut_showcase_images` on the product (JSON, a list of `{id, name,
kind, view?, photo?}`, `kind` `mockup` or `preview`), written by the Pixonaut tab's
**Product images** field from the sets `GET /v1/templates/{id}` lists as
`showcases`. Each set is one picture, drawn with `showcase=<id>`: the first
is the product's image, the others lead its gallery
(`_product_image_gallery`), before the store manager's own gallery images,
which are kept; a variation's image is drawn with the product's first set. A
variation whose own first side is on another template than the product's
is drawn with that template's set of the same name, else its first set, as
`GET /v1/templates/{id}` lists them (`TemplateShowcases`). A
`404 showcase_not_found` draws that picture without `showcase`, and the set
is recorded as gone in `_pixonaut_picture` for the field to say so. The
designer never receives a showcase set.

After those pictures, a product's gallery can show its other sides:
`_pixonaut_side_pictures` on the product (JSON, a list of `{side, kind}`),
written by `set-product-showcase`. Each is drawn with that side's template,
placement and value set (`valueSet=`), at most 10 pictures in all; the sides
are those of the variation a variable product is drawn as, and a side it no
longer has draws none (`SidePictures`).

What a picture is drawn on can be chosen: a set's `view` and `photo`, and
`_pixonaut_picture_view` (JSON, `{kind, view?, photo?}`) on the product for
the picture drawn without a set and on a variation for its own, written by
the **Product images** field, a variation's **Variation image drawn on** and
`set-product-picture-view`. The ids are a view and a photo of the first
side's placement as `GET /v1/blanks/{id}/mockups` lists them. A chosen photo
is drawn with `mockupId` (no `viewId` or `variant`); a chosen view alone
with `viewId` and the variant sold. A variation without its own choice
follows its product's: the photo when its `variantRefs` are empty or name
the variation's variant, else the same view with its variant. A view or
photo the blank no longer lists draws the picture as without a choice.

A product is queued when its configuration (`_pixonaut_config`), its variant,
its image, its showcase sets or the view and photo chosen change, whether through the meta API or a direct write that
clears the post's cache, a variable product also at the end of a request that changed one of its variations, when its picture is deleted from the media library
(a configured variable product's variations, which share its configuration,
are checked in a `pixonaut_wc_catalogue_pictures_variations` job), and,
through the `pixonaut_wc_catalogue_pictures_queue` job paging through
every configured product, when the setting changes and after any
`blank.updated` or `blank.restored` event, since a photo or print area can
change under the same ids.

The first picture replaces whatever image the product had, which is
remembered in `_pixonaut_previous_image` (an attachment id, `0` for none).
After that a picture replaces only an empty image or an earlier picture, so
an image the store manager sets is kept, and no picture is drawn while it
is. When the product is no longer personalised, loses its configuration, or
the setting is turned off, the remembered image is put back, unless the
store manager set another one since.

The attachment is recorded in the product's `_pixonaut_picture` meta, and
carries `_pixonaut_picture_of` with the product's id, and
`_pixonaut_picture_showcase` with the showcase set it was drawn with (empty
for the template's defaults), which `picture_shows` reads; only such an
attachment is deleted, when the product is no longer personalised, is
deleted, or gets a new picture, or when the setting is turned off.
Uninstalling the plugin puts each product's remembered image back before it
deletes the pictures.

Pixonaut draws PNGs; the attachment keeps a WebP of the drawing instead,
and WordPress makes every size of it as WebP too, a fraction of the PNG's
weight with its transparency kept. Where the site's image editor (Imagick
or GD) writes no WebP, the PNG is kept. Pictures kept as PNGs by an earlier
version are written again as WebP after the upgrade, in the
`pixonaut_wc_smaller_pictures_all` job, a batch at a time: each keeps its
attachment id, its PNG and the PNG's sizes are deleted, and the products
showing it show the WebP. The WebP and its sizes are all made before the
attachment changes; a picture whose WebP misses a size its PNG has, or
whose attachment could not be changed, stays the PNG it was, with a
warning in the WooCommerce log. A job that stops is queued again from the
picture after the last one it took up.

| Template | Printed | Holds |
| --- | --- | --- |
| `admin/product-picture.php` | In a personalised product's **Product image** box, and among a personalised variation's options, while the setting is on | `p.pixonaut-picture.pixonaut-picture--<state>` (`picture`, `own` or `waiting`); beside an own image, `a.pixonaut-use-picture` with `data-picture` (the drawn picture's id, `0` for none) and `data-picture-url` |

## Cart

A personalised cart line's first side's design, drawn on its blank,
replaces the product image (`woocommerce_cart_item_thumbnail`, and
`woocommerce_store_api_cart_item_images` for the Cart block, Mini-Cart and
Checkout block, one image per side). It is drawn in the view the **Picture
shows** setting (`line_picture_view`) names: the one the customer previewed
the design in (`previewed`), or the first of the side's placement's views the
product is shown in and its variant has a photo in (`first`). A product on no
blank shows the flat proof. The line's details
(`woocommerce_get_item_data`) list its [field values](#field-values) and no
row per side. The picture is drawn at `woocommerce_thumbnail`'s
width, which `pixonaut_wc_cart_proof_width` filters; every URL is the
plugin's [proof route](../rest-api/#proof-images).

An order line shows the same picture: under its name on the order received
page and in My Account (`woocommerce_order_item_meta_start`, in the classic
templates and the Order Confirmation block), and in place of the product
image in the order emails (`woocommerce_order_item_thumbnail`), the
fulfilment emails' items tables included. An HTML email whose order lists a
personalised line shows images (`woocommerce_email_order_items_args`, or
`woocommerce_email_fulfillment_items_args` in a fulfilment email), so every
line in it has its image.

While a line waits for the customer's approval after payment
([Proof by email after payment](../../merchant/approval-modes/#proof-by-email-after-payment)),
the order pages also link, under its picture, each proof page still waiting:
Pixonaut's hosted page for the design, the address `POST /v1/share-links`
answered, on the workspace's custom domain when it has one. No order page or
email links the proof's image itself.

| Template | Printed | Holds |
| --- | --- | --- |
| `cart/proof-thumbnail.php` | As the line's image in the classic cart and mini-cart | `img.pixonaut-proof-thumbnail` with a `srcset` over every served width |
| `order/line-picture.php` | Under an order line's name on the order pages, and as its image in order emails | `img.pixonaut-line-picture` with a `srcset` over every served width |
| `order/proof-links.php` | Under the line's picture on the order pages, while the line waits for the customer | a `p.pixonaut-proof-links` per waiting proof page, its link's text the `review_proof` label |

A line added before the plugin kept proof ids keeps the product image, and
so does a line whose design's personal data was erased; an order line then
shows no picture on the order pages.

### Field values

The line's details hold one row per field of each side's design, with the
field's label and the value the customer chose, so they can check it before
paying and find it again in the order. When the add-to-cart form is
submitted, the script reads each approved side's form
(`getFormSchema()` and `getValue()`) and posts the values beside its proof
token as `pixonaut_fields[<side key>]`, a JSON list of
`{label, type, value}`. The line keeps them, and the order line copies them
(`fields` on the side, in the line's state). An update from the cart or from
a proof page posts the side's values again, in `fields`, and they replace the
old ones.

| Field type | Shown as |
| --- | --- |
| `text`, `number` | The value, in full, escaped, its line breaks kept |
| `select` | The chosen option's label, else its value |
| `color` | A spot colour's name, else `#rrggbb`, else its CMYK percentages (`C0 M100 Y100 K0`) |
| `image` | `field_image` ("Image"); never the picture's address |

A crop or an opacity places the design and is not listed, nor is a field
left empty. A field whose template gives it no label is named by its type:
`field_text`, `field_choice`, `field_number`, `field_colour` or
`field_image` ([label keys](../label-keys/)).

In the cart, the checkout and the Mini-Cart a row is
`array{key: string, value: string, display: string}`: `key` is the field's
label, `value` its text, `display` escaped HTML, in
`woocommerce_get_item_data`, filterable with `pixonaut_wc_cart_item_display`.
A side whose design's personal data was erased lists one row instead, by the
side's name, saying the personalisation was removed.

Under an order's item (My Account, the order received page, order emails and
the admin), each is a formatted meta entry at index
`pixonaut_field_<side>_<n>` (`<n>` its place among the side's rows, from 0),
with the label as `key` and `display_key` (escaped) and the value as `value`
and `display_value` (escaped). They come before the line's state (on the
admin order screen only), tracking and removal rows, filterable with
`pixonaut_wc_fulfilment_line_display`. The admin order screen hides the line's
own meta (`_pixonaut_line`, `_pixonaut_order_id`, `_pixonaut_design_id`)
through `woocommerce_hidden_order_itemmeta`. Themes
style them as any WooCommerce item detail.

A line added before field values were kept, or through the
[Personalise button](#personalise-button)'s hosted designer, lists none; a
correction made in the hosted designer drops the side's values, which may no
longer be the design's.
Neither does a side whose design's personal data was erased: its values are
dropped with it, from the order line at once and from a cart as WooCommerce
next loads it. A change made in Pixonaut to a design not yet approved drops
its values too, as they describe the revision the customer approved.

## Editing from the cart

A personalised line of a product on the inline layout can be edited on its
product page ([Editing a design from the cart](../../merchant/cart-editing/));
one on the Personalise button layout on Pixonaut's hosted correction page
([Corrections on the hosted page](#corrections-on-the-hosted-page)).
Its product link (`woocommerce_cart_item_permalink`, which the Cart block and
Mini-Cart honour too) gets `?pixonaut_edit=<cart item key>`. An add from the
product page's form lands there for the line it added
(`woocommerce_add_to_cart_redirect`), unless the store redirects to the cart
after adding.

On that page, when the key names a line of the product in the customer's
cart:

- The server mints a correction link per side the line has (on a
  variation's line, named as in the variation's configuration)
  (`POST /v1/designs/{id}/correction-links`, valid 2 hours) and mounts it as
  `{correctionLink, design, apiBase, locale}` (and `layout` when the product
  sets a form layout), with no publishable key or template. It reads the
  design (`GET /v1/designs/{id}`) and, while the design is still what the
  side sells (its template version, blank, placement and a size on the
  menu), adds the product page's `blankId`, `placementId`, `placements`,
  `views`, `initialView` and `variants` (the line's variant), so the SDK
  draws it on the blank's photos with the same view strip and reads the
  blank, its placement's constraints and colour tables through the link;
  the container names the line's variant as on the product page. The page
  prints the strip of the blank's views as the product page does, from the
  blank's views read on the server (`ServerReads::correction_views()`), which
  are not passed on to the SDK. No
  `printSizes`: the SDK keeps a correction in the box frozen with the design,
  at the size it was bought in, and shows no size menu. A design no longer
  sold, or one Pixonaut does not answer for, opens on the design alone. So
  does a side whose mount the SDK refuses with a `TypeError` (the design was
  made on another blank or placement since the page read it): the script
  mounts it again without the product's options. The PHP filter
  `pixonaut_wc_storefront_edit_mount_options` changes them; the JavaScript
  filter `pixonaut.designer.mountOptions` runs as on any page.
- `.pixonaut-form` carries `data-pixonaut-edit` (`key`, `updateUrl`,
  `linkUrl`, `nonce`), and the add-to-cart button reads `update_design`
  (`woocommerce_product_single_add_to_cart_text`). The script disables the
  form's `attribute_*` and `quantity` fields.
- Submitting approves each side and posts its proof token to the plugin's
  `POST /pixonaut/v1/cart/design` instead of sending the form; nothing is
  added to the cart and `pixonaut.cart.beforeSubmit` does not run. The route
  saves it with `PATCH /v1/designs/{id} {proofToken}`, stores the design's
  new revision and proof on the line with the consent the update gave (the
  line's approval mode: `add_to_cart`, `checkbox` with the box ticked again,
  none for `proof_email`), fires `pixonaut_wc_cart_design_updated`, and
  answers the cart's address as `redirectUrl`, which the script then opens.

| Route refusal (`code`) | Status | The script |
| --- | --- | --- |
| `proof_expired` | 410 | approves the side again and sends the new token, once |
| `revision_changed` | 409 | shows the message (`design_changed_elsewhere`) |
| `not_editable`, `edit_closed` | 409 | removes the designer and shows the message (`design_not_editable`, `edit_closed`) |
| `approval_required`, `line_gone`, `personalisation_unavailable`, `design_not_saved` | 400, 404, 503, 502 | shows the message |

An answer without a message (a proxy's error page) shows `design_failed`.
When `approve()` itself rejects with `revision_changed` or `not_editable`
(Pixonaut refused the correction proof), on submit or from the proof button,
the script reacts as to the route's refusal and shows the label.

When `approve()` rejects with status `401` (the correction link lapsed), the
script posts the side to `POST /pixonaut/v1/cart/design-link`, which mints a
new link and answers the side's mount options, remounts the side on them
with the customer's changes (`initialValues` from the old designer's
`getState()`, read once its `settled()` resolved, so an upload under way
is kept) and approves again. A remount that fails leaves the side to
the next submit, which mounts it again with the same changes. Both routes act only on the caller's own cart, by the
line's key, and take the REST nonce so a signed-in customer's request is
made as them.

## Changes asked for on a proof

A customer who asks for changes on the proof page of a line approved by
proof by email ([Approval modes](../../merchant/approval-modes/#asking-for-changes))
is sent to the page's `returnUrl`, `GET /pixonaut/v1/order-items/<item>/edit`,
with the `state` the store signed for the order, the line, the design and
its revision (`Approval\ProofState`). The route answers `302` to the line's
product page with `?pixonaut_order_edit=<state>` when the product
personalises inline, to Pixonaut's hosted correction page when it is on the
Personalise button layout ([Personalise button](#corrections-on-the-hosted-page)),
to the order received page when it no longer personalises, and to the home
page when the state is not the store's (`Approval\OrderEdit`). The *Edit
your design* email links to the same route.

On the product page the state is checked again (`Approval\OrderEditLine`):

| The line | The page |
| --- | --- |
| `awaiting_customer`, the side not approved, its revision the state's | mounts the side on a correction link, as when editing from the cart |
| holds another revision of the side | shows `proof_changed` in place of the designer |
| approved, no longer waiting for the customer, being cancelled, or its order `failed` | shows `edit_closed` in place of the designer |

While the design is open:

- Only the side whose proof the customer asked to change is mounted, as
  `{correctionLink, design, apiBase, locale}` through
  `pixonaut_wc_storefront_edit_mount_options`.
- The approval UI is the product's approval mode now: in the checkbox mode
  the box must be ticked again. The button reads `approve_changes`, and the
  script disables the `attribute_*` and `quantity` fields.
- `.pixonaut-form` carries `data-pixonaut-edit` with the state as `key`, and
  the line's routes: `POST /pixonaut/v1/order-items/<item>/design` and
  `POST /pixonaut/v1/order-items/<item>/design-link`. They answer and are
  refused as the cart's (`redirectUrl` is the order received page), plus
  `proof_changed` (409) and `edit_closed` (409).
- Saving sends `PATCH /v1/designs/{id} {proofToken}`, stores the new
  revision and proof on the line, then approves it with
  `POST /v1/designs/{id}/approve {consent: {kind: "edit", at, ref}, expectedRevision}`
  (`ref` is the line's external ref). The side is recorded as approved with
  the `edit` consent; once every side of the line is, the line moves to
  `approved`, an order note says so, and its fulfilment job is queued. The
  same state then opens `edit_closed`.
- The line never steps back to an older revision, and the side is approved
  only while it still holds the revision Pixonaut approved: a newer one
  stored meanwhile (a change made in the studio) answers `revision_changed`
  and leaves the line waiting. An order failed, or a line being cancelled,
  meanwhile is noted and answers `edit_closed`.
- Until the change is approved, the side keeps the revision it started from
  (side ref `editBase`), so a state naming that revision still opens the
  page: a customer whose approval failed after the change was saved reloads
  and saves again.
- A variation's page is opened with the attribute values the line was
  bought with, an "Any …" attribute included.

## Mount options

The server builds each side's options, which the PHP filter
`pixonaut_wc_storefront_mount_options` changes ([Hooks](../hooks/)):
`publishableKey`, `apiBase`, `templateId`, `blankId`, `placementId`,
`placements` and `views` (with a blank), `initialView` (with a blank, when
the product names an **Opens on** view), `printSizes` (with a size menu),
`selectedPrintSizeIndex` (the size marked **Starts selected**, else 0), `locale` (from the **Designer
language** setting, absent for the workspace's default; see
[Designer language](#designer-language)) and `layout` (`page` or `steps`, from the product's
**Form layout** or the setting; absent when the template chooses),
`drawAtTemplateRatio` (`true` or `false` from the side's **Canvas shape**,
else the product's; absent when the template's own setting decides),
`preload` (the **Load other colours and views** setting),
`showPrintAreaFrame` (the **Show the print area's frame** setting) and
`accent` (with **Designer accent colour** set to a custom colour, that
colour as `#rrggbb`; set to none, the accent colour of the store's brand in
Pixonaut when it has one). The brand's accent is `branding.accentColor` of
`GET /v1/connect`, which Pixonaut answers for the brand the store is drawn in
(its own, else the workspace's default), kept in an option by
`Connection\WorkspaceSettings` with `branding.brandId`: the Connection tab
keeps what it reads, connecting and choosing a brand keep what
`PATCH /v1/connect` answers, and a product page showing one read more than a day ago queues the job
reading it again, so no product page waits for Pixonaut. An answer is kept
only while the connection it was read for is still the stored one. The script adds `previewTarget` and
`formTarget`, and runs them through the JavaScript filter below before
mounting. Before the filter it also sets `showVariantPicker` (see
[Views and variants](#views-and-variants)) unless the options name it,
and, with the accent set to the theme's primary colour and no `accent` in
the options, `accent` from the theme: its `--wp--preset--color--accent`
(see [Theme look](#theme-look)), else the background of the add-to-cart
form's submit button, or, on a page without one, of a button carrying the
theme's button classes (`button alt wp-element-button`). A theme whose
accent is not a solid colour and whose buttons have no solid background
gives none, and the designer keeps its own colours. It then wraps `onChange`, calling one the filter set, to notice a
design that changed since its proof was made.

## Designer language

`DesignerLanguage` holds the languages Pixonaut's `locale` takes, by code
with each one's own name: `en`, `sv`, `de`, `fr`, `es`, `nl`, `da`, `nb`,
`fi`. It is the one list in the plugin, and the unit suite checks it against
the `locale` enum of `POST /v1/share-links` and
`POST /v1/templates/{id}/designer-links` and against the
`x-extensible-enum` of the answers naming a language (the two links'
`locale`, `defaultLanguage` of `GET` and `PATCH /v1/connect`) in the pinned
spec, so a re-pin (`pnpm contracts:pin`, [Contract](../contract/)) that adds
a language fails until it is added there. The answers are extensible:
`WorkspaceSettings` reads a code it does not know as none.

`DesignerLanguage::resolve( $settings, $locale )` answers the language sent
as the SDK's `locale`, a designer link's and a proof page's: the chosen
language; null for `workspace` (**Pixonaut workspace default**), when
nothing is sent and Pixonaut uses the workspace's default; for `site`
(**Follow the site**, the default) the language of `$locale` without its
region (`de_CH` is `de`, `nb_NO` is `nb`), or null when Pixonaut lacks it.
The storefront passes `determine_locale()`, so a multilingual plugin's
per-visitor locale applies; a proof page passes the line's `locale` ref.
The stored values `site`, `en` and `sv` of earlier versions keep their
meaning. `WorkspaceSettings::default_language()` is the workspace's
`defaultLanguage` as last read with its other settings, which the setting's
**Pixonaut workspace default** option names.

Pixonaut builds each link's `url` with `?lang=<locale>` when the link names
one and answers the link's `locale` (null when it names none, and the page
follows the workspace's default); the plugin never appends `?lang=` itself.
An unknown `locale` is refused `400 invalid_input` with a `reason`, which
the plugin, sending only `DesignerLanguage::languages()`, never meets.

Designer links, proof pages and the inline designer follow the language in
all nine. The SDK (0.7.0 and later) matches `locale` by its language and,
with none or one it lacks, shows the workspace's default, which it reads as
`workspaceLanguage` from `GET /v1/templates/{id}`.

## Theme look

A block theme that defines these presets (custom properties on every page)
gives the designer its look; a theme without one keeps the plugin's own
value for it, so a classic theme looks as it always has.

| Property | Used for | Without it |
| --- | --- | --- |
| `--wp--preset--color--accent` | The selected side tab, the focus ring of the tabs and the approval box, the ticked approval box, the step headings and their number badges (see [Step numbers](#step-numbers)), and the SDK's `accent` (with the accent set to the theme's primary colour) | The tab is underlined in the text colour; the steps are headed `1. <label>` in the SDK's colour; the SDK's `accent` comes from the theme's buttons |
| `--wp--preset--color--border-strong` | The outline of the side tabs and of the approval box | The theme's own buttons and checkbox |
| `--wp--preset--color--error` | `.pixonaut-form__error`, `.pixonaut-approval__error` | `#b32d2e` |
| `--wp--preset--font-family--body` | The text of `.pixonaut-form` | The theme's own font |
| `--wp--custom--radius--small` | The corners of the side tabs and (halved) of the approval box | The theme's own buttons; `0.5rem` halved for the box |
| `--wp--preset--color--base`, `--wp--preset--color--contrast`, `--wp--preset--color--accent-contrast` | The tabs' background and text, the tick and the step number | `transparent`, the inherited text colour, white |

The error colour and the selected tab's underline use the property with its
fallback (`var(--wp--preset--color--error, #b32d2e)`). The rest are drawn
only for a theme that defines them: `.pixonaut-form`'s `data-pixonaut-look`
lists them (`accent`, `border`, `error`, `bodyFont`, `headingFont`,
`radius`, space-separated). The server prints the presets the theme lists
in its global settings (`theme.json`: the `accent`, `border-strong` and
`error` colours, the `body` and `heading` font families, `custom.radius.small`),
so the page draws them from its first paint; before mounting, the script
writes the list again from the presets it finds on the page, which also
counts a preset a theme sets in its own stylesheet. The stylesheet draws the
tabs, the approval box and the printed form's step headings by that list
(`.pixonaut-form[data-pixonaut-look~="border"] .pixonaut-tabs__tab`). The
approval box takes the theme's checkbox look with both `border` and
`accent`, and `accent-color` with `accent` alone.

Of these, the SDK's mount options take only `accent`: it has no option for
fonts, radius, or border and error colours, which it draws in its own look.
`--wp--preset--font-family--heading` is read for when it does.

### Step numbers

On a form laid out as a page, the SDK heads each step `1. <label>` in its
own colour. For a theme that defines `--wp--preset--color--accent`, the
script redraws each of those headings, every time the SDK draws its form,
with the number apart:

```html
<h3 class="pixonaut-step">
	<span class="pixonaut-step__number">1</span>
	<span class="pixonaut-step__label">Upload a picture</span>
</h3>
```

The heading is drawn in the accent, in `--wp--preset--font-family--heading`
at `--wp--preset--font-size--large`, and the number in a round badge,
`--wp--preset--color--accent-contrast` (else white) on the accent, at
`--wp--preset--font-size--medium`; a font or size preset the theme lacks
leaves the SDK's own. The
printed form (`.pixonaut-form__placeholder`) draws its headings the same
way. The SDK keeps the page's stylesheets off what it draws, so these
styles are inline; a theme restyles them by custom properties on
`.pixonaut-form` or above it, such as a badge in its highlight colour:

| Property | Sets | Default |
| --- | --- | --- |
| `--pixonaut-step-color` | The heading's text | `--wp--preset--color--accent` |
| `--pixonaut-step-number-background` | The badge | `--wp--preset--color--accent` |
| `--pixonaut-step-number-color` | The number | `--wp--preset--color--accent-contrast`, else `#fff` |

A form laid out as steps, whose heading has no number, is left as the SDK
draws it.

## Views and variants

Each side is a design of its own, so its designer sells one placement:
`placements` is `[{ "placementId": "<the side's placement>" }]`, printed
with the mount's `templateId`. `views` lists the ids of the blank's views
the product is shown in, as ticked on the product screen
([Views](../../merchant/linking-products/#views)), with `design` for the
SDK's Design view, the artwork alone after the photographed views; empty
shows every view and the Design view, and a list without `design` leaves it
out. `initialView` may be `design` too. `initialView` is the view the product starts on; every side mounts with
it, and the SDK opens a side on it only when it is a view of that side's
placement, else on the placement's first view with a photo. With a blank and no `mockups`, the SDK reads the blank's views, their
photos and its variants itself, with the publishable key
(`GET /v1/blanks/{id}/mockups` and `GET /v1/blanks/{id}/variants`), unless
it starts from the server's reads (see
[Server-rendered layout](#server-rendered-layout)), and draws its own
switcher between the views of the side's placement into
`#pixonaut-views-<side>`, under the preview.

The designer shows the product in the variant it is sold as, the one its
order names ([Variant](../../merchant/linking-products/#variant);
stored as `_pixonaut_variant`, see [Stored data](../#stored-data)): a side
mounts with it as `initialVariant`, and the script calls `setVariant(ref)`
on a side that shows another (a switch of variation, or a mount whose
`initialVariant` the SDK could not show).
On a product without variations the ref is the form's
`data-pixonaut-variant` (absent when the product has none, as a
template-only product); on a variable product it is the chosen variation's
`variant` (see below; that of the variation a part of a choice draws, see
[Variations](#variations)), and nothing is shown before a value is chosen. A side
that already shows the ref is left alone. When `setVariant()` rejects with
the SDK's `VariantUnavailableError` (an unknown or retired variant, or one
no allowed view has a photo of), the variation, or the product, shows
`personalisation_unavailable` and add to cart sends nothing; nothing is
reported to the store, which learns of a retired variant from
`blank.updated`. Any other rejection is tried again by the next switch, and
by add to cart and opening a proof, which send nothing while it fails.

With a blank, `variants` lists the refs of the blank's variants the product
sells: the product's own, or on a variable product those of every variation
personalised inline on the side's blank (a variation without a variant, or
with a retired one, adds none), so a switch between variations on one blank
keeps the designer mounted. The SDK's colour and garment-size picker
(`data-testid="pixonaut-variant-picker"`) offers only those, and
`setVariant()` refuses another. The script mounts with
`showVariantPicker: false`, which hides the picker and keeps the print-size
menu, unless `variants` lists more than one on a product without
variations: a product sold in one variant, and a page editing a design
already bought, have nothing to pick, and a variable product's variation
fields offer every variant it sells, so the picker would offer each choice
twice. A mount filter that sets `showVariantPicker: true` on a variable
product gets the picker and the variation fields kept in step: a colour or size the customer picks there
puts the add-to-cart form's attribute fields on the personalised variation
sold as that variant, the one that keeps most of the form's other choices
(an "any" attribute keeps its value, and the next one is tried when the
form cannot hold it), and announces each change with `input` and `change`
events, so WooCommerce selects it; the classic form offers only the options
the other choices allow, so when one is missing the script clears those
choices first. The designer then follows the form as for any choice there;
the `variant` events of its own `setVariant()` calls are not taken as
picks. A choice of variation in the form
moves the picker in turn. When no variation the form can hold is sold as the
picked variant (a mount filter widened `variants`, or the form lacks the
value), the product shows `personalisation_unavailable` and add to cart
sends nothing until the customer picks again in either. A picked variant
drops the side's proof, as a switch does.

On a variable product whose every personalised variation with a side fixes
one print size, the server mounts that side with `showPickers: { size: false }`
(unless the mount filter set `showPickers`): the variation fields choose the
size, which the script switches with `setPrintSize()`, so the SDK's own
print-size menu would offer it twice; the printed form leaves its picker
out too. A side any variation offers several sizes on, or a simple product
with a menu, keeps it.

## Options and the cart row in the form

On a product with one side, the script draws the add-to-cart form's own
parts inside the designer's form with the SDK's `optionsStep` and
`lastStepContent` mount options:

- `optionsStep.content` is the form's variation fields (the classic form's
  `table.variations`, the Add to Cart with Options block's variation
  selector); the SDK draws them after its print size picker in a first
  step, titled in the designer's language, or first on a page.
- `lastStepContent` is `.pixonaut-cart-row`, an element the script adds
  right after `.pixonaut-form` and moves into it, in order: the checkbox
  approval's `.pixonaut-approval`, the classic form's `.single_variation`
  (the chosen variation's price and stock), then every element after
  `.pixonaut-form` in its parent but the variation fields, hidden inputs,
  scripts and templates: the quantity, **Add to cart**, and whatever a theme
  or another plugin prints beside them. The SDK shows it on the last step
  only, under **Back**, or at the end of a page.

The elements are moved, not copied, so the listeners on them keep working,
and they stay inside the add-to-cart form, so WooCommerce's handlers
delegated from the form still see them. While `.pixonaut-cart-row` stands
after `.pixonaut-form` before the designer takes it, it is
`display: contents`, laid out as its parts were. The script destroys the
designer, which puts every part back, whenever it hides the designer: a
variation bought without a design, or one that cannot be personalised. The
cart row's parts then go back one by one after `.pixonaut-form`, without
`.pixonaut-cart-row` around them, so a block theme's rules for the
add-to-cart form's own children lay out the quantity and the button as on
any other product. The next variation that can be personalised mounts it again
on the customer's values. With several sides the parts stay where the theme
put them. A mount filter can remove either option.

The parts stand where the designer draws them from the first paint. The
printed form (`.pixonaut-form__placeholder`) holds a
`.pixonaut-placeholder__slot` for each part, named in `data-pixonaut-slot`:
`options` for the option fields, after the print size picker and on a form in
steps on its first step; `cart` for the cart row, at the end, hidden on a form
in steps until the step it belongs to; and `attribute_<slug>` for an attribute
the side's groups place (see [Arranged groups](#arranged-groups)), hidden when
it sits in a later step of a form in steps. What the
printed form only draws is in `.pixonaut-placeholder__part`, `inert` and
hidden from assistive technology; a part in a slot is the real one, and works,
as does a printed input (see [Printed inputs](#printed-inputs)).

WooCommerce prints those parts around the printed form, in the block form
after it, so only a script can move them, and the storefront script is
deferred. `Storefront::print_parts_script()` therefore prints a small script
inline at `woocommerce_after_add_to_cart_form` (the build of
`shop-parts-inline.ts`), which moves them as the page is read. The storefront
script does the same when that one did not run, such as under a policy against
inline scripts. A browser that paints the page between the form and that script
shows the parts where the theme put them for that one paint. A theme's copy of
the template without slots leaves the parts in place until the designer draws
them.

### Printed inputs

The printed form is the form the customer uses. Each control the SDK can take
over is a real input, marked `data-pixonaut-field="<layerId>:<prop>"` with the
field's `layerId` and `prop` from `formSchema`, and holding the field's default:

| Field | Printed input |
|---|---|
| A text | `<textarea>`, or `<input type="text">` when limited to one line |
| A menu | `<select>` with every offered value, the default selected |
| A number | `<input type="range">` with the field's bounds and step |
| A free colour | `<input type="color">` |

They have no `name`, so they post nothing of their own. When the SDK mounts it
moves each one into its form and takes what it holds as the customer's value,
so text typed before it loads is kept and reaches the first preview. What a
marked input does not stand for it draws itself: a picture, a crop, a gradient,
a palette, a scale slider, and any field a theme's copy of the template leaves
without an input. So does a font, a fit or a shape: taken over as a `<select>`,
it would lose the tiles (or, past eight choices, the list) that show each
choice's face. A marked input naming no field of the template is removed. When
the form was printed for another template than the one mounting (a variation
chosen before the designer loaded), or the server's reads are too old to use,
the script first removes the marker from each input the customer has not
changed, so the SDK draws that field on its current default. Until
the SDK loads, `followPrintedInputs()` in the inline script has a slider and a
colour show what they hold, a text count its characters, and Enter in a text
leave the add-to-cart form unsent.

The label of every field is the template read's `label`, printed as given: the
author's, or the form's own word for what the field sets, in the language of
the read.

The SDK then replaces the printed form, and the parts move into its form at
the same place. Whenever the script gives the parts back, or the designer
cannot load, they go back where the add-to-cart form had them, as does a part
the final mount options do not lend (a mount filter removed `optionsStep` or
`lastStepContent`), before the SDK mounts.

### Arranged groups

A side whose **Groups** setting was changed mounts with `formGroups`, the
SDK's arrangement of the form's groups. The server prints it with each
placed variation attribute as `{ "attribute": "<slug>" }`, and, when the
product varies by an attribute the arrangement places nowhere, a first group
`wc-options` titled *Options* holding those. Groups of the product's own
have ids starting `wc-`. When it prints the page, the server fits the
arrangement to the template it read for the side: the SDK passes over an
untitled group the template lacks, its host items too, so such a group is
left out and its attributes join `wc-options`; without a read of the
template, the side mounts without `formGroups`. A variation's side carries
its own `formGroups` (absent for none), fitted the same way when it opens
the template read. On another template, the server reads that template and
carries the product's groups to it, in their order and with their names (a
group of the product's template left untitled takes that template's label):
attributes stay where they are, a field moves to the other template's field
of the same field key, else stays when the other template has that field
too, and is left out otherwise; a group left empty that the other template
lacks is left out. An arrangement holding only the options' own groups fits
any template and needs no read. The other template's fields
placed nowhere follow the product's groups. Without that read the
variation shows its template's own form. A switch to a variation with
another arrangement mounts the side again. The script swaps each attribute item for a host
item, `{ host: "attribute_<slug>", element }`: the Add to Cart with Options
block's attribute element, or the classic form's row moved into a
`table.variations.pixonaut-attribute` of its own, put before the form's
`table.variations`, where the SDK gives it back on `destroy()`. With a host
item the script passes no `optionsStep`. After each change of the form's
choices it calls `setHostItemComplete( host, complete )`, complete once the
attribute's field holds a value, so **Next** waits for it. On a product with
several sides, or without the form, the attribute items are left out, with
any group of the product's own they leave empty, and the variation fields
stay in the form.

The classic form's Clear link (`.reset_variations`), which WooCommerce prints
in its last attribute row, clears every choice. Once that row stands in a step
of its own (`data-pixonaut-own-step` on its table, or on the printed form's
slot holding it), the script moves the link to the start of the cart row,
showing its `aria-label` ("Clear options") as its words, so it reads as
clearing every option rather than the last one; it goes back to its row with
the cart row. A row sharing its step with other attributes keeps the link.
While WooCommerce hides it (nothing is chosen), it takes no room.

An attribute that does not apply to the form's choices (see
[Attributes that do not apply](#attributes-that-do-not-apply)) is
left out the same way: its row stays in the add-to-cart form, hidden, and a
group it leaves empty is not drawn, so the groups after it take its number.
The SDK numbers its groups as it mounts, so the script mounts the side again,
on the customer's values and, in a form in steps, on the step they were on,
each time a row gets or loses `data-pixonaut-not-applicable`.

### Swatches

With the `attribute_options` setting on `swatches` (see
[Settings](../settings/)), the server prints `attributeSwatches: true` in
`window.pixonautStorefront`, and the script draws each variation field it
moves into the designer's form (in `optionsStep.content` or a host item) as
a `div.pixonaut-swatches[role=radiogroup]`, labelled by the attribute's name,
of `span.pixonaut-swatches__swatch[role=radio]`, one per option: `is-chosen`
with `aria-checked="true"` for the field's value, `is-unavailable` with
`aria-disabled="true"` for an option the field no longer offers, offers
disabled, or (on the block form) hides. The group is put right after the
theme's field: the classic form's `select`, the block form's chips
(`[role=radiogroup]`) or dropdown. The field gets
`pixonaut-swatches__replaced`, which hides it, and stays in the form: a
swatch picks in it as the customer would (a select's value set, with
`input` and `change`; a chip clicked), so the classic form's
`woocommerce_variation_select_change` and `found_variation` follow, and the
block form's own store. The swatches are drawn again after a change in the
field, its options or chips changing, and the classic form's
`woocommerce_variation_select_change`, `woocommerce_update_variation_values`
and `reset_data`. The arrow keys move the choice to the next available
swatch, and Space or Enter choose the focused one. A click on the chosen
swatch clears the attribute, as the block form's chips do, so choices that
leave no other option available can be undone without the classic form's
**Clear** link. Only the fields the designer draws are drawn as swatches:
with an arranged side, its host items, not the rest of the variation
fields. When the script gives the form's parts back (a variation bought
without a design, or one that cannot be personalised), it takes the
swatches away and shows each field as the theme rendered it again. The swatches take the
designer's colours and the `--pixonaut-accent` the SDK sets on the form.
With the setting on `theme` (the default) the fields stay as the theme
renders them.

So that the field does not change when the script draws the swatches, the
server prints them too: on a product with one side, each classic select
(`wc_dropdown_variation_attribute_options()`) and each of the block form's
chips or dropdown is followed by
`div.pixonaut-swatches.pixonaut-swatches--printed`, `inert` and hidden from
assistive technology, with a `span.pixonaut-swatches__swatch` per option in
the field's words and order, `is-chosen` on the one it opens on. The
stylesheet shows them in the field's place only while the printed form
stands in for the designer's, and the script replaces them with the live
swatches it draws; once the printed form is gone, or the designer is hidden
or unavailable, the field is the theme's again.

A value Pixonaut draws as a colour, two colours or a picture is drawn as
it. `Storefront\SwatchLooks` matches each variation attribute to an option of
the side's blank, and each of its values to one of the option's values, by
label, case and spacing aside, as the designer names them or as written in
Pixonaut (the way a product's attributes name its blank variant), and takes
the value's `appearances` entry from the blank's variants read. The form
carries the result in `data-pixonaut-swatches`, by the attribute's posted
field name (`attribute_pa_frame`): `names` and each value's look, by the
value the field posts, as `{kind: "fill", colours}` (one or two `#rrggbb`) or
`{kind: "image", url}`. A colour that is not `#rrggbb` or a link that is not
`http(s)` is left out, and the value is drawn as its name. A swatch with a
look gets `has-look` and a `span.pixonaut-swatches__look` before
`span.pixonaut-swatches__name`: the colour as its background (two split
corner to corner), the picture as an `img`, which draws an SVG as a picture,
never as markup. With the names left out (`swatch_names` off, or the global
attribute's own choice, `SwatchNames`) the swatch is `is-bare`, a square of
the look alone, with the value's name as its `aria-label` and `title`, and
the chosen value's name is shown after the attribute's label in
`span.pixonaut-swatches__chosen-name`. A value with no look always shows its
name. The printed swatches carry the same markup.

## Variations

A variable product shows the inline designer while the product, or one of
its enabled variations, is personalised on the inline layout. Each side
mounts once, from the configuration of the variation the page opens on
(the first personalised one holding every attribute value the request's
`attribute_*` parameters, else the product's defaults, choose, such as a
split card's link), else the product's (or, when the product itself is not
personalised, that of its first variation personalised on the inline
layout), with the print sizes of every variation that has the side in one
`printSizes` menu. The page so prints the opening variation's template,
form and preview, and nothing mounts again once the script finds it chosen. The
script mounts the sides the chosen variation has (every side before one is
chosen), and a side another variation adds once that variation is chosen.
`.pixonaut-form` carries `data-pixonaut-variations`, by variation id:

```json
{
  "123": {
    "state": "personalised",
    "attributes": { "attribute_size": "L" },
    "approvalMode": "add_to_cart",
    "priceHtml": "<span class=\"woocommerce-Price-amount amount\">…</span>",
    "variant": "v_white_l",
    "sides": { "front": { "templateId": "mini-tee@2", "blankId": "blank_tee", "placementId": "front", "placements": [{ "placementId": "front" }], "views": [], "variants": ["v_white_m", "v_white_l"], "printSizes": [1] } }
  },
  "124": { "state": "plain", "attributes": { "attribute_size": "XS" }, "priceHtml": "…" }
}
```

`printSizes` are indexes into the side's mounted menu, and
`selectedPrintSizeIndex` the one the variation starts on (absent without a
size menu); `initialView` is the variation's starting view (absent for the
first). A switch keeps the size the designer shows when the variation sells
it, else moves to its `selectedPrintSizeIndex`; a side not mounted yet mounts
on the variation's. `variants` the side's
`variants` on the variation's blank, `layout` the variation's form layout
(absent when the template chooses), `formGroups` its arrangement (absent
for none, see [Arranged groups](#arranged-groups); a variation on another
template whose arrangement the designer shows the same as the mounted one
there, its groups and fields that template lacks being passed over, carries
the mounted one), `drawAtTemplateRatio`
its canvas shape (absent when the template decides), and `variant` is the
ref of the blank variant the variation is sold as (absent when it has none).
`pageCount` is the pages a book sold as the variation has (absent for none,
see [Page count](#page-count)).
`plain` is a
variation bought without a design; `unavailable` one that is personalised
but cannot mount now (flagged not sellable, no variant of its blank or a
retired one, or on the Personalise button layout). The PHP filter `pixonaut_wc_storefront_mount_options` runs for the
product and for each variation, with the variation as `$product`.

The script reads the form's `variation_id` field 100 ms after the classic
form's jQuery `found_variation`, `reset_data` or `hide_variation`, or after
a `change`, `click` or `input` in the form (the Add to Cart with Options
block), and at once when the form is submitted. While the form holds a
value for some of its attributes and not for all, so that `variation_id`
names none, the designer follows the personalised variation that has
every value chosen and keeps what it draws for the rest: the one that
keeps most attribute values of the variation it last followed, then the
one that leaves most of each side's template, blank, placement and print
size, and of the variant shown, as they are, then the first in the
variations' order (an "any" attribute takes the value chosen; a variation
bought without a design, or one that cannot be personalised, is passed
over, and so is one Pixonaut refuses once the designer switches to it,
for the next that fits). The form itself is left alone: its fields, its `variation_id` and
the price shown stay as WooCommerce has them, and add to cart needs the
whole choice as on any variable product. With no value chosen, or one for
every attribute, the form's own variation is the only one followed. For
each side of the variation followed it then:

| The variation differs by | The designer |
| --- | --- |
| print size only | `setPrintSize(index)`, unless the size the designer shows (its `getState().printSize`, which the customer may have picked) is one of the variation's |
| template, and perhaps print size | `setTemplate(templateId)`, then `setPrintSize(index)` as above: the preview, form and view strip keep their place while the new template draws. A value on a field key both templates share carries over, and so does one on a field of the same layer id the new template's form offers, with `setValue()`. When `setTemplate()` rejects, the designer is mounted again as in the next row |
| blank, placement, `placements`, `views`, `variants`, form layout, `formGroups` or `drawAtTemplateRatio` | is destroyed and mounted again with `initialValues` from its `getState().values`, read once its `settled()` resolved, and the variation's variant as `initialVariant`. Until the new designer is shown, an inert copy of what the old one showed (each canvas drawn in, its pictures the old designer's own images, every node marked `data-pixonaut-held`) stands in its preview, form and view strip, each keeping at least its height, and the form's parts it drew wait hidden until the new designer draws them in its form, which it does ahead of its preview: the page neither collapses nor jumps |

and then shows the variation's variant (see [Views and variants](#views-and-variants))
and its pages (see [Page count](#page-count)).

Any switch, a switch of the variant alone included, drops the side's
proof, unticks the approval box and removes the side's proof link, so add
to cart approves again; an `approve()` under way when it happens, or that
rejects with `PlacementChangedError`, `TemplateChangedError` or
`PagesChangedError`, is made again. A mount that rejects
with `unknown_placement` makes the chosen variation show
`personalisation_unavailable` when it has that side: add to cart sends
nothing, and the variation is reported (see
[A designer that cannot load](#a-designer-that-cannot-load)). One started
for a variation the customer has left since breaks nothing, and the side
mounts again for the new one.

A switch that rejects for any other reason (a network blip) leaves the side
on its previous options. Add to cart, and opening a proof, first
switch to the chosen variation again; when that fails too they show
`design_failed` and send nothing. A variation chosen while add to cart makes
the proofs has them made again for its own sides, up to three times.

A side the chosen variation does not have has its tab hidden and sends no
design; with one side left, the tabs hide. A variation in another approval
mode than the checkbox hides `.pixonaut-approval` and disables its box. A
`plain` variation hides `.pixonaut-form` and `.pixonaut-preview` and sends
the form as it is, also when no side of the product can mount (the form
then carries `data-pixonaut-variations` without `data-pixonaut-mounts`).

### Page count

A book's variation is sold at the pages its page count attribute names
(`Catalogue\BlankOptionLinks::page_count()`), which
`data-pixonaut-variations` carries as `pageCount`; a product without
variations carries its one count in `data-pixonaut-page-count`. The designer
of the side printed as pages shows that many: it mounts with the counts sold
(`pages`, from the fewest to the most) and the item's (`pageCount`) on its
placement, when the server's reads say the placement is printed as pages and
at that count, else `setPageCount()` follows the mount, as it follows a
switch of variation. Every other side on the blank, such as the cover, is
told with `setItemPageCount()`; a blank without pages is told nothing.

A count the customer picks in the designer (`on('pages')`) selects the
variation sold at it in the form, keeping the other choices where it can. A
count nothing is sold at moves on to the next one sold the way the customer
stepped, else back to the one the item is sold at. Every proof is made at the
count sold: each `approve()` first puts the sides at it, one that rejects
with `PagesChangedError` is made again, and add to cart at a count Pixonaut
does not offer shows `design_failed` and sends nothing. A page that edits a
design leaves it at the pages it was made at.

Add to cart sends a proof token per page, `pixonaut_designs[<side>][<page>]`
from 1, in place of `pixonaut_designs[<side>]`, and `[]` as the side's field
values: the form holds the page shown alone. Each page is committed as a
design of its own (see [Personalise button](#personalise-button)). A product
or variation sold at a page count takes a book of that count only: another
number of pages is refused with `design_mismatch` before anything is
committed, and so is a design of another page, or made for a book of another
count (`DesignCheck::pages_match()`).

A side mounted again, or switched to another template, keeps every page's
values (`kept-pages.ts`): the next mount takes them under its own placement,
and on another template each page is given its values by field key, else by
layer, as the page shown is.

A side printed as pages lays each page in one of its own template's
layouts, at the template's ratio and under the book's one theme. The mount
names none of them: the SDK reads them from the template and draws the
layout picker under its page picker. Every page's design is made on the
side's template, so the cart judges it as it judges any design of the side
(`DesignCheck::mismatch()`).

### Kept between requests

A variable product's page builds its designer, what WooCommerce tells its
add-to-cart form of each variation, its delivery rows, the defaults it opens
on, whether its Personalise button shows, its dependent attributes and
whether it can be bought from every variation. `Storefront\ProductPageCache`
keeps each in a transient (the object cache, where the site has a persistent
one) for a day at most, and the next request takes it from there. The form
is then given no variations by WooCommerce (`woocommerce_ajax_variation_threshold`
answers −1 for it) and is handed the kept ones by a script at the top of the
form, which sets its `data-product_variations` before WooCommerce's script
reads it; a product with no variation to offer keeps WooCommerce's own.

A kept read is found under a key of the plugin's version, a generation, the
product's version, the page of it the request shows, the locale, the currency, the signed-in shopper's roles,
and, while the store charges taxes, how prices show them, the shopper's VAT
exemption and the rates of every tax class at the shopper's location and at
the shop's (the rates, not the address), and the callbacks (by name, not by
object) on the filters that shape prices, stock, variations and the
designer. The product's version is the time it was last written: the
product or one of its variations (a post, meta or term write, a save, a
stock change, a deletion), or the image of one of them, and again at the end
of that request. The generation is the time everything was last dropped:
when one of WooCommerce's options or one of the plugin's (but its locks,
logs and other bookkeeping) is written, which an attribute or value change
does through `FilterIndex`'s generation, and when a plugin, the theme or a
translation changes. A request keeps a read only while both are older than
the request and the version is unchanged once the read is built, so nothing
read while a change was being written is kept. A page that edits a cart or
order line builds its designer for itself, and one whose address names
attribute values no enabled variation holds together its designer and the
defaults it opens on.

Nothing about the shopper is kept. A store whose extensions answer those
filters for one shopper alone, such as with customer-specific prices,
returns false from `pixonaut_wc_storefront_keeps_product_pages`
([Hooks](../hooks/)), and its product pages keep nothing.

### Price

Every variation carries `priceHtml`, its price as WooCommerce formats it
for the store (`get_price_html()`, so `woocommerce_get_price_html` applies);
absent for a variation without a price. When the chosen variation changes,
for a size or variant picked in the variation form or in the designer, the
script puts its `priceHtml` in each price target. It puts back what each
target showed first once no variation is chosen, or the chosen one has no
price or is priced as that original. It replaces a target's inner HTML only,
never the element or its attributes, and then dispatches `pixonaut:price`
(see [DOM events](#dom-events)); when the price shown does not change, it
writes and dispatches nothing. A simple product's price never changes.

The page prints the price the form opens on. On a variable product page
that shows the inline designer, the product's price
(`woocommerce_get_price_html`, from priority 100) is the price of the
variation the add-to-cart form opens on, chosen as WooCommerce chooses it
(the request's `attribute_*` values, else the product's default
attributes), rather than the product's range, wherever the page prints the
product's price: the summary, the Product Price block, a theme's price
target. The form then carries the range in `data-pixonaut-product-price`,
which the script shows in the targets once no variation is chosen (in place
of what they first showed), also when the form settles without one. Beside it,
`data-pixonaut-opening-choice` holds the attribute values the printed price is
for, by field name: while the form holds them the script keeps that price, as
WooCommerce has not found the variation yet. A theme's copy of the template
without it shows the range as soon as the form holds no variation. A form
that opens on no variation, or on one it does not offer (out of stock while
the store hides those, or not visible) or without a price, keeps the
product's price, and other pages show it too.

A personalised variable product's own page opens on a whole variation.
WooCommerce opens the form on no value of an attribute the product stores
no default for, so the form then holds no variation, and the designer
draws none, until the customer has chosen every value.
`Storefront\OpeningDefaults` fills them in on
`woocommerce_product_get_default_attributes`, on the product's own page
only: each attribute without a stored default takes its value from the
first variation a customer can buy personalised that agrees with the values
chosen already, the request's `attribute_*` values (a split card's link)
and the stored defaults for the rest, else with the request's alone. With
neither, that is the variation the product's picture is drawn for
(`PicturedVariation`, see [Product pictures](#product-pictures)), so the
page opens on what the card showed. An attribute that variation is sold in any
value of stays open, the customer's to choose. A stored default is never
replaced, a product no such variation agrees with opens as WooCommerce has
it, and nothing is stored: the admin, the REST API (`get-product`,
`update-product` and their `default_attributes`) and every other page read
the defaults the product was given.

The price shows once: on a variable product the script writes the chosen
variation's price in the targets, so WooCommerce's own variation price in
the form (`.single_variation .woocommerce-variation-price`, which the
designer would draw in the cart row) is hidden, except on a page that edits
a cart line.

The targets are every element carrying `data-pixonaut-price` inside the
add-to-cart form. A theme prints one where its design shows the price, for
example on `woocommerce_before_add_to_cart_quantity`, after `.pixonaut-form`
and before the quantity input:

```html
<div class="pixonaut-shop-price" data-pixonaut-price><?php echo $product->get_price_html(); ?></div>
```

Without one, the target is the summary price of the form's own product
(its `.product` or Single Product block) as the classic
template (`.summary .price`) or the Product Price block
(`.wc-block-components-product-price`) prints it, outside the add-to-cart
form and outside any list of products.

### Attributes that do not apply

A variable product whose options depend on each other leaves an attribute
unset ("Any") on the variations it does not apply to: a poster sold bare or
with a hanger has a hanger colour only on its hanger variations.
`Catalogue\ApplicableAttributes` states which attributes a choice hides:

- Only an attribute some variations set and others leave unset can be
  hidden. One no variation sets is the customer's free choice, and one
  every variation sets always applies.
- It is hidden while at least one variation matches the choices that
  count, and none of those sets it. A variation matches a chosen value it
  holds or leaves unset.
- The choices that count are those on the attributes that cannot be hidden,
  then each shown attribute's in the product's order of attributes. A
  hidden attribute's value never counts, so the answer does not depend on
  what fills its field.

On the page of a product with such an attribute, and only there,
`Storefront\ApplicableAttributeForm` loads `assets/build/applicable-attributes.js`
with `window.pixonautApplicableAttributes`: the product's id, its
`attribute_*` fields in order, and the distinct values of its enabled
variations, since WooCommerce's form holds no variations above its
threshold for loading them on demand. A variation out of stock counts too,
though the form leaves it out while the store hides those: what a product's
variations set does not change with its stock. The script applies the same rule
(`applicable-attributes.ts`; both suites answer the cases in
`tests/fixtures/applicable-attributes.json`) to WooCommerce's classic form
and to its Add to Cart + Options block after every choice:

- a hidden attribute's row (the classic table's `tr`, the block's attribute)
  gets `data-pixonaut-not-applicable` and an inline `display: none`, and
  its field the first value the form offers, chosen as a customer would, so
  WooCommerce finds the variation;
- a row shown again is cleared, for the customer to choose;
- the classic form's **Clear** link moves to the last row shown.

WooCommerce requires a value for every attribute a variation leaves unset
and copies it to the cart line. `Cart\InapplicableAttributes` drops the
hidden attributes' values, by the same rule with the line's values as the
choices: from the line as it joins the cart (`woocommerce_add_cart_item`),
from the cart id (`woocommerce_cart_id`, at the earliest priority, so the
same choice is one line whatever filled the hidden fields; the other
filters of the id follow, and are passed the choice as it was sent), and
from the order line as it is made
(`woocommerce_checkout_create_order_line_item`), which covers a line carted
before. Carts already in customers' sessions and existing orders are left
as they are.

### Filters in the shop

`Storefront\FilterMatches` matches the shop's attribute and price filters
against one offer at a time (`Catalogue\FilterOffers`): each purchasable
variation of a variable product (enabled, with a price, in stock unless the
store shows those out of stock), or any other product as itself. An offer
holds, per global attribute, the value its variation sets, every value the
product lists for one it leaves open, none for one that does not apply to it
(`ApplicableAttributes`), and every value for an attribute that is not a
variation's. It matches when it holds a chosen value of each filtered
attribute and its price is within the range; the bounds lose the standard
tax rate, as WooCommerce's price filter's do, when prices are stored without
tax and shown with it.

- **The listing**: `SplitCardListings` runs the main query's own joins and
  conditions once to find the variable products WooCommerce's filters keep,
  then leaves out those with no matching offer, and the cards none of whose
  variations matches.
- **The counts**: on `woocommerce_pre_product_filter_data` for `attribute`,
  each value's count is the number of rows the listing would show with the
  value added to the query's filters: per card kept, or once for a product
  listed once; a card of an attribute listed only while filtered counts
  only while a filter is on that attribute. The base products come
  from the query without its attribute and price filters, with WooCommerce's
  own clauses for the block's other filters, such as stock and taxonomies. An
  attribute whose values combine with `and` keeps a product only while its
  offers hold every chosen value, as WooCommerce's listing does. Counts are
  kept per query for three days; once a product changes, or after an hour,
  a listing is served them as kept while a job works them out again (see
  *Rebuilt in the background* below). Another
  callback's answer stands, and price, stock, rating and taxonomy data stay
  WooCommerce's.
- **One card per design**: while a filter chooses several values of an
  attribute a product is listed by only while filtered (its framings, say),
  the product's cards differing only in those values are one design
  (`Storefront\CardDesigns`). The listing shows each design once, as its
  first card in the attribute's order of values, and the counts count it
  once; a card of an attribute the product is always listed by stays its
  own design. A theme draws the design's other cards as the shown card's
  swatches: inside the loop,
  `apply_filters( 'pixonaut_wc_storefront_card_swatches', array(), $product )`
  answers them: the card itself first, with `current` true, then the
  others, each with its values of the attributes the design's cards
  differ by (the attribute's key, the value's slug and name; for a card
  holding none of those, all its values; for one holding none at all, the
  chosen values it opens on), and the title, link and picture
  that card would show; none for a design of one card.
- **Kept between requests**: what the listing and the cards' links read of
  each product's variations (its offers, its cards and which variations
  each sells, its variations' values, and whether WooCommerce offers each)
  is kept by `Catalogue\FilterIndex`, one transient per product, for a week.
  A kept read is used only while its stamp matches: the product's and its
  variations' last change and count (WooCommerce dates every save, prices
  and stock included), its stored configuration, the plugin's version, the
  attributes listed by default, the hide-out-of-stock setting, and a
  generation raised when an attribute, a value or their order changes. A
  product changed within the last two seconds is not kept, nor anything from
  a request that switched sites or had a database error. Whether a
  variation is on a live template is read on each request. Offers are kept
  only when read while nothing filters a product's variations, their
  values, price, stock or visibility, and are not used for a product a
  stored configuration marks not live, nor while such a filter is on.
- **Rebuilt in the background**: a listing never waits for a product's
  kept read nor for its counts to be worked out again. A kept read whose
  stamp no longer matches, or that a write the stamp does not see marked
  out of date (a variation's configuration, say), is taken as it was by
  the listing, its counts and its cards' links, and the product is noted
  in the option `pixonaut_wc_filter_data_due`, as is one kept for a day,
  and every product a save writes the cards of. Counts kept from before
  WooCommerce's product data last changed, or an hour old, are noted too,
  as are the attribute dependencies, both when a save writes a product and
  when a request finds them kept from before WooCommerce's product data
  last changed.
  The Action Scheduler job `pixonaut_wc_refresh_filter_data` runs a minute
  after the first note, at priority 5, ahead of the picture jobs: it reads
  each noted product again (one changed in the last two seconds waits for
  its next run), then the attribute dependencies, then works out each
  noted count again (counts wait while noted dependencies are left), for up to 30
  seconds a run, and runs again while some are left. At most 200 counts
  wait at once. A product saved while the job reads it is noted anew and
  read again on the next run; a run whose database query failed leaves its
  notes and what was kept for the next. Counts first worked out from reads
  taken as they were, or from attribute dependencies kept from before
  WooCommerce's product data last changed, are kept out of date and noted
  too. The archive index
  build reads each product, and the attribute dependencies, as they are
  now. Only
  a product with nothing kept, such as one no listing or save has read
  since it was created, is read while a page waits.

#### Short names in addresses

`Storefront\QueryNames` gives each global attribute a short name in the
shop's addresses: the one the store set on its edit screen
(`Admin\QueryNameField`, option `pixonaut_wc_attribute_query_names` by
attribute id), else its slug without `pa_` while that is free. A name
WordPress or WooCommerce reads from an address (public query variables,
WooCommerce's endpoints, taxonomies' and post types' query variables, its
cart, sorting and filter arguments, anything starting `attribute_`,
`filter_`, `query_type_`, `pa_`, `utm_`, `wc`, `wp` or `pixonaut`) or another
attribute's is refused.

`Storefront\ShortAddresses` reads a short name at `parse_request` as
WooCommerce's: on a product's page as the form field
(`attribute_pa_<slug>`, in `$_GET` and `$_REQUEST`), anywhere else as the
filter (`filter_<slug>`, with `query_type_<slug>=or` unless the address
names one, also as a query variable). A name WooCommerce's own way already
gives keeps its value. The Product Filters block and the Product Collection's
no-results block read `REQUEST_URI` themselves, so while they render they
are given it with WooCommerce's names. Outgoing addresses are shortened by
`QueryNames::shorten()`: card links, canonical addresses and sitemap
entries (`CardPages::url()`), and the classic filter widgets' links
(`woocommerce_layered_nav_link`).

In the browser, `assets/build/short-addresses.js` (handle
`pixonaut-short-addresses`, on product pages, the shop's archives and any
page with a Product Filters block) reads the names from
`window.pixonautQueryNames` (by slug) and shortens the address the page
was opened at and any address `history.pushState` or `replaceState` is
given, which is how the Product Filters block's router goes to a filtered
address. The designer's address following (`address.ts`) writes the short
names itself.

#### Dependent attributes for a theme

`Storefront\AttributeDependencies` serves, on the
`pixonaut_wc_storefront_attribute_dependencies` filter, which attribute each
dependent attribute applies under, read from every published variable
product's variations by `ApplicableAttributes::parents()`: for each
attribute some variations set and others leave unset, the attribute every
variation sets whose value alone decides whether it applies (the nearest
before it in the product's order when several do), and those values. Only
global attributes take part; products add up. The answer is kept with
WooCommerce's `product` transient version; once a product changes it is
served as it was kept until the `pixonaut_wc_refresh_filter_data` job has
worked it out again (see above), and only a store with nothing kept reads
it while a page waits.

```php
$dependencies = apply_filters( 'pixonaut_wc_storefront_attribute_dependencies', array() );
// array( 'pa_ramfarg' => array( 'pa_inramning' => array( 'ram', 'hangare' ) ) )
```

Each dependent attribute's taxonomy maps to the taxonomy of the attribute
it depends on, and to the slugs of the values it applies under. Without the
plugin, the filter returns the default given.

The shop's own filters read the same store-wide answer
(`AttributeDependencies::store()`): a dependent attribute's filter passes a
variation, and a card, holding a chosen value of the attribute it depends
on that it does not apply under (`FilterMatches::exempt()`), while the
variation holds no value of the dependent attribute itself. With
`filter_inramning=hangare,ingen&filter_ramfarg=ek`, the bare variations
pass the frame colour's filter; with only `filter_ramfarg=ek`, none does.
While a filter is waived, `Storefront\DependentFilterQuery` widens the
listing's tax query so a product holding a waiving value is read too, and
filters by terms rather than WooCommerce's attribute lookup table for that
listing. The plugin sets `woocommerce_layered_nav_default_query_type` to
`or`, so values of one attribute combine with "or" unless the address
carries `query_type_<attribute>=and`.

#### An archive's index for a theme filtering in the browser

A theme that filters, sorts and counts a product archive in the browser
declares `add_theme_support( 'pixonaut-archive-index' )`. The plugin then
keeps one index per archive a shopper opens (the shop page, each product
category and tag; not a search): every card the archive lists, with what
the rules above read of it. Without the declaration nothing is built and
archives work as they always have.

- **Discovery**: the archive's head carries
  `<script type="application/json" id="pixonaut-archive-index">{"url", "version", "count"}</script>`
  (`Storefront\ArchiveIndexDiscovery`), `count` being the cards it lists
  unfiltered. The first visit to an archive queues the index's build and
  prints nothing; the page names it from then on.
- **The index**: `GET /pixonaut/v1/archive-index/<archive>?v=<version>`
  (`Storefront\ArchiveIndexRoute`), `<archive>` being `shop`,
  `product_cat-<term id>` or `product_tag-<term id>`. It answers JSON,
  compressed with gzip when the browser takes it, with
  `Cache-Control: public, max-age=31536000, immutable` and the version as
  its `ETag`. An older version answers the current index, cached for a
  minute; an archive without an index answers `404`.
- **What it holds** (`Catalogue\ArchiveIndexBuild`, `Catalogue\ArchiveCards`):
  the store's currency; the filters, one per global attribute the cards'
  variations hold (keyed by the attribute's short name, values by slug, in
  the store's order, a dependent attribute naming the parent values it
  applies under), then the price; the sort menu WooCommerce last showed
  on an archive; and the cards in the store's default order, each with its
  place under every WooCommerce sort, its own values, the attributes its
  product is listed by, those it shows only while filtered, the attributes
  its page lets a shopper choose, and its variations the shop offers, in the
  order a filtered listing prefers to open the card on, each with the values
  it is sold in, its displayed price and regular price, and the pictures a
  filtered card shows of it. A product with pages is a card per page it
  lists, in its order, each with its `page` key and listed by the Theme
  attribute, its variations holding the page's theme: an archive that is
  not one of the product's own categories marks the pages past the
  product's cap `onlyFiltered` by theme, and leaves out a layout's page
  past it. A card with a `page` is never another card's swatch. Pictures are listed at the `large` size, the
  one WooCommerce's Product Image block prints on a card; a theme whose
  cards print another size, as a classic theme's loop prints
  `woocommerce_thumbnail`, names it with
  `pixonaut_wc_archive_index_image_size`, which the card swatches follow
  too. The rules a client applies to reproduce the
  server's listing, links, pictures and counts, and fixtures generated from
  the server's own listing, are in `tests/fixtures/archive-index/`.
- **When it is built**: by the Action Scheduler job
  `pixonaut_wc_catalogue_archive_indexes`, never on a shopper's request, a
  minute after anything it reads changes (a product or variation, its meta,
  terms or status, a category, tag, attribute or value, the currency, tax,
  stock and sorting settings, the plugin's listing settings), once for a run
  of changes, and no sooner than five minutes after the last build started,
  ahead of jobs queued at Action Scheduler's default priority, such as
  pictures being drawn. An index's version changes only when its content does. An
  index older than a day is built again on the next visit, and an archive
  nobody opened for thirty days is dropped. Each index is kept compressed in
  the option `pixonaut_wc_archive_index_<archive>`.
- **Counts elsewhere**: a theme printing how many products a category or
  tag holds outside its archive, such as on the category's tile, asks
  `apply_filters( 'pixonaut_wc_archive_card_count', $count, $term )` for
  the cards the archive lists unfiltered, the index's `count`, so a product
  listed once per card counts once per card there too
  (`Storefront\ArchiveIndexDiscovery`). The count passed in stands for any
  other term, without the theme's support, and until the archive's index
  is built. Asking counts as a visit: it queues the build of an index that
  is missing or a day old, and keeps the index while the count is shown.
- **A theme's own fields**: `pixonaut_wc_archive_index_card` and
  `pixonaut_wc_archive_index_variation` filter each card and each variation
  row while the index is built, and `pixonaut_wc_archive_index_image_size`
  names the size its pictures are listed in ([hooks](../hooks/)).

## Pages of a product

A product whose templates have themes (or, without themes, more than one
layout) has a page per theme (or layout), kept in the plugin's table
`{prefix}pixonaut_pages` (`Pages\PageTable`). A page's key names its axis,
`theme:hav` or `layout:storebror` (`Pages\PageKey`).

- **Identity and address**: `product_id`, `lang`, `page_key`, `slug`,
  `kind` (`page`, or `old` for an address the page had before, with
  `target_id` its page), unique by `(lang, slug)` and
  `(product_id, lang, page_key)`. A page's slug is made once, from its name
  when it first appears ("Arktis – Personlig födelsetavla"), and then
  changes only through `PageSlugs::rename()`, which keeps the old one as an
  `old` row. Every slug write holds the MySQL named lock
  `{prefix}pixonaut_pages`, so two never interleave, and a rename that
  fails leaves the rows as they were.
- **Projection**: `state` (`sold`, `unchecked`, `retired`, `excluded`,
  `gone`), `reason`, `position`, `popularity`, `indexable`,
  `text_post_id` and `source_hash`, rewritten by `PageRows::project()`
  from the product's record whenever `Themes\Projection` works it out. A
  write the database refuses (other than a slug or key taken meanwhile)
  throws `Pages\PageWriteFailed` once the other pages are written; the
  projection job logs it and runs the product again, with the same backoff
  as when Pixonaut does not answer.
- **Routing**: the `request` filter (`PageRequest`) finds a page's slug
  where WordPress parsed a product's and puts the product's own slug in its
  place, keeping the rest of the request (a `%product_cat%`, the options a
  link chooses); `PageRequest::current()` is the page the request shows.
  `redirect_canonical` leaves a page's address alone.
- **Add to cart**: WooCommerce adds to the cart on `wp_loaded`, before the
  request is read as a page, so the product form of a theme's page carries
  a hidden `pixonaut_page` field with the theme key
  (`woocommerce_before_add_to_cart_button`, `Pages\PageField`), and the line
  buys that page rather than the default one.
- **Product URL**: `post_type_link` (`PageUrls`) gives a product with pages
  the request's page inside a page request and its default page anywhere
  else; `woocommerce_cart_item_permalink` and
  `woocommerce_order_item_permalink` give a line's page.
  `PageUrls::bare()` reads the product's own address, which answers 302 to
  the default page. A query's products have their pages read in one query
  on `the_posts` (`PageTable::prime()`), so a listing's links make none
  per product.
- **Slugs** are unique among pages and products both ways
  (`pre_wp_unique_post_slug`, `PageSlugs::refusal()`), and the nightly
  `pixonaut_wc_pages_audit` logs any overlap.
- **Name**: `PageNames::name()` ("Arktis – Personlig födelsetavla") is the
  page's document title, SEO plugins' title and its heading.
- **Full-page caches** (`Pages\PagePurge`): a product's response carries a
  `Surrogate-Key` header, `product-<id>`, and `theme-<key>` on a theme's
  page. When what a product's pages show changes, the request queues a
  purge of its tag and of every address the table has of it (its own
  address, each page's in every state, each old address), read at once; a
  theme's term edited or deleted queues its tag and its pages' addresses in
  every product. Once the request is done, `pixonaut_wc_storefront_purge`
  fires once with the tags and the addresses ([Hooks](../hooks/)), for a
  CDN that drops by tag or a cache that drops by address. A purge is
  queued by every projection of a product with pages (a template
  published, a save, a theme's term edited, an exclusion), a save of the
  product or a variation, a product's post about to be updated (at the
  addresses it had), a theme's slug changed (under its old key too), a
  page's address changed, a product trashed or deleted, and `PagePurge::page()`
  when a page's own text changes. Kept reads (`ProductPageCache`) are keyed
  by the request's page too, so one page never takes another's designer.
- **Languages** (`PageLanguages`, WPML's language API, which Polylang
  answers too): a product translated into another language has a row per
  page there, keyed by the product in the shop's default language, its
  slug made once from the theme's term and the product's name in that
  language; the translation itself makes no rows. A slug is looked up in
  the request's language, then in the shop's, and a page in another
  language renders the product's translation there (`PageRequest::of_post()`
  answers the page for either post). The translation's permalink is its
  original's page in its own language. `indexable` is judged per row, from
  the texts in its language; a language the product is no longer
  translated into leaves its rows gone. A translation saved, trashed,
  restored or deleted projects its original, and its page responses are
  tagged and purged as the original's.
- **Sitemap** (`CardSitemapProvider`, in WordPress's sitemaps and in Yoast
  SEO's and Rank Math's index): every sold page search engines may list
  (`indexable`), in every language, of published products without a
  password, then the split cards. A product with pages leaves the products'
  sitemap (`wp_sitemaps_posts_query_args`, `wpseo_sitemap_entry`,
  `rank_math/sitemap/entry`), so its own address, its old slugs and its
  pages that are not listed are in no sitemap.
- **hreflang** (`PageAlternates`): a page search engines may list names
  the rows of the same `(product, page_key)` listed in the other languages,
  by `PageLanguages::tag()`, with `x-default` the shop's language's row
  when it is listed; none when no other language is. WPML's
  (`wpml_hreflangs`, `wpml_hreflangs_html`) and Polylang's
  (`pll_rel_hreflang_attributes`) own links are left out on a page.
- **Structured data** (`PageStructuredData`, printed on `wp_footer`): one
  `ProductGroup` per layout sold on the page (the page's own layout on a
  layout's page), `productGroupID` `<product>-<layout>` and items
  `<variation>-<theme>-<layout>` (`PageOfferIds`). Each variation the
  page sells (`PageOffers`, which the feed reads too) is a `Product` with
  its `Offer`; each other page of the product search engines may list is a
  `Product` with its `url` alone. The product's rating is the group's.
  WooCommerce's description of the page's product is not made, and the
  product pieces of Yoast SEO's graph (`wpseo_schema_graph`) and Rank
  Math's (`rank_math/json_ld`) are taken out (`CardStructuredData`).
- **Pictures** (`PagePictures`): on a page, each of the product's and its
  variations' Pixonaut pictures ([product pictures](#product-pictures)) is
  answered as the same picture drawn in the page's look (the theme key, or
  the layout's handle), through `wp_get_attachment_image_src` and
  `wp_get_attachment_url`, with no `srcset`: the classic gallery, the gallery
  blocks, the image of the variation the form picks (`found_variation`), and
  anything else reading the attachment's image on the page. The featured
  image stays the attachment, and nothing is added to the media library.
  The picture job records on each attachment what it was drawn from
  (`_pixonaut_picture_drawn_from`: template version, blank, placement, view
  or photo, variant, showcase set, value set, print size); a picture without
  that record, the store manager's own images and other products' pictures
  are left as they are. A page's picture is a file under
  `uploads/pixonaut-page-pictures/`, named by everything it is drawn from,
  at a long edge of 1200 px (or 300 px for a thumbnail), and never drawn
  again; it goes when its attachment is deleted. Until it is kept, the page
  prints `GET /wp-json/pixonaut/v1/page-picture/<attachment>?edge&layout&theme&v&sig`,
  signed with the site's salt (`v` names what it is drawn from, so an address
  printed before the picture was drawn again or the store reconnected only
  ever answers the attachment's own image), which has Pixonaut draw it
  (`GET /t/{id}/mockup.png` or `preview.png` with `layout` and `theme`),
  keeps it and answers it, cached for a year. While another request draws
  it, for a minute after Pixonaut failed, and for good once Pixonaut refused
  the look (`404`, `422`; logged), it answers 302 to the attachment's own
  image, not cached. An address the site did not sign answers 404.
- **Shopping feed** (`PageFeed`, `PageFeeds`): a Google Merchant Center
  RSS 2.0 feed per language at `uploads/pixonaut-feeds/products.xml`
  (`products-<lang>.xml` for another language), built by the Action
  Scheduler job `pixonaut_wc_pages_feeds` into a file of its own
  (`<feed>.<token>.writing`) it then renames over the last, unless a later
  build started meanwhile (the option's `ran`, read from its row): then
  the later build publishes, and the earlier one records nothing. A failed
  read of the pages or a short write keeps the last file. Its items are
  the offers `PageOffers` works out for the structured data, each sold
  page's in the layout it opens on (its first sold layout): `id` and
  `item_group_id` from `PageOfferIds`, `link` the
  page with the variation's attributes, `price` and `availability` as the
  page's `Offer`, `image_link` the variation's picture in the page's look
  (the job reads it as a request for the page would,
  `PageRequest::as_if()`), `pattern` the theme's name, `size` the
  variation's values, `condition` `new`, `identifier_exists` `no`; more
  through `pixonaut_wc_pages_feed_item`. A build is queued a minute after
  `pixonaut_wc_storefront_purge`, a stock change of a product with pages,
  or a change of the store's currency, tax, name or permalink settings, no
  sooner than five minutes after the last one started, and each build
  queues the next a day later as it starts (a failed one brings it forward
  to the soonest a build may run). Once a feed is built, Google for
  WooCommerce's sync leaves out products with pages and their variations
  (`woocommerce_gla_get_sync_ready_products_pre_filter`).
- **Sold by theme** (`ThemeSales`, `ThemeSalesPage`, `templates/admin/theme-sales.php`):
  per theme key, the line items of paid orders (`wc_get_is_paid_statuses()`,
  and `refunded`) made in a period, by `_pixonaut_theme_key`: distinct
  orders, `_qty` and `_line_total`, plus the refund lines of the period (`_refunded_item_id`
  pointing at such a line), read from the HPOS or the posts tables as the
  store keeps orders. Under the plugin's menu, for `view_woocommerce_reports`.

### Turning into another page

On a page of a product, the product form carries the switch's settings
(`Pages\PageSwitch`, a hidden `<span data-pixonaut-page-switch="…">`
printed on `woocommerce_before_add_to_cart_button`): the contract's
`version`, `swap` (whether the theme takes part), the `parts` a theme may
mark, the `page` shown, the product as analytics names it (`item`: its
SKU, else its id, and its name), and each page that shows (sold, or not
checked yet) in its order, with its `key`, `url`, `label` (its theme's or
layout's name), `name`, and the look the product sells on it
(`Pages\PageLook::sold()`): a theme's page its `theme` key and the
`layout` handle of the first layout the product sells (none when its
templates have no layouts), so a layout the product excludes is never the
one a page opens in; a layout's page its `layout` handle. The storefront
script mounts every side with them as the SDK's looks (`looks`, each
keyed by its page key, and `look`, the page's own; a product with one
page offers no looks and opens in its page's), so a page address opens
the designer in its look; a design being edited from the cart keeps its
own look. The page reads each side's template on the server in the parts
of that look the template has, and draws the picture the preview shows
until the designer has drawn in it too. When a side shows another look,
every other side takes it too, and the page turns into its page:

- **In place**, under a theme that declares
  `add_theme_support( 'pixonaut-product-switch', array( 'version' => 1 ) )`
  and marks each part of its product page that differs between pages with
  `data-pixonaut-page-part="<name>"`, a name of `title`, `breadcrumbs`,
  `summary`, `description`, `gallery`, `reviews`, `theme-products` or
  `related` (`PageSwitch::PARTS`). The script fetches the page's address and
  puts each marked part of it in place of this page's, but one holding the
  designer; then the head's title, canonical, `hreflang` alternates, robots,
  description, Open Graph and Twitter tags, the JSON-LD scripts outside the
  parts (in the head or the footer, where WooCommerce prints its own), and the form's
  `pixonaut_page` field and action. A WooCommerce gallery in a part is set
  up again; `pixonaut:page-swapped` fires on the document with
  `{page, url, parts}` for the theme's own scripts. The last pick wins over
  any still fetching, and a tile pointed at or focused fetches its page
  ahead. A page that marks other parts than this one, or that does not
  answer, is opened instead.
- **By opening the page**, under any other theme: what the shopper entered
  on each side and the variation choices go into `sessionStorage`
  (`pixonaut-page-carry`), and the page they open takes them back once.

The first page shown in place adds a history entry and later ones replace
it, so Back returns to the landed page and then to the listing; Back and
Forward show an entry's page, variation choices and look again. The page's
address keeps the query the page was opened with.

Analytics: a pick tells the store's Google tag `select_item_variant`, and
each page shown in place `view_item` once (the landed page's is the store's
own page view), with `items: [{item_id, item_name, item_variant}]` (the
product, the page's name, its theme's name) and nothing the shopper
entered, through `gtag` when the page has it, else its `dataLayer`; nothing
when the WP Consent API says the shopper has not consented to statistics.

## JavaScript hooks

Through `@wordpress/hooks` (`wp.hooks` on the page):

| Hook | Kind | Arguments |
| --- | --- | --- |
| `pixonaut.designer.mountOptions` | filter | `options` (the SDK's split mount options), `{productId, side}` |
| `pixonaut.designer.approved` | action | `{productId, side, result}`, `result` being what `approve()` resolved: the proof (`proofToken`, `proofUrl`, `expiresAt`, …), its `placementId`, and `sides`, the proof of each side the designer approved, the lead first (one, as each side's designer sells one placement) |
| `pixonaut.cart.beforeSubmit` | action | `{productId, form, designs}`, `designs` being the proof tokens by side, already in their fields; a side printed as pages has a list of its pages' tokens, the first page's first |
| `pixonaut.storefront.label` | filter | `text`, `key`, `context`; see [Label keys](../label-keys/) |

```js
wp.hooks.addFilter( 'pixonaut.designer.mountOptions', 'my-theme', ( options ) => ( {
	...options,
	layout: 'steps',
} ) );
```

## DOM events

Dispatched on the `.pixonaut-form` element; they bubble.

| Event | When | `detail` |
| --- | --- | --- |
| `pixonaut:designer-approved` | A side's proof is ready | as `pixonaut.designer.approved` |
| `pixonaut:cart-before-submit` | The form is about to be sent. Cancelable: `preventDefault()` keeps it, and the designer unlocks. | as `pixonaut.cart.beforeSubmit` |
| `pixonaut:price` | The chosen variation changed the price shown, or the original came back (see [Price](#price)). Not cancelable; fires also without a target to write in. | `{productId, side, printSizeIndex, variationId, priceHtml}`: the product's first side, the variation's starting print size on it as an index into its mounted menu (`null` without a size menu, or for a variation that is not personalised), the variation whose price is shown (`null` when the original came back), and the HTML written into the targets |
| `pixonaut:page-swapped` | Dispatched on the document once another page of the product is in place ([Turning into another page](#turning-into-another-page)). Not cancelable. | `{page, url, parts}`: the page's key, its address and the names of the parts put in place |
| `pixonaut:apply-choices` | Dispatched on the add-to-cart form itself, and not bubbling, before the designer reads the form's choice. The script that hides the options a choice leaves no use for answers it by hiding them, and filling their fields, at once rather than after its pause. A theme may dispatch it too, before it reads the form. | none |

## Submitting

The script listens for the add-to-cart form's `submit` in the capture phase,
before the theme's own handlers. It approves every side, writes the tokens,
then sends the form on with `requestSubmit()`, so every other handler runs
as usual. When one of them stops the browser from sending it (an AJAX add to
cart), the designer unlocks; otherwise it stays locked while the page
leaves. A button the SDK draws inside the form is not taken as an add to
cart.

## Checkbox approval

On a product whose approval mode is `checkbox`
([Approval modes](../../merchant/approval-modes/)), the `pixonaut_approve`
box is `required`. Adding to the cart with it unticked keeps the form from
sending and, in place of the browser's own message:

- adds `is-invalid` to `.pixonaut-approval`;
- sets `aria-invalid="true"` on the box and focuses it;
- shows `.pixonaut-approval__error` (`role="alert"`) with the label
  `approval_required`.

Ticking the box removes all three. Style the error state with these classes;
the wording comes from the label. Add to cart also refuses a form posted
without the box (the same label, as a notice) before committing anything,
and records the consent `{kind: "checkbox", at}`.

Each side's design also records whether its preview was opened before the box
was ticked. A proof shown in the dialog below is reported to the SDK
(`reportPreviewOpened()`), so its `previewOpened` event reaches a listener of
yours. Adding to the cart writes the SDK's `wasPreviewOpened()` into
`pixonaut_preview_opened[<side>]` (`1` or `0`), and the commit sends it as
`previewOpened`. A change to the design makes the answer false again. A
product in another approval mode sends no answer, and its design says this
does not apply.

A `.pixonaut-approval__proof` button approves its side and shows the proof
in a modal `dialog.pixonaut-proof-dialog`, which the script adds at the end
of the `body` the first time a proof is opened. The dialog opens during the
click, named by the `proof_alt` label, with `.pixonaut-proof-dialog__loading`
(`role="status"`, the `proof_loading` label) and `aria-busy="true"` until the
proof is ready; then `img.pixonaut-proof-dialog__image` shows it. The image is
fetched from the proof's `proofUrl` and shown from a `blob:` address, so
Pixonaut's address is nowhere on the page, and the page's address does not
change. The dialog closes with `.pixonaut-proof-dialog__close` (the
`proof_close` label, with the theme's button class from
`.pixonaut-approval`'s `data-pixonaut-button-class`), Escape or a click on
the backdrop, and focus goes back to the button. The form is free again
once the approval is made; closing the dialog before the proof is ready
leaves the approval made and gives up the image's download. An image that
cannot be fetched or drawn closes the dialog and shows the `design_failed`
label in `.pixonaut-form__error`. Style it by those classes; it takes
the page's font and colours, and the block theme's `base` colour as its
background. The button is the linked word of the `approve_preview` label, inside the box's
`label` (`.pixonaut-approval__proof--link`, drawn as a link), where `%1$s`
and `%2$s` mark it; clicking it does not tick the box. A label without the
marks (a store's own text) is printed as it is, with an `open_proof` button
per side after it, under a block theme with its button class. That
approval fires `pixonaut.designer.approved`, and add to cart sends its proof
token unless the side's `onChange` fired since, or the proof is within a
minute of its `expiresAt`. An `onChange` also unticks the box; a result whose side changed while it was being made is
made again. Each add to cart spends the proofs it sends: the next one
approves again.

The approval controls hide only once the product cannot be personalised for
the rest of the page (`.pixonaut-form.is-closed`); after a passing failure
they stay, and the next click retries the mount.

## A designer that cannot load

When a side cannot be mounted or proofed because the SDK's wasm failed its
integrity check (`wasm_integrity`), could not boot (`wasm_boot`) or came from
another release (`wasm_version_mismatch`), because the template is newer
than the pinned SDK's renderer draws (`sdk_outdated`: Pixonaut refuses it to
this release, or the renderer rejects the document with
`UnreadableDocumentError`), or because Pixonaut refuses the blank and
placement (`unknown_placement`), the form shows
`personalisation_unavailable` for the rest of the page's life and the script
posts `{product, side, reason}` to
`POST /wp-json/pixonaut/v1/storefront/unavailable`. When the SDK's script
itself does not load (blocked by the Content Security Policy, refused by its
SRI, or the CDN unreachable), it reports `sdk_load` for the first side and
shows the same label, but the next add to cart tries again. Any other
failure to mount (a network error) shows the label without a report and is
tried again too.

While the form shows the label, the preview is marked `is-unavailable`: its
sides are hidden, `.pixonaut-preview__images` shows the product's own images
(its featured image across the preview and its gallery's under it, or
WooCommerce's placeholder), and the note under the preview is hidden. The
quantity and **Add to cart** stand in the add-to-cart form as on any other
product, under the label. A designer that mounts again shows the sides and
the note again.

The route is public and acts on one report per product, side and reason an
hour. An `unknown_placement` report is checked with
`GET /v1/templates/{id}/constraints` for the placement stored on the product,
whatever `pixonaut_wc_storefront_mount_options` changed, before the product
is flagged invalid (reason `unknown_placement`) with an admin notice; a
configuration saved while Pixonaut is asked is kept. On a variable product
the script reports the chosen variation's id, and only that variation
becomes unavailable on the page; the route checks the variation's placement
and flags the configuration that holds it: the variation's when it
overrides its product's, else the product's. An SDK failure only
raises an admin notice, since it happened in one browser; an
`sdk_outdated` report's notice asks the store manager to update the plugin,
which pins the SDK release it loads. Its key names that release
(`UnavailableReports::outdated_notice_key()`), and on `admin_init` a notice
raised under another release is dropped, so a plugin update that pins a newer
SDK clears it; a template still too new raises it again.

## Personalise button

On a product whose layout is the button, the plugin prints
`storefront/button.php` at `woocommerce_after_add_to_cart_quantity`, directly
before WooCommerce's button in the add-to-cart form, and loads the stylesheet alone (no script, no SDK),
except on a variable product, where the storefront script follows the
chosen variation (see [Variations on the button layout](#variations-on-the-button-layout)).

| Template | Printed | Holds |
| --- | --- | --- |
| `storefront/button.php` | At `woocommerce_after_add_to_cart_quantity`, inside the add-to-cart form | An empty `.pixonaut-personalise`, never drawn, holding the state data; as its siblings, direct children of the form's row, a `.pixonaut-personalise__button` submit button in WooCommerce's classes (`single_add_to_cart_button button alt`, and the block theme's button class) named `pixonaut_open_designer` whose value is the product id, or `.pixonaut-personalise__unavailable` when the product cannot be personalised now; while a returned design could not be kept yet, a `.pixonaut-personalise__retry` button named `pixonaut_add_design` whose value is its visit's key. On a variable product, `data-pixonaut-variations` and all of them, those not shown `hidden`; the buttons not shown are `type="button"`, so Enter in the quantity field adds the variation instead |
| `storefront/personalised-notice.php` | At `woocommerce_before_add_to_cart_button`, once per waiting design | `.woocommerce-info.pixonaut-personalised` with `data-pixonaut-design="<product id>:<variation id>"`, the `change_design` link (`.pixonaut-personalised__change`), or a `change_design_side` link per side, the `start_over` link (`.pixonaut-personalised__start-over`), and a hidden `pixonaut_personalised` field, which makes the Add to Cart with Options block post its form |
| `storefront/in-cart.php` | In place of the add-to-cart form, when a cart line holds the design the page shows: on `woocommerce_simple_add_to_cart` and `woocommerce_variable_add_to_cart`, which WooCommerce's classic template, its Add to Cart form block and a page builder's widget all fire, or in place of the `woocommerce/add-to-cart-with-options` block's output | `.pixonaut-in-cart`: `.pixonaut-in-cart__status[role=status]` with `.pixonaut-in-cart__message` (`in_cart`, the line's options and its quantity) and the `change_line_design` link (`.pixonaut-personalised__change`), or a `change_design_side` link per side; `a.pixonaut-in-cart__view` to the cart (`view_cart`), in WooCommerce's button classes; `a.pixonaut-in-cart__another` to the plain product page (`make_another`) |
| `storefront/design-gallery.php` | After WooCommerce's gallery (`woocommerce_before_single_product_summary` at 21, or after a gallery block), once per waiting design | `.images.pixonaut-design-gallery` with `data-pixonaut-design`, and per side a `.woocommerce-product-gallery__image` holding the design's picture |

The button is a direct child of the form's row, as WooCommerce's is, because
themes and WooCommerce's own block styles lay out
`form.cart > .single_add_to_cart_button`. The plugin adds no rule or code for a
particular theme: a theme styles and places the button as it does Add to cart,
with a hidden quantity the row holds what is left, and an unavailable product
shows the message where the button goes.

The stylesheet hides the form's other submit buttons while
`.pixonaut-personalise` is in it and not `hidden`, and a shown
`.pixonaut-design-gallery` hides the gallery before it. Pressing the button posts the add-to-cart
form (with its `quantity`) to the product page. Before WooCommerce's own form
handler, at `wp_loaded`, the plugin:

1. checks the product is published, not behind a password, purchasable, and
   for a variable product one of its variations;
2. finds the product's designer link in the designer language (the
   **Designer language** setting, or the visitor's language when it follows
   the site; `Storefront\KeptDesignerLinks`; a link without `locale` is kept
   under `workspace`). The link is minted once
   (`POST /v1/templates/{id}/designer-links`) for the first side's template,
   without `state`, `expiresInDays` or `designLimit`, so it works until it
   is withdrawn: one side at the top level, or 2–25 under `sides` with each
   side's `key`, `label` and, when it differs, `templateId`; each side's
   blank, placement and print-size menu with the size marked **Starts
   selected** chosen (`selectedPrintSizeIndex`), and the product's starting
   view as `initialView` when it names one; the
   blank variant the product or variation sells as `variants` (that one
   alone, since the cart adds the variation the link was minted for) and
   `initialVariant`; on a side printed as pages, `pages`, whose `min` and
   `max` are both the page count the product or variation is sold at
   (`Catalogue\BlankOptionLinks::page_count()`; the blank's cached views say
   which placements are printed as pages, and no link is made while Pixonaut
   cannot be asked, or at a count nobody can read), its pages offering the
   template's own layouts; and `views`, the ticked views of the side's placement,
   only when they leave out one the variant is photographed in there (absent,
   Pixonaut shows every view and its Design view);
   `returnUrl` (the home page with
   `?pixonaut_designer=return&pixonaut_product=<id>&pixonaut_variation=<id>`)
   and `locale` (absent for the workspace's default); `layout` (`page` or `steps`) when the
   product's or the store's **Form layout** fixes one (`FormLayout`), absent
   for the template's own; and `name`: the product's name and id, and
   the language when it is not the site's, at most 80 characters. The
   `pixonaut_wc_storefront_designer_link` filter changes the body. The link's
   id, address and a hash of its body are kept in the product's or
   variation's `_pixonaut_designer_links` meta, by language, and reused
   while the body is unchanged; a changed body takes the kept link's name
   away (`PATCH /v1/share-links/{id}`), mints a new link and withdraws the
   kept one (`DELETE /v1/share-links/{id}`). One request at a time mints a
   product's link, holding a `pixonaut_wc_designer_link_lock_<id>` option;
   another that needs the link meanwhile waits up to five seconds for it,
   then mints its own. When Pixonaut answers `share_link_name_taken`, a link
   kept for the product a moment ago is used; otherwise the link is minted
   without a name. Saving a product in the admin mints the links of the product or
   its variations, so a refusal such as `print_size_illegal` raises a notice
   on its screen, and withdraws those no longer on the button layout. Pixonaut makes a link with more than four sides
   but answers it with a `sides_over_recommended` warning, which the plugin
   logs (WooCommerce > Status > Logs, source `pixonaut-api`); the product's
   Pixonaut tab shows the same advice once it has more than four sides. A
   product without a blank has one side: Pixonaut takes several sides on no
   blank, but the plugin links such a product to one template only;
3. keeps the posted `attribute_*` values and the quantity, which the product
   page offers on return, in the customer's WooCommerce session for 24 hours, under the product and variation (a
   second press for the same product replaces them), with a random `state`
   for this trip (32 letters and digits), and redirects to the link's `url`
   with `state=<value>` added. The link itself stays the same for every
   customer; only the address the customer is sent to carries the trip's
   state, so a cached page never holds it.

Pixonaut sends the customer back to `returnUrl`, keeping its query, with
`proofToken` (one side) or `proofToken[<side key>]`, or with no token when
they cancel, and the trip's `state` unchanged. An approval holding a side
printed as pages, such as a notebook designed a page at a time, returns
`proofSet=<ref>` instead of tokens: the handler reads it with
`GET /v1/proof-sets/{proofSet}` (`Api\Answers\ProofSet`), which lists one
proof per side and one per page of a side of pages (`page` from 1; `key`
null on a link of one side). The pages must run from 1 with none missing or
repeated, or nothing is committed. Each page's token is committed as a
side's is, as a design of its own (`Cart\ProofTokens`); the cart line keeps
each design with its page (`CommittedSide::$page`, its slot `<side key>#<page>`),
and the line's page count is the number of its pages. A book of another count
than the product or variation is sold at is refused with `design_mismatch`
before anything is committed (see [Page count](#page-count)). The product page offers
a change button per page, which corrects that page alone. A set Pixonaut does not
know (`404 unknown_proof_set`) is treated as an unknown visit; an expired one
(`410 proof_set_expired`) drops the retry kept for that set, and no other, and
asks the customer to approve again (`design_expired`). A set that cannot be
read now (a timeout, another refusal) is kept with the visit, and the
product page's `pixonaut_add_design` button reads it again. A commit refused `429 rate_limited`, which a
long book's commits may meet, is sent again after its `Retry-After`, while the
waits of all the return's commits together fit in
`Api\Designs::RATE_LIMIT_BUDGET_SECONDS` (`Api\RateLimitBudget`); past that the return is
kept for another try, and the pages committed already are adopted again under
their idempotency keys. Pixonaut neither checks nor
stores the state; matching it to a trip is the plugin's job. The session
remembers the latest returns' proof tokens: the same return again is refused
with the `designer_visit_unknown` label before any visit is touched. A
`state` naming a visit of a link minted before links were kept per product
takes that visit. The return handler then takes the visit of the product and variation the query names
out of the session. With none there, in another browser or after a session
ended, it commits nothing: it keeps the tokens under a visit of the product with
no attributes chosen, adds the `design_ready` notice and sends the customer to
the product page, where the button template offers `pixonaut_add_design`. That
button is posted from the store's own page, so a return address someone else
opened never commits a design. Otherwise it
commits the designs, checked as an inline add to cart's are
(`AddToCart::commit_designed()`, firing `pixonaut_wc_cart_designs_committed`).
Nothing joins the cart: committing is what lets Pixonaut draw the design. The
line is kept in the customer's session under `pixonaut_personalised_designs`, by a
random key (`Storefront\PersonalisedDesigns`), and the customer lands on the
product page with `?pixonaut_design=<key>` and the chosen options in the query.
The key finds a design only in the session holding it: a plain visit, or the
address in another session, shows the product fresh, and such a page is sent with
no-cache headers. When the commit is
refused for a reason that may pass (Pixonaut not reachable), the visit is kept
with its tokens and the button template offers `pixonaut_add_design` to try
again; a design found not to match the product is deleted and not kept. That
button shows only beside the Personalise button, never on the `designed` state.

With the `add_after_approve` setting on, the link's body has
`afterApprove: "add_to_cart"`, which only words the hosted page's button, and a
return whose `state` is that of the trip it takes adds the line to the cart
through WooCommerce's own form handler (`WC_Form_Handler::add_to_cart_action()`,
`Storefront\AddAfterApprove`), so other extensions' validation applies, and
lands on its page. The state is used once: taking the trip's visit, or keeping
it for another try, forgets it. Any other return, with no state, another
session's or one already used, never adds: it lands on the product page showing
the design, which the customer adds with WooCommerce's button, as with the
setting off. Pressing `pixonaut_add_design` never adds either. A refused add
lands on the design's page with the notice saying why.

Stores that had the setting on before it was briefly removed must turn it on
again: the update that removed it (migration 9, `ForgetAddAfterApprove`)
deleted the stored value, and it may already have run. The migration stays as
it is, so every store starts with the setting off whichever update it ran
first.

While the page shows a design for what the form holds, `.pixonaut-personalise`
and the button are `hidden`, so WooCommerce's own button shows with its own text.
The note posts the key as `pixonaut_personalised`:
`woocommerce_add_to_cart_validation` finds the line by it, while it is the design
of the product and variation posted, and checks it still
suits the product: the same blank variant, workspace, personalised sides and
standing designs, and each design still matching its side. Otherwise the design
is forgotten and the add is refused (`design_outdated` or `design_mismatch`).
It adds with the product's approval mode and the consent of now. A form left open
from before the design joined the cart still posts its key: a design a cart line
already holds is duplicated (`POST /v1/designs/{id}/duplicate`) under a new ref,
so two lines never hold one design; a refused copy adds nothing
(`design_not_saved`), and a copy whose add is refused afterwards, by WooCommerce
or another extension, is deleted as the request ends.

An add lands on the line's page, `?pixonaut_line=<cart item key>`, through
`woocommerce_add_to_cart_redirect`, unless `woocommerce_cart_redirect_after_add`
sends the customer to the cart; a refused add keeps showing the design. A cart
line's product link is that same page. A design a cart line holds has no
add-to-cart form on its page, under either address: `storefront/in-cart.php`
stands in its place and shows the gallery whatever the address's options say,
so nothing on that page adds a line or copies a design. A plain visit to the
product still has the form. The line being removed, or the cart emptied, forgets the
design without deleting anything, which `Cart\CartCleanup` deals with; so
does WooCommerce dropping the line as the cart's session loads
(`woocommerce_remove_cart_item_from_session`). A design no cart line holds is
deleted when it is pushed out by the session's tenth, or left in a session that
expired.

A design on a template with no blank whose `backgroundSeeThrough` is `true` gets
`.pixonaut-design-gallery__paper` in the gallery, which draws white behind it,
on the page only.

A link Pixonaut could not be asked to withdraw (it was not reachable, or
answered an error) is kept by `Storefront\DesignerLinkWithdrawals` in the
`pixonaut_wc_designer_link_withdrawals` option, and its
`pixonaut_wc_storefront_withdraw_links` Action Scheduler job
asks again after a minute, then twice as long each time, up to six hours,
until it is withdrawn; while the connection is paused it waits.

Disconnecting the store forgets every kept link and every link waiting to be
withdrawn, since Pixonaut withdraws them. A link is kept with the id of the
connection it was minted under, new each time the store connects, so one
kept for another connection is never used, even after connecting to the
same workspace again. A re-check of a
product (`Catalogue\ProductRecheck`) lists its template's designer links
(`GET /v1/share-links?kind=designer&subjectId=<id>&createdBy=me`) and
forgets those Pixonaut no longer lists. Deleting a product withdraws its
links; uninstalling removes the meta.

The return is not a REST route: a REST request without a nonce is a signed-out
request, and the customer's session and cart would not be the ones they left
with.

### Variations on the button layout

A variable product shows the button while it is personalised on the button
layout or, when it is not personalised, while one of its variations is and
none personalises inline (the inline designer then takes the page). The
button's state for each variation it sells is printed in
`data-pixonaut-variations`, by variation id:

```json
{ "123": "personalised", "124": "plain", "125": "unavailable" }
```

`personalised` shows the button, `unavailable` (cannot be personalised now,
or on the inline layout) shows the unavailable text in its place, and
`plain` (not personalised) marks `.pixonaut-personalise` `hidden` and hides the
button, so the add-to-cart button shows and the variation is added as it is: add
to cart asks a variation for designs only when its own configuration personalises
it. `designed` does the same for a variation whose design waits on the page, and
shows the box and the gallery whose `data-pixonaut-design` names that variation;
choosing another hides them, as a design belongs to the variation it was made
for. A page opening on a designed variation marks `.pixonaut-personalise`
`data-pixonaut-opens-designed`, so the button comes back when the choice is
cleared. The button carries WooCommerce's class, so WooCommerce's variation
script marks it `disabled wc-variation-selection-needed` too; the storefront
script takes those off on a press, so the store asks for the options itself. The
script follows the form's `variation_id` field as it does for the
inline designer, and keeps the state the page printed while no variation is
chosen: the product's own, hidden when only its variations personalise.
Pressing the button starts the designer on the chosen variation's
configuration; pressed with no variation chosen, the plugin adds the
`choose_options` notice and sends the customer back to the product with the
options as they left them in the query, for the form to open on.

An overriding variation with `layout: null` takes the product's layout
(`ProductConfig::config_for`), which the `pixonaut_wc_catalogue_layout` filter
then sees; only a product's null follows the store's default.

`data-pixonaut-prices` holds each variation's price HTML by id. The script
writes the chosen variation's in the targets described under [Price](#price)
and `pixonaut:price` fires as on the inline layout, with `printSizeIndex`
`null` and, on a product only its variations personalise, an empty `side`;
WooCommerce's own variation price in the form is hidden. The page opens on the
opening variation's price, with the product's own in
`data-pixonaut-product-price` and the choice it is for in
`data-pixonaut-opening-choice`.

### Corrections on the hosted page

A design made on the button layout is corrected on Pixonaut's hosted
correction page (`Storefront\HostedCorrection`): the plugin mints a correction
link with `returnUrl` and `state` (`POST /v1/designs/{id}/correction-links`,
2 hours, no `locale`; the page is English) and redirects to its `url`. One
link opens one design, so one side. Both ends run at `wp_loaded`, as the
designer's do.

| Trip | Starts at | `state` | Returns to | With a `proofToken` |
| --- | --- | --- | --- | --- |
| From the product page | `?pixonaut_correct=product&item=<product id>:<variation id>&side=<side key>` | random, single use, kept in the WooCommerce session with the design and side for 2 hours (`Cart\CorrectionTrips`) | `?pixonaut_corrected=product` | `PATCH /v1/designs/{id} {proofToken}`; the waiting design takes the revision and proof, and a cart line holding it takes them with the consent as an inline update (`pixonaut_wc_cart_design_updated` fires); then the product page |
| After asking for changes | `?pixonaut_correct=order&state=<signed state>`, where the proof page's return route sends the customer | the signed state, carried there and back as it is, so it opens again until the line holds another revision | `?pixonaut_corrected=order` | `PATCH`, then `POST /v1/designs/{id}/approve` with consent `edit`, as on the product page; then the order received page |

On the button layout, `woocommerce_cart_item_permalink` points at the line's
product page (`?pixonaut_line=<cart item key>`), which has the links. Approving on the hosted page stands in for the checkbox
mode's box. Cancelling (`state` alone) returns to the product page or the order with
nothing changed. A refusal adds a WooCommerce notice with the label the
product page shows (`design_changed_elsewhere`, `design_expired`,
`proof_changed`, `edit_closed`, …) and returns to the same place; a product
page `state` the session does not hold shows `correction_visit_unknown`, and a
saved change `design_updated`. When such a correction is refused with
`design_not_saved` or `personalisation_unavailable` (Pixonaut could not be
reached, answered with a server error, or the store is disconnected), the
trip is kept in the session with its proof token until it expires, and the
side's link saves that token again instead of minting another link. The order received page prints waiting
notices at `woocommerce_before_thankyou`, in the classic template and the
blocks, since it prints none of its own. An order `state` that is not the
store's goes to the home page.

