---
title: Abilities
description: The abilities the plugin registers on the WordPress Abilities API, for the MCP Adapter, and WooCommerce's MCP.
sidebar:
  order: 11
---

The plugin registers its abilities on the WordPress Abilities API (core
since 6.9) on `wp_abilities_api_init`, in the category `pixonaut`. Each has
an input and an output JSON schema, is shown in the REST API
(`/wp-json/wp-abilities/v1/abilities`) and is marked public for MCP
(`meta.mcp.public`), so with the
[MCP Adapter](https://github.com/WordPress/mcp-adapter) active an MCP client
lists and runs them like WooCommerce's own. An ability runs as the user the
client signs in as, and checks that user's capability itself.

| Ability | Does | Capability |
|---|---|---|
| `pixonaut-for-woocommerce/list-templates` | Lists the workspace's live templates, by `search`, `page` and `per_page`, with their `total`, each with the id a product is linked with, its aspect ratio and the print sizes the store's products sell it in | `edit_products` |
| `pixonaut-for-woocommerce/list-products` | Lists simple and variable products, in id order, with their Pixonaut setup and each enabled variation's; by `product_id`, `template_id`, `linked_only`, `page`, `per_page` and `variations_page` | `edit_products` |
| `pixonaut-for-woocommerce/link-product` | Links a simple or variable product to one template, optionally on a blank's placement | `edit_product` on that product |
| `pixonaut-for-woocommerce/unlink-product` | Turns personalisation off for a product, keeping its link | `edit_product` on that product |
| `pixonaut-for-woocommerce/set-variation-variants` | Sets which variant of its blank each listed variation of a variable product is printed as, by the variant's options | `edit_product` on that product |
| `pixonaut-for-woocommerce/get-product-variation-plan` | A variable product's variation plan (the blanks its variations are printed on, the attribute values that pick each, fixed options), its variation attributes with the blank option each stands for, and the blanks it uses | `edit_product` on that product |
| `pixonaut-for-woocommerce/generate-product-variations` | Makes, changes and disables a variable product's variations from its plan, one per combination of its attribute values; a dry run by default | `edit_product` on that product |
| `pixonaut-for-woocommerce/set-variation-print-size` | Gives one variation its own print size, checked with Pixonaut; a size it cannot print is refused | `edit_product` on that variation and its product |
| `pixonaut-for-woocommerce/set-product-setup` | Sets up a simple or variable product, or a variation, as its Pixonaut tab does: blank, sides, settings, views, printshop and blank variant | `edit_product` on that product (and on a variation's product) |
| `pixonaut-for-woocommerce/set-variations-setup` | Sets the same setup on many variations of one variable product, each as `set-product-setup` sets one | `edit_product` on that product |
| `pixonaut-for-woocommerce/set-product-showcase` | Sets which of its template's showcase sets a product's images are drawn with | `edit_product` on that product |
| `pixonaut-for-woocommerce/get-product-picture-views` | What a product's or variation's images are drawn on, the views and photos of its side's placement, and the showcase sets a product can show | `edit_product` on that product (and on a variation's product) |
| `pixonaut-for-woocommerce/set-product-picture-view` | Sets the view and photo one image of a product or variation is drawn on, or flat | `edit_product` on that product (and on a variation's product) |
| `pixonaut-for-woocommerce/get-product-form` | How a simple or variable product's designer form is arranged: each side's groups, where its options stand, group numbers and layouts, with the options and template fields an arrangement may name | `edit_product` on that product |
| `pixonaut-for-woocommerce/set-product-form` | Arranges a product's designer form: the groups of the sides named, where its options stand, group numbers and layouts, keeping its sides, print sizes and variations' setups | `edit_product` on that product |
| `pixonaut-for-woocommerce/set-product-values` | Sets a product's or own-setup variation's values for its sides' template layers, made into a value set its designer, pictures and cart name | `edit_product` on that product |
| `pixonaut-for-woocommerce/get-product-split-listing` | Whether each global attribute of a product lists its values as their own products, each value's card's own title and image, and the cards it is listed as now, combinations included | `edit_product` on that product |
| `pixonaut-for-woocommerce/set-product-split-listing` | Sets a product's "Cards in the shop" choice per global attribute, and each value's or combination's card's own title and image | `edit_product` on that product |
| `pixonaut-for-woocommerce/set-attribute-split-listing` | Sets a global attribute's "Cards in the shop" setting, which the products on Auto follow | `manage_product_terms` |
| `pixonaut-for-woocommerce/get-product-themes` | The themes and layouts a product's templates have, whether it sells each, its default page, and what holds it on a previous template version | `edit_product` on that product |
| `pixonaut-for-woocommerce/set-product-themes` | Sets the themes and layouts a product does not sell | `edit_product` on that product |
| `pixonaut-for-woocommerce/get-product-pages` | A product's pages: address, state, text, whether search engines list each and why not, its pins and default page | `edit_product` on that product |
| `pixonaut-for-woocommerce/get-page-texts` | The approved text and the draft of a product's pages | `edit_product` on that product |
| `pixonaut-for-woocommerce/set-page-texts` | Drafts texts for a product's pages, up to 50 | `edit_product` on that product |
| `pixonaut-for-woocommerce/approve-page-texts` | Approves the drafts of a product's pages and says whether search engines list each | `edit_product` on that product |
| `pixonaut-for-woocommerce/set-page-settings` | Sets a product's pinned pages, and its pages' slugs, search engine setting and gallery order | `edit_product` on that product |
| `pixonaut-for-woocommerce/get-theme-pages` | The pages of one theme or layout across the shop's products | `edit_products`; a product the user may not edit is left out |
| `pixonaut-for-woocommerce/rebuild-product-pages` | Queues working out up to 50 products' pages again | `edit_product` on every product named |
| `pixonaut-for-woocommerce/get-attribute-query-names` | The name each global attribute goes by in the shop's addresses (`?size=50x70-cm`) | `manage_product_terms` |
| `pixonaut-for-woocommerce/set-attribute-query-name` | Sets a global attribute's "Name in addresses", refusing one WordPress or WooCommerce reads or another attribute goes by | `manage_product_terms` |
| `pixonaut-for-woocommerce/get-attribute-choice-prices` | The price each global attribute's options show: none, what an add-on adds, a base choice's lowest price, or its price with the other choices | `manage_product_terms` |
| `pixonaut-for-woocommerce/set-attribute-choice-price` | Sets a global attribute's "Price beside each choice" | `manage_product_terms` |
| `pixonaut-for-woocommerce/get-shipping` | Every shipping zone with its locations and methods: a flat rate's cost excluding and including tax, free shipping's minimum order amount | `manage_woocommerce` |
| `pixonaut-for-woocommerce/set-shipping-method` | Changes a zone's shipping method, or adds a flat rate or free shipping; a cost can be given including tax | `manage_woocommerce` |
| `pixonaut-for-woocommerce/get-attribute-blank-options` | The blank option each global attribute stands for, the option value each of its values stands for, and the options it can be linked to | `manage_product_terms` |
| `pixonaut-for-woocommerce/set-attribute-blank-option` | Links a global attribute to a blank option and its values to the option's values, or unlinks it | `manage_product_terms` |
| `pixonaut-for-woocommerce/move-product-template` | Moves a product and its variations' own setups to another template version, keeping their sides | `edit_product` on that product |
| `pixonaut-for-woocommerce/use-product-picture` | Puts the Pixonaut picture back in place of the store manager's own image | `edit_product` on that product (and on a variation's product) |
| `pixonaut-for-woocommerce/reset-standing-layout` | Undoes the layout adjusted by hand for one option of a standing side | `edit_product` on that product (and on a variation's product) |
| `pixonaut-for-woocommerce/list-personalised-orders` | Lists orders with personalised lines, newest first, with each line's proofs and production status, and their `total`; by `order_id` (with each line's actions), `state`, `per_page` and `before` | `manage_woocommerce` |
| `pixonaut-for-woocommerce/act-on-order-line` | Runs an action the order screen offers for a line: `retry`, `reorder`, `settle_submitted`, `settle_failed`, `cancel`, `rehearse_<status>` | `manage_woocommerce` |
| `pixonaut-for-woocommerce/change-delivery-address` | Changes an order's shipping address and sends it to each line's printshop order | `manage_woocommerce` |
| `pixonaut-for-woocommerce/regenerate-product-pictures` | Draws the Pixonaut pictures of up to 50 products again, as Regenerate in background does | `edit_product` on every product |
| `pixonaut-for-woocommerce/recheck-products` | Clears the cached catalogue and re-checks every linked product, as Recheck products does | `manage_woocommerce` |
| `pixonaut-for-woocommerce/get-plugin-settings` | Every setting on the Pixonaut settings page, by its key | `manage_woocommerce` |
| `pixonaut-for-woocommerce/update-plugin-settings` | Changes the settings given, as saving the settings page does; refuses to turn `variation_pictures` on | `manage_woocommerce` |
| `pixonaut-for-woocommerce/get-theme-settings` | The active theme and the settings it declares on `pixonaut_wc_theme_settings`, each with its schema, default and value | `edit_theme_options` |
| `pixonaut-for-woocommerce/update-theme-settings` | Changes the theme's settings given, each checked against its schema first; null clears one | `edit_theme_options` |
| `pixonaut-for-woocommerce/get-variation-pictures` | Whether a picture is drawn for every variation, store-wide or for a variable product (`product_id`), and what turning it on or off costs the shop's storage | `manage_woocommerce`; `edit_product` with `product_id` |
| `pixonaut-for-woocommerce/set-variation-pictures` | Turns it on or off store-wide, or sets a product's `choice`; past the storage warning, on needs `confirm` | `manage_woocommerce`; `edit_product` with `product_id` |
| `pixonaut-for-woocommerce/get-pricing-settings` | The store's pricing rule, currency buffer and whether prices change by themselves, with the store's currency | `manage_woocommerce` |
| `pixonaut-for-woocommerce/update-pricing-settings` | Changes the pricing settings given, as saving the Prices tab does | `manage_woocommerce` |
| `pixonaut-for-woocommerce/get-product-prices` | Each variation of a product on a blank with its printshop cost, price, margin and how it stands to the pricing rule | `edit_product` on that product |
| `pixonaut-for-woocommerce/set-product-price-changes` | Whether a product's prices change by themselves when a cost changes: as the store, always or never; a variation can answer its product | `edit_product` on that product |
| `pixonaut-for-woocommerce/price-product` | Reads a product's costs again and sets its prices to the rule's: all, the ones without a price or the ones named; `dry_run` changes nothing | `edit_product` on that product |
| `pixonaut-for-woocommerce/get-connection-status` | Whether the store is connected, to which workspace and environment, whether the connection is paused, its origins, the last webhook test and the workspace's brands and settings | `manage_woocommerce` |
| `pixonaut-for-woocommerce/choose-brand` | Chooses the workspace brand the store's pages are drawn in | `manage_woocommerce` |
| `pixonaut-for-woocommerce/allow-www` | Allows the site's `www.` counterpart on the publishable key, or takes it away | `manage_woocommerce` |
| `pixonaut-for-woocommerce/ping-webhook` | Sends the store's webhook endpoint a test request | `manage_woocommerce` |
| `pixonaut-for-woocommerce/forget-copied-connection` | Forgets the connection a copied site was copied with (`site_changed`) | `manage_woocommerce` |

The registration is `Pixonaut\WooCommerce\Abilities\Abilities`; each ability
is a class beside it.

## Store management

In a second category, `pixonaut-store`, the plugin registers abilities that
manage the store's own things, beyond WooCommerce's product and order
abilities (`Abilities\Store`). Each runs through the resource's REST route
(`rest_do_request()`) as the signed-in user, after checking the capability
WordPress or WooCommerce checks for that kind of thing; the route then
checks the item itself. A list answers `{items, total, pages}` and takes the
route's query parameters as `query`; a create takes `fields`, an update the
item's `id` and only the `fields` to change, a delete the `id` and `force`.
A nested resource also takes its parent's id (`product_id`, `attribute_id`,
`zone_id`, `group_id`). A shipping zone's id, as `id` or `zone_id`, may be
`0`: WooCommerce's zone for the locations no other zone covers. Answers leave
out the routes' `_links`.

