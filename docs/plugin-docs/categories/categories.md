# Organizing Products with Categories in StoreSuite

Categories are how you group your products so shoppers can browse — "Clothing," "Accessories," "Decor," and so on. They can nest, too: a broad **Clothing** category can hold **Hoodies**, **Tshirts**, and **Joggers** underneath it.

To manage them, open **Products → Categories** in the left sidebar.

---

## The Categories List

![Categories list](screenshots/screenshot-10.png)

Every category in your store is listed here, with sub-categories shown indented under their parent (you'll see a dash, like *— Accessories*, to mark the nesting).

| Column | What it tells you |
|--------|-------------------|
| **Image** | The category's thumbnail, if you've set one |
| **Name** | The category's name |
| **Description** | A short description, if added |
| **Parent** | The category it sits under (a dash means it's top-level) |
| **Slug** | The URL-friendly version of the name |
| **Count** | How many products are filed in this category |

### Finding and managing categories

- Use the **Search Category** box to filter the list by name.
- Click the **⋯** menu at the end of a row to **Edit** or **Delete** a category.
- Select rows with the checkboxes and use **Bulk actions → Apply** to act on several at once.
- Click **Columns** to choose which columns you see. StoreSuite remembers it for your account.

> **Tip:** The **Count** column is a quick health check — a category showing **0** has no products in it yet, so shoppers browsing to it will find an empty page.

---

## Adding a New Category

![Add New Category](screenshots/screenshot-11.png)

Click **+ Add Category** at the top right. The form is short and friendly:

- **Category Name** *(required)* — what shoppers see, like "Winter Coats."
- **Slug** — the URL-friendly version of the name. Leave it blank and StoreSuite builds one from the name automatically.
- **Select Parent Category** — choose a parent to nest this category underneath, or leave it top-level.
- **Category Description** — an optional blurb; some themes show this at the top of the category page.
- **Display Type** — how the category page presents itself (Default, products, subcategories, or both).
- **Category Image** — upload a thumbnail to represent the category.

Click **Add Category** to save, or **Back** to return without saving.

---

## Editing a Category

Choose **Edit** from a category's **⋯** menu. It's the same form, pre-filled with the current details — change what you need and save.

---

## Search Engine Settings (Yoast SEO)

You can set how a category's storefront page appears in search results and link previews. For example, a clear title and description can help shoppers find the products in a category.

Open **Products → Categories**, then click **+ Add Category** or choose **Edit** from the **⋯** menu. Scroll to **SEO (Yoast)** below the category details. The card appears when Yoast SEO is active and **Show SEO settings** is enabled for product categories in Yoast.

### SEO

![Yoast SEO tab with the Google preview for Trail Gear](screenshots/yoast-seo.png)

- Enter a **Focus keyphrase** to tell Yoast which search phrase you're targeting.
- Fill in **SEO title** and **Meta description** to customize the search snippet. Leave either field blank to use Yoast's site-wide template for product categories.
- Click **Insert variable** or type `%` in a supported field to insert values like the category name or site title. Switch **Google preview** between **Mobile** and **Desktop** to check how the snippet could look. Search engines can choose different snippet text.
- If you see **Generate with AI**, you can review a suggested title or description before inserting it. The button is available when StoreSuite AI generation is enabled for these fields.

### Social

![Yoast Social tab for Trail Gear](screenshots/yoast-social.png)

Choose **Select image** and add a **Social title** and **Social description** to customize the preview people see when they share the category page. Use **X appearance** to set a separate preview for X. When both sections are available, leaving the X fields blank lets X use the main social settings. Yoast's social settings control which sections appear.

### Advanced

![Yoast Advanced tab with search visibility set to No](screenshots/yoast-advanced.png)

Yoast controls who can see the **Advanced** tab. Under **Allow search engines to show this page in search results?**, choose the first option to use the current Yoast default for product categories, **Yes** to allow indexing, or **No** to ask search engines to exclude this category page from results (`noindex`). Shoppers can still open the page directly.

Use **Canonical URL** when another URL is the preferred version of the same page. Leave it blank to use the category's own URL. If Yoast breadcrumbs are enabled, **Breadcrumbs Title** changes the label for this category in breadcrumb trails that use Yoast.

### Where your changes appear

Save the category using the form's save button. Yoast uses the saved SEO title for the storefront page's browser tab and publishes the description, social preview details, and search visibility settings in the page's metadata. Those settings apply to the category page itself. To change the visible heading and description on the storefront, edit the category's name and description in the main form.

StoreSuite and the Yoast SEO panel in WordPress admin share the same saved settings. Values you save in either editor appear when you reopen the other.

---

## A Few Friendly Tips

- **Keep it shallow.** One or two levels of nesting is plenty; deep category trees make products harder to find.
- **Name for shoppers, not for you.** "Gifts under $25" beats an internal code — categories are part of how customers navigate.
