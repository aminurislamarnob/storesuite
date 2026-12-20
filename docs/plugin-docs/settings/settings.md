# StoreSuite Settings (Admin)

While your team works in the frontend dashboard, *you* control how that dashboard looks and behaves from one tidy settings page in the WordPress admin.

To find it, log in to WordPress and go to **WooCommerce → StoreSuite**. The top bar has three tabs — **Settings**, **Modules**, and **Changelog**.

Inside **Settings**, one unified left sidebar organizes both core settings (**General**, **Appearance**, **Pagination**, **AI**, and **Notifications**) and settings for any active modules (**Customers**, **Edit History**, **Inventory**, and **Team**). On narrow screens, the sidebar switches to a compact section dropdown.

> Up in the top-right corner you'll also find a **Documentation** button (which brings you to guides like this one) and a **Support Me** button if StoreSuite is making your life easier and you'd like to say thanks.

---

## General — the foundations

![General Settings in the unified Settings sidebar](screenshots/screenshot-66.png)

This is where you set up the basics: which page hosts the dashboard, what branding it carries, and who's allowed into the WordPress admin.

### Select Dashboard Page

StoreSuite creates a dashboard page for you automatically when you activate the plugin, but if you ever want the dashboard to live somewhere else, pick any page here. The chosen page becomes the home of the entire frontend dashboard — products, orders, and all.

### Dashboard sidebar logo

Upload your own logo and it appears at the top of the dashboard sidebar, replacing the plain site title. Your team (or your client) sees *their* brand, not the plugin's. The site title stays in place behind the scenes for screen readers, so accessibility doesn't suffer. Use **Replace image** to swap it or **Remove** to go back to the text title.

### Dashboard sidebar icon

The dashboard sidebar can collapse down to a slim, icon-only strip. This square icon is what shows in that collapsed state — think of it as your logo's compact cousin. If you leave it empty, StoreSuite reuses the main logo when the sidebar is collapsed.

### Dark mode versions of your logo and icon

![Light and dark slots for the sidebar logo and icon](screenshots/screenshot-48.png)

Both the logo and the icon have a **Light mode / Dark mode** switch above the image. A logo drawn for a light sidebar can disappear against a dark one, so flip to **Dark mode** and upload a light-colored version — StoreSuite swaps to it automatically whenever someone views the dashboard in dark mode.

Leave it empty and your regular image is used in both themes — perfectly fine if your logo already reads well on a dark background. See [Dark Mode](../dark-mode/dark-mode.md) for the whole picture.

### Restrict Admin Area Access

Toggle this on to **prevent shop managers from reaching the wp-admin dashboard**. They get the clean StoreSuite frontend and nothing else — no plugin settings, no theme files, nothing they could accidentally break. This is the setting that makes StoreSuite a safe hand-off for non-technical staff.

### ACF fields on the product form

![ACF fields on the product form toggle](screenshots/screenshot-51.png)

This toggle only appears when the **Advanced Custom Fields** plugin is active. It is on by default: every ACF field group assigned to products shows up as a box on the frontend add/edit product form (see *Custom fields from ACF* in the Products guide). Turn it off to hide those boxes again — handy if a field group misbehaves — and back on whenever you like. Which groups appear is decided by ACF's own location rules; there is no per-group switch here.

### SEO Provider

When both **Yoast SEO** and **Rank Math** are active on your site, a **SEO Provider** dropdown appears here so you can choose which SEO editor shows on your frontend product and taxonomy forms. Switching providers never touches either plugin's saved SEO data.

### Delete all data on uninstall

Off by default so deleting StoreSuite from the Plugins screen keeps your store settings, roles, and module data safe. Turn this on only if you want uninstalling StoreSuite to permanently drop bundled module tables, remove module options and staff roles, and clear plugin settings (third-party plugins like WooCommerce are never touched).

Click **Save Changes** when you're done with this section.

---

## Appearance — make it yours

![Appearance Settings](screenshots/screenshot-34.png)

Customize the colors used throughout the frontend dashboard. This tab has two sub-tabs — **Light Mode** and **Dark Mode** — because the dashboard comes in both.

### Light Mode

There are two ways to go:

- **Pre-defined Color Palette** — choose from ready-made palettes (StoreSuite Default, Purple, Ocean, Crimson, Forest, and more) to restyle the whole dashboard in one click.
- **Custom Color Palette** — pick individual colors to match your exact brand identity.

A live **Preview** panel on the right shows a mini version of the dashboard — buttons, sidebar, hover states — updating as you choose, so you can see the result before you save.

> **Tip:** Start from the pre-defined palette that's closest to your brand, then switch to **Custom** to fine-tune just the couple of colors that need it. Faster than building a palette from scratch.

### Dark Mode

![The Dark Mode sub-tab](screenshots/screenshot-46.png)

Anyone using the dashboard can switch themselves to dark mode with the sun/moon button in the top bar. This sub-tab decides *which* dark look your store uses. Choose one of four ready-made palettes:

- **Dark Default** — soft slate blue, the safe all-rounder
- **Soft Dark** — warmer and lower contrast, gentler for long sessions
- **Midnight Black** — near-black with crisp edges
- **Carbon** — true black, at its best on OLED screens

Unlike Light Mode, there's no custom-color option here: the dark palettes set the **neutrals** only — backgrounds, surfaces, text, and borders. Your accent color (buttons, the active sidebar item) carries straight over from your Light Mode palette, so your branding stays consistent in both themes and you don't have to build a second palette.

The preview panel updates as you click, so you can compare the four before committing. Click **Save Changes** to apply.

