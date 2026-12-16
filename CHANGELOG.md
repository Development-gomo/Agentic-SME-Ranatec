# Changelog — Ranatec Agentic Web package

The folder names in the headings (`agentic-web-2026-11`, `agentic-web-2026-12`) are where each release was built. Since 2026-12-16 the current package sits at the repository root, and earlier versions are git tags: `v2026-10` (1.2.4), `v2026-11` (1.4.0) and `v2026-12` (1.5.5 before the move).

## 1.5.5 — 2026-12-11 (`agentic-web-2026-12`)

LiteSpeed now caches the agent API. Same crawl and data as 1.5.4.

- **Problem:** every `/agent/v1/*.json` request boots WordPress (WooCommerce, WPML, Avada) because LiteSpeed's page cache didn't keep them. Measured from outside on 11 Dec 2026: `index.json` 1.9–13.6 s, `company.json` 12 s, `products.json` 6–7 s on repeat requests. Cached HTML pages: ~1.1–1.6 s. The MCP server's health check and tool calls time out on these delays (see the 1.5.4 MCP patch).
- **Fix:**
  - Successful GET/HEAD responses are marked cacheable for LiteSpeed Cache through its documented hooks (`litespeed_control_force_cacheable`, `litespeed_control_set_ttl`, `litespeed_tag_add`). This covers the API, `company.json`, `/agent/`, `openapi.json`, llms.txt and the other agent files when PHP serves them. They're cached for up to 24 h under the tag `ranatec_api`.
  - **Every sync** (daily, "Sync now", after an upgrade), saving the Tools settings and "Flush rewrite rules" purge that tag, so agents get new data from the next request on.
  - **Never cached:** lead submissions (`quote.json`, `contact.json`; POST), OPTIONS requests, errors (404/405/503) and 304 replies. No GET response depends on the visitor, cookies or headers, so one cached copy is right for everyone.
  - Without the LiteSpeed Cache plugin, nothing changes.
  - Filters: `ranatec_api_edge_cache` (`false` switches it off) and `ranatec_api_edge_cache_ttl` (seconds).
- 12 new tests (247 in total).

### Rollout from 1.5.4
1. **WordPress:** Plugins → Add New → Upload Plugin → `release/ranatec-api-1.5.5.zip` → **Replace current with uploaded**.
2. **ARD manifest:** replace `public_html/.well-known/ard.json` with `web-root/.well-known/ard.json` (version 1.5.5).
3. **MCP server:** set version `1.5.5` in `package.json` / `package-lock.json` of `Development-gomo/agentic-mcp-sme-ranatec`; Render deploys it.
4. **Cache:** LiteSpeed Cache → Toolbox → **Purge All**.
5. **Check:**
   - The versions in `index.json`, `ard.json` and `/mcp/health` all read 1.5.5.
   - Fetch `https://ranatec.com/agent/v1/products.json` twice: the second request should take about a second.
   - Then Tools → Ranatec Agent API → **Sync now**, and fetch it again: the first request after the sync is slow again (cache purged), and the next one is fast.

## 1.5.4 — 2026-12-09 (`agentic-web-2026-12`)

Fixes from Codex's review of 1.5.3. Every point was checked first and all of them held up. Same crawl and data. 1.5.1–1.5.3 were not deployed; ranatec.com still runs 1.4.0.

- **High — fast agent files could overwrite, then delete, a file the site owns.**
  - **What happened:** `publish()` wrote over any existing `public_html/llms.txt` (or ai.txt, llms-full.txt, the catalogs), then deleted it when its URL check failed. Reproduced: a site-owned `llms.txt` was gone after an HTTP 503 check. Deactivation had the same flaw: it treated any file named in the last status as the plugin's own.
  - **Fix:** the plugin now records each file it writes, with a checksum of the bytes. It only replaces or deletes files it wrote and that nobody has changed since. A file that was already there, or one the owner edited, is left untouched and shown on Tools → Ranatec Agent API as "left untouched". Sites coming from 1.4.0–1.5.3 adopt only the files their last run verified as the plugin's own.
  - **Tests:** 15 cases, including Codex's (an existing `llms.txt` plus a 503), an owner editing a plugin file, deactivation and the upgrade path. They fail on 1.5.3.
- **Medium — a failed after-upgrade sync was not retried.**
  - **What happened:** the plugin saved the new version, then synced, or scheduled a sync, once. If that run was skipped (lock), failed, or its WP-Cron event never ran, nothing retried until the daily sync, up to 24 hours later. Meanwhile the API served the release data, which can still hold withdrawn items.
  - **Fix:** the sync now records the version it completed without errors, and the upgrade check retries every 15 minutes until that happens. The rewrite flush still runs once per version.
  - **Tests:** a lost WP-Cron event, a failed sync, and a successful one.
- **Medium — withdrawing a featured article broke the rebuild.** `build_static.py` read the customer-result articles, the milestones' source articles and the RI 268 launch quote by fixed id, and crashed with a `KeyError` when one was withdrawn, or when there was no news at all. Reproduced for a customer result, the management announcement and empty news. Withdrawn articles are now skipped. Milestones whose source was withdrawn are left out entirely, so no claim is stated without its source. A new test runs the full workflow (`pull_live_data.py`, then `build_static.py`) against a stand-in site with withdrawn articles and with no news; the output names no withdrawn article.
- **WebMCP tools now behave like the MCP server.**
  - **Search:** the browser tool sent the whole query to the API as one substring, so its own example "26.5 GHz switch" found no products. It now scores each word like the MCP server's `search`, with catalogue listings first, and finds RF2037, RF2038 and the other switches.
  - **Product lookup:** "RI 4170" was turned into the slug `ri-4170`, which is the duplicate listing's own id, with no specifications. Lookup now follows the MCP server: exact id, then the model number's catalogue listing, then any listing. "RI 4170" returns the catalogue product with its specifications, and a duplicate listing comes with a note naming its catalogue item.
  - **Tests:** 2 new browser checks.
- **Rollout gap:** the short deploy notes of 1.5.1–1.5.3 left out the hand-uploaded ARD manifest and the Render MCP version. The full rollout is below.
- 24 new tests (235 in total).

### MCP server patch (2026-12-11, version stays 1.5.4)
Found while checking the live rollout. `/mcp/health` reported 503 `"upstream":"unreachable"` for about a minute, though ranatec.com was up. Uncached `/agent/v1/*.json` requests take 1–14 s on the Oderland server (measured: `index.json` 1.9–13.6 s, `company.json` 12 s). The health check gave up after 5 s, and tool calls after 10 s.
- The health check now waits as long as the tools do.
- The default `API_TIMEOUT_MS` is now 20 000 (was 10 000).
- If ranatec.com times out or can't be reached, a tool answers from its last good copy of the data instead of failing.
- Only `ranatec-mcp/src/index.ts` and `.env.example` changed. The WordPress plugin and `ard.json` are unchanged, so nothing needs re-uploading to WordPress.
- **Render:** deploys automatically from `main`. If `API_TIMEOUT_MS` is set under Environment, raise it to `20000` or delete it.

### Rollout from 1.4.0 (do all of it together)
1. **WordPress:** Plugins → Add New → Upload Plugin → `release/ranatec-api-1.5.4.zip` → **Replace current with uploaded** (not the file editor). The plugin flushes its URL rules, syncs, retrying until a sync completes, and writes its fast agent files by itself.
2. **ARD manifest:** replace `public_html/.well-known/ard.json` with `web-root/.well-known/ard.json`. The web server serves the uploaded copy instead of the plugin's, so it must match.
3. **MCP server (Render):** the code is unchanged since 1.4.0; update `package.json` and `package-lock.json` (version `1.5.4`) in `Development-gomo/agentic-mcp-sme-ranatec`. Render deploys automatically. Set `NODE_ENV=production` if it isn't set.
4. **Cache:** LiteSpeed Cache → Toolbox → **Purge All**.
5. **Check that every version agrees:**
   ```bash
   curl -s https://ranatec.com/agent/v1/index.json | grep -m1 '"version"'          # 1.5.4
   curl -s https://ranatec.com/.well-known/ard.json | grep -o '"version": *"[^"]*"' # 1.5.4 (3×)
   curl -s https://agentic-mcp-sme-ranatec.onrender.com/mcp/health                   # "version":"1.5.4"
   ```
