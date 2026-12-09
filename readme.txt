=== TOCP - Taxonomy Order and Category Pins ===
Contributors: fitehal, deshabhishek007
Tags: category order, term order, taxonomy order, pin posts, sticky posts
Requires at least: 6.5
Tested up to: 7.2
Requires PHP: 8.3
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Reorder categories and pin a lead story to the top of each category page. Built for news and magazine sites. Every feature is free.

== Description ==

Every section of a news site needs a lead story. WordPress only lets you make a post sticky on the home page. TOCP lets your editors pin a lead story to the top of each category page, and put the categories themselves in the order your readers expect.

**Pin a lead story to the top of a category.** Tick "Pin to top of News" while editing a post, and it leads the News category page above newer posts until you unpin it. Each category has its own pins, in its own order.

**Order categories, tags and custom taxonomy terms.** Drag them into the order you want, or move them with Up and Down buttons. Your order then shows wherever WordPress lists terms: category widgets and blocks, the categories under a post, and theme code that calls `get_terms()`.

Every feature is free. There is no Pro version, no licence key, no upsell banner and no account to create.

= Term ordering =

* Works with categories, tags and custom taxonomies. You choose which ones in Settings → TOCP.
* Orders one level at a time: the top level first, then "Order inside" a category to order its children. Big taxonomies stay quick, because the screen never loads every term at once.
* Every change saves straight away. There is no Save button to forget.
* If a term is added or removed while you have the list open, your save is refused and the list refreshes, so no term is lost.
* Lists that mix levels, such as the categories under a post, keep each parent before its children.
* Theme code that asks for any sort other than by name, such as by post count, keeps that sort.

= Pinned posts =

* Pin a post from its edit screen, in the block editor or the classic editor.
* Pinned posts lead page 1 of the category archive, in the order you set. They appear once, and don't repeat further down or on later pages.
* Posts → Pinned Posts lists every category's pins, so you can reorder or unpin them in one place, with Undo. If someone else pinned or unpinned in the meantime, your save is refused instead of undoing their change.
* A "Pinned" column on the Posts screen shows where each post is pinned.
* The Query Loop block gets a "Pinned posts first" setting, for home pages built with blocks.
* A post is unpinned automatically when it is removed from the category or permanently deleted. Drafts and trashed posts never show on the site, even if pinned; private posts show only to people allowed to read them.
* You choose which roles can pin. Administrators always can; Editors can by default.

= Accessible =

Every move works with the keyboard as well as the mouse. Each change is announced to screen readers, and keyboard focus stays on the item you moved.

= Built for real sites =

* Tested with more than 5,000 categories.
* Works on multisite: each site keeps its own order and pins.
* Feeds keep plain date order.
* Ready for translation, including right-to-left languages.
* Uninstalling removes everything the plugin stored.

== Installation ==

1. In your dashboard, go to Plugins → Add New Plugin and search for "TOCP - Taxonomy Order and Category Pins".
2. Click Install Now, then Activate.
3. Go to Settings → TOCP. Tick the taxonomies you want to order, and the roles that may pin posts.
4. Order a taxonomy from its new Order screen, such as Posts → Order Categories.
5. To pin a post, open it and use "Pin to top" in the sidebar.

To install by hand, upload the `tocp-taxonomy-order-and-category-pins` folder to `/wp-content/plugins/` and activate it on the Plugins screen.

== Frequently Asked Questions ==

= Where does my custom term order show? =

Anywhere WordPress lists terms in its default order, which is by name. That covers category widgets and blocks, `wp_list_categories()`, `get_terms()`, the categories shown on a post, and the category list in the post editor. If a theme asks for a different sort, such as by post count, the theme's choice wins.

= Does custom category order work in block themes? =

Yes. The Categories block and the categories shown in block templates use your order.

= Can reordering categories change anything else? =

Possibly. Some themes and SEO plugins use a post's first category, for example in breadcrumbs. After you reorder, the first category of a post in several categories may be a different one. Permalinks are not affected.