For the full story, including how logos swap between themes, see [Dark Mode](../dark-mode/dark-mode.md).

---

## Pagination — how much shows per page

![Pagination Settings including active module page sizes](screenshots/screenshot-67.png)

Set how many items appear on each list before it breaks into pages. There's a separate control for each area:

- **Products Per Page**
- **Orders Per Page**
- **Categories Per Page**
- **Tags Per Page**
- **Brands Per Page**
- **Coupons Per Page**

Each defaults to **10**. Turn it up if your team prefers scrolling over clicking through pages, or down to keep lists light and fast on slower connections.

Optional modules add their own page-size controls here while they're active:

- **Customers Per Page** (default **25**) when [Customer CRM](../customers/customers.md) is active.
- **Reviews Per Page** (default **20**) when [Product Reviews](../reviews/reviews.md) is active.

---

## AI — assisted content generation

![AI Settings — field toggles](screenshots/screenshot-36.png)

StoreSuite can help draft product content right on the frontend product form, and find products on the Products list from a sentence. This tab decides **where** those AI helpers appear and **how** they write.

The helpers need an AI provider connected under **Settings → Connectors** in the WordPress admin, on WordPress 7.0 or newer. Until one is connected, this section shows a link to that page instead of the switches below.

### Which fields offer AI

Toggle the **Generate with AI** helper on or off for each part of the product form:

- **Product Title**
- **Product Long description**
- **Product Short description**
- **Product featured image**
- **Product Gallery images**
- **Product Global Generate with AI button** — the header button that drafts the title and both descriptions together in one go.

Turn off any you'd rather your team write themselves.

### AI product search

**AI product search** shows a box above the Products list that turns a sentence, such as *out-of-stock hoodies under $10*, into the list's filters. It's on by default and only appears once a provider is connected. The [Products guide](../products/products.md#searching-with-ai) lists the filters it can set.

### System Instructions — steering the AI

![AI Settings — system instructions](screenshots/screenshot-37.png)

Each field has a **System Instruction** — a short brief that tells the AI how to write for that field. StoreSuite ships sensible defaults (for example, the product title brief asks for "ONE concise, compelling product title of at most 70 characters"), and you can rewrite any of them to match your store's voice:

- **Product Title System Instruction**
- **Product Long Description System Instruction**
- **Product Short Description System Instruction**
- **Product Image System Instruction** — styling guidance appended to every AI image prompt.

Leave a box empty to fall back to the built-in default. Click **Save Changes** to apply.

> **Tip:** Bake your brand voice into these instructions once — "friendly, no jargon, mention the material" — and every product your team generates comes out sounding like you, with no extra editing.

### Yoast SEO

![AI Settings — Yoast SEO block](screenshots/screenshot-54.png)

When the **Yoast SEO** plugin is active, an extra block appears here for the AI helpers on the product form's **SEO (Yoast)** card:

- **Offer AI generation for these fields** — one switch for all six SEO helpers: the SEO title, meta description, and the social and X titles and descriptions. Turn it off to hide every **Generate with AI** button on that card.
- **SEO title system instruction** and **SEO description system instruction** — the briefs behind the titles and descriptions. The defaults ask for search-friendly copy that uses your focus keyphrase, never includes the store name, and (for descriptions) ends with a call to action. Rewrite them to taste; leave one empty to go back to the default.

If Yoast SEO isn't installed, this block isn't shown.

---

## Notifications — what the bell tells you about

![Notification settings](screenshots/screenshot-47.png)

The dashboard has a notification bell in its top bar that badges new store activity. This tab decides which events are worth a notification. There are four, all on by default:

- **New order** — a customer places an order
- **New customer registration** — someone creates an account on your store
- **New product review** — a customer reviews one of your products
- **Low stock and out of stock** — an order takes a stock-managed product down to its low-stock amount, or sells its last unit

Switch off anything you don't act on individually, and it stops being recorded from that moment — it won't quietly pile up out of sight. Click **Save Changes** to apply.

Notifications go only to people who can manage WooCommerce, and each of them gets their own list and their own unread count. The full guide is [Notifications](../notifications/notifications.md).

---

## Module Settings — Customers, Edit History, Inventory, and Team

When optional modules are enabled under the **Modules** tab, their settings sections appear automatically in the same left sidebar:

- **Customers** — choose the default sort order and whether guest customers appear ([Customer CRM guide](../customers/customers.md)).
- **Edit History** — choose how many days recorded edits are kept, and can be undone ([Edit History guide](../edit-history/edit-history.md)).
- **Inventory** — manage low-stock alert emails, daily digest emails, movement logging, and log retention ([Inventory Manager guide](../inventory/inventory.md)).
- **Team** — control the activity log, log retention, maximum employee cap, welcome email subject, and `wp-admin` lockout ([Team & Permissions guide](../team/team.md)).

To turn modules on or off, switch to the **Modules** tab at the top. See [Opt-In Modules](../modules/modules.md) for the full guide.

---

## Changelog — what's new

The last tab is simply a record of what each StoreSuite release added or fixed, newest first, with a **Load more** button to walk back through older versions. Worth a look after an update to see what you've just gained.

---

## A Few Friendly Tips

- **Each tab saves on its own.** Click **Save Changes** before switching tabs so you don't lose edits.
- **Restrict admin access is the safety net.** If you're handing the store to a shop manager, turn it on so they stay in the clean StoreSuite view.
- **Match pagination to your workflow.** Fulfilling lots of orders at once? Bump **Orders Per Page** up so you page through less.
