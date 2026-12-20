# Managing Products in StoreSuite

Everything you need to sell — adding products, updating prices, tracking stock — lives in the **Products** section of your StoreSuite dashboard. No WordPress admin, no clutter. Just your catalog, in one clean view.

To get there, click **Products** in the left sidebar. It opens into **All Products**, and the sub-menu underneath gives you quick links to **Add New Product**, **Categories**, **Brands**, **Tags**, and **Attributes**.

---

## The Products List

![All Products](screenshots/screenshot-4.png)

This is your home base. Every product in your store appears here in a simple table, and each row tells you the essentials at a glance:

| Column | What it tells you |
|--------|-------------------|
| **Image** | The product's main photo (a placeholder shows if you haven't added one yet) |
| **Name** | The product title — click it to jump straight into editing |
| **Category** | Which categories the product belongs to |
| **Status** | Whether it's **Online** (live on your store), **Draft**, **Pending Review**, or **Private** |
| **SKU** | Your stock-keeping unit, if you've set one |
| **Stock** | A colored badge — **In Stock**, **Out of Stock**, or **On Backorder** |
| **Price** | The current price — if the product is on sale, you'll see the old price crossed out next to the new one |
| **Type** | Simple, Variable, and so on |

At the bottom you'll see how many products you have in total (for example, *"Showing 1 to 8 of 20"*) along with page numbers to move through your catalog.

The buttons above the list are **Add Product**, **Import**, **Export**, **Saved filters**, **Columns**, and **Filter**. On most screens all but the first show only an icon to save space. Hover over one to see its name.

### Finding a product fast

Type a product name into the **Search Product** box at the top and press Enter. The list narrows to matching products right away. Any filters and sorting you've set stay in place.

### Sorting the list

Click the **Name**, **SKU**, **Stock**, or **Price** heading to sort by it. The first click sorts from low to high (or A to Z), the second turns it around, and the arrow in the heading shows which way you're looking.

- Products without a value, such as a product with no SKU or no tracked quantity, come last either way.
- A Variable product is placed by its lowest price when you sort up, and by its highest when you sort down.

To sort by the date a product was created, use **Sort by** in the **Filter** panel. On a phone, that panel is where all sorting lives.

### Quick actions on any product

![Row actions menu](screenshots/screenshot-5.png)

Click the **⋯** (three dots) at the right end of any row to open a small menu:

- **View** — opens the product page on your live store, so you can see exactly what customers see.
- **Edit** — opens the full editing screen.
- **Quick edit** — change the basics right from the list without leaving the page.
- **Duplicate** — makes a copy of the product and opens it for editing. The copy is a draft named after the original with *(Copy)* at the end, and it gets its own SKU, so nothing goes live until you're ready.
- **Delete** — moves the product to trash.

### Changing a value right in the list

![Editing a price in the Products list](screenshots/screenshot-82.png)

For a single quick change, you don't need to open anything. Click the pencil in the **Status**, **SKU**, **Stock**, or **Price** column (or click the value itself), change it, and press Enter or click **Save**. Press Escape to leave it as it was.

| Column | What you can change |
|--------|---------------------|
| **Status** | **Online**, **Draft**, **Pending Review**, or **Private** |
| **SKU** | The product's SKU. It has to be unique in your store, or empty |
| **Stock** | The quantity when the product tracks its own stock, otherwise its stock status |
| **Price** | The regular price and the sale price together. The sale price must be lower than the regular one. Sale dates stay as they are |

The row updates as soon as it's saved. If something isn't right, such as a SKU another product already uses, a message tells you and the old value stays.

A pencil only appears where a value can be changed this way. A Variable product's price and stock belong to its variations, and a scheduled product keeps its status until you open it, so edit those on the product's own page.

> **Tip:** Clicked Save too soon? With the **Edit History** module on, every one of these edits can be undone with one click. See [Edit History](../edit-history/edit-history.md).

### Doing things in bulk