= Which taxonomies can I order? =

Any taxonomy that has an admin screen, including custom ones from your theme or other plugins. WooCommerce product categories are not offered, because WooCommerce already lets you order them.

= Nothing changed after I activated the plugin. Why? =

Ordering is off until you turn it on. Go to Settings → TOCP and tick the taxonomies you want to order.

= How do I pin a post to the top of a category? =

Open the post, find "Pin to top" in the sidebar (Post tab), tick the category, and update the post. In the classic editor the same box sits in the sidebar of the edit screen. The post must already be in that category.

= How is this different from WordPress sticky posts? =

A sticky post leads only your blog's home page. A pinned post leads one category page, and each category has its own pins in its own order.

= Can I pin to tags or custom taxonomies? =

Not in 1.0. Pins work for posts in categories.

= How do pinned posts appear on a category page? =

On page 1, pinned posts sit above the normal list of posts, in the order you set. Like WordPress's own sticky posts, they are added to the page, so page 1 shows your usual number of posts plus the pinned ones. Pinned posts are left out of the normal list on every page, so a story never shows twice. A newly pinned post goes to the top; reorder pins in Posts → Pinned Posts.

= How many posts should I pin? =

There is no limit, but each pin adds a post above your usual list on page 1, and a pin stays until you remove it. Most sites do best with one to three pins per category. Check Posts → Pinned Posts now and then for pins that have gone stale.

= Do pinned posts show in feeds? =

No. Feeds keep plain date order, so feed readers and news aggregators see your newest posts first.

= Can I show pinned posts in the Query Loop block? =

Yes. Select the Query Loop block, filter it by a category, and turn on "Pinned posts first" in the block settings. If the loop uses several categories, the first one's pins are used. Pins show on the site but not in the editor preview.

= Will pins show in my theme's homepage blocks? =

Only if those blocks are Query Loop blocks, or if the theme's code asks for pins (see the next question). Many news themes build their homepage with their own blocks, which won't show pins unless the theme adds support.

= Can I use pins in my theme's own queries? =

Yes. Add `'tocp_pins' => true` to a `WP_Query` that queries one category, or `'tocp_pins' => 123` to use the pins of term 123:

`new WP_Query( array( 'cat' => 5, 'tocp_pins' => true ) );`

Pins only apply to `WP_Query`, not `get_posts()`, because WordPress skips the needed filters for `get_posts()`.

To turn pins off on category archives, set `tocp_pins` to `false` on the main query in a `pre_get_posts` hook. When pins change, the plugin fires the `tocp_pins_changed` action, which you can use to clear a page cache.

= Who can pin posts? =

Administrators always can. Choose any other roles in Settings → TOCP. Editors are allowed by default.

= Does it work on multisite? =

Yes. Each site has its own settings, order and pins.

= What happens when I delete the plugin? =

Deleting it from the Plugins screen removes its settings, every saved term order and every pin, on every site of a network. Your terms and posts are not touched.

= Is there a Pro version? =

No. Every feature is in this plugin, free.

= Where is the source code for the JavaScript? =

The plugin ships its source. The files in `build/` are compiled from `src/` with [@wordpress/scripts](https://www.npmjs.com/package/@wordpress/scripts), as set out in `package.json`. To rebuild them, run `npm install` and then `npm run build` in the plugin folder.

== Screenshots ==

1. A category page on the front end: two pinned stories from November lead the News page, above the newest story from December.
2. The Order screen: drag a category, or move it with its Up, Down, Top and Bottom buttons. Changes save straight away.
3. Ordering the categories inside a parent, with a breadcrumb back to the top level.
4. "Pin to top" in the block editor sidebar.
5. Posts → Pinned Posts: reorder or unpin every category's pinned posts.
6. Settings: choose which taxonomies to order and which roles can pin.
7. The Query Loop block's "Pinned posts first" setting.

== Changelog ==

= 1.0.0 =
* First release: custom order for categories, tags and custom taxonomies, and pinned posts for category archives, the Query Loop block and `WP_Query`.
