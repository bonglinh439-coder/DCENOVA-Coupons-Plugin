=== DCENOVA Coupons ===
Requires at least: 6.5
Tested up to: 7.1
Requires PHP: 8.0
Stable tag: 2.25.2
License: GPLv2 or later

Stores, coupons and deals for DCENOVA.

== What it adds ==
* Stores menu: store pages at /store/<name>/ with logo, intro, ships-to, a "Visit store" button and all active offers.
* Coupons menu: coupon codes, deals, free shipping, sign-up offers, free trials. Expired offers hide automatically (UTC).
* 8 categories at /category/<name>/ (Fashion & Apparel, Sportswear, Beauty & Fragrance, Jewelry & Accessories, Home & Decor, Bedding, Baby & Kids, Arts & Crafts).
* Pages created on activation: /stores/, /coupons/, /deals/, /categories/.
* "Show Code" button: opens the store in a new tab, reveals and copies the code.
* Affiliate links are hidden behind /go/ links and clicks are counted.
* Coupons > Import CSV for bulk uploads.

== Shortcodes ==
[dcenova_search]
[dcenova_featured_stores limit="8"]
[dcenova_categories]
[dcenova_stores]
[dcenova_coupons type="code" limit="10"]   type: code | deal | free_shipping | signup | free_trial | store_link
[dcenova_coupons store="WISKII Active"]
[dcenova_coupons category="sportswear" region="US"]

== Note ==
On activation the blog category base is moved to /blog-category/ so store categories can use /category/.

== Changelog ==

= 2.25.2 =
* Fix: "Ships to" named Canada for a store whose shipping page says "We are currently not shipping to Canada" (ENGWE). Lines such as "not currently able to ship to", "stopped shipping to" and "shipping to ... is suspended" are now read as "does not ship". A line about PO boxes does not rule out the country. Stores where only one source names Canada are looked up again once after the update.
* Measuring (GTM/GA4, Data Layer), assets/ and seo.php unchanged.

= 2.25.1 =
* Fix: the big figure on an offer card (and "Up to ... off") dropped the letter of Canadian and Australian dollars: "C$15 Off" showed as "$15". Now "C$15" / "A$15". Amounts in pounds and euros show too.
* Fix: "Ships to" left out the United States or Canada when the store's shipping page only excludes a part of the country (Hawaii, Alaska, Yukon ...), or says "we do not ship outside the United States". Stores read this way before are looked up again once after the update.
* Measuring (GTM/GA4, Data Layer), assets/ and seo.php unchanged.

= 2.25.0 =
* Faster first screen on phones, nothing looks different (includes/speed.php).
* The cookie bar's stylesheet is asked for at once instead of after its script. Text, buttons and consent choices are WPConsent's and unchanged.
* The theme font (Manrope) comes as a 24 KB file with the letters the site uses (fonts/manrope-latin.woff2) instead of 54 KB; the full file is only fetched for other letters.
* Store logos and product pictures are shown as light WebP copies, made in the background. Originals are kept; a copy that is not smaller is not used.
* Fix: a wide logo (Hume Health) in the homepage banner tiles was cut to its middle letters.
* Measuring (GTM/GA4, Data Layer), assets/ and seo.php unchanged.

= 2.24.3 =
* Store pages say under the store name: "DCENOVA is an independent coupon site, not the official <Store> store. We may earn a commission when you buy through our links." (includes/store-notice.php). It takes the place of the commission line under the offers there; the footer keeps its own.
* The line under an offer of our own says "Coupon code" / "Offer" instead of "Official partner code" / "Official partner offer" (one line of text in includes/tracking.php).
* "Share a code" form: "We check codes regularly, but some may expire or not apply to every item." instead of "We test every code before it goes live."
* "Sea-Gull Watch Official" is shown as "Sea-Gull Watch" (includes/shown-name.php). Only the finished page: database, Sheet name, address, links and measuring data keep the old name.
* Footer and confirmation email: "DCENOVA" only, without "(run by ...)". The Partners page loses "DCENOVA is run by DCE." (once).
* Measuring (GTM/GA4, Data Layer), assets/ and seo.php unchanged.

= 2.24.2 =
* Phones: the cookie bar (WPConsent) is lower, about a quarter of the screen instead of more than half, so it no longer covers "Go to <Store>" after Copy. Smaller text, the three buttons side by side. Styles only: its text, its buttons, what they do and how the choice is stored are unchanged; so are the script, links and tracking.