Need to update many products at once? Tick the checkboxes on the left of the rows you want, then choose from the **Bulk actions** dropdown above the table:

- **Edit** — change shared details across all selected products in one go.
- **Move to Trash** — remove several products at once.
- **Export** — download the selected products as a file.

Pick your action and click **Apply**. The **Export** button above the list exports your products without ticking any.

### Bringing products in from a file

Next to **Export** you'll find the **Import** button. It opens a step-by-step wizard that turns a CSV file into products — perfect for moving a catalog over from another store, adding a supplier's list, or updating prices in bulk.

It's a guide of its own: see [Importing Products from a CSV](../product-import/product-import.md).

### Choosing which columns you see

![The Columns menu](screenshots/screenshot-83.png)

Not using SKUs? Click **Columns** and untick what you don't need. The list changes straight away, and StoreSuite remembers your choice for this list whenever you sign in, on any device. Your teammates keep their own view.

**Name** always stays, and so do the checkboxes and the **⋯** menu. **Show all columns** brings everything back.

The same menu is on the Orders, Coupons, Categories, Tags, and Brands lists.

---

## Filtering Your Products

![Product filters](screenshots/screenshot-6.png)

When your catalog grows, scrolling isn't fun anymore. Click the **Filter** button at the top right and a panel slides in from the side with these ways to narrow things down:

- **Filter by category** — show only products from a specific category.
- **Filter by product type** — only Simple products, only Variable, and so on.
- **Filter by stock status** — quickly find everything that's out of stock or on backorder. Great for restock day.
- **Filter by brand** — show products from a single brand.
- **Filter by status** — for example, only the drafts you still have to finish.
- **Created from** / **Created to** — products added in a period. Fill in both, or leave one open.
- **Minimum price** / **Maximum price** — products in a price range. A Variable product is included when any part of its price range fits.
- **Sort by** and **Sort direction** — the order of the list: by name, date created, price, SKU, or stock.

You can combine filters — for example, *out-of-stock products in the Clothing category*. Once you've made your picks, click **Filter Products**. To go back to seeing everything, hit **Reset**.

Your filters stay on while you search, sort, and move through the pages. They're part of the page's address too, so you can bookmark a filtered list or send the link to a teammate.

### Saving filters you use often

![The Saved filters menu on the Products list](screenshots/screenshot-84.png)

Set the same filters every Monday? Save them once and they're a click away:

1. Filter, search, or sort the list the way you want it.
2. Click **Saved filters**, type a **Name**, and click **Save current filters**.

From then on, open **Saved filters** and click the name. The one you're looking at has a check mark, and the **✕** next to a name deletes it straight away.

Saved filters belong to your own account, so your teammates don't see them and you find them on every device you sign in on. You can keep up to 20 for each list. They hold your filters, search, and sorting, but not which columns are shown. The [Orders list](../orders/orders.md) has the same menu.

### Searching with AI

![The AI search box above the Products list](screenshots/screenshot-85.png)

Rather say what you're after than set filters one by one? Type it into the box above the list, for example *out-of-stock hoodies under $60*, and click **Search with AI**. StoreSuite turns your sentence into the same filters you'd set by hand, then shows the filtered list. Open **Filter** to see what it picked and adjust anything you like, or save the result under **Saved filters**.

It can set these, and only these:

- The search text
- Category, brand, and product type
- Stock status and product status
- Lowest and highest price
- The dates a product was created between
- The sorting: by name, date created, price, SKU, or stock

It picks from your store's own categories and brands, and you can ask in any language. There's no filter for things like *our best sellers*. When nothing in your sentence fits a filter, a message says so and the list stays as it was. As with any AI answer, glance at the result before you act on it.

**You need an AI provider for this.** The box only appears when your site runs WordPress 7.0 or newer and a provider is connected under **Settings → Connectors** in the WordPress admin. Your sentence and the names of your categories and brands go to that provider; your products and customers don't. An administrator can hide the box with **AI product search** under **WooCommerce → StoreSuite → Settings → AI**.

