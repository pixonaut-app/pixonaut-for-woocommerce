# Changelog

## [1.53.1](https://github.com/pixonaut-app/pixonaut-for-woocommerce/compare/v1.53.0...v1.53.1) (2027-01-02)


### Bug Fixes

* **themes:** Pixonaut approves page texts and sets page settings with the store credential ([#620](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/620)) ([9f3749f](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/9f3749f19698ec43a50ce9637e704adbaa55536a))

## [1.53.0](https://github.com/pixonaut-app/pixonaut-for-woocommerce/compare/v1.52.2...v1.53.0) (2027-01-02)


### Features

* **themes:** a book's pages are laid in its template's own layouts, with no page templates ([#618](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/618)) ([5a8960a](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/5a8960a71b93e97f48636d2cd509459db42ddec1))
* **themes:** a product's pages are its cards in the shop, capped, pinned and sorted ([#614](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/614)) ([67c8f17](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/67c8f178a953910771f0cf908aaefdc6191b3a66))
* **themes:** a product's pages have texts of their own, and search engines list a page once its text earns it ([#613](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/613)) ([bbf6383](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/bbf6383353b93e990e04684668c031a49ac075cc))
* **themes:** a product's pages show its pictures drawn in their own theme ([#612](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/612)) ([ebf756e](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/ebf756ef27b6750e8d3700933064ce29529e0fdf))
* **themes:** a shopping feed of the products' pages, and sales per theme ([#616](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/616)) ([eae7517](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/eae75173604736618d56e95a28526fd87888af25))
* **themes:** cart lines and order items carry the page they were bought in ([#608](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/608)) ([558b87b](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/558b87bd158e7057613d00493b1a5133e69135b4))
* **themes:** each page of a product has an address of its own ([#609](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/609)) ([e80ecc0](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/e80ecc0ed769cc7f6633c7c11eec5492b0e86a81))
* **themes:** picking another theme turns the product page into that theme's page, in place ([#617](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/617)) ([9b3e76a](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/9b3e76ad51f68063849ba54d7495e31543ce0a66))
* **themes:** product pages carry cache tags, and a change purges them ([#610](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/610)) ([ee4c1c2](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/ee4c1c27a0fe8e0b3d4e065eaf651c273f498302))
* **themes:** products sell their templates' themes as pages of the product ([#606](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/606)) ([65ff1eb](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/65ff1ebeb41584090b83017d3f2c04a1e4c6f878))
* **themes:** reviews carry the theme of the line they were bought in ([#611](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/611)) ([f1b441c](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/f1b441c81cc355ad2c46d1eb2b3030fd668ea8a6))
* **themes:** search engines see a product's pages as product groups, in sitemaps and in each language ([#615](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/615)) ([ad2262d](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/ad2262df531cebcf5482f303b96e1cffbcce3d9f))

## [1.52.2](https://github.com/pixonaut-app/pixonaut-for-woocommerce/compare/v1.52.1...v1.52.2) (2027-01-01)


### Bug Fixes

* **catalogue:** a long picture drain frees its cURL handles, and a lost claim is no cut-off ([#604](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/604)) ([9cfcca1](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/9cfcca18a3761c887de49479961c3a21aee7400f)), refs [#601](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/601) [#602](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/602)
* the connect, variation generation and filter generation writes hold under a persistent object cache ([#603](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/603)) ([1dad483](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/1dad483191da343588c5cbab62009494bcd8cd36))

## [1.52.1](https://github.com/pixonaut-app/pixonaut-for-woocommerce/compare/v1.52.0...v1.52.1) (2027-01-01)


### Bug Fixes

* **catalogue:** a job's changes queue their pictures when the job ends ([#599](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/599)) ([92be139](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/92be139ce9dfd9da4b69d3577c7d5400ab6783b5)), refs [#598](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/598)
* **storefront:** a garment's designer opens at the size its photos show ([#597](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/597)) ([612fbe7](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/612fbe766aa9593455253cdcda7d746bf1a4026d))

## [1.52.0](https://github.com/pixonaut-app/pixonaut-for-woocommerce/compare/v1.51.1...v1.52.0) (2027-01-01)


### Features

* a product's picture is drawn at the size its blank's photos show ([#589](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/589)) ([edca4f4](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/edca4f4bdb4fbf98918e3ad959d7b04876f65b00))
* **contracts:** pin Pixonaut API 21.0.0, pixonaut-php 46 and SDK 0.68.1 ([#593](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/593)) ([ba80d2e](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/ba80d2ed69fcbc76f88fbecb7ae7358e9f5fc34b))
* **contracts:** needs API 21.0.0 on the server: pixonaut-php 46 refuses a blank's variants read without `shownOnPhotos`, which a server before 21.0.0 does not send ([#593](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/593))


### Bug Fixes

* **api:** a 429 or gateway failure with a foreign body is read as not checked ([#592](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/592)) ([0e3f541](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/0e3f5413fb2de074f3a7a31f3274f9abf6bfcaa8))
* **catalogue:** a product sold below its print area is pictured at the size it is sold at ([#590](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/590)) ([01a6f1e](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/01a6f1e4e078e7441c8ed67800683e5f40c2c674))
* **storefront:** a garment's page opens with its size left to the shopper ([#591](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/591)) ([0ba4f9e](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/0ba4f9e746714036912394dbd66b15ce9b479a5e))

## [1.51.1](https://github.com/pixonaut-app/pixonaut-for-woocommerce/compare/v1.51.0...v1.51.1) (2026-12-31)


### Bug Fixes

* **catalogue:** a size change Pixonaut could not check keeps selling the size last checked ([#586](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/586)) ([17328ca](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/17328ca2f941c8c6ca9d8a814c4c27866d6de8e3))
* **catalogue:** a size the printshop cannot print says which size and what to choose ([#581](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/581)) ([167525b](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/167525be150d4149e965d1dd5f5cbf21b1a53dca))

## [1.51.0](https://github.com/pixonaut-app/pixonaut-for-woocommerce/compare/v1.50.0...v1.51.0) (2026-12-31)


### Features

* **contracts:** pin Pixonaut API 20.2.0, pixonaut-php 45 and SDK 0.68.0 ([#582](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/582)) ([28f4519](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/28f451947a52d63d325c132c8fb0ca4b513c93da))
* **contracts:** needs API 20.2.0 on the server: pixonaut-php 45 refuses a mockups read without `printsAtTop`, which a server before 20.2.0 does not send ([#582](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/582))


### Bug Fixes

* **storefront:** a book refused for its pages' photos says how many and shows the first ([#580](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/580)) ([f31aadc](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/f31aadcb40496ab9796e1b6f31b1d9681c766632))

## [1.50.0](https://github.com/pixonaut-app/pixonaut-for-woocommerce/compare/v1.49.0...v1.50.0) (2026-12-31)


### Features

* **contracts:** pin Pixonaut API 20.1.0 and pixonaut-php 44 ([#577](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/577)) ([9f1b96d](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/9f1b96d6fbb896696fb5ed800cd52b8f6db1988f))
* **contracts:** pin Pixonaut SDK 0.67.1: each output profile's CMYK tables, and the picture grid, page and Pixel prompt parts, are fetched from beside the script on the CDN ([#577](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/577))

## [1.49.0](https://github.com/pixonaut-app/pixonaut-for-woocommerce/compare/v1.48.1...v1.49.0) (2026-12-31)


### Features

* **contracts:** pin Pixonaut SDK 0.66.0 ([#576](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/576)) ([485c839](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/485c83978a3f5c7acecdeb81450cdc9673672a21))

## [1.48.1](https://github.com/pixonaut-app/pixonaut-for-woocommerce/compare/v1.48.0...v1.48.1) (2026-12-30)


### Bug Fixes

* a page naming every side a product holds as printed is read ahead ([#573](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/573)) ([426abfa](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/426abfae0214b03128afeabd29a47b0bdbf5541c)), refs [#570](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/570)
* locks, counters and marks hold under a persistent object cache ([#569](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/569)) ([51ef4c1](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/51ef4c184ac021f53c20817739030148db7e3f33))
* the parcel, commit-failure and migration locks hold under a persistent object cache ([#574](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/574)) ([684e0c1](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/684e0c12f20afe8c81d8c4f437c247db6ac4d0c9))

## [1.48.0](https://github.com/pixonaut-app/pixonaut-for-woocommerce/compare/v1.47.0...v1.48.0) (2026-12-30)


### Features

* **catalogue:** check every linked product after the update ([#540](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/540)) ([ff425ee](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/ff425eea1a946622f7650ca689bc5021eadd9ab8))
* **catalogue:** import a printshop's product through POST /v1/blanks/from-catalogue ([#538](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/538)) ([ff425ee](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/ff425eea1a946622f7650ca689bc5021eadd9ab8))
* **contracts:** pin Pixonaut API 20.0.0, SDK 0.65.0 and pixonaut-php 43 ([#565](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/565)) ([ff425ee](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/ff425eea1a946622f7650ca689bc5021eadd9ab8))
* **conversion:** list the shop's blank ids and apply the blank conversion's rewrites ([#537](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/537)) ([ff425ee](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/ff425eea1a946622f7650ca689bc5021eadd9ab8))


### Bug Fixes

* **cart:** an open cart from before the update can still be ordered ([#541](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/541)) ([ff425ee](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/ff425eea1a946622f7650ca689bc5021eadd9ab8))
* **catalogue:** a product whose form offers values is not behind the template it sells ([#559](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/559)) ([ff425ee](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/ff425eea1a946622f7650ca689bc5021eadd9ab8))
* **catalogue:** a re-check refused for too many requests waits its Retry-After, or a short wait that grows ([#562](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/562)) ([ff425ee](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/ff425eea1a946622f7650ca689bc5021eadd9ab8))
* **catalogue:** draw a blank's pictures once per change, settle event re-checks, and drain the picture queue on demand ([#558](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/558)) ([ff425ee](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/ff425eea1a946622f7650ca689bc5021eadd9ab8))
* **storefront:** key each kept product page read by its product ([#542](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/542)) ([86e1a39](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/86e1a39fdd244eddbd0f8eb1aa6746d6b45f0372))
* **storefront:** no link-time placement default in a variable product's size menu, and no view of another blank on a blank switch ([#563](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/563)) ([ff425ee](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/ff425eea1a946622f7650ca689bc5021eadd9ab8))

## [1.47.0](https://github.com/pixonaut-app/pixonaut-for-woocommerce/compare/v1.46.6...v1.47.0) (2026-12-22)


### Features

* **contracts:** pin Pixonaut SDK 0.64.0, API 19.0.0 and pixonaut-php 42 ([#533](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/533)) ([121f5d9](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/121f5d992fb5f51892a8e6f3e95012672e144316))

## [1.46.6](https://github.com/pixonaut-app/pixonaut-for-woocommerce/compare/v1.46.5...v1.46.6) (2026-12-14)


### Bug Fixes

* **build:** keep the update checker from cutting Plugin Check off at 60 seconds ([#522](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/522)) ([a964d6b](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/a964d6b56286dc56122c125f4f8c573c1e3bb58f))
* **compat:** support WordPress 7.2 ([#525](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/525)) ([2a4dac5](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/2a4dac522a9ea23254377963e8ed1fbde51cde80)), refs [#523](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/523)

## [1.46.5](https://github.com/pixonaut-app/pixonaut-for-woocommerce/compare/v1.46.4...v1.46.5) (2026-12-03)


### Bug Fixes

* **admin:** hold a passing check failure's notice until it has lasted 6 hours ([#520](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/520)) ([04e637b](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/04e637b0ad719832244f45a8d97dd4d19f880c03))
* **catalogue:** re-check a variation whose variant pick Pixonaut could not judge ([#518](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/518)) ([5873b41](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/5873b41e223877c49b93ad441b5f2dc910b7cf52))
* **storefront:** split listing cards show the product's pictures in its showcase order ([#519](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/519)) ([d010cab](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/d010cab434a4d8ca689b05fd3088fb5f752928dc))

## [1.46.4](https://github.com/pixonaut-app/pixonaut-for-woocommerce/compare/v1.46.3...v1.46.4) (2026-12-01)


### Bug Fixes

* **contracts:** pin Pixonaut SDK 0.62.2 ([#509](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/509)) ([195e3d4](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/195e3d48ae26264ced41ebbfc4e48433f827dd36))

## [1.46.3](https://github.com/pixonaut-app/pixonaut-for-woocommerce/compare/v1.46.2...v1.46.3) (2026-11-30)


### Bug Fixes

* **contracts:** pin Pixonaut SDK 0.62.1 ([#507](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/507)) ([4c38d9a](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/4c38d9afed9e47e51c58683bd6b21b7d345c9d3d))

## [1.46.2](https://github.com/pixonaut-app/pixonaut-for-woocommerce/compare/v1.46.1...v1.46.2) (2026-11-30)


### Bug Fixes

* **api:** log Cloudflare's Ray ID and headers with an unexpected answer ([#505](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/505)) ([7c5cb95](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/7c5cb95bef2c32fdac440c2406d43272606c1fcd))

## [1.46.1](https://github.com/pixonaut-app/pixonaut-for-woocommerce/compare/v1.46.0...v1.46.1) (2026-11-30)


### Bug Fixes

* **contracts:** pin Pixonaut SDK 0.62.0 ([#502](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/502)) ([b133eb8](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/b133eb845e9a572f98023bbdb833d54dcad471f5))

## [1.46.0](https://github.com/pixonaut-app/pixonaut-for-woocommerce/compare/v1.45.0...v1.46.0) (2026-11-29)


### Features

* **storefront:** an attribute's values show as picture tiles once they carry pictures ([#489](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/489)) ([b9de79c](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/b9de79c28030aab8f85b8a879f9347e249ebc0f9))

## [1.45.0](https://github.com/pixonaut-app/pixonaut-for-woocommerce/compare/v1.44.0...v1.45.0) (2026-11-29)


### Features

* **contracts:** pin Pixonaut SDK 0.61.0, API 18.2.0 and pixonaut-php 41 ([#499](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/499)) ([7674789](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/767478957b19aed941f64e824c674f02f4f4ea8a))

## [1.44.0](https://github.com/pixonaut-app/pixonaut-for-woocommerce/compare/v1.43.2...v1.44.0) (2026-11-29)


### Features

* **contracts:** pin Pixonaut SDK 0.60.0, API 18.1.0 and pixonaut-php 40 ([#497](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/497)) ([fc3f89c](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/fc3f89c3b3971bb57ce2a92055de1848d557f7a9))

## [1.43.2](https://github.com/pixonaut-app/pixonaut-for-woocommerce/compare/v1.43.1...v1.43.2) (2026-11-29)


### Bug Fixes

* **contracts:** pin Pixonaut SDK 0.59.2 ([#495](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/495)) ([74f30fa](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/74f30fa8ef8381b2c4a1ae7b1f3b1337aeb5b4a2))

## [1.43.1](https://github.com/pixonaut-app/pixonaut-for-woocommerce/compare/v1.43.0...v1.43.1) (2026-11-29)


### Bug Fixes

* **contracts:** pin Pixonaut SDK 0.59.1 ([#493](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/493)) ([6d011b0](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/6d011b0270a104e853edcd75cb41aee879a5ac2d))

## [1.43.0](https://github.com/pixonaut-app/pixonaut-for-woocommerce/compare/v1.42.11...v1.43.0) (2026-11-29)


### Features

* **contracts:** pin Pixonaut SDK 0.58.0, API 17.0.0 and pixonaut-php 39 ([#491](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/491)) ([46cce55](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/46cce558863c2e59c8e46ad755bd16acc4c0188e))

## [1.42.11](https://github.com/pixonaut-app/pixonaut-for-woocommerce/compare/v1.42.10...v1.42.11) (2026-11-29)


### Bug Fixes

* **storefront:** size a design by the variation the page opens on ([#487](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/487)) ([c6067c1](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/c6067c1ca93d1100156160756917b93ef117c541))

## [1.42.10](https://github.com/pixonaut-app/pixonaut-for-woocommerce/compare/v1.42.9...v1.42.10) (2026-11-29)


### Bug Fixes

* **contracts:** pin Pixonaut SDK 0.57.1 ([#486](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/486)) ([765e9e0](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/765e9e0b69670e66607324482049b11677ea85dc))

## [1.42.9](https://github.com/pixonaut-app/pixonaut-for-woocommerce/compare/v1.42.8...v1.42.9) (2026-11-29)


### Bug Fixes

* **contracts:** pin Pixonaut SDK 0.57.0 ([#482](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/482)) ([3fa3e8c](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/3fa3e8c06f43bc59dbe8d2c0a2ff36d39d74dbc4))

## [1.42.8](https://github.com/pixonaut-app/pixonaut-for-woocommerce/compare/v1.42.7...v1.42.8) (2026-11-29)


### Bug Fixes

* **contracts:** pin Pixonaut SDK 0.56.0, API 16.6.0 and pixonaut-php 38 ([#480](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/480)) ([910208a](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/910208a574f576b53455194ee40a73845684faca))

## [1.42.7](https://github.com/pixonaut-app/pixonaut-for-woocommerce/compare/v1.42.6...v1.42.7) (2026-11-29)


### Bug Fixes

* **contracts:** pin Pixonaut SDK 0.55.0, API 16.5.0 and pixonaut-php 37 ([#478](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/478)) ([4b7911f](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/4b7911fec9cc7d04c8274c87c19c966730c84af7))
* **storefront:** a motif picked on one side is carried to the others ([#474](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/474)) ([3d80eb3](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/3d80eb373da66516084bcb09c1346706b55592be))

## [1.42.6](https://github.com/pixonaut-app/pixonaut-for-woocommerce/compare/v1.42.5...v1.42.6) (2026-11-29)


### Bug Fixes

* **contracts:** pin Pixonaut SDK 0.54.2 ([#475](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/475)) ([4e1354f](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/4e1354f8fe78214ecf76ba1702b2540b2ab85ddf))

## [1.42.5](https://github.com/pixonaut-app/pixonaut-for-woocommerce/compare/v1.42.4...v1.42.5) (2026-11-29)


### Bug Fixes

* **contracts:** pin Pixonaut SDK 0.54.1 ([#472](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/472)) ([326fa61](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/326fa6118f4b5b96dab35a2a7e45d0ce794f0a78))

## [1.42.4](https://github.com/pixonaut-app/pixonaut-for-woocommerce/compare/v1.42.3...v1.42.4) (2026-11-28)


### Bug Fixes

* **contracts:** pin Pixonaut SDK 0.54.0 ([#468](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/468)) ([43bc0d2](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/43bc0d29874bd781f077fb940e9db8cc1e1a628d))

## [1.42.3](https://github.com/pixonaut-app/pixonaut-for-woocommerce/compare/v1.42.2...v1.42.3) (2026-11-28)


### Bug Fixes

* **contracts:** pin Pixonaut SDK 0.53.0 ([#465](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/465)) ([60e7410](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/60e74100d8e36913fe8002f739ae7609477bed94))

## [1.42.2](https://github.com/pixonaut-app/pixonaut-for-woocommerce/compare/v1.42.1...v1.42.2) (2026-11-28)


### Bug Fixes

* **catalogue:** a link checks at most two variations before it answers ([#458](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/458)) ([a56c097](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/a56c097e6229e555ff5abafa0ad0789f15f97265))

## [1.42.1](https://github.com/pixonaut-app/pixonaut-for-woocommerce/compare/v1.42.0...v1.42.1) (2026-11-28)


### Bug Fixes

* **storefront:** a proof opened just after a page count is picked shows that count ([#457](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/457)) ([0a13639](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/0a13639c11a8f47b155711f029d90fec165f83e1))

## [1.42.0](https://github.com/pixonaut-app/pixonaut-for-woocommerce/compare/v1.41.0...v1.42.0) (2026-11-28)


### Features

* **abilities:** set many variations of one product up alike in one call ([#460](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/460)) ([b058352](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/b05835274825a3d1edf3644899d613d875a837d6))

## [1.41.0](https://github.com/pixonaut-app/pixonaut-for-woocommerce/compare/v1.40.1...v1.41.0) (2026-11-28)


### Features

* **storefront:** a designer link for a photo book offers its page layouts ([#454](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/454)) ([c20e015](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/c20e01567c44219a6bf96710da135038d776a2e3))

## [1.40.1](https://github.com/pixonaut-app/pixonaut-for-woocommerce/compare/v1.40.0...v1.40.1) (2026-11-28)


### Bug Fixes

* **contracts:** pin Pixonaut SDK 0.52.1 ([#452](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/452)) ([fbc259c](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/fbc259cc7d97c6c53b014a9f5f3cb0ee0e4b8379))

## [1.40.0](https://github.com/pixonaut-app/pixonaut-for-woocommerce/compare/v1.39.1...v1.40.0) (2026-11-28)


### Features

* **catalogue:** a photo book's pages may each be laid in a template the side offers ([#448](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/448)) ([0fd5d4a](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/0fd5d4ad646d00f0dbc874300a518c21ee69b54a))

## [1.39.1](https://github.com/pixonaut-app/pixonaut-for-woocommerce/compare/v1.39.0...v1.39.1) (2026-11-28)


### Bug Fixes

* **e2e:** split-listings holds its poster's pictures; the grouped blank switch spec is slow ([#442](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/442)) ([4354b50](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/4354b504064ddfaf56d2c9e432e5e9f011fbdc4a))
* **link:** a product linked to another template takes its own-setup variations along ([#438](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/438)) ([cb79758](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/cb79758f950424ff66118219bf6d90329f2358ce))

## [1.39.0](https://github.com/pixonaut-app/pixonaut-for-woocommerce/compare/v1.38.1...v1.39.0) (2026-11-28)


### Features

* **storefront:** a designer link opens on its product's values ([#444](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/444)) ([e17e892](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/e17e89222b26e407e5cfd753ff69d6ad01a2e7d7))


### Bug Fixes

* **contracts:** pin Pixonaut API 16.0.0 and SDK 0.51.0 ([#449](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/449)) ([8344619](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/8344619c44c518a7de523b55b7e780fe96860fc7))
* **contracts:** pin Pixonaut SDK 0.50.0 ([#447](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/447)) ([459ac7e](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/459ac7ec7f0c75bd96ac2a786017ab414e853184))

## [1.38.1](https://github.com/pixonaut-app/pixonaut-for-woocommerce/compare/v1.38.0...v1.38.1) (2026-11-28)


### Bug Fixes

* **catalogue:** a standing side on a blank whose areas vary is judged on its rows ([#436](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/436)) ([36b5aea](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/36b5aeadba556e0094ac475264d0f45cbdd22dac))

## [1.38.0](https://github.com/pixonaut-app/pixonaut-for-woocommerce/compare/v1.37.1...v1.38.0) (2026-11-28)


### Features

* **pictures:** a product's gallery shows its other sides, drawn with their values ([#440](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/440)) ([ddf7b74](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/ddf7b740a940832aa219791135e46247a2085298))

## [1.37.1](https://github.com/pixonaut-app/pixonaut-for-woocommerce/compare/v1.37.0...v1.37.1) (2026-11-28)


### Bug Fixes

* **storefront:** side tabs take the names of the chosen variation's sides ([#435](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/435)) ([83ec9a7](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/83ec9a7394afbe1e7c694f77793154f70cea1ecc))

## [1.37.0](https://github.com/pixonaut-app/pixonaut-for-woocommerce/compare/v1.36.1...v1.37.0) (2026-11-28)


### Features

* **values:** a product's values reach its own-setup variations on the same template ([#431](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/431)) ([840f7cf](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/840f7cffb14ebbc5d4c697e4a610aba806f115a2))

## [1.36.1](https://github.com/pixonaut-app/pixonaut-for-woocommerce/compare/v1.36.0...v1.36.1) (2026-11-28)


### Bug Fixes

* **contracts:** pin Pixonaut API 15.0.1 ([#432](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/432)) ([5ab1355](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/5ab1355ffd62c2f43a9598aaeb565ed41e4b0a81))

## [1.36.0](https://github.com/pixonaut-app/pixonaut-for-woocommerce/compare/v1.35.0...v1.36.0) (2026-11-28)


### Features

* **catalogue:** a product holds up to 25 sides, a wall calendar's every page ([#429](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/429)) ([66b97da](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/66b97dad62d4ef888f8f16de7d92c6099c375721))

## [1.35.0](https://github.com/pixonaut-app/pixonaut-for-woocommerce/compare/v1.34.2...v1.35.0) (2026-11-27)


### Features

* a product sells its template with values of its own ([#425](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/425)) ([acb3e4b](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/acb3e4bd8dc8456b8eb8fa947909bcc3aa2c80b8))

## [1.34.2](https://github.com/pixonaut-app/pixonaut-for-woocommerce/compare/v1.34.1...v1.34.2) (2026-11-27)


### Bug Fixes

* **catalogue:** a picture Pixonaut is still drawing when the store stops waiting is asked for again ([#426](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/426)) ([5850e55](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/5850e55e7cab4d4f7c702a0d113966d9a2169e8d))

## [1.34.1](https://github.com/pixonaut-app/pixonaut-for-woocommerce/compare/v1.34.0...v1.34.1) (2026-11-27)


### Bug Fixes

* **catalogue:** variations a link could not move at once are re-checked ahead of the bulk queue ([#422](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/422)) ([e949d89](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/e949d897d2ba90031459cfaf63c6d5677314c463))

## [1.34.0](https://github.com/pixonaut-app/pixonaut-for-woocommerce/compare/v1.33.5...v1.34.0) (2026-11-27)


### Features

* **shop-tools:** a showcase set can be drawn on several views, each named by set-product-showcase ([#418](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/418)) ([aa589aa](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/aa589aad46596f61d9cd762b56e64ea99bc9dac7))

## [1.33.5](https://github.com/pixonaut-app/pixonaut-for-woocommerce/compare/v1.33.4...v1.33.5) (2026-11-27)


### Bug Fixes

* **abilities:** linking a product moves its variations with their own setup onto the version linked ([#417](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/417)) ([aeb05b3](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/aeb05b3c8d820a7480fda6a7a2dc4796b600adf2))

## [1.33.4](https://github.com/pixonaut-app/pixonaut-for-woocommerce/compare/v1.33.3...v1.33.4) (2026-11-27)


### Bug Fixes

* **contracts:** pin Pixonaut SDK 0.48.3 ([#419](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/419)) ([a619e28](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/a619e28fde1522950ba1982fe2fead11af8a429a))

## [1.33.3](https://github.com/pixonaut-app/pixonaut-for-woocommerce/compare/v1.33.2...v1.33.3) (2026-11-27)


### Bug Fixes

* **contracts:** pin Pixonaut SDK 0.48.2 ([#415](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/415)) ([5a9888b](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/5a9888bf54727683b8c98c82b35c78c29a3b0774))

## [1.33.2](https://github.com/pixonaut-app/pixonaut-for-woocommerce/compare/v1.33.1...v1.33.2) (2026-11-27)


### Bug Fixes

* **catalogue:** a picture runner started without a login cookie carries a visitor's nonce ([#413](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/413)) ([401f1ed](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/401f1ed16ed484a25e029beade1e672ae521f66c))

## [1.33.1](https://github.com/pixonaut-app/pixonaut-for-woocommerce/compare/v1.33.0...v1.33.1) (2026-11-27)


### Bug Fixes

* **catalogue:** Action Scheduler's own runner runs beside the picture runners, and the queue counts the last hour ([#410](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/410)) ([adec306](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/adec306284185625a38749cf53ebf39a4995cad5))

## [1.33.0](https://github.com/pixonaut-app/pixonaut-for-woocommerce/compare/v1.32.1...v1.33.0) (2026-11-27)


### Features

* **catalogue:** pictures drain without keeping the store's CPU busy, side by side as the store sets ([#408](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/408)) ([a542875](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/a542875bdd6580da84b59d86e12baf37decf33c0))

## [1.32.1](https://github.com/pixonaut-app/pixonaut-for-woocommerce/compare/v1.32.0...v1.32.1) (2026-11-26)


### Bug Fixes

* **catalogue:** a product lists an attribute's values in their new order once they are reordered ([#406](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/406)) ([55b27b6](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/55b27b669247d096ff988fa73b92643e44d4f3e2))

## [1.32.0](https://github.com/pixonaut-app/pixonaut-for-woocommerce/compare/v1.31.2...v1.32.0) (2026-11-26)


### Features

* **shop-tools:** Pixonaut reads and sets the blank option an attribute stands for ([#404](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/404)) ([7f80e0a](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/7f80e0a9bcf58354449bfa300c77fc983eed3c49))

## [1.31.2](https://github.com/pixonaut-app/pixonaut-for-woocommerce/compare/v1.31.1...v1.31.2) (2026-11-25)


### Bug Fixes

* **contracts:** pin Pixonaut SDK 0.48.1, API 14.4.0 and pixonaut-php 31 ([#402](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/402)) ([8505eda](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/8505eda73fb335bec0a91b06d25fa0d4ed83ca88))
* **pricing:** a cost with no shipping is flagged no_shipping and keeps its price ([#401](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/401)) ([8005c02](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/8005c02959c00424edbf1a4853887426f6913ad5))

## [1.31.1](https://github.com/pixonaut-app/pixonaut-for-woocommerce/compare/v1.31.0...v1.31.1) (2026-11-24)


### Bug Fixes

* **contracts:** pin Pixonaut SDK 0.48.0, API 14.3.0 and pixonaut-php 30 ([#399](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/399)) ([b488801](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/b4888012092df5a756d17ff315e6c328ef89064c))

## [1.31.0](https://github.com/pixonaut-app/pixonaut-for-woocommerce/compare/v1.30.4...v1.31.0) (2026-11-24)


### Features

* **cart:** a book's pages come back as a proof set, and its order names each page ([#389](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/389)) ([2f81bf5](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/2f81bf5e009a1c1272018f7dc821be603dc47519)), closes [#388](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/388)
* **fulfilment:** place one Pixonaut order per WooCommerce order, with an item per line ([#391](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/391)) ([1e001c2](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/1e001c279438720a767516e4fcf6a9cc7927e16e))
* **fulfilment:** tell the customer once per parcel, not once per line ([#381](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/381)) ([bad8946](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/bad8946526d0d2c8e7e5b4d7bb937b2c7474e80f)), closes [#379](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/379)
* **pricing:** a book's price follows the page count the shopper chooses ([#387](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/387)) ([cffe208](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/cffe208ebc1962c47bf17fbab9d80234aac64a02)), closes [#386](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/386)


### Bug Fixes

* **e2e:** scroll to an edited design's photo until it draws ([#395](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/395)) ([3e81de2](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/3e81de23991458920ec93e90c78bc6eca690b0c6))
* **release:** build a tagged release's zips again, drop the check dispatch ([#385](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/385)) ([56d7a8a](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/56d7a8ad5037e64ed5835ae14cce3f436a193ada)), closes [#380](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/380)
* **storefront:** a book keeps its page count and every page in both designers ([#396](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/396)) ([ae0648c](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/ae0648c12daa4359e68abf4b1639040f218ae5d7)), closes [#394](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/394)

## [1.30.4](https://github.com/pixonaut-app/pixonaut-for-woocommerce/compare/v1.30.3...v1.30.4) (2026-11-23)


### Bug Fixes

* **e2e:** serve the pinned SDK from a copy fetched once per worker ([#383](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/383)) ([4eee7a8](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/4eee7a8adaffbb6737355c88925112d11bed2065))
* Nightly green on WC 10.6 and WP 7.0, steady strip thumbnails, release PR checks ([#382](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/382)) ([1fa41c8](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/1fa41c8ca009a5b7c3e7f41cf89238fb3b963cd1))

## [1.30.3](https://github.com/pixonaut-app/pixonaut-for-woocommerce/compare/v1.30.2...v1.30.3) (2026-11-20)


### Bug Fixes

* **contracts:** pin Pixonaut API 13.1.0 and pixonaut-php 26 ([#377](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/377)) ([80a26f9](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/80a26f94fd4adcd2e11efd357daf73bde5841d6b))

## [1.30.2](https://github.com/pixonaut-app/pixonaut-for-woocommerce/compare/v1.30.1...v1.30.2) (2026-11-20)


### Bug Fixes

* **contracts:** pin Pixonaut API 13.0.0 and SDK 0.45.1 ([#375](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/375)) ([48772c0](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/48772c0e15e66690cbdd0538558292e04af4e7f1))

## [1.30.1](https://github.com/pixonaut-app/pixonaut-for-woocommerce/compare/v1.30.0...v1.30.1) (2026-11-19)


### Bug Fixes

* **catalogue:** a blank change redraws only its products' pictures, and catalogue jobs wait behind orders ([#372](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/372)) ([5e6fc0a](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/5e6fc0a90079f6aeb9d63d2bf566a7bc74b791f8))
* **contracts:** pin Pixonaut API 12.1.1 ([#373](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/373)) ([493695b](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/493695b7a46b10a5cda1bac116e7f7686677a178))

## [1.30.0](https://github.com/pixonaut-app/pixonaut-for-woocommerce/compare/v1.29.0...v1.30.0) (2026-11-19)


### Features

* **fulfilment:** an order's lines name the store order they were sold in ([#365](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/365)) ([e16941d](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/e16941dbe8178deeb08f4b34a23b09aa486d1809))


### Bug Fixes

* **contracts:** pin Pixonaut SDK 0.45.0 ([#369](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/369)) ([5e2d05c](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/5e2d05c3c4692ba20596fa866489a52b3e9d6b9f))

## [1.29.0](https://github.com/pixonaut-app/pixonaut-for-woocommerce/compare/v1.28.1...v1.29.0) (2026-11-19)


### Features

* **abilities:** Pixonaut can draw products' pictures again as a shop tool ([#359](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/359)) ([1e5df87](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/1e5df87c7fd9c47844d771ef936212bf6236e4ba))
* **pricing:** warn when a variation's margin falls below a set floor ([#361](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/361)) ([b5ee162](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/b5ee1620832ef0d54d1562873c89ef8020d7369c))
* **storefront:** size choices show each size's price with the current choices ([#364](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/364)) ([334c2b7](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/334c2b7758508b07784b958dbb58ae0c770b9e22))


### Bug Fixes

* **catalogue:** a check refused for too many requests waits Pixonaut's retry-after and checks again ([#363](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/363)) ([f66a372](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/f66a37276c43e9435dfdfdcfa203f665011ae861))
* **catalogue:** variations generated on another blank keep the template their other values pick ([#360](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/360)) ([908ce65](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/908ce65ccc29bea08d713b9653e74483b31af72c))
* **storefront:** a paused template's product page says it is unavailable on block themes ([#367](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/367)) ([e6a09ca](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/e6a09ca11a0edd62044b803ec7c2d6805e333633))
* **storefront:** switching to a blank that shows the same scenes keeps the view thumbnails ([#362](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/362)) ([69890ab](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/69890ab500cab64f106d789dbf45806a3450253f))
* **tests:** keep WooCommerce's visibility terms valid across test classes and accept WebP pictures ([#366](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/366)) ([f0732f0](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/f0732f0d74c68b45eaa85e5431bb151f2d1e03a7))

## [1.28.1](https://github.com/pixonaut-app/pixonaut-for-woocommerce/compare/v1.28.0...v1.28.1) (2026-11-18)


### Bug Fixes

* **catalogue:** variations generated on another blank sell at its area and follow the product's form ([#352](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/352)) ([0669766](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/06697664995a2ab89cc46cb9330878fc22e30592))

## [1.28.0](https://github.com/pixonaut-app/pixonaut-for-woocommerce/compare/v1.27.2...v1.28.0) (2026-11-18)


### Features

* **catalogue:** generate a product's variations from its blank options ([#344](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/344)) ([994d556](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/994d556ec8b0815553ad9a7d5cb101b7cd46edeb))

## [1.27.2](https://github.com/pixonaut-app/pixonaut-for-woocommerce/compare/v1.27.1...v1.27.2) (2026-11-18)


### Bug Fixes

* **storefront:** the page editing a cart line prices it as a normal visit does ([#349](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/349)) ([7941f96](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/7941f964f9b69bbe5f3a35bb1ab9f027200ceca5))

## [1.27.1](https://github.com/pixonaut-app/pixonaut-for-woocommerce/compare/v1.27.0...v1.27.1) (2026-11-18)


### Bug Fixes

* **storefront:** write a whole add-on amount without decimals where the shop does ([#347](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/347)) ([a1b7313](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/a1b7313dac0d723d8305e2632004cab031cef8dd))

## [1.27.0](https://github.com/pixonaut-app/pixonaut-for-woocommerce/compare/v1.26.0...v1.27.0) (2026-11-18)


### Features

* **pricing:** a price rule per attribute value and per variation ([#340](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/340)) ([5c4e1d1](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/5c4e1d1a2b00f70dc5513d6a501a6210656ebbd5))

## [1.26.0](https://github.com/pixonaut-app/pixonaut-for-woocommerce/compare/v1.25.0...v1.26.0) (2026-11-18)


### Features

* **storefront:** show what each add-on adds beside its swatch ([#343](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/343)) ([abe89c2](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/abe89c2608275bb83b567c447642a6611991eafb))

## [1.25.0](https://github.com/pixonaut-app/pixonaut-for-woocommerce/compare/v1.24.0...v1.25.0) (2026-11-18)


### Features

* **shipping:** set a shipping method's order by tool ([#339](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/339)) ([3f0a804](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/3f0a804b093d4edb7c4f82393e987d914bfd8f6c))

## [1.24.0](https://github.com/pixonaut-app/pixonaut-for-woocommerce/compare/v1.23.0...v1.24.0) (2026-11-18)


### Features

* **storefront:** link a global attribute to a blank option for swatches and variants ([#334](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/334)) ([cc48a6a](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/cc48a6a0fb2974e0438cfa59158c66bbbc4e59df))

## [1.23.0](https://github.com/pixonaut-app/pixonaut-for-woocommerce/compare/v1.22.7...v1.23.0) (2026-11-18)


### Features

* **abilities:** read and set the store's shipping zones' methods ([#330](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/330)) ([56e5ee8](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/56e5ee875898b84be1c9a8990045a7733ce0b392))
* **storefront:** an option placed in the designer's form can carry a line under its field ([#332](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/332)) ([3667f99](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/3667f9920ebc36f17300a6e26c5822fa267d8267))

## [1.22.7](https://github.com/pixonaut-app/pixonaut-for-woocommerce/compare/v1.22.6...v1.22.7) (2026-11-18)


### Bug Fixes

* **storefront:** a refused add to cart brings the field to change into view ([#329](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/329)) ([624aa32](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/624aa32ff9788f26362ad11302dd20bf02c1098b))

## [1.22.6](https://github.com/pixonaut-app/pixonaut-for-woocommerce/compare/v1.22.5...v1.22.6) (2026-11-18)


### Bug Fixes

* **cart:** draw a line's picture on the photo of the variant it sells ([#328](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/328)) ([37f59ec](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/37f59ecdd8e1551b026fe3cdc0226b6b53f1a776))

## [1.22.5](https://github.com/pixonaut-app/pixonaut-for-woocommerce/compare/v1.22.4...v1.22.5) (2026-11-18)


### Bug Fixes

* **storefront:** attribute dependencies are served as kept while a job works them out ([#314](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/314)) ([b22abf0](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/b22abf0fb3b24dd40a78c2fa1c04471f6fe03193))

## [1.22.4](https://github.com/pixonaut-app/pixonaut-for-woocommerce/compare/v1.22.3...v1.22.4) (2026-11-18)


### Bug Fixes

* **storefront:** archives serve kept filter data while a job rebuilds it ([#311](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/311)) ([12d0bc8](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/12d0bc8ce714272bfc5b06340bb5ee723873eada))

## [1.22.3](https://github.com/pixonaut-app/pixonaut-for-woocommerce/compare/v1.22.2...v1.22.3) (2026-11-18)


### Bug Fixes

* **storefront:** the reads' warm-up runs ahead of a picture backlog ([#309](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/309)) ([4a6a4b6](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/4a6a4b6a191a8afc6a9b74c37b5a883f1892073e))

## [1.22.2](https://github.com/pixonaut-app/pixonaut-for-woocommerce/compare/v1.22.1...v1.22.2) (2026-11-18)


### Bug Fixes

* **catalogue:** delete the picture a job left unfinished when it stopped ([#306](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/306)) ([b930046](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/b930046fd128aea0e08e0a663f8b8d53d6146649))

## [1.22.1](https://github.com/pixonaut-app/pixonaut-for-woocommerce/compare/v1.22.0...v1.22.1) (2026-11-18)


### Bug Fixes

* **contracts:** pin Pixonaut SDK 0.44.5 ([#305](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/305)) ([f60387f](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/f60387fb540a48c4403a2768f20bce9b7390daa4))


### Performance Improvements

* **storefront:** archive cards read their pictures together, and product pages' reads stay warm through a quiet hour ([#301](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/301)) ([77f5813](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/77f58138a514865ec00a7f144d2be5ebb93cfa55))

## [1.22.0](https://github.com/pixonaut-app/pixonaut-for-woocommerce/compare/v1.21.2...v1.22.0) (2026-11-18)


### Features

* **storefront:** tell a theme how many cards a category's archive lists ([#299](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/299)) ([42380ad](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/42380ada234e8457d2ae2fb8d75497eb5db148af))

## [1.21.2](https://github.com/pixonaut-app/pixonaut-for-woocommerce/compare/v1.21.1...v1.21.2) (2026-11-18)


### Performance Improvements

* **storefront:** the reads ahead send each answer once, compressed and cacheable ([#297](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/297)) ([ffd9c76](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/ffd9c761f0bc74bb42a7af6c08930815029995b5))

## [1.21.1](https://github.com/pixonaut-app/pixonaut-for-woocommerce/compare/v1.21.0...v1.21.1) (2026-11-17)


### Performance Improvements

* **storefront:** a product page keeps its designer, variation data and delivery rows between requests ([#291](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/291)) ([f49e6c9](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/f49e6c92b6697ac1ab4dfc9d8af7fa908b7358ad))

## [1.21.0](https://github.com/pixonaut-app/pixonaut-for-woocommerce/compare/v1.20.4...v1.21.0) (2026-11-17)


### Features

* **catalogue:** list archive index pictures at the size the shop's cards print, let a theme name it, and build the index ahead of picture jobs ([#286](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/286)) ([ea4aba5](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/ea4aba5e2c8b5bad211096b36f8f86d055df7114))


### Bug Fixes

* **contracts:** pin Pixonaut API 10.6.0 and pixonaut-php 23 ([#288](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/288)) ([5ceb6f8](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/5ceb6f89a6c7aabc406d4e2af40a93ceeb86db65))
* **storefront:** archive filters read kept variations and never an empty cached listing ([#287](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/287)) ([412dd59](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/412dd59d487699b4e36b2e249bb588a6705e8286))

## [1.20.4](https://github.com/pixonaut-app/pixonaut-for-woocommerce/compare/v1.20.3...v1.20.4) (2026-11-17)


### Bug Fixes

* **storefront:** the poster's cover rule is printed before the poster ([#282](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/282)) ([d1103a0](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/d1103a05c81cb5891449cfc61d38191f95439f26))

## [1.20.3](https://github.com/pixonaut-app/pixonaut-for-woocommerce/compare/v1.20.2...v1.20.3) (2026-11-17)


### Bug Fixes

* **storefront:** a stage poster in a box of its shape covers it ([#280](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/280)) ([7230ae3](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/7230ae3a7991471aca6c1bb6fbb7ec9f968edea2))

## [1.20.2](https://github.com/pixonaut-app/pixonaut-for-woocommerce/compare/v1.20.1...v1.20.2) (2026-11-17)


### Bug Fixes

* **storefront:** name each swatch by the values its design's cards differ by, with its card's title ([#278](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/278)) ([08f2337](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/08f2337acc9d680163c9d03111a6db2f77db36fc))

## [1.20.1](https://github.com/pixonaut-app/pixonaut-for-woocommerce/compare/v1.20.0...v1.20.1) (2026-11-17)


### Bug Fixes

* **contracts:** pin Pixonaut SDK 0.44.4 ([#275](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/275)) ([db72cb8](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/db72cb86c959d2b9aabd1dc174ea29b65e4d0c00))

## [1.20.0](https://github.com/pixonaut-app/pixonaut-for-woocommerce/compare/v1.19.0...v1.20.0) (2026-11-17)


### Features

* **storefront:** answer a card's own swatch first, marked current ([#274](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/274)) ([4d5520d](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/4d5520d8f2591894d37ea32989de5a3c91f92893))

## [1.19.0](https://github.com/pixonaut-app/pixonaut-for-woocommerce/compare/v1.18.0...v1.19.0) (2026-11-17)


### Features

* **storefront:** list a design once while several values of an attribute listed only while filtered are chosen ([#272](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/272)) ([bbebf97](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/bbebf97319b1b4c22a790e584a51f9842ea91322))

## [1.18.0](https://github.com/pixonaut-app/pixonaut-for-woocommerce/compare/v1.17.2...v1.18.0) (2026-11-17)


### Features

* **storefront:** publish each product archive's cards as a cached index a theme can filter in the browser ([#270](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/270)) ([45c9d01](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/45c9d01fd5a9920239c13b800ece325213b10f2d))

## [1.17.2](https://github.com/pixonaut-app/pixonaut-for-woocommerce/compare/v1.17.1...v1.17.2) (2026-11-17)


### Bug Fixes

* **contracts:** pin Pixonaut SDK 0.44.3 ([#268](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/268)) ([1ac22be](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/1ac22bea325fc68869c4bf9d7a485299a063940c))

## [1.17.1](https://github.com/pixonaut-app/pixonaut-for-woocommerce/compare/v1.17.0...v1.17.1) (2026-11-17)


### Bug Fixes

* **storefront:** back and forward on a filtered archive restore the results in place under short addresses ([#265](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/265)) ([693b3fa](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/693b3fa5c238941829739db6294efd60eee9eb1f))

## [1.17.0](https://github.com/pixonaut-app/pixonaut-for-woocommerce/compare/v1.16.3...v1.17.0) (2026-11-17)


### Features

* **storefront:** show a designer product's picture at its final size from the first paint ([#262](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/262)) ([cff2610](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/cff2610bb598d4b61a82c7c393353194d477db5f))

## [1.16.3](https://github.com/pixonaut-app/pixonaut-for-woocommerce/compare/v1.16.2...v1.16.3) (2026-11-17)


### Bug Fixes

* **storefront:** an unfiltered card shows the bare template, as the product's other lists do ([#260](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/260)) ([0055211](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/0055211ba0e1db266761d0fb2a74b5e23bce66ee))

## [1.16.2](https://github.com/pixonaut-app/pixonaut-for-woocommerce/compare/v1.16.1...v1.16.2) (2026-11-17)


### Bug Fixes

* **contracts:** pin Pixonaut API 10.5.0 and pixonaut-php 22 ([#256](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/256)) ([282374f](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/282374fc6fb0833fc21011d929324e837f18f858))

## [1.16.1](https://github.com/pixonaut-app/pixonaut-for-woocommerce/compare/v1.16.0...v1.16.1) (2026-11-17)


### Bug Fixes

* **contracts:** pin Pixonaut API 10.4.1, pixonaut-php 21 and SDK 0.44.2 ([#254](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/254)) ([6dc0ab7](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/6dc0ab7aa6f002b478807dc5b6127d65f263e40b))

## [1.16.0](https://github.com/pixonaut-app/pixonaut-for-woocommerce/compare/v1.15.1...v1.16.0) (2026-11-17)


### Features

* **abilities:** read and change the active theme's settings ([#252](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/252)) ([dabea10](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/dabea1060a95e6ba9bc1677bfbd0ff421b079202))

## [1.15.1](https://github.com/pixonaut-app/pixonaut-for-woocommerce/compare/v1.15.0...v1.15.1) (2026-11-17)


### Bug Fixes

* **catalogue:** send the picture report within the api's limits ([#249](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/249)) ([c0a0150](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/c0a0150e9e3accd53b63a68431b07faee17d515b))

## [1.15.0](https://github.com/pixonaut-app/pixonaut-for-woocommerce/compare/v1.14.0...v1.15.0) (2026-11-17)


### Features

* **catalogue:** draw a picture for every variation after seeing its storage cost ([#246](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/246)) ([9e2fa0c](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/9e2fa0ca5f97ffe5896abd444336e5dc1a732259))

## [1.14.0](https://github.com/pixonaut-app/pixonaut-for-woocommerce/compare/v1.13.4...v1.14.0) (2026-11-17)


### Features

* **storefront:** a designer product's form holds only the designer and the buy row; the variation's description and delivery time are rows of the attributes table ([#244](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/244)) ([7ef2c10](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/7ef2c104e7363e468dfd88e26b842508aedb4538))

## [1.13.4](https://github.com/pixonaut-app/pixonaut-for-woocommerce/compare/v1.13.3...v1.13.4) (2026-11-17)


### Bug Fixes

* **storefront:** archive filters combine OR within and AND between attributes, and a dependent attribute filters only what it applies to ([#243](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/243)) ([88d059f](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/88d059f0c132fd29b147480e5c7ea8077b0aa473))

## [1.13.3](https://github.com/pixonaut-app/pixonaut-for-woocommerce/compare/v1.13.2...v1.13.3) (2026-11-17)


### Bug Fixes

* **contracts:** pin Pixonaut SDK 0.44.1 ([#238](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/238)) ([bed0e7a](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/bed0e7a2e252cf45a022c49150e388c68a80ae2b))

## [1.13.2](https://github.com/pixonaut-app/pixonaut-for-woocommerce/compare/v1.13.1...v1.13.2) (2026-11-17)


### Bug Fixes

* **storefront:** switching to a variation on another blank changes the form at once and moves nothing later ([#236](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/236)) ([251dc71](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/251dc713cb954c392a56fdcaa774536228ead6ea))

## [1.13.1](https://github.com/pixonaut-app/pixonaut-for-woocommerce/compare/v1.13.0...v1.13.1) (2026-11-17)


### Bug Fixes

* **storefront:** a filtered card shows the chosen colour's picture, even over its own image ([#234](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/234)) ([061d89a](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/061d89a5febc7604c230065d0a4c69cd63cc90b5))

## [1.13.0](https://github.com/pixonaut-app/pixonaut-for-woocommerce/compare/v1.12.2...v1.13.0) (2026-11-17)


### Bug Fixes

* **storefront:** a card on a filtered archive shows the picture of the whole filtered combination ([#227](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/227)) ([2565746](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/2565746153c96408dca926e1b8417044e84d9cd7))
* **storefront:** switching to a variation on another blank moves nothing, shows no range price and no spinner under 800 ms ([#228](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/228)) ([d77a487](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/d77a48746960eeb598b9c77f740b7b8d53edc11b))
* **storefront:** the delivery time sits under Add to cart and a variation switch moves nothing ([#229](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/229)) ([60b1139](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/60b1139855db42c6a234093f5b5b39695a20765b))


### Miscellaneous Chores

* **i18n:** refresh the .pot's line references for the delivery time's strings ([#230](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/230)) ([c06e03e](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/c06e03edc312062dc26944a049ad081683bf688f))

## [1.12.2](https://github.com/pixonaut-app/pixonaut-for-woocommerce/compare/v1.12.1...v1.12.2) (2026-11-16)


### Bug Fixes

* **catalogue:** a re-check refused for too many requests keeps its attempts ([#221](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/221)) ([379a983](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/379a983c52fdfde39a21b854f88a5e3d181ed892)), closes [#220](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/220)

## [1.12.1](https://github.com/pixonaut-app/pixonaut-for-woocommerce/compare/v1.12.0...v1.12.1) (2026-11-16)


### Bug Fixes

* **catalogue:** a picture job has time to make its image sizes, and one cut off is drawn again ([#218](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/218)) ([78974b3](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/78974b3466644013bd269bd6d3bcddaa6dc94a17))

## [1.12.0](https://github.com/pixonaut-app/pixonaut-for-woocommerce/compare/v1.11.1...v1.12.0) (2026-11-16)


### Features

* **shop-tools:** Pixonaut reads and arranges a product's designer form with the store's credential ([#202](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/202)) ([f423ae6](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/f423ae6808448e513b0561852524b18fdd058d94))
* **storefront:** each split attribute lists a card per value always or only while filtered, and cards show the flat design until a framing is filtered ([#209](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/209)) ([928356f](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/928356fdd4c1f5fb96b9217e8db50eb4f2f44069))
* **storefront:** product, card and filter addresses name each attribute by a short name ([#214](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/214)) ([20e6f39](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/20e6f39af8fd2bf3e4aa5c83eef38980fa09ba07))


### Bug Fixes

* **catalogue:** "Pixonaut could not be reached" shows only when it could not be reached, and one failed call does not mark the variations not asked ([#200](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/200)) ([b6f3b45](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/b6f3b457928a702310f102be94c808b3c3dc3a52))
* **catalogue:** a product waiting for a re-check is queued once, whatever events arrive before it runs ([#207](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/207)) ([cbe903f](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/cbe903fc1bb28d15a694fa88c652f045b87633a2))
* **contracts:** pin Pixonaut API 10.3.0, SDK 0.43.1 and pixonaut-php 20.3, and translate the new strings ([#211](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/211)) ([0e4087a](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/0e4087afd05b4e22b1c8b205839dde6f07042853))
* **storefront:** a card on a filtered archive opens the variation the filters chose ([#205](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/205)) ([6cf5cb8](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/6cf5cb88a19c947cb455ca358ee23781688b4e31))
* **storefront:** archive filters list and count only products with one variation matching every filter ([#198](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/198)) ([6e7f010](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/6e7f010eca15a46d088b1a2de719a76fff73ff8c))
* **storefront:** emptied option fields leave no gap above the designer ([#201](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/201)) ([cb648a3](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/cb648a3af6a6c64faee4b4ce61371f0758ea0435))
* **storefront:** keep the picture, the price and Add to cart in place while a side mounts on another blank ([#206](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/206)) ([faa53fe](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/faa53fed9eec2197369548c3218d6c24e34eb05b))
* **storefront:** the Clear link stands over the cart row when options have steps of their own ([#204](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/204)) ([e85ee08](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/e85ee08169d8705baf03eae5371b1359f099fc2a))
* **tests:** start each test reading blank variants as a request of its own ([#208](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/208)) ([2e53b9f](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/2e53b9f37e51e01925f9c94e4c2fbb48ff65c66e))


### Performance Improvements

* **storefront:** a product page builds its designer from each variation once ([#215](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/215)) ([08e826a](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/08e826af762e43f5cfe6e9d17f13c355c0a239d6))
* **storefront:** filtered shop and category pages keep what they read of each product's variations between requests ([#213](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/213)) ([5b2463a](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/5b2463a9afa81a8166e79d5c6ded3c8b8e77a20d))
* **storefront:** product and archive pages read each product's variations once per request ([#203](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/203)) ([880d820](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/880d820c4db4edb39f7dd5a957acebacca5b1c47))
* **storefront:** product cards load their product's identity alone, and storefront reads never hold a page for Pixonaut ([#212](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/212)) ([23f5121](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/23f5121c28f2f1811793bc149e25db204d028bd4))

## [1.11.1](https://github.com/pixonaut-app/pixonaut-for-woocommerce/compare/v1.11.0...v1.11.1) (2026-11-16)


### Bug Fixes

* **contracts:** pin Pixonaut API 10.1.0 ([#187](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/187)) ([80d39d0](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/80d39d0c5288eb5e4ba1136c4135498fea002a30))

## [1.11.0](https://github.com/pixonaut-app/pixonaut-for-woocommerce/compare/v1.10.0...v1.11.0) (2026-11-16)


### Features

* **shop-tools:** Pixonaut reads and changes the plugin's settings with the store's credential ([#185](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/185)) ([d27e455](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/d27e45588faba0236a28e9987ff6dc120a380ee7))

## [1.10.0](https://github.com/pixonaut-app/pixonaut-for-woocommerce/compare/v1.9.3...v1.10.0) (2026-11-16)


### Features

* **pricing:** a product can say for itself whether its prices change automatically ([#172](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/172)) ([af91cc0](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/af91cc0cc3107ca5c30f6ec4dec24c370942e09b))
* **storefront:** a product page can say how long the printshop says the chosen variation takes ([#180](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/180)) ([8ba4a92](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/8ba4a9245347c6668fe59f319b4e97dae8afbeef))
* **storefront:** each card of a split product is a page of its own, with its head tags, sitemap entry and an address that follows the choice ([#179](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/179)) ([067d5ca](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/067d5cadaba395ce7b9b41bbb3645f2d63f527ed)), closes [#170](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/170)


### Bug Fixes

* **admin:** the product edit page judges only the sizes the product sells ([#171](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/171)) ([71ebf36](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/71ebf36e1f5c4200939e63df22ba7ca542f92274))
* **catalogue:** a variable product's picture is the one of a variation it sells, and a variation on another template shows that template's showcase set ([#173](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/173)) ([f7bd18d](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/f7bd18d92896304bf99fcb84ab2886c59d48d949))
* **contracts:** pin Pixonaut API 10.0.0 and SDK 0.43.0 ([#182](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/182)) ([5519549](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/5519549741bda6eb1ef97e132089960437af9ba7))
* **storefront:** a side mounted again for another blank stays on the view the customer was on ([#177](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/177)) ([39d8640](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/39d8640fc095351455b3382418cca1d147fe1222))
* **storefront:** a side mounted again passes the kept view's place to the mount ([#183](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/183)) ([eb48f6c](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/eb48f6cd070b3fd01ad498df351e9d6109d184fe))
* **storefront:** a variable product's page opens on a whole variation, the one its picture shows ([#175](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/175)) ([e0f6e28](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/e0f6e28c9714052bffe69fc2f10c50f0e56981ae)), closes [#168](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/168)
* **storefront:** the designer draws each option as it is picked, keeping what it shows for the rest ([#178](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/178)) ([5346326](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/5346326e0bca1eeae78b066187de50cb7ceeb7cf))
* **storefront:** the designer leaves out the group of an option that does not apply, and numbers the rest again ([#174](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/174)) ([67cf670](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/67cf670ce445463b71dd714d3e517ab357b6b098)), closes [#165](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/165)
* **storefront:** the views are drawn under the preview, and its frame takes the shape of the picture shown ([#176](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/176)) ([d17bd06](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/d17bd06da7d0e625f9c04eddf5d08f1e5c2735e8))

## [1.9.3](https://github.com/pixonaut-app/pixonaut-for-woocommerce/compare/v1.9.2...v1.9.3) (2026-11-15)


### Bug Fixes

* **abilities:** a card's image copy runs ahead of the plugin's other background jobs ([#163](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/163)) ([7ab082b](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/7ab082b49a58dc3135d0f25f40eeb1cca148ce27))

## [1.9.2](https://github.com/pixonaut-app/pixonaut-for-woocommerce/compare/v1.9.1...v1.9.2) (2026-11-15)


### Bug Fixes

* **abilities:** a card's image given by its URL is copied in a background job, so a call naming many answers at once ([#160](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/160)) ([24e7286](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/24e72866e486598808f2416994fc7c1de154e592))
* **contracts:** pin Pixonaut API 9.1.0 ([#161](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/161)) ([d420d5e](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/d420d5e394f36c4e11370f87fe9f8263dd9e2ed1))

## [1.9.1](https://github.com/pixonaut-app/pixonaut-for-woocommerce/compare/v1.9.0...v1.9.1) (2026-11-15)


### Bug Fixes

* **catalogue:** a size on a blank printed across an area per row is checked with its placement, so a canvas is judged by its face ([#158](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/158)) ([368ae23](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/368ae23e9487438881d4749c5ba5a771192b32a8))
* **contracts:** pin Pixonaut SDK 0.42.0 ([#157](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/157)) ([8078b49](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/8078b49dc847ba0e53e6f582fc887434a8cc75bb))

## [1.9.0](https://github.com/pixonaut-app/pixonaut-for-woocommerce/compare/v1.8.3...v1.9.0) (2026-11-15)


### Features

* **abilities:** read and change the pricing settings, and price a product by the rule ([#149](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/149)) ([4552a17](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/4552a176e2ef2ccf77539f8ecf4d34f672994cd6))
* **abilities:** read and set a combination card's title and image by its values ([#153](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/153)) ([c190ab3](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/c190ab3d70bc04d1daf357e0bb98baf28a453eb1)), closes [#152](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/152)
* **abilities:** read and set which of a product's values are listed as their own products, and each value's card ([#147](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/147)) ([02dcd6d](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/02dcd6d03797dc77ac7184de509b3eae6c6dcb9f))
* **storefront:** hide the attributes that do not apply to the shopper's choices, and list a card per real combination ([#150](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/150)) ([73b6345](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/73b6345649768565e419ac5770b1fdee675cd819)), closes [#146](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/146)


### Bug Fixes

* **catalogue:** a size on a placement printed across its area is judged against its row's area ([#148](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/148)) ([3d781d3](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/3d781d3a5259d8742db1dde679fc3026416c1782)), closes [#145](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/145)
* **contracts:** pin Pixonaut API 9.0.0 ([#155](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/155)) ([385147e](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/385147e241c9ffc3cd32fb8366cba51207b6b826))
* **release:** the wordpress.org zip leaves out each .mo file with a .l10n.php beside it ([#154](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/154)) ([862a060](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/862a0601dd420d992ae41f25c345c77429039b62))

## [1.8.3](https://github.com/pixonaut-app/pixonaut-for-woocommerce/compare/v1.8.2...v1.8.3) (2026-11-15)


### Bug Fixes

* **contracts:** pin Pixonaut API 8.4.0 and SDK 0.41.6 ([#143](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/143)) ([28d4141](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/28d4141dbfdf7d821f66ef1863a0bc6c04c69d5b))

## [1.8.2](https://github.com/pixonaut-app/pixonaut-for-woocommerce/compare/v1.8.1...v1.8.2) (2026-11-15)


### Bug Fixes

* **contracts:** pin Pixonaut API 8.2.0 and SDK 0.41.4 ([#140](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/140)) ([b9b9e27](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/b9b9e27413bb8ccc8977034f78479de78d776202))
* **contracts:** pin Pixonaut API 8.3.0 and SDK 0.41.5 ([#142](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/142)) ([8a9fdd4](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/8a9fdd4954ac2fb465a9965f2c08afa9a354421b))

## [1.8.1](https://github.com/pixonaut-app/pixonaut-for-woocommerce/compare/v1.8.0...v1.8.1) (2026-11-14)


### Bug Fixes

* **contracts:** pin Pixonaut API 8.1.0 and SDK 0.41.3 ([#138](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/138)) ([5f982d4](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/5f982d4d84598a434e47cf69bdcbd7f9903afedf))

## [1.8.0](https://github.com/pixonaut-app/pixonaut-for-woocommerce/compare/v1.7.2...v1.8.0) (2026-11-14)


### Features

* **contracts:** read a workspace that sells a canvas: pin Pixonaut API 8.0.0 and SDK 0.41.2 ([#136](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/136)) ([ba86951](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/ba86951e5f3b7a2e317560944df5727c063ee772))

## [1.7.2](https://github.com/pixonaut-app/pixonaut-for-woocommerce/compare/v1.7.1...v1.7.2) (2026-11-14)


### Bug Fixes

* **contracts:** pin Pixonaut API 7.3.0 and SDK 0.41.1 ([#134](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/134)) ([54217fe](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/54217fe08022a7d774dc7ee97c26d000707f976a))

## [1.7.1](https://github.com/pixonaut-app/pixonaut-for-woocommerce/compare/v1.7.0...v1.7.1) (2026-11-14)


### Bug Fixes

* **contracts:** pin Pixonaut API 7.2.0 and SDK 0.41.0 ([#132](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/132)) ([572ed67](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/572ed670915e74d9841e236c424f2cf8ceb31707))

## [1.7.0](https://github.com/pixonaut-app/pixonaut-for-woocommerce/compare/v1.6.5...v1.7.0) (2026-11-14)


### Features

* **pricing:** price products from the printshop's cost by a margin rule ([#126](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/126)) ([7a40ea5](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/7a40ea5cdbdf246a9870f79d39a1e402b07f7c13))

## [1.6.5](https://github.com/pixonaut-app/pixonaut-for-woocommerce/compare/v1.6.4...v1.6.5) (2026-11-14)


### Bug Fixes

* **contracts:** pin Pixonaut API 6.3.0 ([#129](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/129)) ([4e11682](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/4e11682d7a102cab29c4bd80fd6b1ebdd6b42855))

## [1.6.4](https://github.com/pixonaut-app/pixonaut-for-woocommerce/compare/v1.6.3...v1.6.4) (2026-11-14)


### Bug Fixes

* **contracts:** pin Pixonaut API 6.2.0 ([#127](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/127)) ([82188d1](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/82188d154f3cc2fcc5935b60025e035909cb8fcd))

## [1.6.3](https://github.com/pixonaut-app/pixonaut-for-woocommerce/compare/v1.6.2...v1.6.3) (2026-11-14)


### Bug Fixes

* **contracts:** pin Pixonaut API 6.1.0 ([#124](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/124)) ([9f653de](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/9f653def883ce06aefeb21dbece5383cf9c02846))

## [1.6.2](https://github.com/pixonaut-app/pixonaut-for-woocommerce/compare/v1.6.1...v1.6.2) (2026-11-14)


### Bug Fixes

* **contracts:** pin Pixonaut SDK 0.39.6 ([#121](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/121)) ([04c0820](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/04c0820036f000b4a3539590c47ca5adac3d35c5))

## [1.6.1](https://github.com/pixonaut-app/pixonaut-for-woocommerce/compare/v1.6.0...v1.6.1) (2026-11-14)


### Bug Fixes

* **contracts:** pin Pixonaut SDK 0.39.4 ([#119](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/119)) ([ab5c6aa](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/ab5c6aa6f3600eb967e976c0a9a73bd3bfe907d4))

## [1.6.0](https://github.com/pixonaut-app/pixonaut-for-woocommerce/compare/v1.5.1...v1.6.0) (2026-11-13)


### Features

* **contracts:** pin Pixonaut API 6.0.0 and SDK 0.39.3 ([#117](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/117)) ([805b904](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/805b90475fd7b98f93673c9f71103c55a82f5054))

## [1.5.1](https://github.com/pixonaut-app/pixonaut-for-woocommerce/compare/v1.5.0...v1.5.1) (2026-11-13)


### Bug Fixes

* **contracts:** pin Pixonaut SDK 0.39.2 ([#115](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/115)) ([a14b0ae](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/a14b0aec6d78226cef02e8ddcf985388772c2474))

## [1.5.0](https://github.com/pixonaut-app/pixonaut-for-woocommerce/compare/v1.4.0...v1.5.0) (2026-11-13)


### Features

* **contracts:** pin Pixonaut API 5.0.0 and SDK 0.39.1, and pull lost template renames ([#112](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/112)) ([91b0072](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/91b0072bcd8a985d6d5293be9f57b62e887a4ee8))
* **shop-tools:** set a variation's own setup and give it on variation reads ([#110](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/110)) ([bf73010](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/bf73010bbb0f2548e5838b9fcd2178c878c00895))


### Bug Fixes

* **admin:** name a low-resolution image by its label, never its layer key ([#107](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/107)) ([126f867](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/126f86740f77bc3f94f6e1dda5f241012042fc2b))
* **storefront:** switch variations in place when the form shows the same, and open on the chosen variation ([#108](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/108)) ([101761e](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/101761e2207745c633486b34a4f38273fccd6fd6))

## [1.4.0](https://github.com/pixonaut-app/pixonaut-for-woocommerce/compare/v1.3.0...v1.4.0) (2026-11-11)


### Features

* **admin:** put what a merchant changes first in the product panel ([#75](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/75)) ([056685c](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/056685cf3d0b328d7ed53fdf13bcd5181c67e764))
* **admin:** rework a variation's own setup like the product panel ([#81](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/81)) ([abaf4d6](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/abaf4d6c3dbe2b52ec7bf8cc9f7d727e2a2729bb))
* **admin:** say what is wrong, where, and how to fix it when a product cannot be sold ([#90](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/90)) ([b33b53e](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/b33b53eea787e4848349f3364b79555d6595d850))
* **admin:** show what the shopper sees in the product panel's views and product images ([#78](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/78)) ([56e93b8](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/56e93b847070bc0a9b430327473c5ae9bef38704))
* **admin:** warn when a print size takes an image below its recommended dpi ([#93](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/93)) ([5aff4b1](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/5aff4b10aa4865e992bcb796d8b0c472d024043c))
* **catalogue:** let an attribute and a product choose whether each value is listed as its own product ([#72](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/72)) ([1a8af5c](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/1a8af5c169420ca325e01a0105fac57d6ec3a798))
* **catalogue:** link a side's template to the studio, and move references when a template's id changes ([#77](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/77)) ([500eae7](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/500eae74c6fbcd65c995e625d491185c331526c3))
* **connection:** choose the store's print file form on the settings page ([#74](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/74)) ([e2ee2d8](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/e2ee2d839cc23ce51469c7f4d00aa76843813c46))
* keep products on a paused or unpublished template out of the shop ([#71](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/71)) ([c8ab770](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/c8ab7702e946154ef9bf90e793310d1e36a03488))
* link a product by picking the printshop's catalogue product ([#91](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/91)) ([e2dfad2](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/e2dfad293e139dcdbbc9dba721d3f83d164fa538))
* print a variation at its blank variant's area, and let it set its own size ([#73](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/73)) ([3e15525](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/3e15525e8fb9149b85bd584b29a39281d11cf3ea))
* set a print size per attribute value, and need the product's only while used ([#83](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/83)) ([0d7d8ce](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/0d7d8cebb38eb591a9f295cfc58236f34cdfc1a9))
* **shop-tools:** give product reads their validity and set a variation's print size ([#70](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/70)) ([3705a2a](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/3705a2aae42421602ff96dad5c7b9ee90b275d4a))
* **storefront:** draw each attribute value's colour or picture in its swatch ([#88](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/88)) ([254a1a5](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/254a1a5918f9d9c7b25ef69cccc63abe1216179e))
* **storefront:** give a split listing card its own title, image and from-price ([#97](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/97)) ([a80b2a5](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/a80b2a5e0b10a195d4185407e004224f2a9a2ab9))
* **storefront:** list a split product once per value in the shop, opening with that value chosen ([#85](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/85)) ([36dd7c0](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/36dd7c071d3317eb06e0b1e053fc736094a19465))


### Bug Fixes

* **catalogue:** mark the template rename exceptions as log text for Plugin Check ([#92](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/92)) ([2992f09](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/2992f090c58fa62381254b9fdb2f73dae3dd42e6))
* **ci:** give each e2e site its own database port and recover from a partial WordPress clone ([#98](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/98)) ([7a31ec4](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/7a31ec406a370df6e7a28c23734eabb943c8246c))
* **pictures:** start a drawing that waited for the lock once the drawing holding it is done ([#82](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/82)) ([457fe8b](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/457fe8bebe065ca3af4cd8170829da11eca415f6))
* **storefront:** carry a product's groups to variations on other templates ([#80](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/80)) ([2ad85df](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/2ad85df16f50e3ff5288335eed4b7cdf3b5f8631))
* **storefront:** lay out attribute rows in the designer's form the same on every theme ([#76](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/76)) ([c925a81](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/c925a817694c364e2db8307006ac02f799bd5010))
* **storefront:** show the product's images and keep the buy row in place when the designer cannot load ([#86](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/86)) ([6035e02](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/6035e02c3f8f41552d230f102b7d7d6449252f0d))
* **storefront:** switch a variation's template in the mounted designer ([#69](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/69)) ([0591800](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/05918003b12d3f9a9bf24ae91ce830329ee2ae70))


### Performance Improvements

* **ci:** run only the e2e specs a change reaches, and faster order specs ([#87](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/87)) ([ff4f5ca](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/ff4f5cad71f8281a6da530fc5c1545bbd7435391))
* **ci:** run the e2e suite on parallel tests sites beside the other gate steps ([#95](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/95)) ([fd2dc12](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/fd2dc123fe8b63cf1d7a777d9b6d7b3b6c798c94))

## [1.3.0](https://github.com/pixonaut-app/pixonaut-for-woocommerce/compare/v1.2.0...v1.3.0) (2026-11-10)


### Features

* list only the blank variants on sale, retired ones behind a toggle ([#45](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/45)) ([08a3988](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/08a39883e4de71e7b1e4dd531cdafeea2af3c7b6))
* set which blank variant each variation is printed as from a shop tool ([#40](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/40)) ([895b3e7](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/895b3e70a8c1b05158574a6853eb06b380815a27))
* **shop-tools:** reach a product's showcase pictures from the shop-tool route ([#43](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/43)) ([78bc4be](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/78bc4be441886ee4bff65b9f89e69f29d4cd2e3f))


### Bug Fixes

* **api:** read Pixonaut's answers through typed models that survive a removed field ([#42](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/42)) ([680122e](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/680122ef4071d315dae1def12ea25053fec46e0f))
* **env:** raise PHP's memory limit with the page builders installed ([#46](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/46)) ([b726528](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/b726528f8ae158f8929f417ca2790cf7ccfbfd4b))
* **sdk:** move to Pixonaut API 3.0.0, SDK 0.31.0 and pixonaut-php 3.0.0 ([#47](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/47)) ([cadab38](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/cadab38966546a78415ab8012a28fa12a0f2fbaf))
* **storefront:** drop WooCommerce's label from an attribute in its own step ([#39](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/39)) ([6aec240](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/6aec240a4eaa7a86e7a745803cb0b33fd6d86ebc))

## [1.2.0](https://github.com/pixonaut-app/pixonaut-for-woocommerce/compare/v1.1.3...v1.2.0) (2026-11-09)


### Features

* choose the view and photo each product image is drawn on ([#31](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/31)) ([6fef7d2](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/6fef7d26809575f032f048d7ffdb2be8a38cb90f))


### Bug Fixes

* **sdk:** move to Pixonaut SDK 0.30.0, which draws a canvas's fold lines ([#34](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/34)) ([6947047](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/69470479f14a2f3f70926e207d38edb2bef02585))

## [1.1.3](https://github.com/pixonaut-app/pixonaut-for-woocommerce/compare/v1.1.2...v1.1.3) (2026-11-09)


### Bug Fixes

* **catalogue:** read blanks Pixonaut answers without a photo source ([#32](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/32)) ([db74a23](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/db74a238841a8f46065fa9acb892aa82448ad738))
* **sdk:** move to Pixonaut SDK 0.28.0, which tells what an embroidery machine cannot stitch ([#27](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/27)) ([23f00d8](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/23f00d8c9d9e7f7991f86dec3a33d405d0db8a62))
* **sdk:** move to Pixonaut SDK 0.29.0, which no longer draws an estimate note under a scene ([#28](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/28)) ([b7f0709](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/b7f0709fc58f2d56689908ca6e9d01edb8aafe4d))
* **sdk:** move to Pixonaut SDK 0.29.1, which shows a drawn view again at once when switching back ([#29](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/29)) ([5b31ce6](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/5b31ce6bbf20972d297e34fb4756468b9e2a5ae3))

## [1.1.2](https://github.com/pixonaut-app/pixonaut-for-woocommerce/compare/v1.1.1...v1.1.2) (2026-11-07)


### Bug Fixes

* **sdk:** move to Pixonaut SDK 0.27.1, which draws stock scenes as signed off ([#23](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/23)) ([0106967](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/0106967fb9257b3f8ade41f852c7c4f08eb9ffee))

## [1.1.1](https://github.com/pixonaut-app/pixonaut-for-woocommerce/compare/v1.1.0...v1.1.1) (2026-11-06)


### Bug Fixes

* leave Tested up to out of the wordpress.org build's plugin header ([#24](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/24)) ([98b4dc3](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/98b4dc3cd6b2880c2a3daab1b4be544c27bcb5d7))

## [1.1.0](https://github.com/pixonaut-app/pixonaut-for-woocommerce/compare/v1.0.0...v1.1.0) (2026-11-06)


### Features

* **storefront:** move to Pixonaut SDK 0.26.0, which orders a blank's views and scenes as one list ([#15](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/15)) ([9d9229f](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/9d9229f30e2df07b8c655ba9f3891f79129fc66b))

## [1.0.0](https://github.com/pixonaut-app/pixonaut-for-woocommerce/compare/v1.0.0...v1.0.0) (2026-11-06)


### Features

* Pixonaut for WooCommerce ([ac2c525](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/ac2c525d9a5df0298034fe1b2c16cca5ce3c6ac9))
* **storefront:** add to the cart after approve again, on the customer's own trip only ([#7](https://github.com/pixonaut-app/pixonaut-for-woocommerce/issues/7)) ([ad3434b](https://github.com/pixonaut-app/pixonaut-for-woocommerce/commit/ad3434b157bf8ba5682f42beae6efa2287edb0e2))

## Changelog