= 2.24.1 =
* Fix: on a phone (and any low window) the code box was squeezed flat after Copy, so the code could not be read any more (2.24.0). Styles only; script, links and tracking unchanged.

= 2.24.0 =
* Get Code window: after the code is copied, "Go to <Store>" moves right under it, larger, as the next step. The shopper still clicks it; the store never opens by itself. Styles only: script, button class, text, link and tracking unchanged.
* Store page titles no longer end in " - DCENOVA" and stay within 60 characters where the name allows it (73 were longer).
* Fix: the search description of a store with one offer says "1 coupon" or "1 deal", not "1 coupons & deals" (119 pages).
* Fix: the "Last updated" line of the legal pages is in English (was "Tháng 11 16, 2026"). Same date.
* Fix: an offer from MÃ CLAUDE TÌM that names an event ("New Year Sale", "Christmas") is no longer moved to expired when it was checked in the last 3 days or has a later HẾT HẠN of its own.
* Logos: an image store that can answer with AVIF, which the plugin does not take, is now asked for WebP/PNG/JPG (likely cause of the missing NIKOLATOY logo); failed logo links are tried again once.
* assets/, tracking.php and seo.php unchanged.

= 2.23.2 =
* Fix: a discount on a second item only ("BOGO 80% Off", "Buy One, Get Second 20% Off") no longer gives a store's best saving in the page title, tiles, description, FAQ and summary box (GuruNanda: 80% -> 15%, Jesus Canvas: 20% -> 10%). The offer itself still shows on the page.
* Fix: the "at a glance" box of a store page counts only offers that can be used; a code that failed its last cart test is left out (Setpower showed 12%). Order of the offers, buttons, codes, links, tracking, assets, seo.php and sitemap unchanged.

= 2.23.1 =
* Fix: on a store page the search description ("Top offer: ...") and the FAQ answer "What is the best ... offer right now?" now name the offer behind the figure in the page title. Before, the description took the newest offer (Stationery Pal, 24/12: title 30%, description 15%) and the FAQ called the first card the best while naming a bigger discount (Born Pretty: 10% and 35%). The FAQ also names our own code when another offer is bigger, and an "Up to X%" sale separately. An offer that failed its last cart test is not named; a code inside an offer's title is not printed there. Page title, order of the offers, buttons, tracking, assets, seo.php and sitemap unchanged.

= 2.23.0 =
* A store page's name follows what it has (owner, 15/12): "<Store> Coupons & Promo Codes" when the owner's code is in the Sheet or another code went through a real cart test in the last 7 days; otherwise "<Store> Coupons & Deals" (heading and page title). No flip-flop: back to Deals only when the codes are gone, expired or failed the cart test twice in a row. Each change is logged (option dcn_title_mode_log). Re-checked after every Sheet / MÃ CLAUDE TÌM read and once after the update. No change to tracking, seo.php or the sitemap.

= 2.22.0 =
* Fix: a store with no code no longer shows an offer called "<Store> Promo Code" (129 stores, e.g. ULANZI, 15/12). A Sheet row with no MÃ COUPON and no MÃ DISCOUNT now shows "Shop <Store> Deals"; the terms line no longer says "the store checks the code". After every Sheet read, every MÃ CLAUDE TÌM read and once after the update, any live offer without a code whose title still claims a code ("Promo Code", "Coupon Code", "Discount Code") is renamed; "No Code" titles stay. The page heading "<Store> Coupons & Promo Codes" is unchanged. No change to tracking or SEO.

= 2.21.2 =
* Fix: a new or changed text in another language (tab ĐOẠN NGÔN NGỮ KHÁC) now empties the LiteSpeed page cache, like a changed code does; before, visitors kept seeing the cached store page without it (Tenko, 15/12). Buying tips or a text taken off a store empty the cache too. No change to tracking or SEO.

= 2.21.1 =
* "Save & sync now" also reads the tabs MẸO MUA and ĐOẠN NGÔN NGỮ KHÁC, so a new text shows at once (before: only at the next hourly run or twice-a-day sync). The Google Sheet Sync page shows when ĐOẠN NGÔN NGỮ KHÁC was last read and any error. No change to the page, tracking or SEO.

= 2.21.0 =
* A store page can show a short text in another language right under the store name, from the new Sheet tab ĐOẠN NGÔN NGỮ KHÁC (TÊN DỰ ÁN, NGÔN NGỮ, TIÊU ĐỀ, NỘI DUNG, NGÀY KIỂM). First use: German for WHIPL, for German ads. The box is marked with its language (lang="de"); the rest of the page, SEO tags, sitemap and tracking are unchanged. Read with the Sheet sync; hidden after 120 days without a check.