---

## Adding a New Product

![Add New Product — details](screenshots/screenshot-7.png)

Click **+ Add Product** at the top of the products list (or **Add New Product** in the sidebar). You'll land on a clean form that walks you through everything, top to bottom. Only one field is truly required — the title — so you can start simple and fill in the rest as you go.

### The basics

- **Product Title** *(required)* — the name customers will see.
- **Permalink** — the web address for the product. Leave it blank and it's created automatically from the title.
- **Product Description** — the full story of your product, with a formatting toolbar for bold, lists, links, and more.
- **Product Short Description** — the brief summary that appears near the top of the product page.
- **Product Image** and **Product Gallery Images** — upload the main photo and any extra shots.

> **Tip:** See the **Generate with AI** buttons beside the title, descriptions, and images? StoreSuite can draft your product copy and even create images for you — a real head start when you're adding a lot of products. You control which of these AI buttons appear (and how they write) under **WooCommerce → StoreSuite → AI**.

### General information (right-hand panel)

- **Type** — **Simple** for a single product, or **Variable** if it comes in options like sizes or colors (choosing Variable lets you build variations from your attributes).
- **Virtual** / **Downloadable** — toggle these on for non-physical products, like a service or a file.
- **Status** — **Publish** to go live, or save it as a draft for later.
- **Brand** and **Tags** — file the product under a brand and add tags to help shoppers find it.
- **Enable Reviews?** — decide whether customers can leave reviews.

### Pricing

![Pricing and inventory](screenshots/screenshot-8.png)

- **Regular Price** — the normal price.
- **Sale Price** — a lower price for a promotion. **Schedule** lets you set start and end dates so the sale turns on and off by itself.
- **Cost of goods** — what the item costs you, used for profit reporting.

### Inventory

- **SKU** — your internal stock-keeping code.
- **GTIN, UPC, EAN, or ISBN** — a barcode or global product number, if you use one.
- **Enable product stock management** — turn this on to track exact quantities; StoreSuite then counts stock down with each sale.
- **Stock Status** — In stock, out of stock, or on backorder.
- **Limit Purchases to 1 Item Per Order?** — handy for limited or one-per-customer items.

### Shipping, linked products, and attributes

![Shipping, linked products, attributes](screenshots/screenshot-9.png)

- **Shipping** — **Weight**, **Dimensions** (length, width, height), and a **Shipping Class** for grouping items with similar shipping costs.
- **Linked Products** — set **Upsells** (nicer alternatives shown on the product page) and **Cross-sells** (add-ons suggested at checkout).
- **Attributes** — add characteristics like size or color. Pick an existing attribute and click **Add Attribute**, or build a one-off with **+ New custom attribute**. Attributes are also what power variations on a Variable product.

### Others

At the very bottom, the **Others** box holds the finishing touches: **Catalog Visibility** (where the product shows up), **Menu Order** (its sort position), a **Mark this product as featured** toggle, an **Available for POS** toggle, and a **Purchase Note** shown to the customer after they buy.

### Custom fields from ACF

If your site uses the **Advanced Custom Fields** plugin and a field group is assigned to products, that group shows up as its own box right below **Others** — one box per group, titled after the group, with the same labels, instructions and required markers your ACF setup defines. Fill them in like any other field; the values are stored through ACF, so they appear in the ACF box in wp-admin too (and the other way round).

![An ACF field group on the product form](screenshots/screenshot-49.png)

![More field types: editor, image and an unsupported field](screenshots/screenshot-50.png)

**Field types you can edit here:** Text, Text Area, Number, Range, Email, URL, Password, Color Picker, Select (single and multiple), Checkbox, Radio Button, Button Group, True / False, Date Picker, Date Time Picker, Time Picker, WYSIWYG Editor and Image. Message and Separator fields show up as the layout your site owner arranged.