| Resource | Route | Operations | Capability |
|---|---|---|---|
| `product` | `wc/v3/products` | get, update | `read_private_products`, `edit_products` |
| `product-variation` | `wc/v3/products/{product_id}/variations` | list, get, create, update, delete | `read_private_products`, `publish_products`, `edit_products`, `delete_products` |
| `product-category`, `product-tag`, `product-brand` | `wc/v3/products/categories`, `tags`, `brands` | list, get, create, update, delete | `manage_product_terms`; update `edit_product_terms`; delete `delete_product_terms` |
| `product-attribute` | `wc/v3/products/attributes` | list, get, create, update, delete | `manage_product_terms` |
| `attribute-term` | `wc/v3/products/attributes/{attribute_id}/terms` | list, get, create, update, delete | as categories |
| `page` | `wp/v2/pages` | list, get, create, update, delete | `edit_pages`; delete `delete_pages` |
| `post` | `wp/v2/posts` | list, get, create, update, delete | `edit_posts`; delete `delete_posts` |
| `menu`, `menu-item` | `wp/v2/menus`, `wp/v2/menu-items` | list, get, create, update, delete | `edit_theme_options` |
| `media` | `wp/v2/media` | list, get, create, update, delete | `upload_files` |
| `coupon` | `wc/v3/coupons` | list, get, create, update, delete | `read_private_shop_coupons`, `publish_shop_coupons`, `edit_shop_coupons`, `delete_shop_coupons` |
| `shipping-zone` | `wc/v3/shipping/zones` | list, get, create, update, delete | `manage_woocommerce` |
| `shipping-zone-location` | `wc/v3/shipping/zones/{zone_id}/locations` | list, update (replaces the list with `items`) | `manage_woocommerce` |
| `shipping-zone-method` | `wc/v3/shipping/zones/{zone_id}/methods` | list, get, create, update, delete | `manage_woocommerce` |
| `order` | `wc/v3/orders` | get, create, update, delete | `read_private_shop_orders`, `publish_shop_orders`, `edit_shop_orders`, `delete_shop_orders` |
| `settings-group` | `wc/v3/settings` | list, get (the group's settings) | `manage_woocommerce` |
| `store-setting` | `wc/v3/settings/{group_id}` | get, update | `manage_woocommerce` |

An ability is named `<operation>-<resource>`, a list and a replacing update
by the plural (`list-product-categories`, `update-shipping-zone-locations`,
`delete-coupon`). Reads are `readonly`; creates are not `destructive`,
except a coupon's and an order's; updates and deletes are. A media file is created from `fields.source_url`, which the store
downloads with `wp_safe_remote_get()` (no address on its own network), up to
the upload size limit. `pixonaut-for-woocommerce/describe-store-resource`
gives a resource's writable fields, from its route's own schema (an
`OPTIONS` request), so a create uses the fields this store takes. A create's
and an update's description name it by the tool the MCP Adapter serves it
as, `pixonaut-for-woocommerce-describe-store-resource`
(`Abilities::tool()`).

Each declares an output schema: a list's `{items, total, pages}`, or the
route's answer. `get-product`, `list-product-variations` and
`get-product-variation` add `pixonaut_validity` to each product and
variation: `{valid, reason, message}`, `valid` false when the setup it is
sold under (a variation's own, or else its product's) has a problem and it
cannot be bought until it is fixed, `reason` the code stored with it (such
as `too_large`, `wrong_ratio` or `template_not_live`) and `message` the
text its product screen shows, both null when valid. One not personalised
is valid. `list-product-variations` and `get-product-variation` also add
`pixonaut_variant` to each variation, the variant of its blank it is printed
as, read from what is stored without asking Pixonaut: `ref`, `label`,
`problem` and `picked` as `list-products` gives a variation's `variant`
(`ref` null and `problem` `unmapped` when it sells none), or null when the
variation is not personalised on a blank. They also add `pixonaut_setup`,
the setup the variation is sold under: `{own_setup, blank_id, sides}`,
`own_setup` false when it follows its product, whose `blank_id` and `sides`
it then gives; each side as `set-product-setup` takes it, with only
`key`, `template_id`, `template_pinned`, `placement_id`, `label` and `mode`,
and the `value_set_id` and `values` (null for none) the side is sold
with, as `set-product-values` sets them, with `values_from`: `own` for
the variation's own, `product` for its product's, null for none. `get-product` and `list-products` add
`pixonaut_setup` to each product too, `{blank_id, sides}`, its sides in the
same terms. Dates in an answer are RFC 3339 with their offset: a field
ending in `_gmt` in UTC, any other in the site's timezone, where the route
answers them without one.

`update-product` is how a product's `attributes` (global and custom, with
`visible`, `variation` and `options`), `default_attributes` and `type` change,
which WooCommerce's own `woocommerce/product-update` does not take. A
variation's `attributes` naming one its product lacks is dropped by the route,
and a variation whose attribute its product no longer has offers any value, so
do not take a variable product off an attribute this way: use
`move-product-attribute`.