= 2.20.1 =
* Fix: a code with a "%" in it (EZARC Tools: SOPHIAANDERSON15%) got one more "%" in its card text at every hourly sync ("Use the code%%%%%%%%%%%%% at checkout"). The text is read whole now, and a text already broken this way is repaired at the next sync. Tracking, SEO tags and sitemap unchanged.

= 2.20.0 =
* A store with both MÃ COUPON and MÃ DISCOUNT in the Sheet shows both codes, one card each with its own saving (OFFER COUPON / OFFER DISCOUNT) and its own cart-test badge. A row with only one code is unchanged. Adding or changing the second code waits for the owner's confirmation like any code change.

= 2.19.1 =
* Fix: the Sheet renamed OFFER to OFFER COUPON and added MÃ DISCOUNT + OFFER DISCOUNT (15/12). The web reads the new names again; a row whose code moved to MÃ DISCOUNT keeps its code and offer.

= 2.19.0 =
* The web waits for the owner before following a Sheet change: a deleted row, or a changed MÃ COUPON / LINK REF / OFFER / GIẢM GIÁ KHÁC keeps the store page as it was until confirmed. Confirm with a line in the tab XÁC NHẬN THAY ĐỔI (date, store, what you did; checked every hour), new words in the row's CHECK cell, or the Confirm buttons on Stores > Google Sheet Sync. New rows still go on the web at once. Waiting changes are listed in the report as SHEET CHANGE WAITING.

= 2.18.0 =
* New: Kit (kit.com) connection on Stores > Subscribers. Paste a Kit v4 API key (and optionally a Kit form ID): every confirmed sign-up is sent to Kit right away, anything not sent is retried every hour, and unsubscribing on the site also unsubscribes in Kit. The key is checked on save and never shown again. No tracking code added.

= 2.17.0 =
* New: each category page (/category/<name>/) is now a small shopping guide. Jump links at the top, then the offers our team applied in a real cart in the last 7 days (with the cart example), the other offers, "Buying tips for <category>" (shipping, returns, combining codes of each store, from the MẸO MUA tab), the guides that feature the category's stores, all stores and the FAQ (new question: which codes have been tested). A category without tests, tips or guides looks as before.
* Guides written from the Sheet (BÀI VIẾT tab, store column) now count as "Guides with <store>" on store pages too, not only guides with product boxes.
* The LiteSpeed page cache is also emptied when a cart example or a store's buying tips change.

= 2.16.5 =
* Fix: after a plugin update, or when a sync changes a code, link or cart test, the LiteSpeed page cache is now emptied in the same request (before the page headers go out). Before, the purge was asked at the very end of the request, when LiteSpeed had already sent its headers, so visitors could keep seeing the old page until the cache was purged by hand.

= 2.16.4 =
* A store's best saving ("Up to X% off" in the page title, store tiles and lists) now also counts an "Up to X%" sale, but only when that sale passed a cart test (✅) in the last 7 days. Untested, conditional (⚠) or no-better (➖) "up to" sales still never become the headline figure.

= 2.16.3 =
* Stores > Google Sheet Sync shows when the tab KIỂM ĐỊNH MÃ RIÊNG was last read: rows, codes matched, updated, and why a tested code was not matched (also sent to the CẢNH BÁO tab).
* The tab's link also falls back to the MÃ CLAUDE TÌM link (same spreadsheet).
* A new cart test or a changed CÁCH NHẬN now empties the LiteSpeed page cache, so visitors see the new badge and button at once.

