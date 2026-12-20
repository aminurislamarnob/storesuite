# Managing Brands in StoreSuite

Brands let you group products by their maker or label — Adidas, Apple, IKEA — so shoppers can browse "everything by this brand." If you sell across many labels, brands make your store far easier to shop.

To manage them, open **Products → Brands** in the left sidebar.

---

## The Brands List

![Brands list](screenshots/screenshot-12.png)

Every brand you've created appears here.

| Column | What it tells you |
|--------|-------------------|
| **Image** | The brand's logo or thumbnail, if set |
| **Name** | The brand's name |
| **Description** | A short description of the brand |
| **Parent** | A parent brand, if this one nests under another (a dash means top-level) |
| **Slug** | The URL-friendly version of the name |
| **Count** | How many products are assigned to this brand |

### Finding and managing brands

- Use the **Search Brand** box to filter by name.
- Click the **⋯** menu at the end of a row to **Edit** or **Delete** a brand.
- Tick the checkboxes and use **Bulk actions → Apply** to act on several brands at once.
- Click **Columns** to choose which columns you see. StoreSuite remembers it for your account.

---

## Adding a New Brand

![Add New Brand](screenshots/screenshot-13.png)

Click **+ Add Brand** at the top right and fill in the short form:

- **Brand Name** *(required)* — the label shoppers see, like "Adidas."
- **Slug** — the URL-friendly version. Leave it blank to have one generated from the name.
- **Parent Brand** — nest this brand under another, or leave it top-level.
- **Brand Description** — an optional blurb about the brand.
- **Brand Image** — upload the brand's logo or a representative image.

Click **Add Brand** to save, or **Back** to return without saving.

---

## Editing a Brand

Choose **Edit** from a brand's **⋯** menu to open the same form pre-filled with its details, then save your changes.

---

## Search Engine Settings (Yoast SEO)

You can set how a brand's storefront page appears in search results and link previews. For example, a clear title and description can help shoppers find products from a particular brand.

Open **Products → Brands**, then click **+ Add Brand** or choose **Edit** from the **⋯** menu. Scroll to **SEO (Yoast)** below the brand details. The card appears when Yoast SEO is active and **Show SEO settings** is enabled for product brands in Yoast.

### SEO

![Yoast SEO tab with the Google preview for Pine & Peak](screenshots/yoast-seo.png)

- Enter a **Focus keyphrase** to tell Yoast which search phrase you're targeting.
- Fill in **SEO title** and **Meta description** to customize the search snippet. Leave either field blank to use Yoast's site-wide template for product brands.
- Click **Insert variable** or type `%` in a supported field to insert values like the brand name or site title. Switch **Google preview** between **Mobile** and **Desktop** to check how the snippet could look. Search engines can choose different snippet text.
- If you see **Generate with AI**, you can review a suggested title or description before inserting it. The button is available when StoreSuite AI generation is enabled for these fields.

### Social

![Yoast Social tab for Pine & Peak](screenshots/yoast-social.png)

Choose **Select image** and add a **Social title** and **Social description** to customize the preview people see when they share the brand page. Use **X appearance** to set a separate preview for X. When both sections are available, leaving the X fields blank lets X use the main social settings. Yoast's social settings control which sections appear.

### Advanced

![Yoast Advanced tab with search visibility set to No](screenshots/yoast-advanced.png)

Yoast controls who can see the **Advanced** tab. Under **Allow search engines to show this page in search results?**, choose the first option to use the current Yoast default for product brands, **Yes** to allow indexing, or **No** to ask search engines to exclude this brand page from results (`noindex`). Shoppers can still open the page directly.

Use **Canonical URL** when another URL is the preferred version of the same page. Leave it blank to use the brand's own URL. If Yoast breadcrumbs are enabled, **Breadcrumbs Title** changes the label for this brand in breadcrumb trails that use Yoast.

### Where your changes appear

Save the brand using the form's save button. Yoast uses the saved SEO title for the storefront page's browser tab and publishes the description, social preview details, and search visibility settings in the page's metadata. Those settings apply to the brand page itself. To change the visible heading and description on the storefront, edit the brand's name and description in the main form.

StoreSuite and the Yoast SEO panel in WordPress admin share the same saved settings. Values you save in either editor appear when you reopen the other.

---

## Assigning Products to a Brand

You don't set brands from this page — you attach them while editing a product. On the product form, the **General information** panel has a **Brand** selector. As you assign products, the **Count** here climbs to match.

> **Tip:** Add a logo as the **Brand Image**. Many themes show it on the brand's page and next to products, and it makes your store look far more polished.
