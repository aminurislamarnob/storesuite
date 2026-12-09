# Managing Product Reviews in StoreSuite

Reviews are your customers talking about your products, in public. StoreSuite gives you and your team one place to keep up with them: approve the good ones, clear out spam, fix a typo, and answer a customer where they wrote, all without opening the WordPress admin.

To get there, click **Reviews** in the left sidebar. It opens into **All reviews**, with **Ratings by product** just below.

---

## Turning Reviews On

![The Product Reviews module in the Modules screen](screenshots/screenshot-63.png)

Reviews is an optional module, so it starts switched off. A store that doesn't use reviews keeps a cleaner dashboard.

To switch it on, go to **WooCommerce → StoreSuite** in the WordPress admin and open the **Modules** tab. Flip the toggle on the **Product Reviews** card to **Active**. The **Reviews** item appears in your dashboard sidebar right away.

> **Tip:** Switching the module off only hides the Reviews area. Your reviews stay exactly where they are in WooCommerce.

---

## The Reviews List

![The reviews list with the rating summary](screenshots/screenshot-56.png)

Every product review in your store shows up here, newest first. Replies aren't listed as rows. They live under their review, so the list stays easy to scan.

| Column | What it tells you |
|--------|-------------------|
| **Reviewer** | Who wrote the review. A **Verified owner** badge means WooCommerce knows they bought the product. |
| **Product** | The product being reviewed. Click it to open the product. |
| **Rating** | The stars the customer gave, from 1 to 5 |
| **Review** | The first few lines of what they wrote |
| **Date** | When the review was posted |
| **Status** | **Pending** (waiting for approval), **Approved** (on your product page), **Spam**, or **Trash** |
| **Actions** | Quick buttons to moderate the review without opening it |

When reviews are waiting for approval, a number badge appears on **Reviews** in the sidebar. You can see there's work to do from any page of the dashboard.

### The rating summary

The card at the top shows how your store is rated: the average out of 5, the number of approved reviews, and a bar for each star level. Only **approved** reviews count, so the numbers match what customers see. Reviews waiting for approval are counted separately on the right, so they never get lost.

Filter the list by a product and the card switches to **Ratings for** that product.

### Status tabs

The tabs above the list, **All**, **Pending**, **Approved**, **Spam** and **Trash**, each show how many reviews they hold. **All** means pending plus approved, the reviews that are still in play. Click **Pending** to work through your approval queue.

---

## Finding a Review Fast

![Filtering by product](screenshots/screenshot-58.png)

- **Search text, name or email** finds a review by its words, the reviewer's name, or their email address.
- **All products** narrows the list to one product. Start typing and pick it from the list. Clear it with the **×**.
- **All ratings** shows only 5-star, 4-star, … or 1-star reviews. Great for finding unhappy customers quickly.

Filters work together. "Pending 1-star reviews of the iPhone dock" is three clicks away. The tab counts follow your filters too.

Your filters and page number are kept in the address bar. Reload the page, use the back button, or share the link with a teammate, and the same list comes back.

If nothing matches, you'll see **No reviews match these filters** and a **Clear filters** button.

---

## Quick Actions on Any Row

The icons in the **Actions** column change with the review's status:

- **Approve** — publish a pending review on your product page.
- **Unapprove** — take an approved review off your product page and send it back to **Pending**.
- **Spam** — mark the review as spam. It disappears from your product page and from the normal list.
- **Trash** — move the review to the trash. You can still get it back.
- **Restore** — on a review in **Spam** or **Trash**, bring it back.
- **Delete permanently** — on a review in **Spam** or **Trash**, remove it for good (see below).

A message at the bottom of the screen confirms each change. The list, the tab counts, the sidebar badge and the rating summary all update on the spot.

Your product's star rating and review count on the store front follow every change automatically.

---

## Doing Things in Bulk

![The Bulk actions menu](screenshots/screenshot-57.png)

Tick the boxes next to the reviews you want, or the box in the header to pick the whole page. Then choose **Approve**, **Unapprove**, **Spam** or **Trash** from **Bulk actions** and click **Apply**. Perfect for clearing a queue after a busy weekend.

---

## Reading a Review

![The review panel](screenshots/screenshot-59.png)

Click anywhere on a row and a panel slides in from the right with the whole review. The list stays where it was behind it, so you don't lose your place.

The panel shows the stars and status, the product (click it to open the product), the date, and the full text. Below that are **Replies**, every answer in the conversation, oldest first.

The open review is part of the address too, so you can copy the link and send a teammate straight to it. Close the panel with the **×** or by pressing **Escape**.

The same moderation buttons sit at the top of the panel: **Approve** or **Unapprove**, **Spam**, **Trash**, and **Restore** or **Delete permanently** when the review is in Spam or Trash.

---

## Deleting a Review for Good

