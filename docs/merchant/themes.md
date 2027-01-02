---
title: Themes
description: How the themes your Pixonaut templates are drawn in become pages of your products, and what happens when a template changes.
sidebar:
  order: 4
---

A Pixonaut template can be drawn in several themes, such as **Havet** or
**Arktis**. Each theme has a key, shared by every template of your
workspace, so a poster and a mug drawn in **Havet** are one look. A product
sells each theme its templates have as a page of the product.

## The Theme attribute

The plugin makes a global product attribute, **Theme** (`pa_tema`), with
archives. Each theme your products sell is one of its values: the value's
slug is the theme's key and never changes, so its address stays. A product
lists the themes it sells under the attribute, never as variations: a theme
is a page of the product, not something made.

- `/tema/hav/` lists every product sold in **Havet**, a poster and a mug
  alike, and the shop's attribute filter can offer the themes.
- The plugin writes a product's **Theme** row every time it works out what
  the product sells: after a save, after a template is published, and after
  you exclude a theme. A change made to the row by hand does not last.
- A value's name is the theme's name in Pixonaut, and follows it when it is
  renamed there, until you rename the value yourself: then yours stays.

Edit a theme under **Products > Attributes > Theme > Configure terms**: its
name, its **Description** (the "About the theme" text of the theme's page),
its **Picture**, and the products sold in it. Its **Theme key** is shown but
cannot be changed.

## What a product sells

A product sells a theme when every printed side with themes has it ready in
Pixonaut. The **Themes** section of the product's Pixonaut tab lists each
theme and layout of its templates:

- **Sold**, with its box ticked.
- Unticked: you stopped selling it here. It stays in Pixonaut.
- **Retired in Pixonaut**: not sold to a new design; a customer may still
  reorder a design made in it.
- **Not ready in Pixonaut yet**: a draft, or not checked yet.
- **Not on every printed side**: one side's template has no such theme.

A link that names no theme, such as `?add-to-cart=<id>`, buys the product's
default page: the first page you pinned that is sold, or else the first
theme sold in the order their names read.

## Page addresses

Each theme a product's templates have is a page of the product at an
address of its own, made from its name and the product's the first time the
theme appears: `/produkt/arktis-personlig-fodelsetavla/`. The address keeps
every other part of your product permalinks (a base, a category), and never
changes by itself: a theme renamed later keeps it. A product whose templates
have no themes but several layouts has a page per layout instead.

The product's own address, `/produkt/personlig-fodelsetavla/`, sends the
shopper on to its default page. Every link to the product goes to a page: listings, related
products and sitemaps to the default page, a cart line and an order item to
the page it was bought on.

| The page's theme | The address answers |
|---|---|
| Sold | The product page, as any product's; search engines list it once it has a text of its own ([Page texts](#page-texts)) |
| Not ready, or not on every printed side | The product page, which cannot be bought there and which search engines leave out |
| Retired in Pixonaut, or unticked here | Moved to the product's default page |
| Gone from the templates, or the product deleted | Gone (410) |
| Of a draft or private product | As the product answers: only to whoever may see it |

A page's address is kept apart from your products' slugs both ways. A new
page skips an address a product has or had, and a product saved with an
address a page has gets the next free one, as two products would
(`…-fodelsetavla-2`). Once a night the plugin checks for an address both
hold anyway, as an import writing straight to the database could leave,
and logs it under **WooCommerce > Status > Logs**. When a page's address is
changed, its old address stays and moves to the new one.

A product in the trash holds none of its pages' addresses, just as
WordPress frees the product's own slug there: another product, or another
product's page, may take one meanwhile. Restored, the product takes back
every address still free. A page whose address was taken gets the next free
one (`…-fodelsetavla-2`) and an old address taken stops moving to its page;
a notice on the product says which, and the log has it too. A product
deleted from the trash keeps its free addresses, so its pages answer 410
there. The nightly check also logs an address still held for a product in
the trash, and one held for a deleted product where another product was
given the next free one.

## Pictures on a page

Each page shows the product's pictures in its own theme: the gallery, and
the picture of the size or frame a customer picks, are the same pictures
the product shows elsewhere, in the same views and sets, drawn in the page's
theme. The product's own image in the media library stays as it is, for
listings, the cart, emails and other plugins, and no image is added to the
media library per page: the store keeps each page's pictures as files of
its own, drawn the first time a page shows them. A picture of a product set
up before this came stays in the template's own look until the product's
pictures are drawn again ([**Regenerate in background**](../linking-products/#regenerating-a-products-image) on the product).

## Picking another theme

The designer on a page offers the product's other pages as its themes,
after the personal fields, and opens in the page's own. Picking one turns
the page into that theme's page: its address, name, texts and everything
else the page shows by its theme, with the design and the size chosen kept
as they were. Back returns to the page the customer landed on, then to
where they came from. A page address opened directly, from a listing or a
search engine, opens the designer in that page's theme.

Your WordPress theme decides how: one that supports it
changes the page in place, without loading it again. With any other theme
the customer goes to the other page, and what they entered goes with them.

## Page texts

Until you write one, a page shows the product's own description and short
description, then **About the theme** with the theme's **Description**. A
page approved with a text of its own shows that instead: its name (the
browser tab, the heading and listings; the address never changes with it),
its heading, its description and its short description. A cart line and
an order item keep the name the page had when it was bought.

The **Pages** section of the product's Pixonaut tab lists each page with
its address, whether search engines list it and why not, and its text:

- **Write text** opens a new text for the page; **Edit text** opens its
  draft, or, over an approved text, a new draft made from it.
  Saving the text leaves it a draft, which shows nowhere. Publishing it
  approves it, as does ticking **Approve the draft** and updating the product.
- A text written over an approved one is a draft of its own: the page keeps
  the approved text until the new one is approved in its place, with the
  page's settings. Approved from the Pages section or by an assistant, the
  text before stays among its revisions; published in the editor, it goes
  to the trash.
- **Pin** puts pages first in listings. The first pinned page that is sold
  is the product's default page.
- **Slug** changes the page's address; the old one moves to the new one.
- **Sold** is the Themes section's box: untick it to stop selling the page.

In each text's sidebar, **Search engines** keeps the page out whatever its
text (**Never list it**), or lets it in once it qualifies (**List it once it
qualifies**).
A page qualifies when it is sold, its template has a picture of its own in
its theme, and its approved text has at least 120 words and is unlike the
product's description and every sibling page approved before it: less than
half of its three-word runs may be found in any of them, so a text copied
out of a longer one does not qualify. Approving a text that does not
qualify succeeds; the page then stays out of search engines and says why.
A page that is out still shows to shoppers and can be bought: search
engines are told not to list it, but to follow its links, and its
canonical address is its own.

With WPML or Polylang, a page's text is translated as any post: a page in
another language shows its translation and qualifies on its own. A product
translated into a language has its pages there at addresses of their own,
made from the theme's and the product's names in that language.

## Search engines

- **Sitemap**: the plugin's sitemap lists each page search engines may
  list, in each language. The product's own address, a page's old
  addresses and the pages search engines leave out are in no sitemap, and
  a product with pages leaves the sitemap of products, in WordPress's,
  Yoast SEO's and Rank Math's sitemaps alike.
- **Languages**: a listed page names its translations that are listed too
  (`hreflang`), in place of the links WPML or Polylang would print.
- **Structured data**: a page describes the product as a product group
  per layout, with the variations sold on the page and their prices, the
  product's other listed pages, and the product's rating. The plugin alone
  describes it: WooCommerce's, Yoast SEO's and Rank Math's product
  descriptions are left out on a page.

## Shopping feed

The plugin keeps a product feed of the pages for Google Merchant Center,
one per language, and lists its address under **Pixonaut > Sold by
theme**. Add that address in Merchant Center as a scheduled fetch.

- **Items**: each variation a page sells, in the page's theme, such as
  **Havet – Personlig födelsetavla, 30x40**, linking to the page with the
  size chosen, with the page's price, stock and picture in the theme. A
  page not sold yet, retired or unticked has no items. A product's other
  layouts, such as **Med bild**, are choices on its pages, not items.
- **Groups**: a product's items in a layout are one group, so Merchant
  Center shows the themes and sizes of one product together. Item and group
  ids are the ones the page's structured data names.
- **When**: the feed is built in the background a minute or so after
  anything a page shows changes (a price, stock, a theme, a text), and once
  a day.
- **Google for WooCommerce**: once the first feed is built, it no longer
  sends products that have pages to Merchant Center, so each page is listed
  once, through this feed.

Add a brand or a Google product category to the items with the
`pixonaut_wc_pages_feed_item` filter ([hooks](../../developer/hooks/)).

## Sold by theme

WooCommerce's own reports and Analytics list a sale by its product and
variation, never the theme it was bought in. **Pixonaut > Sold by theme**
adds up the paid orders of a period, the last thirty days at first, by the
theme each item was bought in: the orders, the items sold and the net sales
(the items' totals after discounts, without tax and shipping, less what was
refunded of them in the period). An order refunded in full still counts as
a sale when it was made, and its refund when it was refunded. A theme
shows under its name today, or the name it was sold under once it is gone.

## Cards in the shop

Each page a product sells is a card of its own in the shop's listings:
**Skogen – Personlig födelsetavla**, **Havet – Personlig födelsetavla**,
each linking to its page. A page not sold (not ready, retired, unticked) has
no card.

Where all of a product's cards show depends on the listing:

| The listing | Cards shown |
|---|---|
| The product's own category, and the categories above it | Every card |
| A theme's archive (`/tema/hav/`), or a filter by theme | Every card of that theme |
| A search naming a theme, such as "havet" | Every card of that theme, first |
| The shop page, other categories, tags, attribute archives, other searches | The product's first cards, up to its cap |
| A Product Collection block with a query of its own | The product's first cards, up to its collection cards |
| Related products, upsells and cross-sells | One card, the default page |

A product's own category is the primary category Yoast SEO or Rank Math
names for it, else the one WooCommerce puts in its address: the deepest of
its categories.

Set how a product is listed under **Cards in the shop** in the **Themes**
section of its Pixonaut tab:

- **Cards listed elsewhere**: the most cards the shop page, other
  categories and tags list; empty lists them all.
- **Order of cards**: **By name**; **Best sellers first**, from paid orders
  counted again as they come in (a cancelled or refunded order no longer
  counts); **Newest first**, the theme added last first; or **Your own
  order**.
- **Cards in product collections**: how many cards a Product Collection
  block with a query of its own lists, one by default.

A **pinned** page (**Pin** in the Pages section) comes first, in the order
you pinned them, is always listed, past the cap too, and the first one sold
is the product's default page; a pin not sold is skipped until it is. Your
own order is set through the store's AI tools (`set-product-themes`,
`listing`).

Filters count cards: a filter value counts each card of the product it
lists. A value the product is made in, such as a frame, makes a card of its
own only while a filter chooses it, and then opens each page on that value:
a product with pages is listed by page, not by **A card per value**, which
its Attributes tab no longer offers.

## Carts and orders

The add to cart on a product's page buys that page. The designs added must
be made in the page's theme and in a layout the product sells, or the add is
refused and the designs are deleted. The cart line and the order item are named as the page, such as
**Havet – Personal birth poster**.

Each order item keeps the theme and the layout it was sold in. Order emails
to you, packing slips and the order screen show them as **Theme** and
**Style**; the customer's own pages and emails show only the name.

- **Order again** copies the customer's design exactly: in its theme and
  layout, at its template version and with its values, even once the theme
  is retired or the template has moved on. A copy in another look than the
  order item was sold in is refused.
- **Change in cart** corrects a design only while its theme is still sold.
  Once it is retired, the customer chooses another theme, and the line is
  made again in that page with new designs.

## Reviews

A product's reviews are one pool, shown on every page of it. A review
written from a purchase says which theme it was bought in:

- The customer's **Completed order** email has a **Review this item** link
  under each item bought in a theme. It opens the page the item was bought
  on, at its reviews, and carries the item, so a guest can review it too,
  also where only verified owners may leave reviews. The review counts as a
  verified owner's. (A block theme's Product Reviews block shows no form to
  a guest while only verified owners may review, whatever the link; the
  classic reviews template does.) One item makes one such review; it makes
  another only once that review is deleted, trashed or marked spam. A page
  opened from the link is kept out of page caches, as its form carries the
  item.
- The review keeps the theme's key and its name as the item was sold in it,
  and shows **Theme: Havet** above its text. A review written without the
  link has no theme, even from a customer who bought the product: only the
  link says which of their purchases it is about.
- Each page lists its own theme's reviews first, then the rest. Where
  **Settings > Discussion** breaks comments into pages, this holds within
  each page of reviews.

No link is added while reviews are turned off in **WooCommerce > Settings
> Products**, or for a product whose **Enable reviews** is unticked.

## When a template changes

A product's sides move to a newly published template version together, or
not at all. When the new version no longer has a theme or layout the product
sells (it was removed, not retired), the product stays on the version it
sold, and its Themes section says so:

> Still on the previous version of Födelsetavla: the new version has no theme
> Havet. Stop selling Havet here, or restore it in Pixonaut.

Untick the theme, or restore it in Pixonaut, and the product moves on at its
next check. A theme retired in the new version does not hold the product:
it moves, and stops selling the theme to new designs.

Pixonaut is told which template version each product sells, and the themes
and layouts it sells and excludes, so your workspace sees where a template
is sold before changing, retiring or deleting it.