`default_attributes` are the values a variable product's form opens on,
each `{id, option}` for a global attribute (`option` the term's slug) or
`{name, option}` for a custom one; an empty list clears them. `get-product`
reads the stored ones. On the product's own page an attribute without one
opens on the value of the variation its picture shows (see
[Price](../storefront/#price)), so set them only to open the page, and draw
the picture, on another variation.

## Moving products to a global attribute

`move-product-attribute` moves products from a custom attribute (`from`, by
name or slug) to a global one (`to`, e.g. `pa_size`), whose terms exist first:
a value matches a term by name or slug, or through `term_map`. For each
product it writes, in one database transaction: the attribute, keeping its
position, visibility and use for variations; the default choice; each
variation's value (an "Any" variation stays one); and the form arrangements
(`formGroups`) naming the attribute. A customer sees the product before or
after, never part-way, and if a write fails, or reads back other than written,
the product stays as it was. Saving the product and then its variations cannot
give that. The transaction locks the product and works the move out again as
the product stands then, so a second call or an edit since the first look is not
overwritten. Variations in the trash move too, and stay in the trash. Each
variation keeps its id, price, image and `_pixonaut_config`. Pixonaut is not asked and no picture
is drawn: a picture's source names no attribute, and the re-check that follows
a save is skipped because the move refuses a variant it would change (below).
The move queues no picture job and no re-check, also not for a picture or
variant already due for another reason: those wait for the next change. The
sync of the product's price and stock with its variations, which WooCommerce
leaves for the end of the request, runs inside the transaction.

`product_ids` names up to 50 products, and `per_page` is at most 50; without it, the call walks the store
by `page` and `per_page` and answers `more`, listing only products with one
attribute or the other. Each product answers its `status`: `moved`,
`would_move` for a `dry_run`, `already_moved` (so a call can run again),
`not_on_product`, or `failed` with a `reason` and `message`, leaving that
product as it was while the others go ahead:

| `reason` | Meaning |
|---|---|
| `target_on_product` | The product has both attributes |
| `too_many_variations` | The product has more than 500 variations, more than one transaction writes |
| `ambiguous_values` | Two values have the same slug (`A B` and `A-B`), so a variation's value could mean either; rename one |
| `missing_terms` | A value has no term; create it or name it in `term_map` |
| `duplicate_terms` | Two values would become one term |
| `unknown_value` | A variation holds a value the attribute does not offer |
| `blank_variant` | A blank's variant is matched by the attribute's words, and the move would change them, which would stop it selling; pick the variant first |
| `not_saved` | A write did not land, or the product changed so it no longer has the attribute; all were undone |
| `save_failed` | A write failed unexpectedly, and all were undone; the error is in the log (WooCommerce > Status > Logs) |
| `not_allowed`, `not_a_product` | The user may not edit it, or it is not a simple or variable product |

A `dry_run` writes nothing, and with a move answers `before`: a record of each
product's prior state, to keep. It holds the attributes, default choice and
variations' values, the raw `_pixonaut_config` of each product or variation whose
arrangement the move renames (`setup_documents`, by id), and the earlier note of
moves (`moved_attributes`).

There is no undo ability, and nothing reads `before` back. Going back means
`update-product`, `update-product-variation`, and `set-product-setup` with the
sides' `form_groups`.

The product keeps a note of the move (`_pixonaut_moved_attributes`), so what
still names the old attribute goes on selecting the same value:

- A product page link with `attribute_<old>=` redirects (301) to the same link
  with `attribute_<global>=<term slug>`.
- WooCommerce removes a cart line when its hash of the variation's attributes
  changes. That hash is kept in the old form, each variation's value spelled as
  it was stored, so carts, saved ones too, keep
  their lines, and each line's size is rewritten to the new attribute when it
  is read.
- An order line on an "Any" variation finds its value under the old name for
  the link that corrects it.

An add-to-cart form opened before the move and submitted after it names the old
field: WooCommerce asks the customer to choose the size again.

## Listing templates

`list-templates` gives each template's `background_see_through` (`true` when
its background shows through, as matters on a product without a blank; `null`
when Pixonaut does not know), its `ratio` (`width` to `height`, as Pixonaut
gives it) and `print_sizes`: the sizes, in millimetres and with their
labels, that the store sells the template in: from the configuration that
applies to each published product and enabled variation linked to it, when
that configuration personalises with the template. A link kept
after unlinking, or a variation's own configuration while it follows its
product's, does not count. A new product on a
template, or on another of the same ratio, can take a size the store already
uses rather than asking for one.

A page holds up to `per_page` templates (20 by default, at most 100);
`total` counts them all, as Pixonaut counts them (null when it did not say),
and `more` says whether a later page has more.

## Listing products

`list-products` gives what WooCommerce's own product abilities leave out:
how each product is set up for Pixonaut, read from what the store keeps
(`_pixonaut_config`, `_pixonaut_variant`, `_pixonaut_picture`); Pixonaut is
not asked. Per product: its `price`, `sku`, `image` URL and
`permalink`; whether it is `linked` to a template (a link kept
after unlinking counts, with `personalised` false), whether Pixonaut found
a problem (`valid`, `invalid_reason`), whether customers can buy it
(`purchasable`), the `blank_id` and the blank `variant` it sells, its
`layout`, `form_layout`, `option_groups`, `group_numbers` and `approval_mode`
overrides, its
`canvas_ratio`, the designer's
`views` and `initial_view`, its `printshop_id`, its `sides`, the
`showcase_images` its pictures are drawn with, and its `picture`:
`drawn`, `pending`, `failed`, `own_image` (the store manager's image is
kept), `none` (nothing to draw it from) or `off` (pictures are not product
images, or it is not personalised), with `picture_shows`: `showcase` when
the Pixonaut picture it has shows a showcase set's values, `template_defaults`
when it shows the template's own placeholders, null without one. A side is given as `set-product-setup`
takes it (`key`, `label`, `mode`, `template_id`, `template_pinned`, `placement_id`,
`print_sizes` in millimetres, `start_size`, `form_groups`, `canvas_ratio`), with its
`template_name` and `placement_name`, and, for a standing side on a blank
whose print areas change with an option, its `standing_options`: the
design each option is printed from and whether its layout was adjusted.
A size Pixonaut has not checked yet is given as entered; `placement_default`
marks the placement's default size. A variable product gives
its enabled variations 50 at a time, in the order customers see them, each
with `own_setup` and the setup that applies to it: its own, or its
product's; `variations_total` counts them, `more_variations` says whether
a later `variations_page` has more, and its own `variant` is null, as each
variation sells its own. A stored variant of another blank, or one matched
on attributes the product no longer has, is given as none matched
(`problem` `unmapped`).

`template_id` takes a template's id with or without its version; products
linked to any version of it match, on their own configuration or a
variation's. `template_id` and `linked_only` list only linked products. A
page holds up to `per_page` products (20 by default, at most 100);
`total` counts them all and `more` says whether a later page has more.

To make a product like an existing one, an agent reads the existing one here
and links the new one with its template, size and blank.

## Linking and unlinking

`link-product` takes `product_id`, `template_id` (as `list-templates` gives
it, e.g. `mini-tee@2`), `blank_id` and `placement_id` for a product printed
on a blank, and a print size in `width_mm` and `height_mm`. It saves the
product as the product screen saves one with a single side, in that size or,
without one, the placement's default size. A product without a blank has no
placement to take a size from: it needs `width_mm` and `height_mm`, which
Pixonaut checks against the template's aspect ratio. Pixonaut checks the link,
the `pixonaut_wc_catalogue_product_config` filter runs, the blank variant is
resolved, and a product that fails a check is saved but cannot be bought.
The answer gives the setup saved, as `list-products` gives it (the
template's name as Pixonaut gives it, the blank `variant`, the `picture`),
with `valid` and `invalid_reason`. `purchasable` says
whether customers can buy the product now, and `variant_issue` which of its
variations sell no variant of the blank, whose `variant` `set-product-setup`
sets. The link replaces the
product's sides; its layout, form layout, approval mode and views are kept.
Its variations with a setup of their own move with it: onto the version
linked where their side on that template is not pinned, and, linked to
another template, from the template it had to the one linked where their
setup is the product's but for the blank, blank variant or print size (as
many sides, each with the key of the product's side at its place, on the
template that side was on, in the same mode, not pinned, with no values of
its own for that template). A
moved variation keeps its blank, variant, placements and print sizes, and
takes the product's values. A link checks at most two of them with
Pixonaut before it answers, and starts no further check once the slowest
check so far would take it past three seconds (a single check may run
longer); it queues the rest at once, ahead of the bulk re-checks.
`variations_moved` counts those Pixonaut checked at once;
`variations_moved_later` those it checks in the background, which keep the
version they were on meanwhile, or, when they came from another template,
cannot be bought until then.
A product with several sides, print-size menus or standing designs is set
up with `set-product-setup`.

`unlink-product` turns personalisation off, as unticking it on the product
screen does. The template and blank are kept, so linking again restores them.

## Setting a product up

`set-product-setup` saves what the Pixonaut tab of a simple or variable
product, or a variation's Pixonaut panel, saves, through the same code
(`ProductPanel::configure()`, `VariationPanel::apply()`), so Pixonaut checks
it, the filters run and the blank variant is resolved as on the screen. A
field left out keeps what the product or variation has, so a client reads
the setup with `list-products` and sends what changes:

- `personalised`; left out, it is turned on when `sides` are given.
- `blank_id`, empty for a product without a blank.
- `sides`, replacing the ones it has, each with `template_id`, and
  optionally `key`, `label`, `placement_id`, `mode` (`personalised` or
  `standing`), `print_sizes` (`width_mm`, `height_mm`, `label`, or
  `placement_default`), `start_size` (by its place in `print_sizes`) and
  `form_groups` (the arrangement `list-products` gives) and `canvas_ratio`
  (below, empty for the product's choice). A
  `template_id` is a version (`mini-tee@2`) or a template's id alone
  (`mini-tee`), for its live version, which Pixonaut's list of live
  templates gives. Either way the side follows the template's latest
  published version from then on, unless `template_pinned` is true: the
  side then stays on that version. A side whose placement is printed as
  pages (a book's inner pages) may also take `page_templates`: the other
  templates a page may be designed on (layouts such as two or four
  photos), given as `template_id` is and following or staying with it;
  every page starts on `template_id`. A layout on a side not printed as
  pages, at another ratio than `template_id`'s, named twice, the side's
  own template, or more than eight refuses the call
  (`pixonaut_wc_ability_page_templates_refused`, its `reason` in the
  error's data) and saves nothing.
- `layout`, `form_layout` and `approval_mode`, empty for the store's.
- `option_groups` (`on_top`, `first`, `last`) and `group_numbers` (`on`, `off`),
  empty for the store's; a product's only, and refused on a variation.
- `canvas_ratio`, the shape customers design on when a print size's
  proportions are not the template's: `template` keeps the template's
  shape at every size, `print_size` changes shape with each size, and
  empty follows the template's own setting. A side's own comes first.
- `views` and `initial_view`, the designer's views of the blank.
- `printshop_id`, empty for the workspace's default.
- `variant`, the blank variant a simple product or a variation sells
  (`v_…`), empty to match it by options.

A variation given any setup field gets a setup of its own, starting from its
product's; `own_setup` false makes it follow its product again, keeping its
own unused. Its `variant` can be set either way; left out, a variant picked on a blank
it is no longer on is matched by options again.

`set-variations-setup` sets many variations of one variable product alike in
one call: `product_id`, `variation_ids` (at most 100, each once) and the
setup fields `set-product-setup` takes, without `variant`, `option_groups`
and `group_numbers`. Each variation is set up as `set-product-setup` sets
it, so a field left out keeps what that variation has: each keeps its own
blank variant, and its own blank unless `blank_id` is given. A side given
without `print_sizes` keeps the sizes that variation sells it at, its own
size first, while it stays on the same template. Pixonaut is
asked each question the variations' checks share once, so sides set alike
are checked once. An id that is not a variation of the product refuses the
call (`pixonaut_wc_ability_not_its_variation`) and saves nothing. The answer
is `product_id` and `variations`, in the order given: each one's
`variation_id` with its setup as `set-product-setup` answers it, or an
`error` (`code`, `message`) for one refused, which is left as it was.

`set-variation-print-size` gives one variation its own print size, on a
product with or without a blank: `variation_id`, `width_mm`, `height_mm` and
optionally `label`. The variation gets a setup of its own, starting from the
one it is sold under (its own while it overrides, else its product's, even
when it keeps an unused one), whose one side is sold in that size alone. A
variation with several sides, finished or not, is refused: set them with
`set-product-setup`. The size is checked as the variation's Pixonaut panel
checks it; one Pixonaut cannot print (or no width and height above zero)
is refused with `pixonaut_wc_invalid_print_size`, the reason's code in the
error's data as `reason`, and nothing is saved. A size that could not be
checked, Pixonaut being unreachable, is saved as the panel saves it, to be
checked again. On a blank whose placement is printed across its whole area
and has a print area per size, the size must be the print area of the
variation's blank variant: another is refused `print_size_not_area` or
`too_large`, and a variation whose variant has no print area there
`variant_size_unfit`. `clear` true, in place of `width_mm` and `height_mm`, takes the
variation's own size off: a size it was given while following its product is
dropped (one its attribute value gives it is the product's, and stays), and a setup of its own on a blank sells its side at the placement's
size again, its blank variant's print area where those change with an
option. A setup of its own without a blank has no placement size to take and
is refused. The answer gives `variation_id`, `pixonaut_validity` and
`pixonaut_variant`, as the variation reads give them.

`set-variation-variants` sets the variant of several variations of one
variable product at once, by the variant's options rather than its ref:
`variations`, 1 to 100 entries of `variation_id` and `options`, the variant's
option values by axis as Pixonaut writes them or as the variation's Pixonaut
panel shows them in the site's language, every axis of the variant and no
other, case and spacing aside (`{}` for a blank without options). Each is the
pick the variation's panel saves, on the blank the variation is sold on (its
own setup's, or else its product's), and the product's variant notice is
noted again. Every variation is checked before any is saved: one that is not
the product's, is not personalised on a blank, names no variant, several, or
a retired one, or is listed twice refuses the whole call, naming it, and so
does a blank whose variants Pixonaut could not give. The answer gives
`purchasable` and `variant_issue` as `link-product` does, and `variations`,
every variation of the product with its `variant` as `pixonaut_variant`
gives it.

`get-product-variation-plan` takes a variable product's `product_id` and
answers its `entries` (empty without a plan), each a `blank_id`, `when` (the
attribute values that pick the blank, by attribute name) and `fixed` (the
value of each blank option no attribute offers), its `attributes` used for
variations, each with its `name`, the blank `option` it stands for (null
when unlinked), `picks_blank`, and `values` (`value` as a variation holds
it, `label`, and the option value it `stands_for`), and the `blanks` the
product and its variations are set up on. `generate-product-variations`
takes `product_id`, optional `entries` (which replace the plan, saved only
when not a dry run) and `dry_run`, true by default. Every combination of the
product's attribute values is a variation: an attribute linked to a blank
option multiplies the variations of a blank with that option and is `''`
("Any") on the others, an attribute an entry picks its blank by holds that
entry's value and is "Any" on the others, and any other attribute multiplies
every blank's variations. A combination is sold as the one variant on sale
its option values and the entry's fixed options name; a blank option no
attribute offers takes its one value on sale, and one with several needs a
fixed value. A plan whose entries are not told apart by a value of an
attribute both name, that names an attribute or value the product lacks, or
leaves an option open is refused with a `400`. The answer lists `add`,
`change` (`why`: `enable` for a variation an earlier run disabled, now
offered again, `variant` for one selling no variant), `disable` (`why`:
`not_offered` or `retired`), `skipped` (`why`: `no_variant`,
`several_variants`, `retired`) and how many are `kept`; existing variations
are matched by their values, so their ids, orders and own prices stay. A
run makes at most 100 variations (`remaining` says how many are left), each
following the product's setup on its blank, else copying a variation's own
setup on that blank, else the product's checked with the blank changed, and
picks each its variant; it disables, never deletes, and marks what it
disabled in the variation's `_pixonaut_generated` meta so a variation
disabled by hand is never published again by a run. The new and changed
variations' costs are then read and the price rule applied to them alone:
`made`, `priced`, `prices_read` and `unpriced` (those still without a price,
which cannot be bought) say how that went.

`move-product-template` moves every side on `template_id` (any version), on
the product and on each variation with a setup of its own, when it is
personalised (a link kept while personalisation is off is left as it is), to
`to_template_id`, a version, which the sides then stay on, or a template's
id for its live version, after which they follow its latest version, or
another template. Everything else the side has is kept, and each setup is
saved and checked again; when one cannot be worked out, nothing is saved.

`get-product-form` reads what the product's Pixonaut tab arranges of its
designer form: each side's `form_groups`, its groups in order, each with
an `id` (one of the template's, or the product's own, starting with `wc-`),
a `title` and `items`: a template field as `field` (`"<layerId>:<prop>"`)
with the `label`, `help`, `placeholder` and offered values' words
(`options`) that replace the template's, or one of the product's options as
`attribute`, by its slug; null when the side shows the template's own form.
With it the product's `option_groups`, `group_numbers`, `form_layout` and
`layout`, null where it follows the store's, and what an arrangement may
name: `attributes`, the options customers choose a variation by, and each
side's `template_groups`, its template version's groups and their fields,
null when Pixonaut could not be asked.
`set-product-form` sets them: `sides`, each by `key` with its `form_groups`
(null for the template's own form), and the four choices (empty for the
store's). Only what is given changes; the sides' templates, placements and
print sizes, and the variations' own setups, are kept, and Pixonaut is not
asked to check the product again. A side the product does not have, an
option it does not have, a group or field its template does not offer, or a
group of the product's own without a title refuses the whole call, which
names each; so does a form in another shape (one without `groups`, a group
without an `id` or `items`, an item naming both or neither of `field` and
`attribute`), and a group under an id the product page gives its own groups
(`wc-options`, `wc-template-groups`). A product without a Pixonaut setup has
no form to arrange and is refused. When Pixonaut cannot be asked for the template's fields, nothing
is saved. The answer is the read's.

`set-product-values` gives a simple or variable product's sides, or those
of one of its variations with a setup of its own (`variation_id`), values of
their own for their template's layers: `sides`, each by `key` with its
`values` by layer id and prop (`{"title": {"content": "farmor"}}`), or null
(or `{}`) to take the side's off; a side left out keeps its own. One template
then sells as many products as there are themes and recipients. The store
asks Pixonaut to make a value set of each side's values against the side's
template version (`POST /v1/templates/{id}/value-sets`), which judges them as
a publish judges a showcase, and keeps the set's id beside them in
`_pixonaut_side_values`, apart from the side, so the Pixonaut tab,
`set-product-setup` and variation generation keep them. The designer opens
on the set, so an offered prop starts at its value and a fixed one prints
it; the product's pictures are drawn with it, and the cart refuses a design
made without it. Values are kept while the side stays on that template; a
side moved to another template has none. A variation that follows its
product is sold with its product's values, and a call naming one is
refused. One with a setup of its own, most often only for another print
size or blank, is sold with its own values for a side, and with its
product's for a side it has none for while both sides are on the same
template. So is a product without a Pixonaut setup, a side it does not have,
a side given twice, a side without a template, values in another shape,
and any value Pixonaut refuses, named by side, layer and prop: the call
says every problem and saves nothing. When Pixonaut cannot be asked,
nothing is saved either. The
answer is every side of the product or variation, with its `template_id`,
the `value_set_id` and `values` it is sold with, null where it has none,
and `values_from`, whose they are.

On a side with page layouts the values reach every layout: the store reads
the layers of the side's template and of each layout (`GET
/v1/templates/{id}`), refuses a layer none of them has, and makes the side's
set of the values for its own template's layers and one set per layout of
the values for the layout's layers (none for a layout with none of them); a
value a layout's rules refuse refuses the call. The sets are kept beside the
values and given in `page_template_value_sets`, by the layout's template id
without its version. A setup saved with other layouts makes the new
layouts' sets and drops the sets of those gone (`LayoutValueSets`); a
layout moving to another version keeps its set, as the side's own does. A
variation with a setup of its own whose side is sold with its product's
values gets a set for each layout it offers too, kept with the product's
values. A layout whose set Pixonaut refused, or could not be asked for, is
listed in `page_templates_pending`: the product cannot be bought until a
re-check makes it.

`get-product-split-listing` reads what the product's Attributes tab shows
for [listing each value as its own product](../../merchant/split-listings/):
`attributes`, each global attribute of the product with its `choice`
(`auto`, `on` for a card per value, `filtered` for a card per value only
while a filter of the shop chooses one, or `off`), the attribute's own
setting (`attribute_mode`, one of `on`, `filtered` or `off`, and
`attribute_default`, whether it is not `off`), whether the product is listed
by it (`own_products`) and how (`listed`), and its `values`,
each with its card's own `title` (empty for the product's) and `image` (`id`
and `src`; null for the value's picture or the product's; a card listed
without a filter shows the picture of its design over it once that is
drawn, as the product's first showcase set draws it); `listed_by_all`,
the attributes the product is listed by now, in its order of attributes,
empty when it is listed once; and `listed_by`, the first of them, null when
it is listed once; and `cards`, the cards the product is listed as now, in
its order of values: one per value, or, for a product listed by several
attributes, one per combination of their values that a variation sells; an
attribute listed only while filtered adds the cards with its values after
those without. Each
has its values' `term_ids`, in the product's order of attributes, its `name`
(the values' names), and its own `title` and `image`, as a value's. The card
of the variations no listed attribute applies to shows the product as itself
and is not among them.
`set-attribute-split-listing` sets a global attribute's own setting by its
`attribute_id` and `mode` (`on`, `filtered` or `off`), as its edit screen
does, and answers the attribute's `attribute_id`, `name` and `mode`.

`get-product-themes` reads the product's Themes section (see
[Themes](../../merchant/themes/)): `themes` and `layouts`, each with its
`key` (theme key or layout handle), `name`, `state` (`sold`, `excluded`, or
`unavailable` with a `reason`: `retired`, `not_ready` or
`not_on_every_side`); `default_theme`, the page a link naming none buys; and
`held`, null unless a newer template version lacks a theme or layout the
product sells, with the `template`'s name, each `missing` look (`kind`,
`key`, `name`) and the `message` the tab shows.
`set-product-themes` takes `excluded_themes` and `excluded_layouts`, each
replacing the product's list when given, and answers as `get-product-themes`.
The product's **Theme** attribute and its report to Pixonaut follow within a
minute, as a job; excluding a look that holds the product queues its check.

`get-product-pages` reads the product's Pages section: `pages`, each with
its `key` (`theme:<key>` or `layout:<handle>`), `name`, `url`, `slug`,
`state`, `text` (`none`, `draft`, `approved` or `rewrite`: an approved text
with a draft over it) and `index`: `indexable`, the `reason` a page is left
out of search engines (`not_sold`, `turned_off`, `no_text`, `too_short`,
`too_similar`, `no_picture`), `similar_to` (a sibling's key, or `product`
for the product's own description), `words` and the `message` the tab
shows; with `pins` and `default_page`. `get-page-texts` takes `page_keys`
(all pages when left out) and answers `texts`, each page's `approved` and
`draft`: `title`, `heading`, `body`, `excerpt`, and `index` and `gallery`.
`set-page-texts` takes `texts`, each a `key` and the fields to write, and
writes each as a draft: over an approved text, a draft of its own that
leaves the page as it is until approved. It answers each page's `draft_id`
or `error`. `approve-page-texts` takes `page_keys` and answers for each
whether it was `approved` (false with an `error` when it had no draft) and
its `index`: approving succeeds whether or not the page then qualifies for
search engines. A text is written and read in the site's own language; with
WPML or Polylang, a translation is edited as a post.
`set-page-settings` takes `pins` (page keys, replacing the product's) and
`pages`, each a `key` with a `slug`, `index` (`auto` or `noindex`) or
`gallery` (picture keys, such as `attachment:<id>`), and answers as
`get-product-pages` with `errors` for what it refused.
`get-theme-pages` takes a `key` and `per_page` and `page`, and answers each
product's page of it: `product_id`, `product`, `name`, `url`, `state` and
`indexable`, with `more`. `rebuild-product-pages` takes `product_ids` and
answers the ones `queued`; their pages follow within a minute.

`get-attribute-query-names` answers `attributes`, one per global attribute in
the store's order: its `attribute_id`, `name`, `query_name` (the name the
shop's addresses give it; null when it has none and keeps WooCommerce's
`attribute_pa_<slug>` and `filter_<slug>`), `own` (the name the store gave
it, empty for its slug) and `slug` (without `pa_`).
`set-attribute-query-name` takes an `attribute_id` and a `query_name`
(lowercase letters and digits, words joined by `-` or `_`, at most 32
characters; empty for the slug) and answers the same row, or a `400` saying
why the name was refused: WordPress or WooCommerce reads it from an address,
or another attribute goes by it.

`get-attribute-choice-prices` answers `attributes`, one per global attribute
in the store's order: its `attribute_id`, `name`, `slug` (without `pa_`) and
`choice_price`: `none`, `add_on`, `from` or `price`. `set-attribute-choice-price`
takes an `attribute_id` and a `choice_price` and answers the same row; an
unknown attribute answers `404`. An `add_on` attribute's swatches show what
each value adds to the product without add-ons for the shopper's other
choices (a hanger `+180 kr`, a frame `+1 350 kr`), the cheapest value
showing nothing; a `from` attribute's swatches show each value's lowest
price (`from 469 kr`); a `price` attribute's swatches show each value's
price with the shopper's other choices (`599 kr`), and none while those
choices leave the value more than one price. The amounts come from the
prices of the variations in stock, as the shop shows them. Where the store
does not draw product options as swatches, they follow each option's name
in the theme's own field (`50×70 · 599 kr`).

`get-shipping` answers the store's `currency`, `prices_include_tax` and
`zones`: each zone in the order WooCommerce matches an address against them,
then zone `0` for the locations no other zone covers, with its `zone_id`,
`name`, `order`, `locations` (`code` and `type`) and `methods`. A method gives
its `instance_id`, `kind` (`flat_rate`, `free_shipping`, `local_pickup` or
another plugin's), `title`, `enabled` and `order`; a flat rate or pickup its
`cost` as WooCommerce keeps it (excluding tax, possibly a formula),
`cost_including_tax` (with the shipping tax rates of the store's own address
when the method is `taxable`; null for a formula, or when shipping is taxed
as the cart's items are and the store's taxable products have different
rates) and `tax_status`; free
shipping its `min_amount`, `requires` and `ignore_discounts`. A setting the
method does not have is null.
`set-shipping-method` takes a `zone_id` and either the `instance_id` of a
method to change or the `kind` (`flat_rate` or `free_shipping`) of one to
add, and only the settings to change: `title`, `enabled`, `cost` (a plain
amount; with `cost_includes_tax` it is counted back to the cost kept, and
refused when the tax depends on the cart),
`tax_status`, `min_amount`, `requires`, `ignore_discounts` and `order`, the
method's place among the zone's methods (WooCommerce's `method_order`, lowest
first). A method already at that place, and those after it, move one place
down; the others keep theirs. A cart that starts qualifying for another rate
gets the first one it can have that is not pickup, so free shipping meant to
be chosen once a cart reaches its minimum goes before a flat rate. A minimum given
to free shipping that required nothing makes it require the minimum. A
setting the method's own form does not have is refused. It goes
through WooCommerce's own shipping zone method route, so WooCommerce validates
and keeps the settings, and answers the method's row.

`get-attribute-blank-options` takes an optional `attribute_id` and answers
`attributes`, one per global attribute: its `attribute_id`, `name`,
`taxonomy`, the `option` of the Pixonaut blank it stands for (null when it is
not linked), `values` (each term's `term_id`, `slug`, `name`, the option
`value` it was linked to, null for none, and `stands_for`: that value, else
the option's value of the term's name, null when neither exists, and the value
then shows as text) and `options`, the options it can be linked to, each with
its values, read from the blanks every product with the attribute uses,
itself or through its variations. Options and values are named as Pixonaut writes them.
`set-attribute-blank-option` takes an `attribute_id`, an `option` (empty to
unlink) and `values`, each naming a term by `term_id` or `slug` with the
option `value` it stands for (empty for the value of its name). Values not
given keep their link while the option stays the same and lose it when the
option changes. An option or value that is not among `options` is refused
with a `400` listing those there are. It answers the attribute's row and
queues a re-check of the products with the attribute (a `503` when that
could not be queued: the link is saved, and `recheck-products` re-checks
them), whose variants are
matched with the link from then on: a linked value matches the variant whose
option has the value it stands for, in place of an option of the attribute's
own name.

`set-product-split-listing` sets them, by `attributes`, `cards` or both:
each attribute listed takes a `choice` and `values`, each a `term_id` with a
`title`, an `image`, or both; each card listed is named by its `term_ids`,
in any order, and takes a `title`, an `image`, or both, which is how a
combination's card is set. A card's values are values the product has, at
most one of an attribute; one the product is not listed as now is kept
until it is. An image
is `id`, an image of the media library, or `src`, a public URL the store
copies into it (at most the size the store takes for an
upload); null takes the card's own image off, and an empty title its
own title. Only what is given changes. An attribute that is not a global
attribute of the product, a value the product does not have, a card named
twice, or an image that is none refuses the whole call. The answer is the read's.

An image given by `src` is copied after the call has answered, in a
background job per card, so a call may name every card of a product at once.
Its job runs ahead of the plugin's other background jobs, such as the
products' pictures being drawn. Until it has run, within minutes, the card keeps the image it had, and
its `image_copy`, on the value's row and the card's in both answers, holds
the URL as `src` and `state` `waiting`. A copy that cannot be made (the URL
answers no image, or one too large) leaves nothing in the media library:
`state` is then `failed` and `reason` says why, until the card's image is
set again. `image_copy` is null once the card shows the image, and for a
card given none. A URL the card waits for, or shows the copy of, is not
copied again when it is given again; another URL, an `id` or null replaces
the copy it waits for, as does the store manager changing the card's image
on the product's Attributes tab. A card of a value the product has lost
gets no image.

`set-product-showcase` sets the showcase sets of the product's template its
images are drawn with (`images`: `id` and `kind`, `mockup` on the blank's
photo or `preview` as the flat design; only `preview` without a blank),
up to 10, replacing the ones it has. It refuses a set the template does not
offer and lists the ones it does; the answer gives them in
`available_showcases`. The pictures are drawn again once the choice is saved.
On the photo, an image may name `view` and `photo`, one of the views and
photos `get-product-picture-views` lists, scene photos included (a photo's
view is found when left out; `view` null is the photo the product page
starts on). An image that names neither keeps the view and photo its set
was drawn on before. A set may be named more than once, on another view or
photo each time, so a gallery can show the same example values on several
views; it refuses a view or photo the blank does not have, naming those it
has. `side_pictures` (`side` and `kind`), up to 9, names the product's
other sides its gallery shows after those pictures, such as a calendar's
month page or a shirt's back: each is drawn with its side's template and
the values that side is sold with, on the first view of the side's
placement the product is shown in, or flat. It replaces the ones the
product has; left out, they are kept. It refuses a side the product does
not have, naming those it has: the sides of the variation a variable
product is pictured as; and more than 10 pictures in all, the side pictures
it keeps counted. The answer gives them in `side_pictures`.

`get-product-picture-views` reads what a product's or variation's images are
drawn on: `picture_view`, the image drawn while no set is chosen (on a
variation, its own choice; null for none), and `showcase_images`, each set
chosen, each with `kind`, `view`, `photo` and `gone` (the blank no longer
has the view or photo, so the image is drawn as without a choice); and
`views`, the views of the first side's placement with their photos (`id`,
`thumbnail_url`, `variant_refs`), scene photos included, or null when
Pixonaut could not be asked; and `available_showcases`, the sets the
product can show, as `set-product-showcase` lists them: those of the
template version it is linked to, which can differ from the template's
draft; empty without a template and on a variation, null when Pixonaut
could not be asked; `side_pictures`, the other sides its gallery shows; and
`sides`, the sides it can show (`key`, `label`, `template`), empty on a
variation. `set-product-picture-view` sets one of them:
`showcase` names a set chosen on a product (left out, the image without a
set), `view` and `photo` one of those listed (a photo's view is found when
left out; neither is the photo the product page starts on), or `kind`
`preview` the flat design. On a variation it sets the variation's own view
and photo, neither making it follow its product again; a variation is not
drawn flat. It refuses a view or photo the blank does not have, naming
those it has, and a `showcase` the product shows more than once (set those
with `set-product-showcase`), and answers as `get-product-picture-views` without
`available_showcases`. The pictures are
drawn again once the choice is saved.

`use-product-picture` puts the drawn Pixonaut picture back as the image of
a product or variation whose own image the store manager set in place of
its picture (`picture` `own_image`), as Use the Pixonaut picture on the
product screen does, or removes the image until one is drawn; it refuses any
other, whose image the picture takes once drawn. `reset-standing-layout` undoes a hand-adjusted layout of one
`standing_options` entry of a standing side, as Reset beside it does.

Each write answers with the setup saved, as `link-product` does, and
`own_setup` for a variation.

## Personalised orders

`list-personalised-orders` reads each line as the store keeps it, which
Pixonaut's events keep in step ([Webhooks](../webhooks/)). A line gives its
`state` and its label as the order screen shows it, why it waits when it
does, the Pixonaut order and that order's last reported
`production_status`, where its last change of delivery address stands
(`delivery`), and per side the design, the proof picture's URL on the store
(signed, as the order screen's), and whether the customer approved it.

A page holds up to `per_page` orders; `total` counts every order that
matches. The next page is asked for with the answer's `next_before`; `more`
is false on the last, and only the last page is short. A line's state is
the one the order screen shows, so `needs_attention` also lists a line whose
stored document this version cannot read.

With `order_id`, the answer holds that order alone, and each line gives the
`actions` it offers now, read as the order screen reads them: Pixonaut is
asked for the line's printshop order when the actions depend on it. Without
`order_id`, Pixonaut is not asked and `actions` is null.

### Acting on a line

`act-on-order-line` takes `order_id`, `item_id` and one of those `actions`,
and runs it through the order screen's own code (`LineActions`), with the
same order notes and line bookkeeping: `retry` sends the line again
(Pixonaut's retry of its failed item, in the same order, or the store's own
next attempt at a line that never had one), `reorder` orders it although its design has
a live order the line did not place, `settle_submitted` and `settle_failed`
say whether the printshop has the printshop order of an item whose outcome
is unknown (`reason`, what the printshop said, is required; `printshop_ref`
is the printshop's reference), `cancel` asks the printshop to stop the item,
and `rehearse_queued`, `rehearse_printed`, `rehearse_shipped` and
`rehearse_failed` move a sandbox printshop order on. What the line offers is read again first, so an action Pixonaut
no longer allows is not sent. It answers `result` (`done`, or
`retry_still_pending` when the new order is not on its way yet) and the line
as it stands now; anything else is an error whose code is
`pixonaut_wc_line_<result>` (`not_available`, `reason_missing`,
`status_not_allowed`, `reference_taken`, `line_changed`, `unreachable`,
`not_scheduled`), or Pixonaut's own code for a refusal. An `item_id` that
is not a personalised line of that order is `pixonaut_wc_line_not_found`.

### Changing the delivery address

`change-delivery-address` takes `order_id` and the shipping `address`
fields to change, and saves the order as its screen does: each line with a
printshop order gets the new address ([How orders flow](../../merchant/how-orders-flow/#shipping-address)),
and a change Pixonaut never answered, or that the store could not send, is
sent again; with no fields, only that. `sending` lists the lines whose
change is scheduled (a line whose printshop order has the address already,
or is being told it, is not listed); each line's `delivery` says what came
of it once Pixonaut answered. An order none of whose lines has a printshop
order that can take a new address is refused
(`pixonaut_wc_delivery_not_sendable`) and left unchanged. When the address
was saved but a line's change could not be scheduled, the error is
`pixonaut_wc_delivery_not_scheduled`, with `saved` true and the lines'
`item_ids`; saving the order on its screen, or running the ability again,
sends it.

## Errors

When Pixonaut could not do what an ability asked, the error's code is
`pixonaut_` and Pixonaut's code (or the store's own: `not_connected`,
`transport_failed`, `unexpected_response`), its message names the cause
(the store's key no longer accepted, the workspace suspended, too many
requests, Pixonaut unreachable or failing) and ends with the code, and its
data holds `code`, the HTTP status Pixonaut answered with as
`pixonaut_status` (0 when no answer came), whether asking again may work
(`retryable`) and, for too many requests, `retry_after` in seconds.

Every ability error's data has a `status`, the HTTP status the ability's
REST run route (`/wp-abilities/v1/abilities/<name>/run`) answers with:

| Status | Errors |
|---|---|
| 400 | `pixonaut_wc_line_reason_missing` |
| 404 | `pixonaut_wc_line_not_found` |
| 409 | `pixonaut_wc_line_not_available`, `status_not_allowed`, `reference_taken`, `line_changed`; `pixonaut_wc_delivery_not_sendable` |
| 500 | `pixonaut_wc_line_not_scheduled`, `pixonaut_wc_delivery_not_scheduled` |
| 502 | Pixonaut refused or answered with a failure that asking again will not mend |
| 503 | Pixonaut unreachable, the store not connected, or a failure that asking again may mend (`retryable`) |
| 504 | `pixonaut_wc_line_unreachable` |

A number in the input may also come as a string of digits, as the REST API
passes the input of a run sent as `GET` or `DELETE` (the read abilities, and
the write ones, which are marked destructive and idempotent).

## Connection

`get-connection-status` reads the stored connection: the workspace's name
and id, `live` or `sandbox`, when it was connected, and why it is paused
(`unauthorized` or `site_changed`), if it is. It also gives the origins the
publishable key takes, the site's `www.` counterpart and whether it is
among them, the last webhook test (`last_ping`), and, while the connection
works, the workspace's settings as the connection card shows them
(`workspace_settings`: `brands`, `brand_id`, `chosen_brand_id`,
`print_file_form`, `prints_with`, …), read
from `GET /v1/connect`. It never gives a key.

`choose-brand` (`brand_id`, null for the workspace's default), `allow-www`
(`allow`, true by default) and `ping-webhook` act as the connection card's
buttons do, and refuse while the store is not connected or the connection
is paused. `forget-copied-connection` runs only while the connection is
paused for `site_changed`: it forgets the copied keys without revoking them,
so the site it was copied from stays connected. Each answers with the
connection as `get-connection-status` reads it. Connecting and connecting
again go through the studio in a browser, and have no ability.

## Settings

`get-plugin-settings` gives every setting on the Pixonaut settings page,
by the key `pixonaut_wc_settings` stores it under ([Settings](../settings/)),
as the page reads it; its output schema gives each one's type, allowed
values and description. The developer tools' addresses are left out.
`update-plugin-settings` takes any of them and changes only those, in one
write of the option, so what follows a change (the product pictures drawn
again, or the images put back) runs once. A value a setting does not take
is refused, rather than stored as the default; a custom accent colour needs
`designer_accent_colour`, as on the page.

## Theme settings

A theme lets a store's agent set what it would otherwise set in wp-admin
(its header, a campaign band, how a price shows) by declaring those
settings on the filter `pixonaut_wc_theme_settings` ([hooks](../hooks/)).
The plugin applies it to an empty array and names no theme's settings
itself. Each entry is keyed by the WordPress option the setting is stored
in:

```php
add_filter( 'pixonaut_wc_theme_settings', static function ( array $settings ): array {
	$settings['my_theme_header'] = array(
		'label'       => __( 'Header', 'my-theme' ),
		'description' => __( 'Which header the pages show: simple or mega.', 'my-theme' ),
		'schema'      => array( 'type' => 'string', 'enum' => array( 'simple', 'mega' ) ),
		'default'     => 'simple',
	);
	return $settings;
} );
```

| Field | Type | Meaning |
|---|---|---|
| `label` | string | The setting's name |
| `description` | string | What it does, and what each value does |
| `schema` | array | The JSON schema a value must fit, as WordPress's REST API validates it (`rest_validate_value_from_schema()`) |
| `default` | any | What the theme shows while the option is not set; null when left out |

An entry whose key is not a string, or without a string `label`, a string
`description` or an array `schema`, is left out.

`get-theme-settings` answers the active theme and each setting, in the
order declared:

```json
{
  "theme": { "stylesheet": "my-theme", "name": "My Theme", "version": "1.2.0" },
  "settings": [
    {
      "key": "my_theme_header",
      "label": "Header",
      "description": "Which header the pages show: simple or mega.",
      "schema": { "type": "string", "enum": ["simple", "mega"] },
      "default": "simple",
      "value": "mega"
    }
  ]
}
```

`value` is the stored option, as its schema sanitizes it, when it fits the
schema; otherwise, and while the option is not set, it is `default`. A
theme that declares nothing answers `settings: []`.

`update-theme-settings` takes `{"settings": {"<key>": <value> | null}}`,
with at least one key, and answers as `get-theme-settings`. Every value is
checked against its schema before any is stored: a key the theme does not
declare (`pixonaut_wc_ability_theme_setting_unknown`) or a value that does
not fit (`pixonaut_wc_ability_theme_setting_invalid`) changes nothing. A
value is stored with `update_option()` as `rest_sanitize_value_from_schema()`
gives it; `null` deletes the option, so the theme shows its default. The
settings not given keep their values.

Both need `edit_theme_options`. Pixonaut calls them as shop tools of the
same names with the store's credential ([REST API](../rest-api/)), where
either refusal answers `422 invalid_input`.

## Prices

`get-pricing-settings` gives the settings of the Prices tab by their keys
(`price_margin`, `price_tolerance`, `price_step`, `price_ending`,
`price_min`, `price_max`, `price_currency_buffer`, `price_automatic`,
`price_margin_floor`, `delivery_time_show`, `delivery_time_handling_days`), with
the store's `currency` and `prices_include_tax`, and `attribute_rules`: each
value of a global attribute that changes parts of the rule (`attribute_id`,
`term_id`, `slug`, `name`, `rule`), in the store's attribute order, with
`conflicts`, the parts a value of another attribute sets too on some
variation with both, and whether this value `wins`. `update-pricing-settings`
takes any of the settings and changes only those; an ending that is not
below the step is refused, as on the page. `attribute_rules` there takes
entries of `attribute_id`, `term_id` or `slug`, and `rule`, each replacing
that value's parts. `price_automatic` is the switch
for automatic price changes. A change of the store's rule or of a value's
settles the prices that follow the rule in the background (`Pricing\RuleChange`).
`price_margin_floor` is the lowest margin the store accepts, in percent,
empty for none ([Lowest margin](../pricing/)).
`delivery_time_show` has product pages say how long the printshop says the
chosen variation takes ([Delivery times](../pricing/#delivery-times)), and
`delivery_time_handling_days` adds the store's own days to it.

`get-product-prices` takes the `product_id` of a simple or variable product
personalised on a blank, and answers what the Prices section of its Pixonaut
tab lists, from what is stored: the rule it is priced by (`rule`, the store's
with the product's `own_rule` over it, and `rule_set`), `automatic` (whether
its prices change by themselves) with `price_changes` (what the product is
set to: `store`, `always` or `never`), and in
`prices` one row per variation (a simple product has one): `price`, the
printshop's `cost` in its own currency, `cost_total` in the store's,
`margin`, `contribution`, `suggested`, `standing` (`own`, `follows` or `by_hand`), `flag`
with its `flag_message`, the row's own `automatic` and `price_changes`
(`product` for a variation that follows its product), and the rule the row
follows: `rule` (each part in force), `rule_sources` (per part, the `level`
it comes from, `variation`, `product`, `attribute` or `store`, with the
attribute value's `attribute`, `taxonomy`, `term_id` and `value`; null for a
part no level sets), `own_rule` (the parts the variation sets itself) and
`rule_conflicts` (each part two of its attribute values set, with the
`winner` and the `loser`). Money is a decimal string; a time is ISO 8601.
`prices` is a page of the rows: `page` and `per_page` (25 unless given, at
most 100) choose which, and `total` and `pages` count them all.

`price-product` does what Apply does there, through
`ProductPricing::read_costs()` and `apply()`: it reads the costs from Pixonaut
again and sets each price to the rule's, which follows the rule from then
on. It sets no price it was not asked to: one that follows the rule and was
not chosen is only flagged with the price suggested, also while its prices
change automatically. `only: "unpriced"` prices the variations without a regular price and
leaves the others; `variation_ids` names the ones to price. A price edited
by hand is kept unless `release_held`. `rule` replaces the parts of the rule
the product changes, and `variation_rules` (entries of `variation_id` and
`rule`) the parts variations change, once the costs are read: a read that
fails stores no rule. With `dry_run` it reads the costs and
answers the prices it would set, storing nothing on the product or its
variations. Each row adds `before` and `changed` to what `get-product-prices`
gives; `changed` beside them counts every price that changed, whichever
page of rows the answer lists. It is refused without a target margin (`pixonaut_wc_no_price_rule`),
for a product that is not on a blank (`pixonaut_wc_not_priced`), and when
Pixonaut cannot give the costs (`pixonaut_wc_costs_unread`,
`pixonaut_wc_costs_no_region`); a price the rule cannot set keeps its value
and says why in `flag`.

`set-product-price-changes` sets what **Automatic price changes** in that
section does (`Pricing\PriceChanges`): `price_changes` `store` has the
product follow the store's `price_automatic`, `always` and `never` answer it
for the product. `variations` takes `{id, price_changes}` rows for single
variations, each against its product: `product`, `always` or `never`. What
is left out keeps what it has; every value is checked before any is stored.
It sets no price and asks Pixonaut nothing, and answers what
`get-product-prices` does. A variation of another product is refused
(`pixonaut_wc_ability_unknown_variation`), as is a value of the other level
(`pixonaut_wc_ability_price_changes`).

## Pictures and the catalogue

`regenerate-product-pictures` takes `product_ids` and draws each one's
pictures again through `RegeneratePictures::redraw()`, which the product
screen's Regenerate in background button and the products list's bulk action use. It refuses the
call, drawing nothing, when one of them shows no Pixonaut picture. Each
product's `state` is `drawing`, `drawn`, `kept` (the store manager's own
image), `failed` or `error`. Pixonaut calls it as the shop tool of the same
name with the store's credential ([REST API](../rest-api/)), where a product
showing no picture, or more than 50, answers `422 invalid_input`.

`get-variation-pictures` answers `store_wide`, `on`, and for a product its
`choice` (`default`, `on`, `off`), with `turning_on` and `turning_off`:
each `pictures`, `bytes`, `free` and `percent` (null when the free space
cannot be read), `warn`, and the `summary` and `warning` the settings page
and the product's Pixonaut tab show (`VariationPictureCost`).
`set-variation-pictures` takes `choice` (store-wide `on` or `off`) and
`product_id`; when the change warns (more than
`VariationPictureCost::WARN_PERCENT` of the free space, or free space that
cannot be read), it refuses with
`pixonaut_wc_ability_variation_pictures_unconfirmed` unless `confirm` is
true. `update-plugin-settings` refuses to turn `variation_pictures` on
(`pixonaut_wc_ability_variation_pictures_cost`), so the cost is always
read first.

`recheck-products` clears the cached catalogue answers, then queues the
re-check of every linked product, as Recheck products in the developer
tools does, so a template published or a blank changed in Pixonaut reaches
the products. It refuses while the store is not connected or the connection
is paused.