= 2.16.2 =
* Fix: the tab KIỂM ĐỊNH MÃ RIÊNG (the owner's own codes) is now read on "Save & sync now" and every hour, like MÃ CLAUDE TÌM. In 2.16.0/2.16.1 it was only read with the twice-daily sync, so the owner's codes did not get their Cart-tested badge or Activate Offer button right after the update.

= 2.16.1 =
* The button follows how the shopper really gets the discount (column 🧪 CÁCH NHẬN in MÃ CLAUDE TÌM and KIỂM ĐỊNH MÃ RIÊNG): only a code typed at checkout opens the "Get Code" window. A code applied by itself through our link shows "Activate Offer" (tag "Auto-applied"), one claimed from a pop-up / Claim button shows "Get Discount", the store's own automatic discount shows "Get Deal" - with one line on how to get it, so nobody copies a code that cannot be typed. Same /go/ link and click tracking as deals.

= 2.16.0 =
* Cart-test log: the green badge now reads "Cart-tested" and shows only when the code went through in a real cart test in the last 7 days (columns 🧪 KẾT QUẢ KIỂM ĐỊNH and 🧪 NGÀY THỬ GIỎ in tab MÃ CLAUDE TÌM, and the new tab KIỂM ĐỊNH MÃ RIÊNG for the owner's own codes). Being a partner code or being seen on the store's site no longer gives the badge on its own.
* A code that did not go through in its last cart test says so under the offer ("Didn't apply in our cart test on <date> - re-checking"); it is not hidden, and it no longer gives the store's "Up to X% off".
* Optional column "🧪 VÍ DỤ GIỎ (tiếng Anh, web hiện)": one short English line from the last cart test, shown under the offer while the test is fresh.
* SEO: store page titles say "Coupons & Promo Codes" ("Lacemade Coupons & Promo Codes: Up to 50% off", month added when it fits in 60 characters). Clearer H1 on the Stores, Coupons and Deals pages.
* The "How We Verify Deals" page explains the cart tests. An unedited page with the old text (it promised reported codes are hidden) is updated once.

= 2.15.9 =
* Fix: an article first saved as a draft and later switched to ĐĂNG = auto in the BÀI VIẾT tab (after Claude reviewed it) is now published at the next sync, dated that day. Before, only its text was updated and it stayed a draft forever.

= 2.15.8 =
* Sheet column "Giảm Giá Khác": a saving the brand gives through the partner link (no code) is shown as a deal "15% Off Through Our Link", no code to type. With a code in the same row it is a second offer.
* A banner or sale deal with the same top figure as a deal from MÃ CLAUDE TÌM or the Sheet is not shown twice.
* Old imported free-shipping / sign-up offers that repeat a row in MÃ CLAUDE TÌM are taken offline.

= 2.15.7 =
* MÃ CLAUDE TÌM is read every hour (was twice a day): a row marked "hết" leaves the store page within the hour. Rows that did not change are not written again, so the page cache is not cleared every hour.
* LINK ẢNH LOGO (main tab) is read every hour too; only new or changed logo links are downloaded. The rest of the Sheet stays twice a day.
* Logos and store pictures are downloaded like a browser (browser User-Agent, Accept and Referer), for store CDNs that refuse robots (Vivaia). Links that failed before are tried again once, then again after 7 days.
* A code found by Claude with the same title as another live offer of the store (Lacemade "15% Off Your Order") now reads "(Public Code From Lacemade's Website)", so the two cards can be told apart.
* Every tab the site reads (main tab, BÀI VIẾT, MÃ CLAUDE TÌM) may keep note rows above the column names; real Sheet row numbers are kept in reports.
* New "Shopping tips at {Store}" box on the store page, from the Sheet tab MẸO MUA (shipping, returns, whether codes combine, other tips, with the date Claude checked them). No box for a store without tips; nothing links out.
* A deal the site found by itself in a banner that still names an event that is over (Trueseamoss "Early Black Friday Sale" on Dec 13) is taken offline instead of sitting in "recently expired" with "Seen on store site" today.
* Report link: &dcn_list=web and &dcn_list=all give the live offers (with a NGUỒN column) for the Sheet tabs MÃ WEB TÌM and TẤT CẢ ƯU ĐÃI. No affiliate links in it. Tracking unchanged.

= 2.15.4 =
* A store page no longer shows the same free-shipping or sign-up offer twice: when Claude (MÃ CLAUDE TÌM) or the Sheet already has one, the automatic one is taken offline. Tracking unchanged.

= 2.15.3 =
* Coupons and Deals pages showed the "Load more offers" button twice (one under the list, one under the commission note). Now only the working one under the list is shown. Nothing else changed; tracking unchanged.

= 2.15.2 =
Found by checking the live site the morning after 2.15.1:
* Announcement-bar lines about a first order, new customers or a newsletter become one sign-up offer ("35% Off for New Customers") instead of extra sales with half sentences ("for 35% off your first order").
* Tidier banner titles: no arrows ("Up to 50% Off →" -> "Up to 50% Off"), no leading "for/enjoy", first letter in capitals, "2 ITEMS 12% OFF,3 ITEMS" -> "2 Items 12% Off, 3 Items". Deals already on the site get the new title at their next daily check.
* Tracking unchanged.

= 2.15.1 =
* Sales written in a store's announcement bar (e.g. "Cyber Monday Sale Buy One, Get Second 20% OFF", "Black Friday: 30% off sitewide with code BF30") are found by the daily store check and put on the store page by themselves (up to 2 per store, with the code when one is written). Over 60%, sign-up and shipping lines are left to the other checks; an offer already on the page (e.g. from MÃ CLAUDE TÌM) is not added twice; a sale that disappears from the store's site goes offline after two checks.
* Every store is now checked every day (10 an hour, at most ~45 seconds a run) instead of about every two days.
* Tracking unchanged.

= 2.15.0 =
* A store that no longer has a row in the Google Sheet is removed from the web: the store and its offers go to the WordPress bin (WordPress deletes them for good after 30 days) instead of staying as drafts. Stores hidden as drafts by 2.14.6-2.14.9 are removed the same way at the next sync. The old address is remembered and keeps sending visitors to the store's current page or the store list, also after the bin is emptied. Adding the row back puts the store on the web again at its address.
* Tracking unchanged.

= 2.14.9 =
* LINK ẢNH LOGO: only a real https link is used; any other text in the cell (a note) is ignored instead of being reported as a failed image.

= 2.14.8 =
* New Sheet column LINK ẢNH LOGO: a direct link to an image on the brand's own website. A logo becomes the store logo (and is never replaced automatically); a big square product photo is shown in place of a logo. Up to 5 images per sync; a link is downloaded once. Links that are not usable are reported as "LOGO LINK FAILED". For stores whose website blocks automatic reading (they showed only a letter).
* Tracking unchanged.

= 2.14.7 =
TÊN DỰ ÁN in the Sheet:
* A small correction of a name (spaces, capitals, a dot, an invisible character) renames the same store page - same address, logo and history - instead of making a new page. The store's name on the web always follows the Sheet.
* Names that look wrong are reported as "NAME CHECK": extra spaces or invisible characters (cleaned on the web), or a name that does not match the store website (a typo such as "Lacemdae" for lacemade.com). A mistyped name keeps using the store's existing page, so ads keep working until it is fixed.
* Old /go/ links of a store that left the Sheet go to its current page or the store list, never to the old affiliate link.
* Duplicate names are compared without spaces, capitals and punctuation.
* The CẢNH BÁO report shows names as plain text (no "&#8217;").
* Tracking unchanged.

= 2.14.6 =
The Google Sheet decides which store pages exist:
* A store page that no Sheet row points to any more (a renamed or removed row) is hidden. Its old address sends visitors (301) to the store's current page when one has the same website, else to the store list, so an old link never lands on an outdated page. The CẢNH BÁO report lists these pages for 14 days as "STORE NOT IN SHEET". Add the row back to the Sheet and the page shows again. Safety: nothing is hidden when the Sheet comes back half empty. Stores made by an affiliate-network import are left alone.
* Two Sheet rows with the same TÊN DỰ ÁN but a different LINK REF (the same brand on two networks) no longer overwrite each other's link: the later row is skipped and the report says "DUPLICATE NAME" - rename it, e.g. "WISKII Shopmy".
* Tracking unchanged.

= 2.14.5 =
* The Google Sheet is the source of truth: when a code, a store link, a website, an expiry date or what is published really changes (from the Sheet, the MÃ CLAUDE TÌM tab, an article or by hand), the LiteSpeed page cache is emptied once, so visitors never see an old code on a saved page. A sync that changes nothing empties nothing. Links through /go/ always used the current link; now the codes shown on pages follow at once too.

= 2.14.4 =
Found by checking all 225 live store pages after installing 2.14.3:
* When you change a code in the Google Sheet (MÃ COUPON), the offer's text no longer keeps saying "Use code <old code>": it now shows the new code (4 stores had this: Jesus Canvas, Venalisa, Trueseamoss, Lacemade).
* Another offer of the same store that still carries your old code (Venalisa had one, shown first as TOP OFFER) moves to "recently expired offers" and is no longer featured.
* "Check again" on Dashboard > Updates now also reads the plugin update link again, so a new version shows at once (before, it could take up to 6 hours).

= 2.14.3 =
Found in the last check before installing (rehearsed: 2.14.0 site with real-like data, updated with "Update now", every page opened, hourly jobs run, no PHP warning):
* Free photos from Openverse were almost all refused: Openverse often serves a 960 px copy of large photos, and the check asked for 1000 px. Now 900 px is enough.
* Articles whose picture is already the brand's own picture (set by an older version) keep it - it is no longer swapped for a free photo.
* A picture you set by hand is replaced only by the brand's picture, or by a photo of a clear topic (TỪ KHOÁ ẢNH cell, event or store category) - never by a photo guessed from title words.
* The picture jobs stop after 60 seconds per run (the rest the next hour), so the hourly checks never run out of time on the server. At most 3 photo downloads per article.

= 2.14.2 =
Fixes found in the review of 2.14.1, and the owner's decisions of 01/12:
* "Did it work?" votes no longer hide a code by themselves (shoppers may apply a code wrongly). After 3 "No" votes (more No than Yes) the code stays on the site and the CẢNH BÁO report shows "CODE REPORTED"; Claude checks it on the store's site and decides. The report goes away when the code is checked again, expires, goes offline, or after 7 days.
* MÃ CLAUDE TÌM rows marked "hết" now move to "recently expired offers" at the bottom of the store page (like your own codes with a HẾT HẠN date); the store's other codes and deals stay. A row removed from the tab is still taken off the site (draft). An offer you put back to draft, or deleted, is not put back or created again.
* Article pictures: once a week, a stand-in picture (the drawn cover, or a picture you set by hand because none was found) is replaced by a real one - the brand's own picture, else a free topic photo - when one is found; otherwise it stays. Your file stays in the Media Library. Write "giữ" in the TỪ KHOÁ ẢNH cell to keep an article's picture as it is.
* When a code Claude found is also in your own Google Sheet, it counts as your code (DCENOVA Code, always Verified) and Claude's sync no longer changes it or takes it off.
* Safety like the main sheet: when the MÃ CLAUDE TÌM tab comes back with less than half of Claude's offers (a bad download, rows deleted by mistake), nothing is taken off and the CẢNH BÁO report says so.
* An offer you mark as checked by hand keeps its "Verified" date when Claude's sync updates it.
* Older articles without a picture are tried once a day (3 per run), also when the server cannot draw covers. Photo searches are kept 24 hours (Pixabay asks for this).

= 2.14.1 =
* Verified badge by source: offers you checked by hand (30 days); your own partner codes from the Google Sheet (always, with the new green "DCENOVA Code" label); offers seen on the store's own website by Claude or by the site (14 days); offers listed by an affiliate network (14 days). The line under each offer says where it comes from: "Official partner code", "Found on {Store}'s website {date}. Apply it at checkout to confirm.", "Seen on store site", "Listed by {network}".
* New Google Sheet tab "MÃ CLAUDE TÌM" (default tab id 1008, or its own link on Stores > Google Sheet Sync): codes, deals and free shipping Claude found on each store's own website. Rows marked "hết" or removed are taken off the site (kept as drafts). Your own partner code always wins over a row with the same code. Unusable lines appear in the CẢNH BÁO report.
* Store pages: best offers first (Featured, then your DCENOVA codes, then the biggest saving - percent off, money off, "up to" sales, free shipping - then newest). The top 10 show; the rest open with "Show N more offers" (all offers stay in the page for search engines). The All / Codes / Deals tabs and the country sort keep working with it.
* Articles always get a picture, in this order: 1) the brand's own picture (store banner or product photo); 2) a free photo of the topic - the TỪ KHOÁ ẢNH cell of the BÀI VIẾT tab, else the event (a Christmas article gets a Christmas photo, holiday illustrations allowed), else the store's category - from Pixabay (free key pasted on Stores > Settings) then Openverse (public-domain photos, no key); the photographer is credited under the article and no photo is used twice; 3) last resort, a DCENOVA cover drawn by the site (brand colour, store logo(s) with "vs" for comparisons, title, month; PHP GD + the free Poppins font, SIL OFL). Older articles without a picture get one by themselves (5 per hour); drawn covers are swapped for a real photo when one is found later (tried once a week).
* No more duplicate articles ("...-2"): only one Google Sheet sync can run at a time (button and automatic run), an article without its key is found by its address and reused, and the Save buttons lock after the first click.
* Logos: when a store's website blocks robots (most big brands), the store's own site icon is tried in a large size (kept only from 96 px up); the rest keep their letter and stay in the NO LOGO report.
* "Get Code" window: a line under the store button - "Shopping through our link supports DCENOVA at no extra cost to you."

