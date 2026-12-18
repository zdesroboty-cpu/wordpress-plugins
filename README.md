# WordPress plugins

Small, focused WordPress plugins I wrote for **[memarium.fun](https://memarium.fun)**, a WordPress archive of ~6,500 image posts and ~4,000 categories, and later generalized so they work on any site. Each plugin is a single folder: drop it into `wp-content/plugins/` and activate.

| Plugin | What it does |
|---|---|
| [Auto Draft from Media](auto-draft-from-media/) | Every image uploaded to the Media Library becomes a draft post with that image as the featured image. Title = original file name; categories can be set right in the file name. |
| [Scheduled Drafts Publisher](scheduled-drafts-publisher/) | Publishes the oldest draft every N hours inside a daily time window. Categorized drafts go first, "Uncategorized" ones wait. |
| [Custom Category Search](custom-category-search/) | Front-end live search over categories **with synonyms**, via a shortcode. |
| [Category Autocomplete](category-autocomplete/) | Autocomplete for the "Add New Category" field in the classic editor: picks an existing category or creates a new one. |

Together they form a content pipeline: bulk-upload images → drafts appear automatically → an editor assigns categories (with autocomplete) → drafts go live on a steady schedule → visitors find posts through synonym-aware category search.

---

## Auto Draft from Media

Hooks into `add_attachment`. For JPG, PNG, GIF and WebP uploads it creates a draft post and sets the image as its featured image.

- **Title from the original file name.** WordPress sanitizes stored file names, so the plugin reads the name from the upload request (`$_FILES`) and falls back to the stored one.
- **Categories in the file name:** `Monday morning&12,34.jpg` → title "Monday morning", categories 12 and 34. Unknown IDs are ignored.
- **Filters:**
  - `adfm_mime_types` changes which MIME types trigger a post.
  - `adfm_post_args( $args, $attachment_id )` changes post type, status or author, or returns `false` to skip.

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

Shortcode: `[custom_category_search placeholder="I'm looking for…" no_results="Nothing found."]`

- Searches category names **and synonyms** stored in the term meta `category_synonyms` (one per line), so "cat", "kitty" and "kitten" can all lead to the same category.
- One result per category; a synonym match shows the synonym the visitor typed.
- Debounced AJAX (250 ms, 3+ characters), dropdown closes on an outside click; output is escaped.
- Works with any taxonomy:

```php
add_filter( 'custom_category_search_taxonomy', fn() => 'product_cat' ); // WooCommerce product categories
```

## Category Autocomplete

For sites with thousands of categories, where scrolling the checkbox list is not an option. Adds jQuery UI autocomplete to the classic editor's "Add New Category" field:

- an existing category gets checked;
- a new name gets created through WordPress's own "Add" button.

AJAX endpoints check a nonce and the `edit_posts` capability.

---

**Requirements:** WordPress 5.0+, PHP 7.4+. **License:** GPLv2 or later.

Author: Dmytro Kruhlov, WordPress developer.