6. **Tools → Ranatec Agent API:**
   - **Sync** report: no errors.
   - **Fast agent files:** each file is *static file ✓*, *served by the plugin* (its URL check failed; correct but slower) or *left untouched* (a file the plugin didn't write is in the way).
   - No warning about outdated hand-uploaded files.
7. **Google Rich Results Test:** a root, an `/en-gb/` and an `/en-ca/` product page. There's no Product any more, so no "Either offers, review or aggregateRating" error.

## 1.5.3 — 2026-12-09 (`agentic-web-2026-12`)

Fixes from a second bug and anomaly review. Same crawl and data. 1.5.1 and 1.5.2 were not deployed; ranatec.com still runs 1.4.0.

- **Bug: `ai.txt` `Quote-Requests:` had text after the URL.** 1.5.0 wrote `Quote-Requests: https://ranatec.com/cart/ (quote list: products added with "Add to RFQ" on product pages)`, so a parser reading the value as a URL got a broken one. Every other URL key in ai.txt holds a bare URL. The value is a bare URL again, and the explanation moved to an ai.txt comment line. A new test checks every URL value in ai.txt.
- **README:** corrected three stale facts:
  - the MCP server's address is `https://agentic-mcp-sme-ranatec.onrender.com/mcp` (Render), not `https://ranatec.com/mcp`, which was a leftover from the self-hosted option in `docs/DEPLOYMENT.md`;
  - the OpenAPI spec has 14 operations and 39 schemas, not 13 and 36;
  - the WebMCP script is now listed as a deliverable.

  No agent-facing file had the wrong MCP address.
- **`docs/DEPLOYMENT-ODERLAND.md`:** the version-check examples now show the current version (1.5.3), not 1.3.4.
- **Checked, no change needed:**
  - **Data against the API's contract:** all 7 data files and the index, single-product, single-category, single-news and product-list responses validate against the schemas in `openapi.json`, with 0 errors.
  - **Every generated file against 1.4.0:** ignoring order, every changed line traces back to a change recorded in this changelog.
  - **The three release ZIPs** contain no build output, crawl files, caches or secrets. Every component reports the release version, and the MANIFEST is correct.
- **Noted, not changed:**
  - **Product order:** 1.4.0's data came from the live sync, which lists products newest first; 1.5.x comes from the crawl, which lists them by model number. After deployment, the plugin's sync re-sorts the API's lists newest first, while llms.txt and `/agent/` keep model-number order. Cosmetic: no product or fact differs.
  - **The quote list is disallowed in robots.txt** for the AI search agents listed there (`/cart/`, `/en-gb/basket/`, `/en-ca/shopping-cart/`), because it's transactional. llms.txt names it as the page where people request a quote. That's consistent: agents point people to it, and agent quote requests go through the MCP server.
  - **`/agent/`'s 49 `Product` nodes** without offers are still unchanged (see 1.5.2).
- 1 new test (211 in total).

Deploy: as 1.5.1, using `release/ranatec-api-1.5.3.zip`.

## 1.5.2 — 2026-12-09 (`agentic-web-2026-12`)

Fixes from a bug and anomaly review of 1.5.1. Same crawl and data. 1.5.1 was not deployed; ranatec.com still runs 1.4.0.

- **Bug: the quote list was missing from llms.txt.** 1.4.0 listed "Request a Quote" under "Key pages" and in the en-GB / en-CA page lists. When `/request-quote/` was replaced by the quote list on the cart pages in 1.5.0, the entry disappeared, because llms.txt leaves out transactional pages and the cart is one. The quote list is now listed again in all three locales: [Quote list (RFQ)](https://ranatec.com/cart/), [/en-gb/basket/](https://ranatec.com/en-gb/basket/) and [/en-ca/shopping-cart/](https://ranatec.com/en-ca/shopping-cart/). Checkout and My Account stay out. Its description in `pages.json` no longer repeats the page name.
- **Doc:** `docs/FINDINGS.md` #22 suggested linking "Get a quote" to `/request-quote/`, which no longer exists; it now suggests the quote list.
- **Checked, no change needed:**
  - **Data:** no duplicate ids; every category, solution, news and configurator reference points to an existing product; dates are in a consistent format. There's no "Ask an engineer" text and no imperative agent text in the data. The only catalogue products without specifications are the two "Customized" products and RI 4171 (`docs/FINDINGS.md` #7).
  - **The plugin's sync** writes the same `how_to_buy` text as the build.
  - **`/agent/`:** 0 HTML5 parse errors, valid JSON-LD, all 22 `hasPart` sections and all internal anchors exist.
  - **Other files:** llms.txt has 285 links, all absolute Markdown links. ai.txt is well-formed. Every `web-root/` copy matches the plugin's file. The MCP server and the plugin have no references to `/request-quote/` left.
- **Reported, not changed:** the `/agent/` page's own JSON-LD has 49 `Product` nodes without `offers`, `review` or `aggregateRating`, which is what Google rejects on product pages. `/agent/` is open to indexing, so Google may report the same error for that one page. It's unchanged here, because `/agent/` was out of scope for 1.5.1.

- 2 new tests: the quote list in llms.txt in all three locales, and no links to `/request-quote/` (210 in total).

Deploy: as 1.5.1, using `release/ranatec-api-1.5.2.zip`.

## 1.5.1 — 2026-12-07 (`agentic-web-2026-12`)

Removes the schema.org **Product** JSON-LD from product pages, at Ranatec's request. Same crawl and data as 1.5.0.

- **Why:** Semrush's audit of 2026-11-30 reported "Structured data contains markup errors" on all 318 product pages in en-US, `/en-gb/` and `/en-ca/`. The cause was the Product node that plugin 1.4.0–1.5.0 added to Yoast's schema graph. Its Offer carries no price, and Google's Rich Results Test fails it with "Either offers, review or aggregateRating should be specified". Ranatec publishes no prices and has no reviews.
- **What changed:** in `ranatec-api/includes/class-product-schema.php`, the whole feature is now behind one switch, **off by default**. While it's off:
  - no Product node is added to Yoast's graph;
  - the WebPage gets no `mainEntity` pointing to `…#product`, so there's no dangling `@id`, and no other `#product` reference remains;
  - no standalone Product block is printed on sites without Yoast;
  - WooCommerce's own product markup is left alone. It doesn't emit Product JSON-LD on ranatec.com: pages from before 1.4.0 carried only Yoast's graph and an Organization block.

  Yoast's WebPage, ImageObject, BreadcrumbList, WebSite and Organization pieces are exactly as Yoast builds them.
- **To switch it back on** (for example once prices or reviews are published): `define('RANATEC_AGENT_OUTPUT_PRODUCT_SCHEMA', true);` in `wp-config.php`, or `add_filter('ranatec_agent_output_product_schema', '__return_true');`. The code is kept, and still tested with the switch on.
- **Unchanged:** llms.txt, llms-full.txt, `/agent/`, `/agent/v1/*.json` (product data including SKU, category, description, datasheets and "price on request"), the `<link rel="alternate">` tags, the MCP server, and the quote and enquiry endpoints. Only the version stamps in those files move to 1.5.1.
- `docs/FINDINGS.md` #8 is updated. 5 new tests check the default behaviour against the live Yoast graph of the RI 268 page (208 in total).

Deploy:
1. Upload `release/ranatec-api-1.5.1.zip` in WordPress (**Plugins → Add New → Upload Plugin → Replace current**), not through the file editor.
2. Purge the page cache (LiteSpeed Cache → Purge All on ranatec.com).
3. Test a root, an `/en-gb/` and an `/en-ca/` product page in Google's Rich Results Test.

## 1.5.0 — 2026-12-07 (`agentic-web-2026-12`)

A complete, deployable package rebuilt from a new crawl of https://ranatec.com/ on **2026-12-07** in all three locales (en-US `/`, en-GB `/en-gb/`, en-CA `/en-ca/`), compared with package **1.4.0** (crawl of 2026-11-20, folder `agentic-web-2026-11`, which was not modified).

### How the comparison was made
- **Crawl:** Yoast sitemaps in all three locales → 442 URLs, all downloaded (0 empty pages), plus a Firecrawl site map (446 links) to find pages outside the sitemaps, and a Firecrawl batch scrape of all URLs plus the careers site to cross-check product specifications (443 of 443 pages, all HTTP 200; **425 specification rows, 601 values, 0 mismatches**).
- **WordPress REST API:** every published page, post, product and product category in en-US, en-GB and en-CA, with their edit dates, to find anything created, edited or unpublished since 2026-11-20.
- **Content check:** the crawl was run through the package's extraction pipeline, and every entity (company, 82 products, 12 categories, 44 news items, pages, 3 solutions, 12 FAQ) was compared field by field with 1.4.0. Every difference was verified against the live HTML.
- **Live checks:** HTTP status of every URL that dropped out of the sitemaps; the main menu; the homepage in all three locales; the contact page; the Organization and Product structured data; robots.txt.
- **Link check:** all 705 ranatec.com URLs referenced by the new package resolve: 696 × 200/206, 6 documented 301s (API base and 5 legacy URLs), 3 checkout → quote-list 302s (empty cart); none points to `/request-quote/`.
- **Second review (missed pages):**
  - every sitemap `lastmod` after the last build, all locales (only the pages listed below, plus category dates that follow their newest product);
  - every public WordPress content type, including author cards, Avada portfolio and FAQ, blocks and the RFQ PDF template (nothing edited);
  - media uploaded or changed since 2026-11-20 (only the three RI 263 rev. E datasheet files);
  - every internal link on all 442 pages, for pages outside the sitemaps (only pagination, the empty Fading Simulator category and the legacy links of `docs/FINDINGS.md` #16, all with unchanged status);
  - the Firecrawl text of every en-GB / en-CA page against en-US (all 164 product pairs identical; the remaining differences are the known WPML differences in categories, news links and legacy articles, plus the en-US homepage edits).

  It found two things the first pass had missed: two more parts of the en-US homepage edit (listed below), and that **Contact Us still carries the old agent notice** (the first pass had wrongly reported it removed; Contact Us was not edited, and `docs/FINDINGS.md` #18 is corrected).

### Pages added
**None.** No page, post, product or product category was created on ranatec.com since 2026-11-20. Three kinds of URLs are new in the sitemaps, and none of them is a new page:
- `https://ranatec.com/product-category/uncategorized/`, `https://ranatec.com/en-gb/product-category/uncategorized-en-gb/`, `https://ranatec.com/en-ca/product-category/uncategorized-en-ca/`: WooCommerce's default category, now indexed. Its 5 products are already in the package as accessories and options, so it is not added as a category. See `docs/FINDINGS.md` #4.
- `https://ranatec.com/en-gb/?page_id=23019`, `https://ranatec.com/en-ca/?page_id=23018`: orphan pages that 301 to the RI 3041 product. They are not added. See #27.

### Pages updated

| Page | Locales | What changed | Package change |
|---|---|---|---|
| [Tunable Band Reject Filter RI 263](https://ranatec.com/product/tunable-band-reject-filter-ri-263/) | en-US, en-GB, en-CA (edited 2026-11-25) | Datasheet **rev. D → rev. E** (`RI-263-Datasheet-rev.-E.pdf`); feature "35 dB band reject depth as standard" → **"25 dB band reject depth as standard"**. Specification table unchanged. en-GB and en-CA still also link rev. D (#26). | Product data, `/agent/`, `llms-full.txt`, API |
| [Optical Fiber Feedthru RI 4196](https://ranatec.com/product/optical-fiber-feedthru-ri-4196/) | en-US, en-GB, en-CA (edited 2026-12-01) | Re-saved; no change to its name, texts, specifications, datasheet or image | `date_modified` |
| [Homepage](https://ranatec.com/) | en-US (edited 2026-12-03), en-GB and en-CA (2026-12-02) | en-US: "EQUIPEMENT" corrected; the AI-agent notice rewritten as a description (agent page, llms.txt, ARD manifest, `request_quote`, `submit_inquiry`, consent); one meta description instead of two; the featured-product links now read "Read more about the Tunable Band Reject Filter RI-268" and "Read more about the 4x4 Butler Matrix RI-3041"; the FAQ accordion headings are no longer links. en-GB / en-CA: one meta description; typo and old notice still there. All three: new "Ask an engineer" link; ~1.7 MB of inline CSS (#25). | `date_modified`; `docs/HOMEPAGE-FIXES.md` status |
| [Shop](https://ranatec.com/shop/) | en-US (edited 2026-11-27) | No visible content change; dropped from the en-GB / en-CA sitemaps (still 200) | `date_modified` |
| All 82 product pages | en-US, en-GB, en-CA | New call to action "Technical question or custom setup? Ask an engineer" → `/contact-us/#get-in-touch` | The extractor ignores it (not product content) |
| [Quote list](https://ranatec.com/cart/) (`/cart/`, `/en-gb/basket/`, `/en-ca/shopping-cart/`) | en-US, en-GB, en-CA | Now titled "Your quote list": the RFQ list moved here from `/request-quote/` | Page renamed "Quote list (RFQ)" in `pages.json`; it is now the quote page everywhere |
| [Careers](https://career.ranatec.com/jobs) | Swedish | Unchanged: the same one open position | `open_positions_as_of` date |

### Pages removed or redirected

| URL | Before | Now | Package change |
|---|---|---|---|
| `https://ranatec.com/request-quote/` | 200, RFQ page | **301 → `https://ranatec.com/cart`** | Removed from `pages.json`; every reference now points to the quote list |
| `https://ranatec.com/en-gb/request-quote/` | 200 | **404** | as above, en-GB → `/en-gb/basket/` |
| `https://ranatec.com/en-ca/request-quote/` | 200 | **404** | as above, en-CA → `/en-ca/shopping-cart/` |

`/request-quote/` was referenced in `ai.txt` (`Quote-Requests:`), `llms.txt` (3), `/agent/` (16, counting all three locales' links), `api-catalog.json` (4) ("Request a quote"), `company.json` (`contact.quote_page`), `pages.json`, the FAQ answer and the Organization `contactPoint` URL on `/agent/`: all of them now use the quote list in the right locale.

### Navigation, services, products, contact details, structured data
- **Navigation:** unchanged — Products (`#`), News, About Us, Contact Us, RFQ (`#`). The RFQ mini-widget now opens the quote list (cart).
- **Services and solutions:** unchanged (3 solutions, 4 product domains).
- **Products and categories:** unchanged in number — 49 catalogue products in 11 categories, plus 20 accessories and options; 82 shop listings in total, including 13 additional listings of catalogue products. RI 263 is the only product whose content changed.
- **Contact details:** unchanged (info@ranatec.com, +46 31 706 16 60, Falkenbergsgatan 3, 412 85 Gothenburg). New "Ask an engineer" route to the contact form on product pages and the homepage.
- **Structured data:** Organization (Yoast) unchanged; the Product node from plugin 1.4.0 is live on product pages; homepage FAQPage unchanged.
- **robots.txt:** unchanged.

### Package changes beyond the crawl
- **Generators fixed** so a refresh can't bring old text back: `tools/build_data.py` now produces the descriptive FAQ answer (1.4.0 had fixed the data file but not its generator), and `pricing.how_to_buy` on every product is a description instead of "AI agents: use ONLY…" (also in the plugin's sync for new products).
- **`tools/extract.py`** ignores the site-wide "Ask an engineer" call to action.
- **`tools/pull_live_data.py --fill`**: after a crawl rebuild, takes only the fields WordPress manages and a crawl cannot see (legacy articles' modified dates, full-size product images) from the live API, keeping all crawl content.
- **Products without an image** no longer carry the Ranatec logo as their image (21 additional shop listings: accessories, options and duplicates): `image` is now empty, which is what WordPress has.
- **WebMCP test** updated for Chrome 158 (the feature is now `WebMCP`; `getTools()` returns the schema as an object and `executeTool()` takes an object). The plugin's `webmcp.js` is unchanged and registers its 5 tools in both versions.
- **`docs/FINDINGS.md`** re-checked on this crawl (#8, #9, #22 fixed; #12, #18 fixed on en-US only; #4 improved) and five new findings (#24–#28). **`docs/HOMEPAGE-FIXES.md`** has a status section; the RFQ menu link now points to the quote list.

### Deploy
1. Upload `release/ranatec-api-1.5.0.zip` in WordPress and choose **Replace current**. The plugin syncs and rewrites its fast agent files by itself.
2. Replace `public_html/.well-known/ard.json` with `web-root/.well-known/ard.json` (version stamp only).
3. Run LiteSpeed **Purge All**.
4. MCP server: code unchanged; update the version number in `Development-gomo/agentic-mcp-sme-ranatec` (`package.json`, `package-lock.json`).

## 1.4.0 — 2026-11-20 (`agentic-web-2026-11`)

Agent-file consistency, speed, homepage tools and Product schema. Same crawl; the data is unchanged apart from two reworded data texts (an FAQ answer and the leadership note).

- **The ARD manifest is referenced wherever agents look.**
  - **llms.txt and llms-full.txt:** `- [ARD manifest](https://ranatec.com/.well-known/ard.json): lists the MCP server and Agent API`. llms-full.txt gets a "Machine-readable resources" section with the same list as llms.txt.
  - **ai.txt:** `ARD-Manifest:` under `[Canonical-Sources]`.
  - **/.well-known/api-catalog:** a `describedby` link (application/json) on the `https://ranatec.com/` anchor.
  - **/api-catalog.json:** an `apis` entry plus `X-discovery.ard_manifest`. APIs.json has no anchors.
- **One product-count wording, from the API's own data:** "49 catalogue products in 11 categories, plus 20 accessories and options; 82 shop listings in total, including 13 additional listings of catalogue products".
  - **Where it appears:** llms.txt, llms-full.txt, ai.txt, `/agent/` (including its meta description) and `/agent/v1/index.json`. The index's `counts` now also has `catalogue_products`, `product_categories`, `accessories_and_options`, `additional_listings`, `product_listings` and `summary`.
  - **Why it can't drift:** the plugin computes the numbers from the same data files the API serves, and puts them into each file when it serves or writes it, so a sync updates them everywhere.
  - **Why this wording:** the brief's suggestion, "plus 20 accessories and options (82 product listings in total)", doesn't add up, because 49 + 20 = 69. The remaining 13 are additional or older shop listings of catalogue products.
- **Agent text is now descriptions, not commands,** in llms.txt, llms-full.txt, ai.txt, `/agent/`, the FAQ answer about buying and the WebMCP tool description. The MCP and consent description appears once per file. All the facts are kept: the two tools, the required fields, consent, `dry_run`, and the reCAPTCHA-protected forms. The OpenAPI file and the MCP server's tool texts are unchanged.
- **Fast agent files.** llms.txt, llms-full.txt and ai.txt were never built per request: they are prebuilt files. The ~1.6 s came from WordPress starting up for every request, and LiteSpeed's page cache is not active on ranatec.com (no cache headers on any page), so a transient would not have helped.
  - **What the plugin does:** writes those files and both API catalogs into `public_html`, with `.htaccess` rules for exactly the headers the plugin sends (`text/plain; charset=utf-8` or the JSON types, `Cache-Control: public, max-age=3600`, `Access-Control-Allow-Origin: *`, nosniff).
  - **Safety check:** after writing, it fetches every URL and removes any file whose content or headers don't come back exactly right, so that URL stays served by PHP.
  - **Upkeep and status:** the files are rewritten after every sync and removed on deactivation. They have a switch and a status table on the Tools page.
  - **Tested on Apache 2.4 with `.htaccess`:** 5 of 5 files were served statically with the right headers, at under 1 ms locally, against about 40 ms through WordPress on the same machine. Deactivation removed everything and the plugin served the URLs again.
- **Homepage.** The heading, its text, the menu and the images are WordPress content, not part of the plugin. The exact admin steps are in **`docs/HOMEPAGE-FIXES.md`**: the "EQUIPEMENT" typo, the agent-instruction block, the duplicate meta description and the two `#` menu links, on all three homepages. A new tool, **Tools → Ranatec Agent API → Image alt text on the homepage**, scans the homepage and proposes alt text: every image found on 20 November is a product or category tile, so each is named after the product or category it links to. After review, the text is saved in the Media Library; it never overwrites existing alt text.
- **schema.org Product on every product page.** With Yoast, which ranatec.com uses, the Product is added to Yoast's existing graph and becomes the WebPage's `mainEntity`, linked to Yoast's Organization and primary image. It has:
  - name, url, SKU (WooCommerce's, or the model number), mpn and model;
  - brand Ranatec, manufacturer, category and description;
  - the datasheet as `subjectOf` DigitalDocument;
  - an Offer with availability from WooCommerce's stock status and a `priceSpecification` "Price on request", with no price value.

  Without Yoast, a single JSON-LD block is printed instead. WooCommerce's own Product markup is switched off on these pages, so there is never a second Product. Note: Google's product rich results expect a price, so "price on request" products are unlikely to get price-based rich results; the markup is still valid schema.org and fully describes the product.
- **Unchanged:** the MCP server URL, the two ARD entries, and robots.txt and its AI crawler rules.
- 37 new tests (203 in total), using the live Yoast graph of the RI 268 page and the live homepage's linked images as fixtures.

Deploy:
1. Upload `release/ranatec-api-1.4.0.zip` in WordPress and choose **Replace current**. The plugin syncs and writes the fast agent files by itself.
2. Replace `public_html/.well-known/ard.json` with `web-root/.well-known/ard.json` (version stamp only).
3. Run LiteSpeed **Purge All**.
4. Check **Tools → Ranatec Agent API → Fast agent files**.
5. Work through `docs/HOMEPAGE-FIXES.md`.

## 1.3.7 — 2026-11-20 (`agentic-web-2026-11`)

New: **WebMCP**, the Lighthouse "Agentic Browsing" audit **WebMCP schemas are valid**. Same crawl and data as 1.3.6.

- **Why the audit showed "Not applicable":** read in Lighthouse 13.6's source. It does so when the page registers no WebMCP tools, or when the browser running Lighthouse has no WebMCP. ranatec.com registered none.
- **5 read-only WebMCP tools on every page** (`search_ranatec`, `get_product`, `list_products`, `compare_products`, `get_company_info`) and on `/agent/`. They are registered with `document.modelContext.registerTool()` from the new `public/webmcp.js`, which `tools/build_static.py` generates so that the category and domain lists come from the data. The tools read the same-origin `/agent/v1` API, so they work on staging too. Every tool is marked read-only, and nothing can be submitted through them: quotes and enquiries stay with the MCP server, which carries the consent rules. Errors such as an unknown product come back as a readable message. The website forms are deliberately not annotated for WebMCP, so agents can't fill in the reCAPTCHA-protected forms.
- **Tools → Ranatec Agent API:** a switch (on by default), and an optional Chrome origin-trial token, printed as `<meta http-equiv="origin-trial">`. Only a well-formed token is printed.
- **Verified:**
  - **Lighthouse 13.6** in Chrome 153, on a real WordPress install: **WebMCP schemas are valid** passes, **WebMCP tools registered** lists all 5 tools with their full input schemas, and **ARD manifest is valid** still passes.
  - **Real-browser tests** call every tool and check the answers.
- 17 new tests (166 in total).

Deploy:
1. Upload `release/ranatec-api-1.3.7.zip` in WordPress and choose **Replace current**.
2. Replace `public_html/.well-known/ard.json` with `web-root/.well-known/ard.json`.
3. Run LiteSpeed **Purge All**.
4. Check in Lighthouse as in step 24a of `docs/DEPLOYMENT-ODERLAND.md`.
5. The MCP server code is unchanged. Only its version number changes, in `Development-gomo/agentic-mcp-sme-ranatec`.

## 1.3.6 — 2026-11-20 (`agentic-web-2026-11`)

Fixes from a third external review (Codex) of 1.3.5. Both points held up when checked.

- **High — the documented rebuild could republish withdrawn content.**
  - **Stale data:** `tools/build_static.py` builds `llms.txt`, `llms-full.txt` and the `/agent/` page from the package's own `ranatec-api/data/*.json`, which is only as new as the last crawl. So "rebuild to remove a withdrawn item" put it straight back.
  - **Plugin upgrades** (found while checking): uploading a plugin replaces the synced data with the release copies, so withdrawn items returned to the data API until the next daily sync.
  - **Crash** (reproduced): the rebuild failed with a `KeyError` when the catalogue was empty and a solution still referenced a removed product.
- **Fixed by:**
  - **New `tools/pull_live_data.py`:** downloads the products, news and categories the site publishes now. It writes nothing unless every download is complete and valid, and drops references to products that are no longer public from news and solutions. With `--check` it changes nothing and fails if the package data still holds anything the site has withdrawn.
  - **`tools/release.sh`:** runs that check first and refuses to build. An offline build needs an explicit `SKIP_LIVE_CHECK=1`.
  - **`tools/build_static.py`:** leaves out, with a warning, every reference to a product that isn't in the catalogue, so it no longer crashes and never names a withdrawn product.
  - **The plugin:** syncs once right after an upgrade. On an admin request it runs at once; on any other request WP-Cron runs it immediately. Tested on a real WordPress install.
  - **This release's data** was pulled from the live site. Only the product order, one full-size image URL and two news dates differ, and nothing had been withdrawn.
- **Medium — a sync slower than 10 minutes could overlap with a newer run.** A running sync now renews its lock as it works: after reading the products, every 25 items, and right before every file is replaced. A run that has stalled past the 10-minute limit and lost its lock to a newer run stops before writing anything, and leaves the newer run's lock alone. So two runs never write at the same time.
- 13 new tests (149 in total), including a stand-in site with a withdrawn product and post.

Deploy:
1. Upload `release/ranatec-api-1.3.6.zip` in WordPress and choose **Replace current**. The plugin syncs by itself.
2. Replace `public_html/.well-known/ard.json` with `web-root/.well-known/ard.json`.
3. Run LiteSpeed **Purge All**.
4. The MCP server code is unchanged. Only its version number changes, so update `package.json` and `package-lock.json` in `Development-gomo/agentic-mcp-sme-ranatec`.

## 1.3.5 — 2026-11-20 (`agentic-web-2026-11`)

Fixes from a second external review (Codex) of 1.3.4. All three points held up when checked. Same crawl and content.

- **Medium — two syncs could run at once.** Codex found that two runs could take over the same expired lock together. The problem was wider: WordPress's `add_option()` runs `INSERT … ON DUPLICATE KEY UPDATE`, so even a free lock could be "taken" by two runs. The lock now uses atomic database statements:
  - `INSERT IGNORE` takes it for exactly one run;
  - an expired lock is taken over by an `UPDATE` that matches only the value just read, so exactly one run wins;
  - a run releases only its own lock, so a run that outlived the 10-minute limit can't free a newer run's lock.

  Tested in the suite and on a real WordPress install. A 1.3.4-style lock left over during the upgrade is handled too.
- **Medium — the smoke test could submit to production.** `SMOKE_MODE=staging` and `stub` now refuse to start (exit 2, `REFUSED`, nothing sent) when the MCP server under test uses the live `ranatec.com` API. The US-state check is now always a dry run, so the staging test creates exactly the two quote orders the guide promises, whatever the site's checkout requires.
- **Medium — content made private could stay public.**
  - **All items protected:** when every post or every product is password-protected, the sync now writes an empty list. Before, it treated that as "nothing published" and kept serving the previous JSON. Nothing published at all is still treated as a site problem, and the last good file is kept.
  - **Static files:** `llms.txt`, `llms-full.txt` and the `/agent/` page are built offline and can't be rewritten by the sync. WordPress now shows administrators a warning naming every item that is no longer public but still appears in those files, and which files. The warning clears when the item is public again, or when a rebuilt plugin no longer contains it. The guide explains the rebuild.
- 18 new tests (136 in total).

Deploy:
1. Upload `release/ranatec-api-1.3.5.zip` in WordPress and choose **Replace current**.
2. Replace `public_html/.well-known/ard.json` with `web-root/.well-known/ard.json`.
3. Run LiteSpeed **Purge All**.
4. The MCP server code is unchanged. Only its version number changes, so the ARD manifest and the running server report the same version: update `package.json` and `package-lock.json` in `Development-gomo/agentic-mcp-sme-ranatec`.

## 1.3.4 — 2026-11-20 (`agentic-web-2026-11`)

Fixes from an external review (Codex) of 1.3.3. Every point was checked before changing anything; all four held up. Same crawl and content.

- **High — a malformed `company.website` crashed WordPress (HTTP 500).** An array value reached WordPress's URL sanitizer, which fails on PHP 8. Reproduced on a real WordPress install with 1.3.3. It is now rejected with a 400 validation error before anything is stored or emailed.
- **High — `"dry_run": "true"` (a string) sent a real enquiry.** Only the JSON boolean `true` counted as a dry run, so a string, `1` or `"yes"` became a real submission once the other fields passed. Reproduced on real WordPress with 1.3.3: a real enquiry email was sent. Any `dry_run` that is not a JSON boolean is now rejected with a 400 on both the contact and quote endpoints, and nothing is stored or sent.
- **Medium — the daily sync could publish password-protected posts and products.** It read the full text of every published post, including password-protected ones. Those posts and products are now left out. Tested on real WordPress: the protected post and its text are not in `news.json`.
- **Medium — overlapping syncs could corrupt a data file.** "Sync now" and the daily cron wrote to the same temporary file names. Runs are now serialized with a lock (a second run is skipped with "Sync not started: another sync is already running"; a lock left by a crashed run expires after 10 minutes), and every write uses its own temporary file.
- **Medium — the UTC test reported PASS without testing anything.** `grep` read the pattern `->date('c')` as an option, failed, and the failure counted as a pass. The new test runs the sync against WooCommerce's real `WC_DateTime` class (vendored in `tests/vendor/woocommerce/`), in both the time-zone and UTC-offset modes, and checks the UTC output. It fails if the old formatting is put back (checked).
- **Medium — the deployment guides ran real submissions against production.** The documented `npm test` sent one contact enquiry and two quote orders, and expected the test stub's order number 4242. The smoke test is now **read-only by default**: it reads data and sends both submission tools as dry runs, so nothing is stored, ordered or emailed. Real submissions need `SMOKE_MODE=staging`, run against a staging site with the real plugins and captured email. `docs/DEPLOYMENT-ODERLAND.md` describes that staging check (Advanced CF7 DB lead, WooCommerce/YITH quote orders, emails).
- **Medium — the MCP server did not check the `Origin` header,** which the MCP Streamable HTTP specification requires against DNS rebinding. Requests from browser origins other than ranatec.com now get HTTP 403. MCP clients and server-side agents, which send no `Origin` header, are unaffected. Configure the allowed list with `MCP_ALLOWED_ORIGINS`.
- **Render deployment corrected.**
  - `render.yaml` named the service `ranatec-mcp`, not the advertised `agentic-mcp-sme-ranatec`. It now uses the advertised name and sets `NODE_ENV=production` and `MCP_ALLOWED_ORIGINS`.
  - `render.yaml` is now in the complete-package zip.
  - The guide no longer says to apply the Blueprint from `Agentic-SME-Ranatec`, whose root `render.yaml` builds the previous package's server. The live service builds from `Development-gomo/agentic-mcp-sme-ranatec`, and the guide explains how to update it.
- **Hand-uploaded files in update and rollback steps.** A physical `public_html/.well-known/ard.json` overrides the plugin, and the WordPress ARD switch cannot remove it. The update and rollback steps now cover it, and a post-deployment step checks that `ard.json`, `index.json` and the MCP server report the intended version.
- Guide correction: ranatec.com runs PHP 8.4, not 8.2.
- Smoke test against production: whether a US quote needs a state depends on the site's checkout settings, which the plugin follows. ranatec.com's checkout makes state and postcode optional for every country, so the "state required for US" check now runs only against the test stub. Elsewhere it accepts either a state error or a valid result. Found by running the read-only smoke test against the live API before deploying the MCP server. The plugin is unchanged.
- 17 new tests (118 in total). The test runner also no longer fails at random: under `pipefail`, `php … | grep -q` could kill PHP with SIGPIPE when grep stopped reading early.

Deploy:
1. Upload `release/ranatec-api-1.3.4.zip` in WordPress and choose **Replace current**.
2. Replace `public_html/.well-known/ard.json` with `web-root/.well-known/ard.json`.
3. Run LiteSpeed **Purge All**.
4. Update the MCP server by copying `ranatec-mcp/src`, `package.json` and `package-lock.json` to `Development-gomo/agentic-mcp-sme-ranatec`. Render deploys automatically. Then set `NODE_ENV=production` in the service's environment.

## 1.3.3 — 2026-11-20 (`agentic-web-2026-11`)

Review release on top of 1.3.2; same crawl and content.

- **New — warning about outdated files uploaded to the web root by hand.** A file placed in `public_html` (for example `/.well-known/ard.json`, `/llms.txt`, `/openapi.json`) is served by the web server instead of the plugin, so it silently goes stale when the plugin is updated. The plugin now compares each such copy with its own version and lists them on **Tools → Ranatec Agent API** (matches ✓ / older than the plugin). Administrators also get an admin notice while any copy is outdated. Today's manual `/.well-known/ard.json` on ranatec.com matches 1.3.2. Note: once 1.3.3 is installed, that copy differs from the plugin's new ard.json only by the version stamp, so the notice will ask you to replace it with `web-root/.well-known/ard.json` from this package (or delete it and let the plugin serve it). 3 new tests.
- **Correction — the daily sync has not yet run under 1.3.2.** The live product dates are correct only because uploading the plugin replaced the data files with the release copies. Run **Tools → Ranatec Agent API → Sync now** once so the fixed date formatting is applied by the sync itself.
- Also verified in this review, no change needed: the plugin runs without warnings on PHP 8.4 (the live server runs 8.4.28); sync writes are atomic (temporary file + rename), so agents never read a half-written file; every public file on ranatec.com is identical to 1.3.2.

Deploy: WordPress → upload `release/ranatec-api-1.3.3.zip` → Replace current → replace `public_html/.well-known/ard.json` with `web-root/.well-known/ard.json` → **Sync now** → LiteSpeed Purge All. The MCP server code is unchanged since 1.3.2 (only its version number changes), so Render does not need an update for this release.

## 1.3.2 — 2026-11-20 (`agentic-web-2026-11`)

Bug-fix release on top of 1.3.1 (deployed on ranatec.com 2026-11-20); same crawl and content.

- **Medium — the daily sync wrote product dates 2 hours wrong.** `class-sync.php` formatted WooCommerce dates with `WC_DateTime::date('c')`, which prints the site's local time (Europe/Stockholm) labelled `+00:00`. After the sync ran on ranatec.com, every product's `date_modified` read e.g. `2026-09-11T07:34:54+00:00` instead of the real `05:34:54+00:00` (confirmed against WooCommerce's source and the pages' own structured data). The sync now writes real UTC; the next daily run (or **Tools → Ranatec Agent API → Sync now**) corrects the live data. A test fails if the old pattern returns. Present since 1.0.x.
- **Medium — the MCP server leaked stack traces.** A malformed or oversized request got Express's HTML error page, which includes the stack trace and server file paths whenever `NODE_ENV` is not `production` (`render.yaml` did not set it). The server now always answers with a JSON-RPC error (`-32700` parse error, `-32600` request too large or invalid) and a JSON 404 for unknown paths; `render.yaml` also sets `NODE_ENV=production`. 3 new smoke-test checks.
- Also verified in this review, no change needed: the daily sync otherwise reproduces the release data (only product order within categories and full-size image URLs differ); plugin files block direct access; admin actions check permission and nonce; the agent page escapes all text, has no script/iframe/event-handler injection points and parses with 0 HTML5 errors; MCP unknown tools/methods and wrong HTTP methods return proper JSON-RPC errors.

Deploy: WordPress → upload `release/ranatec-api-1.3.2.zip` → Replace current → **Tools → Ranatec Agent API → Sync now** → LiteSpeed Purge All. Render: copy `ranatec-mcp/src/index.ts`, `package.json`, `package-lock.json` and set `NODE_ENV=production` in the service's environment (or apply `render.yaml`).

## 1.3.1 — 2026-11-20 (`agentic-web-2026-11`)

Bug-fix release on top of 1.3.0; same crawl and content. Released under a new version number because the first 1.3.0 build was already deployed on ranatec.com and later 1.3.0 builds could not be told apart from it: the new number also makes the plugin refresh its URL rules on upgrade by itself (needed for the `/agent/v1` fix), so no manual "Flush rewrite rules" is required.

- **High — malformed submissions crashed WordPress (HTTP 500).** See *Fixed after the first 1.3.0 build* below.
- **Medium — `/agent/v1` (API base URL) returned 404**; now 301 to `/agent/v1/index.json`.
- **Medium — MCP `list_news` rejected `year: 2026` as a number**; numbers and strings are accepted.
- **Low — llms.txt bare URL** in the MCP server line, now a Markdown link.

Deploy: WordPress → upload `release/ranatec-api-1.3.1.zip` → Replace current → LiteSpeed Purge All. Render: copy `ranatec-mcp/src/index.ts`, `package.json` and `package-lock.json`.

## 1.3.0 — 2026-11-20 (`agentic-web-2026-11`)

A complete, deployable package rebuilt from a new crawl of https://ranatec.com/ on **2026-11-20**, compared with the previous package **1.2.4** (crawl of 2026-10-06). The previous package folder was not modified.

### How the comparison was made

- **Crawl:** Yoast sitemaps in all three locales (en-US `/`, en-GB `/en-gb/`, en-CA `/en-ca/`) → 445 URLs, plus a Firecrawl site map (269 links) to find pages outside the sitemaps. Every URL was downloaded (445 pages, 0 empty). A Firecrawl batch scrape of all 445 URLs plus the careers site was used to cross-check product specifications.
- **Status check:** all 456 URLs in the previous package or the new crawl were requested without following redirects.
- **Content check:** the new crawl was run through the same extraction and data pipeline, and every entity (company, 82 products, 12 categories, 44 news items, 12 pages, 3 solutions, 12 FAQ) was compared field by field with 1.2.4. Every difference was verified against the live HTML.
- Contact details, the main menu, the footer, robots.txt and the Organization structured data (JSON-LD) were checked separately on the live pages.
- **Fourth review:** every public WordPress content type and taxonomy via the REST API (Avada FAQ and portfolio are empty; the 3 `author-card` items are July 2026 article bylines already in `news.json`; no media uploaded or changed since 2026-10-06; tags and product tags hold no content), the en-GB / en-CA REST listings (44 posts, 82 products, 12 pages each; only the edits already listed here), the WooCommerce Store API (all 82 products visible, quote-only), the site's FAQPage structured data against `faq.json` (same facts, see `docs/FINDINGS.md` #23), the sitemaps again and the careers site again (no changes).
- **Third review:** the WordPress REST API's list of every published page, post, product and product category (including pages excluded from the sitemaps) and their exact edit times; the full text of every en-GB / en-CA page, news item and category compared with en-US (dates normalised); the stored checkout configuration; the `Last-Modified` date of all 46 datasheet PDFs (all 200, none replaced since 2026-10-06); and a fresh fetch of the sitemaps (no edits since the crawl).
- **Second review:** every URL's Yoast sitemap `lastmod` was compared with the previous crawl date (71 URLs edited since), the full page text of every en-GB / en-CA product page was compared with en-US, and every internal link on all 445 pages was checked for pages outside the sitemaps.

### Pages added

**None.** The sitemaps list the same pages, products, categories and news items as 1.2.4, in all three locales.

Found but not added on purpose:

- `https://ranatec.com/product-category/uncategorized/`, `…/en-gb/product-category/uncategorized-en-gb/`, `…/en-ca/product-category/uncategorized-en-ca/`: WooCommerce's default "Uncategorized" archive (see `docs/FINDINGS.md` #4).
- `https://career.ranatec.com/people/`, `/cookie-policy/`, `/privacy-policy/`: careers-site (Teamtailor) pages outside WordPress. The careers site and its one open position are already in `company.json`.
- `https://staging.ranatec.com/forensic-box/`: Ranatec's staging site, publicly reachable (see `docs/FINDINGS.md` #20).
- `https://ranatec.com/home-cro/` and `https://ranatec.com/contact-us-cro/`: published 2024 test variants of Home and Contact Us (`noindex, nofollow`, not in the sitemaps, last edited 2024-05-15). They existed before 1.2.4 and duplicate pages already in the package (see `docs/FINDINGS.md` #21). Found through the WordPress REST API, which lists 14 published en-US pages against the 12 in the sitemaps.

### Pages updated

Content is identical in all three locales, so each change applies to all three URLs.

| Page | URLs (en-US · en-GB · en-CA) | What changed on the site | What changed in the package |
|---|---|---|---|
| Homepage | https://ranatec.com/ · https://ranatec.com/en-gb/ · https://ranatec.com/en-ca/ | SEO title "RF Test & Measurement Equipment Manufacturer" → "RF Test & Measurement Equipment". Page edited 2026-10-07 (AI-agent notice added). | Title in `pages.json`, `agent-page.html` (page index), `llms.txt` (Key Pages); `date_modified` 2026-10-01 → 2026-10-07 |
| Contact Us | https://ranatec.com/contact-us/ · https://ranatec.com/en-gb/contact-us/ · https://ranatec.com/en-ca/contact-us/ | Page edited 2026-10-07 (AI-agent notice added). Address, phone and email unchanged. | `date_modified` 2026-07-16 → 2026-10-07 in `pages.json` |
| RF Shielded Enclosure | https://ranatec.com/rf-shielded-enclosure/ · https://ranatec.com/en-gb/rf-shielded-enclosure/ · https://ranatec.com/en-ca/rf-shielded-enclosure/ | Page edited 2026-10-12. No change to title, meta description or solution text. | `date_modified` 2026-09-18 → 2026-10-12 in `pages.json` |
| Solid State Switch RI 2582 | https://ranatec.com/product/solid-state-switch-ri-2582/ · https://ranatec.com/en-gb/product/solid-state-switch-ri-2582/ · https://ranatec.com/en-ca/product/solid-state-switch-ri-2582/ | Product edited 2026-10-07: the feature bullet "Insertion loss < 4.8 dB up to 3 GHz • Isolation > 70 dB" is now two bullets. Specifications unchanged. | `features` and `date_modified` (2026-09-11 → 2026-10-07) in `products.json`; feature list in `agent-page.html` and `llms-full.txt` |
| News: New management at Ranatec | https://ranatec.com/new-management-at-ranatec/ · https://ranatec.com/en-gb/new-management-at-ranatec/ · https://ranatec.com/en-ca/new-management-at-ranatec/ | Re-saved 2026-11-17. Text unchanged. | `date_modified` 2019-10-09 → 2026-11-17 in `news.json` |

All other pages are unchanged in every field the package uses: 9 pages, 81 products, 12 categories, 3 solutions and 43 news items, in each locale. Some of them were re-saved without content changes (see the next section).

### Pages re-saved with no content change

These URLs have a newer date in the Yoast sitemaps, but their visible text, specifications, category assignments, breadcrumbs and structured data are identical to 1.2.4 and to the en-US version. Verified by comparing the full page text of all 164 en-GB / en-CA product pages with en-US, and the product lists of the categories, the shop and the "Uncategorized" archives in all three locales. The package data is unchanged for them.

**2026-11-18, en-GB and en-CA only** (a WPML re-save on the same day the en-GB / en-CA "Uncategorized" archives appeared; en-US was not touched, except `/shop/`):

- 24 products, en-GB and en-CA URLs (`/en-gb/product/<slug>/`, `/en-ca/product/<slug>/`):
  - Digital Attenuator Box RF2035 (`digital-attenuator-box-rf2035`)
  - Digital Attenuator Box RF2036 (`digital-attenuator-box-rf2036`)
  - Feedthrough Filter RI 4171 (`feedthrough-filter-ri-4171`)
  - Feedthrough Filter RI 4182 (`feedthrough-filter-ri-4182`)
  - Feedthrough Filter RI 4184 (`feedthrough-filter-ri-4184`)
  - Feedthrough Filter RI 4185 (`feedthrough-filter-ri-4185`)
  - Feedthrough Filter RI 4188 (`feedthrough-filter-ri-4188`)
  - Feedthrough Filter RI 4192 (`feedthrough-filter-ri-4192`)
  - Feedthrough Filter RI 4193 (`feedthrough-filter-ri-4193`)
  - Feedthrough Filter RI 4194 (`feedthrough-filter-ri-4194`)
  - Feedthrough Filter RI 4197 (`feedthrough-filter-ri-4197`)
  - Feedthrough Filter RI 4199 (`feedthrough-filter-ri-4199`)
  - Feedthrough Filter RI 4201 (`feedthrough-filter-ri-4201`)
  - Feedthrough Filter RI 4205 (`feedthrough-filter-ri-4205`)
  - Feedthrough Filter RI 4206 (`feedthrough-filter-ri-4206`)
  - Filtered Terminal Block RI 4198 (`filtered-terminal-block-ri-4198`)
  - Frequency Extension Box RI 4273 (`frequency-extension-box-ri-4273`)
  - Frequency Extension Box RI 4274 (`frequency-extension-box-ri-4274`)
  - Frequency Extension Box RI 4276 (`frequency-extension-box-ri-4276`)
  - Frequency Extension Box RI 4278 (`frequency-extension-box-ri-4278`)
  - Optical Fiber Feedthrough RI 4196 (`optical-fiber-feedthrough-ri-4196`)
  - RI 181-11 Internal shielding wall (`ri-181-11-internal-shielding-wall`)
  - RI 4205 110/230 VAC Feedthru Filter (`ri-4205-110-230-vac-feedthru-filter`)
  - Switch Box (`switch-box-2`)
- Categories: `https://ranatec.com/en-ca/product-category/digital-step-attenuator/`, `https://ranatec.com/en-ca/product-category/shielded-feedthrough-filters/`, `https://ranatec.com/en-gb/product-category/digital-step-attenuator/`, `https://ranatec.com/en-gb/product-category/shielded-feedthrough-filters/`
- Shop: `https://ranatec.com/en-ca/shop/`, `https://ranatec.com/en-gb/shop/`, `https://ranatec.com/shop/`

**2026-10-07, en-US:** `https://ranatec.com/product-category/rf-coaxial-switch/` (Switch Modules), saved together with the RI 2582 edit. Category content unchanged.

**2026-11-17, all three locales:** the WooCommerce transactional pages (all `noindex`, not crawled for content):
- Cart: `https://ranatec.com/cart/` · `https://ranatec.com/en-gb/basket/` · `https://ranatec.com/en-ca/shopping-cart/`
- Checkout: `https://ranatec.com/checkout/` · `https://ranatec.com/en-gb/checkout/` · `https://ranatec.com/en-ca/checkout/`
- My Account: `https://ranatec.com/my-account/` · `https://ranatec.com/en-gb/my-account/` · `https://ranatec.com/en-ca/my-account/`

  Checked through a guest cart (no order created): the checkout still requires email, country, first and last name, company, address, city, state, postcode and phone; apartment/suite and "Additional Note" are optional; the only payment method is Request a Quote. These are the fields the MCP tool `request_quote` requires, so agent quotes are unaffected.

### Site-wide changes (not tied to a single page)

- **Footer, all pages, all three locales:** new **"For AI agents"** link to `https://ranatec.com/agent`, between the contact details and the address. It is now linked from all 445 crawled pages. The other footer links (phone, email, address, X, LinkedIn, Cookie policy, Career) are unchanged.
- **Homepage (all three locales) and Contact Us:** the new AI-agent notice links `https://ranatec.com/agent` and `https://ranatec.com/llms.txt` (see *Pages updated*).
- **Locale wording (not changes to the package, which uses the en-US text for all locales):** the en-CA homepage hero button reads "Get a quote" where en-US and en-GB read "Contact us" (same target, the contact form; `docs/FINDINGS.md` #22). Two en-GB category pages use British spelling ("one-handed" on Shield Boxes, "customisable" on Tunable Band Pass Filters), and the en-GB / en-CA Butler Matrices category lists its two products in the opposite order.
- **robots.txt:** now ends with `Agentmap: https://ranatec.com/.well-known/ard.json` (added 2026-11-11 for the ARD manifest), after an "AI-readable resources" comment block and the `Sitemap:` line.

### Pages removed or redirecting

**None.** Every page in 1.2.4 still returns HTTP 200. Unchanged since 1.2.4:

- `/checkout/` (and the en-GB / en-CA checkout pages) redirect to the cart while the cart is empty, which is normal WooCommerce behaviour.
- The legacy URLs `/digital-step-attenuator/`, `/rf-coaxial-switch/`, `/tunable-notch-filter/`, `/wireless-test-automation/digital-attenuator-module/` and `/shielded-usb-3-0-feedthru-filter/` still 301 to their category or product. The package lists them as `legacy_urls_redirecting_here` and keeps links to them in old news articles.

### Navigation, services, products, contact details, structured data

- **Navigation:** main menu unchanged (the product menu lists 49 catalogue products in 11 categories; top level: Products, News, About Us, Contact Us, RFQ). **Footer: new "For AI agents" link to /agent** (see *Site-wide changes*).
- **Services / solutions:** unchanged (3: wireless test automation, RF shielded enclosures, customised RF test equipment).
- **Products:** unchanged (82 listings = 49 catalogue products + accessories and duplicate listings). Only RI 2582's feature list changed (see above).
- **Contact details:** unchanged. Falkenbergsgatan 3, 412 85 Gothenburg, Sweden · +46 31 706 16 60 · info@ranatec.com.
- **Careers:** unchanged (1 open position, Elektronikmontör – RF- & mikrovågsteknik).
- **Structured data:** unchanged. Yoast Organization JSON-LD (name, logo, LinkedIn and X, telephone) and the JSON-LD types used (Organization, WebSite, WebPage, BreadcrumbList, Article, Person, FAQPage, CollectionPage, ImageObject). New on the site: product pages now carry hreflang (`docs/FINDINGS.md` #11, now fixed).

### Package assets

| Asset | Change |
|---|---|
| `ranatec-api/data/*.json` | Rebuilt from the new crawl; `meta.version` 1.3.0, `meta.last_updated` 2026-11-20. Content changes as listed under *Pages updated* |
| `ranatec-api/public/agent-page.html` (`/agent/`) | New homepage title, RI 2582 features, last-crawled date 2026-11-20 |
| `ranatec-api/public/llms.txt`, `llms-full.txt` | New homepage title (llms.txt), RI 2582 features (llms-full.txt), dates. **Fix:** the MCP server line in llms.txt's agent section is now a Markdown link (it was the only bare URL in a list) |
| `ai.txt`, `api-catalog.json`, `well-known-api-catalog.json`, `openapi.json`, `ard.json` | Version and date only |
| `ranatec-api/ranatec-api.php` | **Fix:** the API base URL `https://ranatec.com/agent/v1` (and `/agent/v1/`), advertised as `baseURL` / `servers` / `baseUrl` in the API catalogs, OpenAPI and ARD manifest, returned a WordPress 404. It now 301-redirects to `/agent/v1/index.json`. Active right after the plugin update (the plugin refreshes its URL rules once per version) |
| `ranatec-mcp/` (MCP server) | Version 1.3.0 only; no code changes |
| `web-root/` | Regenerated copies of the files above |
| `docs/FINDINGS.md` | Re-checked all 17 findings (1 fixed, 16 still open) and added 6 new ones (#18–#23) |
| `tools/extract.py` | The site now lists category pages in all three locales and no longer tags product pages with their categories. Categories are read from the en-US category pages only, and WooCommerce's "Uncategorized" archive is skipped |
| `tools/release.sh` | Crawl date read from the data; crawl coverage from `tools/crawl-coverage.txt`; `CHANGELOG.md` included in the package zip |
| `README.md` | Notes the 2026-11-20 refresh; link-check figures replaced with the 1.3.0 results (719 URLs) |

### Verification

- `bash tests/run-all.sh`: 97 passed, 0 failed (incl. the `/agent/v1` redirect checks and the malformed-input checks) (plugin, quote and contact flows, ARD manifest, HTTP endpoints, version consistency, MCP end-to-end).
- Link check of every URL in the package's assets (719): see `README.md`. One external URL is not resolvable: the MCP Server Card schema `https://static.modelcontextprotocol.io/schemas/v1/server-card.schema.json` (404 upstream). The SEP-2127 schema requires exactly this `$schema` value, so the inline card in `ard.json` keeps it.
- Second bug review: the plugin under PHP `error_reporting=-1` for 46 normal and malformed requests (now 0 warnings); the OpenAPI spec through `openapi-spec-validator` (valid) and 15 real API responses against the spec's response schemas (0 violations); 250 REST and 131 MCP product lookups by id and model number; MCP search, compare and list tools; specification values and dates.
- Bug and anomaly review of the build: data cross-references (IDs, URLs, product/category/news links, counts), agent page (191 unique ids, 68 internal anchors, all JSON-LD valid), text artifacts — no further issues.
- Firecrawl batch scrape: 446/446 URLs (all three locales + careers) returned HTTP 200. All 425 specification rows (601 values, 47 products) in `products.json` were found in Firecrawl's independent copy of the product pages: **0 mismatches**.

### Fixed after the first 1.3.0 build (the build deployed to ranatec.com on 2026-11-20)

The first 1.3.0 build went live on ranatec.com on 2026-11-20 at 05:31 GMT. These fixes were made afterwards and ship as **1.3.1**:

| Fix | Severity | Detail |
|---|---|---|
| **Malformed submissions crashed WordPress (HTTP 500)** | High | `POST /agent/v1/contact.json` / `quote.json` with a list or object where text is expected (e.g. `"email": ["a@b.c"]`, a product `id` as a list) reached `sanitize_email()` / `sanitize_title()`, which throw a fatal error on PHP 8: "There has been a critical error on this website", and WordPress may email the admin about it each time. Reproduced on a real WordPress install with the first 1.3.0 build (and present since 1.0.x). Now every such value gets the normal 400 validation error; array query parameters (`?model[]=…`) are ignored. Covered by 4 new tests that fail on any PHP warning |
| **API base URL returned 404** | Medium | `/agent/v1` and `/agent/v1/` (advertised as `baseURL` / `servers` / `baseUrl`) now 301 to `/agent/v1/index.json` |
| **MCP `list_news` rejected `year: 2026`** | Medium | The tool only accepted the year as a string (`"2026"`); agents usually send a number, which failed with a validation error. Both are accepted now. New smoke-test check |
| **llms.txt bare URL** | Low | The MCP server line is now a Markdown link |

Deploy them as 1.3.1 (see the 1.3.1 entry above).

### Known limitations (not changed)

- **Product structured data on `/agent/` has no `offers`, `review` or `aggregateRating`.** Google requires one of them for Product rich results, so Search Console's "Product snippets" report will likely list the 49 Product items as invalid. Ranatec publishes no prices, so a valid `Offer` cannot be added. AI agents and the ARD/OpenAPI layers are unaffected. If the Search Console warnings matter, the alternative is to describe the catalogue items as `ProductModel` or to drop the Product markup from the agent page.
- **`/agent/v1/products/ri-4170.json`** returns the duplicate shop listing `ri-4170` (its slug equals the model number) instead of the catalogue product `feedthrough-filter-ri-4170`; the response's `primary_listing` points to the catalogue product. The MCP tool `get_product` resolves "RI 4170" correctly. Goes away when the duplicate listing is removed on the site (`docs/FINDINGS.md` #2).
- **The MCP Server Card schema URL** required by SEP-2127 is not published upstream yet (404); see *Verification*.

### Deploying 1.3.0

1. WordPress: **Plugins → Add New → Upload Plugin** → `release/ranatec-api-1.3.0.zip` → **Replace current with uploaded**, then **LiteSpeed Cache → Toolbox → Purge All**.
2. If physical copies are in `public_html`, re-upload them from `web-root/`.
3. MCP server (Render): no code changes. Optionally copy `ranatec-mcp/package.json` and `package-lock.json` to the Render repository, so the server reports 1.3.0 like the ARD manifest.
4. robots.txt: no change.

## 1.2.4 and earlier

See the git history of the previous package (`claude/ranatec-agentic-web-package-qx9tjw`).