= 2.14.0 =
Base: 2.13.8 (sha256 83fdfd1ae0a7592f87dd6d789ecd498f9fb32fafcebb8dafa4c15098971433e2). Replaces both earlier "2.13.9" test builds, which were never installed.
* "Get Code" now only shows the code (in the card and in a window). It no longer copies by itself and no longer opens the store by itself. The shopper clicks Copy, then "Go to <store>" (new tab by default).
* Copy: the message follows what really happened - "Code copied! Paste it at checkout." only after a successful copy; when the browser refuses, an older copy method is tried, then the code is selected with "Could not copy automatically. Please select and copy the code manually."
* The public "Copied X times" label is gone: that number counts /go/ visits, not copies. The count itself is kept (admin lists, Trending stores).
* "Verified": the green badge shows only for an offer whose "Last verified" date was typed on the offer screen (checked by hand). Automatic deals show "Seen on store site <date>", other dates "Updated <date>". Old dates are kept. Wording "Verified daily", "Codes are checked every day", "checked by our team" changed to "Updated every day" style wording (titles and descriptions only - no URL changes).
* /go/ links: one function decides where they lead (the page buttons use the same answer); the final link is checked again after SubID and filters; a link that would loop back to /go/ goes to the store page; prefetch / prerender requests are not redirected or counted; HEAD requests are not counted; page caches (LiteSpeed) are told not to keep /go/; WordPress speculative loading skips /go/. /go/c/ID/, /go/s/ID/, the ?dcn_go_type= fallback, 302, SubID and the click history are unchanged.
* Product links: a store link with only UTM tags is no longer treated as a referral link. Product buttons that can only lead to the store say "Shop at <store>". A "ref[]=" style link no longer stops the page with a PHP error.
* Data Layer (schema dcn_v1): with Tracking Mode "data_layer", the page pushes dcn_coupon_reveal, dcn_coupon_copy_success, dcn_coupon_copy_failed, dcn_get_deal, dcn_affiliate_click, dcn_merchant_click and dcn_store_search with one fixed "dcn" object (no code, no full affiliate URL, no search text). Default "legacy" pushes nothing, so GTM version 5 keeps working as it is. The mode is printed in the page (window.dcnTrackingMode).
* New: Stores > Settings (Coupon Reveal Behavior, Open Store in New Tab, Tracking Mode). Administrators only; saving empties the LiteSpeed cache and logs mode changes with the time.
* SubID: "same site" referrer check compares the host exactly.
* Updates: an optional "sha256" in the update file is checked before an update is installed.

