---
title: Blank conversion
description: The WP-CLI commands that list the ids a shop holds of Pixonaut blanks for the conversion to the new blank model, write the rewrites it reports, put them back, draw the pictures again, and drain the picture queue faster for a while.
---

When Pixonaut converts every stored blank to its new model, the ids of
blanks, variants, views, placements and photos are kept, with two
exceptions: a row of a view drawn from a scene or a dye can get a photo of
its own, and a row that needs another fit goes to a view of its own.
Pixonaut rewrites its own references, but not what the shop keeps in its
product and variation meta. `wp pixonaut blank-ids` is the shop's side.

Run it once, with the shop closed:

```sh
# Before the conversion: the ids the shop holds, for the conversion's --shop-ids.
wp pixonaut blank-ids list shop-ids.json

# After it: the workspace's report, first as a dry run, then written.
wp pixonaut blank-ids rewrite convert/<workspace>.json
wp pixonaut blank-ids rewrite convert/<workspace>.json --write

# Then the pictures of the products changed.
wp pixonaut blank-ids redraw convert/<workspace>.json --write
```

Each command reads and writes this shop's database alone and asks nothing of
Pixonaut but `redraw --write`, which checks the products' templates, so all
of them can be tried on a copy of the shop that reaches nothing; `redraw`
then only queues the drawings, and a trial can leave it out.
They print counts and ids, never a customer's data, and no order, cart or
customer is read or written.

## The list

`list` writes format 1 of the conversion's shop list: one entry per place a
product or variation names a blank's variant, view or photo, each with the
connection's workspace, the shop as its store connection names it (the
address the store connected from), the product, the variation, the place
(`where`), the blank, the variant the post sells where it sells one, and
the view and photo the place names. A variation whose product is gone is
left out: no product sells it.

| `where` | What it names |
|---|---|
| `_pixonaut_variant` | The variant the post sells (`variantRef`) |
| `_pixonaut_variant.views[<n>]` | A view the variant has a photo in, as the plugin keeps what Pixonaut said of it |
| `_pixonaut_picture_view` | The view and photo the post's picture is drawn on |
| `_pixonaut_showcase_images[<n>]` | The view and photo of a showcase image |
| `_pixonaut_config.views[<n>]` | A view the designer shows |
| `_pixonaut_config.initialView` | The view the designer starts on |

Nothing else the plugin keeps names a view or photo. The record of what a
picture was drawn from (`_pixonaut_picture`, `_pixonaut_picture_source`) is
written again when the picture is drawn again. A variation marked for a
filtered card's photo (`_pixonaut_card_photo`) holds a mark alone. A cart line
keeps the variant it was sold as and no view or photo, and the conversion
keeps every variant's id.

## The rewrite

`rewrite` reads the `shop` list of the workspace's report (`blankId`, `on`,
`field`, `from`, `to`, `why`). It writes `to` in place of `from` where the
place still holds `from`, and leaves an entry with `to: null` as it is,
listing it: it names an id the blank no longer has, and the plugin falls
back as it does for a removed view or photo, or one the conversion could not
check (`field: blankId`, for a blank it did not convert). A place that holds
another id now, or a post on another blank, is counted and left as it is,
and so is a value not stored as the plugin writes it (spaces, say), which
could not be written back word for word; each is named by post and place.
The report can also rewrite a product's whole list of designer views
(`_pixonaut_config.views`, field `views`, the ids joined by commas), giving
it the views its variations moved to beside those they came from; it is
written only where the stored list is the report's `from`. A second run finds nothing to write.

Without `--write` (or with `--no-write`) it prints what it would write and
writes nothing. It stops before the first write, naming why, when the report
is not of the connection's workspace or is of a dry run, and when an entry
names another shop, a product or variation the shop does not have, or a
place the plugin keeps no id in. Every write lands in one transaction, each
over the value it was planned from; it queues no picture.

`--back` puts `from` back where the place still holds `to`. A run forward
then back leaves every meta value as it was, byte for byte, when nothing
else wrote them in between: `--back` cannot tell a `to` the run wrote from
one written since, by the store manager or a re-check, so run it before the
shop opens again.

## Drawing again

`redraw` first moves the products a live template version has passed onto
it, as the re-check of a `template.published` event does, so the pictures
are drawn from the templates published before it. It then draws again the
pictures of the products holding the report's `to` (with `--back`, its
`from`), by moving each product's picture generation, and of every product
on the blanks the conversion converted (the report's `converted` list and
the blanks its rewrites are on), by moving each blank's picture number; the
drawings are queued and run as the shop's other picture jobs do.

When Pixonaut holds back or refuses the check of a product `redraw`
moves, that product is left on the version it leaves: `redraw` then stops
before it draws or moves anything, says how many are left and, while the
store waits, until when. Run it again then; the products moved already
move nothing. A wait that holds back no check of these stops nothing.

The conversion also records a `blank.updated` event for each blank it
converted, which the shop takes in once its event pull or webhooks reach it.
An event made well before the blank's pictures were last asked for again,
as the conversion's own are after `redraw`, moves nothing: each picture is
drawn once, by `redraw` or by the events, not once by each. The
`template.published` events made before `redraw` re-check their products,
which are on those versions already: nothing changes, and nothing is drawn. An event made
later, by a change in the studio, draws the blank's pictures again as
before. Events about the same products arriving close together, such as
the `template.published` events of the templates moved after the
conversion, re-check each product once: an event's re-checks wait a minute
before they start, and those after it join them.

A queue of many drawings takes the shop's own runners, at its "Pictures
saved at once", a long while. To draw it faster for a while:

```sh
wp pixonaut pictures drain --runners=8
```

It lends the shop more picture runners while it runs (at most 16, each one
of the web server's PHP workers), runs the re-checks and drawings due in its
own process beside them, and prints what is left every minute (`--every`),
until none is due. Jobs due later, such as a drawing to try again in an
hour, are left for the shop's own runner and named. The setting holds again
once it ends, or within two minutes when it is stopped. It does not take in
events or process orders: the shop's own runner keeps doing those.