Any other field type — including the ACF Pro types such as Repeater, Gallery or Relationship — shows a short *"can't be edited here"* note instead of an input. Its value is left exactly as it is; edit it in the WordPress admin when you need to.

A few things work a little differently from wp-admin, on purpose:

- **Which groups appear** follows the ACF location rules, checked when the form loads. A group limited to one category shows up on the edit form of a product in that category. On **Add New Product** only the product type is known yet, so category-based groups appear after the first save.
- **Dates and times** are always shown in ISO style (`2026-12-24`, `18:45`) no matter which display format the group uses. A Date Picker opens the same calendar as the sale-price dates.
- **Password fields** never show the stored value. Leave one blank to keep what's there; type something to replace it. A required password still has to be filled in when there is nothing stored yet, such as when adding a product.
- **Conditional logic** works as in wp-admin: dependent fields appear and disappear as you change the controlling field, and hidden fields keep their stored values.
- **Required fields** are checked when you save, just like the product title: an empty one gets a red border and a message right under it, and nothing is saved until you fill it in.
- **Other rules and limits** (a number out of range, an invalid email, …) are checked by ACF on save. If something fails, the error dialog lists each field with ACF's own message and nothing is saved until you fix it.
- **Settings that are ignored:** the "Stylised UI" and AJAX options on Select, the "Toggle all" checkbox option, the "Other" choice on Radio, the on/off text on True / False, image size and dimension limits, and the group's position and style options.

Not seeing the box at all? An administrator can turn the feature on and off under **StoreSuite → Settings → General**.

When everything looks right, click **Add Product** to save. **Back** returns you to the list without saving.

---

## Search Engine Settings (Yoast SEO)

If your store uses the **Yoast SEO** plugin, an **SEO (Yoast)** box appears at the bottom of the product form’s main column, below **Others** and any ACF field groups. It lets you decide how the product looks in Google and when it's shared on social media — the same settings your site admin sees in the WordPress admin, without leaving your dashboard. If Yoast SEO isn't installed, the box isn't shown and nothing else changes.

Everything here is optional. Leave a field blank and your store's site-wide SEO settings are used instead.

### The SEO tab

![SEO tab with Google preview](screenshots/yoast-seo-preview.png)