= 2.13.8 =
* New deals found on a store's own website are published automatically; long titles are rewritten.

= 2.13.7 =
* Logos (and banner/product pictures) of new stores are now fetched in the background every hour - no admin page needs to stay open. Stores whose logo cannot be found are listed in the Google Sheet report ("NO LOGO").
* Old addresses from the earlier site that Google still shows (/authors, /terms-of-service, /Categories/..., /blog/... and similar) now send visitors and Google to the matching new page (permanent 301 redirect). Only addresses that would show "page not found" are touched.
* Optional one-click updates: with an update link saved in Stores > Google Sheet Sync, new versions appear in Plugins with the normal "Update now" button.

= 2.13.6 =
* Homepage "Today's Top Coupon Codes" and "Top Deals & Offers" are really the strongest offers now (same rule as Deal of the Day), one per store first.
* Logos: white or pale see-through logos (a white word next to a coloured one) get a dark box by themselves; all logos are checked again once. When a store's website shows several logos, the one that names the store is used (not a partner badge).
* Deals page: store-wide "Up to N%" sales count in the header figure, shown as "biggest sale".

= 2.13.5 =
* Adult stores (category "Sexual Wellness") stay on the site - store page, their category, Stores A-Z and search - but are left out of the homepage, event pages and the general Coupons / Deals lists, and no product pictures are fetched for them.
* One button wording everywhere: "Get Code".
* Search and email boxes show a shorter hint when the box is narrow, instead of a cut-off one.
* Offer cards line up (same width for the button column); "Sign Up & Save" stays on one line; the "Upcoming sales" row fades at the edge to show it scrolls.
* Store page: no second "Ships to" line when the visitor's country is already listed.
* Final check: stronger colour on the Deal of the Day pill and the "+N" store count; bigger Did-it-work and A-Z buttons on phones.