Deleting is permanent, so StoreSuite makes it a two-step job:

1. Move the review to **Spam** or **Trash** first.
2. Open the **Spam** or **Trash** tab and click **Delete permanently**.

A dialog asks **Delete this review permanently?** before anything happens. It reminds you that every reply under the review goes too, and that this can't be undone.

---

## Editing a Review

![Editing a review's stars and text](screenshots/screenshot-60.png)

Sometimes a review needs a fix: a customer asks you to correct a typo, or picked the wrong number of stars. Click **Edit review** in the panel to change:

- **Rating** — click a star from 1 to 5.
- **Review text** — the words themselves. It can't be left empty.

Click **Save changes** when you're done, or **Cancel** (or press **Escape**) to leave the review as it was. If you change the stars, the product's average rating on your store updates straight away.

> **Tip:** Editing is the one review permission no ready-made staff role has, because it changes a customer's own words. Give it out on purpose (see **Who Can Do What** below).

---

## Replying to a Customer

Answer a customer right where they wrote. Type your answer in the **Your reply** box at the bottom of the panel and click **Post reply**.

Your reply appears under the review straight away. It's published on your product page at once, with no approval step, and it carries your own name. Customers see exactly who answered. You can post more than one reply on a review, which is handy for following up later.

In the **Replies** list, each reply is marked so you know who wrote it:

- **Store reply** — written by you or your team. Anyone who can reply can **Edit** it (to fix a typo) or **Delete** it (after a confirmation). Replies written under it stay in the conversation.
- **Customer reply** — written by a customer. You can't change their words, but you can **Approve**, **Unapprove**, mark as **Spam**, **Trash** or **Restore** it, just like a review.

A review sitting in **Spam** or **Trash** can't be replied to. **Restore** it first.

Replying and changing a review's status send the same built-in WordPress emails as the WordPress admin. StoreSuite doesn't send any new ones.

---

## Ratings by Product

![Ratings by product](screenshots/screenshot-61.png)

Click **Ratings by product** in the sidebar to compare your products side by side. Every product with at least one approved review is listed with its **Average rating** and number of **Reviews**.

The busiest products come first. Click the **Reviews** or **Average rating** column heading to sort by it, and click again to flip the order. It's the quickest way to find your best-loved and least-loved products.

Click a product name to jump to the reviews list filtered to that product, so you can read what's behind the number.

---

## New Review Notifications

When a customer leaves a review, the bell in the top bar lets you know. If you can see the Reviews area, clicking the notification opens the reviews list with that review's panel already open, so you can approve it or reply right away.

---

## Who Can Do What

![Reviews permissions card in the role editor](screenshots/screenshot-62.png)

In **Team → Roles**, click **Add custom role** or choose **Edit** from an existing custom role’s actions menu. Use the **Reviews** card under **Permissions** to choose what the role can do.

| Permission | What it lets a team member do |
|------------|-------------------------------|
| **View** | See the Reviews area, the rating summary, Ratings by product, and the sidebar badge |
| **Moderate** | Approve, unapprove, mark as spam, trash and restore reviews and customer replies, one at a time or in bulk |
| **Edit** | Change a review's text and stars |
| **Reply** | Post replies, and edit or delete store replies |
| **Delete** | Permanently delete reviews from Spam or Trash |

Every other permission includes **View**. Delete is separate from Moderate on purpose: someone can tidy up the queue without being able to destroy anything.

The ready-made roles start with sensible review permissions:

| Role | Reviews permissions |
|------|---------------------|
| **Shop Manager** | View, Moderate, Reply, Delete |
| **Product Editor** | View, Reply |
| **Read Only** | View |
| **Order Fulfiller** | None |

Store owners can always do everything. A team member without **View** doesn't see **Reviews** in the sidebar at all. A team member only sees the buttons for what they're allowed to do. Without **Moderate**, for example, there are no moderation buttons, bulk menu or checkboxes.

Every review change made in the dashboard is recorded in **Team → Activity log**, with who did it. That covers approvals, spam, trash, restores, deletes, edits and replies. Filter the log by action to see, for example, every review deleted this week.

---

## Reviews Per Page

![The Reviews per page setting](screenshots/screenshot-64.png)

The list shows 20 reviews per page by default. To change that, go to **WooCommerce → StoreSuite → Settings → Pagination**, set **Reviews Per Page**, and click **Save Changes**.

---

## A Few Friendly Tips

- **Make Pending your morning stop.** The sidebar badge tells you when reviews are waiting. Open the **Pending** tab, read, and approve in bulk.
- **Answer the low ratings first.** Filter **All ratings → 1 star**. A calm, helpful reply on a bad review often reassures future buyers more than a page of five-star ones.
- **If WooCommerce reviews are switched off**, the page tells you that new reviews are off. You can still manage the ones you already have.
