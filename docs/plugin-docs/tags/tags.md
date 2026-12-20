# Tagging Products in StoreSuite

Tags are quick, flexible labels you stick on products to describe them across categories — "Bestseller," "Eco-Friendly," "New Arrival," "On Sale." Where categories are the main structure of your store, tags are the loose keywords that help shoppers (and you) find related items fast.

To manage them, open **Products → Tags** in the left sidebar.

---

## The Tags List

![Tags list](screenshots/screenshot-14.png)

All your tags are listed here, in a flat list — unlike categories and brands, tags don't nest.

| Column | What it tells you |
|--------|-------------------|
| **Name** | The tag's name |
| **Description** | A short description of what the tag means |
| **Slug** | The URL-friendly version of the name |
| **Count** | How many products carry this tag |

### Finding and managing tags

- Use the **Search Tag** box to filter by name.
- Click the **⋯** menu at the end of a row to **Edit** or **Delete** a tag.
- Tick the checkboxes and use **Bulk actions → Apply** to act on several at once.
- Click **Columns** to choose which columns you see. StoreSuite remembers it for your account.
- If you have many tags, page controls at the bottom let you move through them.

---

## Adding a New Tag

![Add New Tag](screenshots/screenshot-15.png)

Click **+ Add Tag** at the top right. The form couldn't be simpler:

- **Tag Name** *(required)* — the label, like "Bestseller."
- **Slug** — the URL-friendly version. Leave it blank to have one generated from the name.
- **Tag Description** — an optional note describing the tag.

Click **Add Tag** to save, or **Back** to return without saving.

---

## Editing a Tag

Choose **Edit** from a tag's **⋯** menu to open the same form pre-filled, then save your changes.

---

## Search Engine Settings (Yoast SEO)

You can set how a tag's storefront page appears in search results and link previews. For example, a clear title and description can help shoppers discover products that share a tag.

Open **Products → Tags**, then click **+ Add Tag** or choose **Edit** from the **⋯** menu. Scroll to **SEO (Yoast)** below the tag details. The card appears when Yoast SEO is active and **Show SEO settings** is enabled for product tags in Yoast.

### SEO

![Yoast SEO tab with the Google preview for Weekend Essentials](screenshots/yoast-seo.png)

- Enter a **Focus keyphrase** to tell Yoast which search phrase you're targeting.
- Fill in **SEO title** and **Meta description** to customize the search snippet. Leave either field blank to use Yoast's site-wide template for product tags.
- Click **Insert variable** or type `%` in a supported field to insert values like the tag name or site title. Switch **Google preview** between **Mobile** and **Desktop** to check how the snippet could look. Search engines can choose different snippet text.
- If you see **Generate with AI**, you can review a suggested title or description before inserting it. The button is available when StoreSuite AI generation is enabled for these fields.

### Social

![Yoast Social tab for Weekend Essentials](screenshots/yoast-social.png)

Choose **Select image** and add a **Social title** and **Social description** to customize the preview people see when they share the tag page. Use **X appearance** to set a separate preview for X. When both sections are available, leaving the X fields blank lets X use the main social settings. Yoast's social settings control which sections appear.

### Advanced

![Yoast Advanced tab with search visibility set to No](screenshots/yoast-advanced.png)

Yoast controls who can see the **Advanced** tab. Under **Allow search engines to show this page in search results?**, choose the first option to use the current Yoast default for product tags, **Yes** to allow indexing, or **No** to ask search engines to exclude this tag page from results (`noindex`). Shoppers can still open the page directly.

Use **Canonical URL** when another URL is the preferred version of the same page. Leave it blank to use the tag's own URL. If Yoast breadcrumbs are enabled, **Breadcrumbs Title** changes the label for this tag in breadcrumb trails that use Yoast.

### Where your changes appear

Save the tag using the form's save button. Yoast uses the saved SEO title for the storefront page's browser tab and publishes the description, social preview details, and search visibility settings in the page's metadata. Those settings apply to the tag page itself. To change the visible heading and description on the storefront, edit the tag's name and description in the main form.

StoreSuite and the Yoast SEO panel in WordPress admin share the same saved settings. Values you save in either editor appear when you reopen the other.

---

## Assigning Tags to Products

You attach tags while editing a product — the **General information** panel on the product form has a **Tags** selector where you can add several at once. As you tag products, the **Count** on this page keeps pace.

> **Tip:** Tags are perfect for cross-cutting themes that don't fit your category tree — "Gift Idea," "Handmade," "Limited Edition." Use them to build handy shop pages like "all bestsellers" without reorganizing your categories.