= 2.13.4 =
* A category corrected in the Google Sheet now replaces the old one on the store (before, the store kept both).
* Invisible characters copied into names (zero-width spaces) are removed during the sheet sync.
* Icons and colours for the Google Sheet's category names (Automotive & Mobility, Business & Marketing, Tools & Industrial, Finance & Investing, AI & Software and the rest).
* Buttons use the site font everywhere ("Get Code" could show in a serif font on some computers).

= 2.13.3 =
* Articles from a Google Sheet tab (BÀI VIẾT): new rows become articles (published by themselves when marked auto and they include "How we picked", otherwise drafts); changed rows update the same article; the brand's banner becomes the picture.
* Drafts are listed in the Google Sheet report with a one-click publish link (works when the owner is logged in).

= 2.13.2 =
* Sitemap entries carry the exact last-changed date (what Google uses now that sitemap pings are gone). New and changed pages are sent to IndexNow (Bing and others) right away, on the live site only.
* The Google Sheet report also lists articles waiting for a Publish click, with a link to each.

= 2.13.1 =
* Sample data guard: the "Example Store" rows of the sample CSV are never imported, and a leftover sample store goes to the Trash by itself (its offers too).

= 2.13.0 =
* Homepage: real Deal of the Day in the hero, live figures, new section order, empty sections hide, the homepage updates itself when unedited.
* Events in 3 tiers (big events take over the hero, medium ones add a slim strip), two clean looks (dark for big events, light for the others) with soft seasonal effects; countdown inside a date card with key dates and Add to calendar.
* Event pages out of season: get ready banner, Remind me sign-up, days to go, last year's real figures and ended deals, upcoming sales.
* Country button: lists put offers and stores for the visitor's country first (nothing hidden). Weekly check of shipping countries on each store's own website (two sources must agree), daily website check, Stores > Store checks.
* Automatic deals (sale, free shipping, free gift, sign-up) found on the store's own website, saved as Pending for review, taken offline when gone. Private review feed. Google Sheet report via IMPORTDATA.
* Honest wording: no "worldwide"/"Exclusive"/"No expiry date", "Copied" instead of "Used", "Up to" badges for sales, prices re-checked daily, product photos only when they match, How We Verify Deals page.
* Codes reported as not working by 3 shoppers go back to review. Real visitor IP behind Cloudflare.
* New category pages, search across stores, categories and guides, store page fixes, related links between stores, guides and events.
* SEO: descriptions for every page, clearer titles, Organization/WebSite/Article/Breadcrumb data, thin pages kept out of Google and the sitemap.
* Logo background: better white-logo detection and a manual choice per store.
= 1.1.0 =
* Store pages rebuilt after studying the top coupon sites: "Store Coupons & Promo Codes" heading, breadcrumbs, quick facts (total offers, codes, deals, best discount, free shipping), All / Codes / Deals filter, big value labels (25% OFF, FREE SHIPPING...), Verified badge (checked in the last 30 days), Terms & conditions per offer, recently expired offers, how-to steps, automatic FAQ built from the offers + your own FAQ lines, similar stores, trust line, breadcrumb and FAQ structured data.
* New CSV column: terms. New fields: offer Terms, store Extra FAQ.
* Two-column store page (store card, facts, numbers and similar stores on the left; offers on the right). Offers are visible without scrolling on desktop and phones; expired offers fold away.
* Wide 1200px layout for store, category, search and listing pages ("DCENOVA Wide" page templates).
* Stores > Site Setup: one click creates the homepage and sets it as the front page, sets the top menu and replaces the theme's sample footer with the DCENOVA footer ([dcenova_footer]).
* Homepage: trust strip, 12 popular stores (6 on phones), store counts on categories, "How it works" cards. Affiliate disclosure shown once per page plus the footer.

= 1.0.3 =
* Much faster store lists and homepage (offer counts in one query).
* Featured offers always come first, even older ones.
* Offers of draft/deleted stores are hidden; /go/ links never end on a blank page.
* Import: admins only; dates DD/MM/YYYY and Excel dates accepted, unreadable dates reported; Excel "CSV" (non-UTF-8) text fixed; Update mode only changes columns present in the file; no duplicates for names with "&".
* Region filter matches whole regions ("US" no longer matches "Australia"); Worldwide offers included.
* Logos: tries several images, shorter timeouts, a few stores per run.
* Store search results page with logos; SEO titles and meta descriptions for store and category pages (skipped if an SEO plugin is active).
* Coupon codes keep their original upper/lower case. Long codes fit on small phones.
* Expiry uses the site time zone.

= 1.0.2 =
* Wide logos are no longer cropped (cards, store tiles, admin list).

= 1.0.1 =
* Store logos are fetched automatically from the store's official website (CSV import, Stores bulk action, store edit screen). New CSV column store_logo_url.
* Fixed the column list on the Import CSV screen.