- **Focus keyphrase** — the search term you'd like this product to be found for, like "blue widget". In the **Desktop** preview its words are shown in bold, the way Google highlights what someone searched for.
- **Google preview** — a live picture of your product as a search result. It updates as you type, and it follows the product's title, permalink, and short description too. Flip the **Mobile / Desktop** switch to see both layouts.
- **SEO title** — the blue headline in the search result. The greyed-out text in the empty field is your store's default pattern, so you know what you'll get if you leave it alone.
- **Meta description** — the short text under the headline. If you leave it blank, the preview shows what Google is likely to pick instead.
- **Mark as cornerstone content** — switch this on for the handful of products that matter most to your store. (You'll only see it if the feature is enabled in Yoast.)

The coloured bar under each field tells you whether the length works. **Green** is good. **Orange** means the description is on the short or long side — aim for roughly 120 to 156 characters. **Red** means the title is too wide to fit, or there's no description at all. Cornerstone products are held to a stricter standard, so a short description shows red instead of orange.

#### Inserting variables

![Insert variable menu](screenshots/yoast-insert-variable.png)

Variables are placeholders that fill themselves in — `%%title%%` becomes the product's name, `%%sitename%%` your store's name, `%%sep%%` the separator your site uses. They save you retyping, and they stay correct if the product is renamed later.

Click **Insert variable** next to the SEO title or meta description and pick from the list, or type **%** in the field and keep typing to narrow it down. The most useful ones — **Site title**, **Title**, and **Separator** — are at the top. The preview shows the finished result straight away.

#### Letting AI draft it

![Generate button and AI suggestion with counter](screenshots/screenshot-53.png)

If your store has AI set up (see the **AI** tab in settings), a **Generate with AI** button sits next to **Insert variable** on the SEO title, meta description, and every social title and description — the same helpers Yoast offers in the WordPress admin.

Click it and StoreSuite writes a suggestion from what's already on the form: the product title, its descriptions, and your **Focus keyphrase**, which it works in naturally. It knows which field it's writing for, so an SEO title comes out short and search-friendly while a social description reads like something worth sharing.

The suggestion opens in a small window where you can edit it. A counter underneath shows the length against the target for that field — for example **52 / 60** — and turns red if you go over. **Regenerate** asks for a different take (use the **‹ ›** arrows to compare), and **Insert** drops it into the field, where the Google preview and length bar update straight away.

Two things to know:

- The AI never adds your store name or variables. If you want ` - Your Store` on the end of an SEO title, add `%%sep%% %%sitename%%` with **Insert variable** after inserting.
- Generation needs a product title or short description to work from, so fill one of those in first.

> **Tip:** Set the **Focus keyphrase** before you click **Generate** — it's the single biggest influence on what comes back.

### The Social tab

![Social tab](screenshots/screenshot-51.png)

This controls how the product looks when someone shares its link. There are two blocks:

- **Social media appearance** — used by Facebook, WhatsApp, LinkedIn, and most other places a link gets shared.
- **X appearance** — only needed if you want the product to look different on X. Leave it untouched and X uses the social media appearance settings too.

Each block has the same three settings:

- **Image** — click **Select image** to choose one from your media library. **Replace image** swaps it and **Remove image** clears it. Leave it empty to share the product's own image.
- **Title** and **Description** — leave these blank to reuse your SEO title and meta description. **Insert variable** works here as well.

A block only appears if it's switched on in your site's Yoast settings. If both are off, the tab is hidden.

### The Advanced tab

![Advanced tab](screenshots/screenshot-52.png)

These are the powerful ones, so tread carefully:

- **Allow search engines to show this product in search results?** — choose **No** to keep a product out of Google. The first option follows your store's default for products and tells you what that currently is — for example **Yes (current default for Products)**.
- **Should search engines follow links on this product?** — almost always **Yes**.
- **Meta robots advanced** — extra instructions for search engines. **No Image Index** keeps the product's images out of image search, **No Archive** stops search engines offering a saved copy of the page, and **No Snippet** hides the text preview under the result. Most products need none of these.
- **Breadcrumbs Title** — a shorter name to use in breadcrumb trails. Leave blank to use the product title.
- **Canonical URL** — only fill this in when the same product lives at another address that search engines should treat as the original. Leave blank to use the product's own link.

> **Tip:** Don't see the **Advanced** tab? That's deliberate. A wrong setting here can make a product vanish from search results, so Yoast reserves it for administrators and editors by default — exactly as it does in the WordPress admin. Your site admin can open it up to shop managers from Yoast's settings if they'd like you to have it.

One thing to know: StoreSuite saves your SEO settings, but it doesn't run Yoast's content analysis. The coloured SEO and readability scores your admin sees in the WordPress admin won't refresh until the product is next opened there. What search engines and social networks see is always up to date.

---

## Editing an Existing Product

Click a product's name in the list, or choose **Edit** from its **⋯** menu. The edit screen is the same form as Add New Product, pre-filled with the product's current details — change what you need and save. For a Variable product, you'll also see a **Variations** area where you manage each combination (size, color, and so on) with its own price and stock.

---

## A Few Friendly Tips

- **Start rough, refine later.** Only the title is required — save a draft and come back to flesh it out.
- **Change prices and stock right in the list.** Clicking the value is the fastest way to bump a price or mark something out of stock. **Quick edit** is there when you want to change several details at once.
- **Copy instead of starting over.** Adding the same jacket in another fabric? **Duplicate** the first one and change what's different.
- **Let AI do the first draft.** Generate a description, then edit it to sound like you — much faster than a blank page.
