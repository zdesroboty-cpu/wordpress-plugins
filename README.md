# WordPress plugins

Small, focused WordPress plugins I wrote for **[memarium.fun](https://memarium.fun)**, a WordPress archive of ~6,500 image posts and ~4,000 categories, and later generalized so they work on any site. Each plugin is a single folder: drop it into `wp-content/plugins/` and activate.

| Plugin | What it does |
|---|---|
| [Auto Draft from Media](auto-draft-from-media/) | Every image uploaded to the Media Library becomes a draft post with that image as the featured image. Title = original file name; categories can be set right in the file name. |
| [Scheduled Drafts Publisher](scheduled-drafts-publisher/) | Publishes the oldest draft every N hours inside a daily time window. Categorized drafts go first, "Uncategorized" ones wait. |
| [Custom Category Search](custom-category-search/) | **Gutenberg block** (and shortcode): front-end live search over categories **with synonyms**, served by a custom REST endpoint. |
| [Category Autocomplete](category-autocomplete/) | **Block editor sidebar panel** (React): find or create a category in one field. Keeps the jQuery version for the classic editor. |

Together they form a content pipeline: bulk-upload images → drafts appear automatically → an editor assigns categories (with autocomplete) → drafts go live on a steady schedule → visitors find posts through synonym-aware category search.

---

## Auto Draft from Media

Hooks into `add_attachment`. For JPG, PNG, GIF and WebP uploads it creates a draft post and sets the image as its featured image.

- **Title from the original file name.** WordPress sanitizes stored file names, so the plugin reads the name from the upload request (`$_FILES`) and falls back to the stored one.
- **Categories in the file name:** `Monday morning&12,34.jpg` → title "Monday morning", categories 12 and 34. Unknown IDs are ignored.
- **Filters:**
  - `adfm_mime_types` changes which MIME types trigger a post.
  - `adfm_post_args( $args, $attachment_id )` changes post type, status or author, or returns `false` to skip.
  - `adfm_insert_image_block` (default `false`): also put the image into the content as a serialized `core/image` block, so the post opens in Gutenberg with the image already in place.

```php
// Create published "gallery" posts instead of drafts.
add_filter( 'adfm_post_args', function ( $args ) {
	$args['post_type']   = 'gallery';
	$args['post_status'] = 'publish';
	return $args;
} );
```

## Scheduled Drafts Publisher

Settings → Scheduled Drafts: a start time, an end time, and an interval in hours.

- WP-Cron runs hourly; the plugin publishes one draft per interval, and only inside the window (site time zone).
- Priority: drafts outside the default category first, oldest first. When they run out, drafts in the default category.
- The post date is set to the moment of publishing, so the feed looks naturally paced.
- Remembers the last publish time and shows it on the settings page; logs to `debug.log` when `WP_DEBUG` is on.

## Custom Category Search

A dynamic block, **Category Search** (`ccs/category-search`), plus the `[custom_category_search]` shortcode for older content. Both render the same markup from PHP and share one front-end script.

![Category Search on the front end](docs/category-search-front.png)

- **Block:** `block.json` (apiVersion 3), server-side `render.php`, editor preview with Inspector controls for the placeholder and the "nothing found" text; supports align, spacing and colors.
- **REST endpoint** `GET /wp-json/ccs/v1/search?q=…`: public and read-only (no nonce, so it works behind page caching), `q` is validated (3+ characters) and sanitized by the REST API.
- **Synonyms:** a "Synonyms" field on the category add/edit screens (term meta `category_synonyms`, one per line, nonce + `edit_term` check). "kitty" and "kitten" both lead to "Cats"; a synonym match shows the word the visitor typed.
- **Front end without jQuery:** debounced `fetch` with `AbortController` (stale responses are dropped), several boxes per page, results built with `textContent`, combobox/listbox ARIA, arrow keys, Enter and Escape.
- **Styles in Sass**, accent color via the `--ccs-accent` custom property.
- Works with any taxonomy:

```php
add_filter( 'custom_category_search_taxonomy', fn() => 'product_cat' ); // WooCommerce product categories
```

![The block in the editor](docs/category-search-editor.png)

## Category Autocomplete

For sites with thousands of categories, where scrolling the checkbox list is not an option.

**Block editor:** a "Quick category" panel in the post sidebar, written in React with `@wordpress/*` packages.

![Quick category panel](docs/quick-category-panel.png)

- Type a few letters: matching categories appear (most used first); click one to assign it.
- Press Enter: an exact match is assigned; otherwise the category is created and assigned in one step.
- Data goes through `@wordpress/core-data` (`getEntityRecords`, `saveEntityRecord`) and the core REST API, so WordPress itself checks capabilities; the "Add new" button only shows to users who can create categories. Errors appear as editor snackbars.
- Hidden on post types without categories.

**Classic editor:** jQuery UI autocomplete on the "Add New Category" field (an existing category gets checked, a new name gets created through WordPress's own "Add" button). AJAX endpoints check a nonce and the `edit_posts` capability.

## Development

The block editor code lives in `*/src` and is built with [`@wordpress/scripts`](https://developer.wordpress.org/block-editor/reference-guides/packages/packages-scripts/) (webpack, Babel, Sass). Built files in `*/build` are committed, so each plugin folder works as a drop-in.

```bash
npm install
npm run build      # both plugins
npm run start:search   # watch mode, also start:autocomplete
npm run lint:js
```

---

**Requirements:** PHP 7.4+. WordPress 6.3+ for Category Search, 6.6+ for Category Autocomplete, 5.0+ for the other two. **License:** GPLv2 or later.

Author: Dmytro Kruhlov, WordPress developer.
