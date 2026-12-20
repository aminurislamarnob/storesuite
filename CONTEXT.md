# StoreSuite

A frontend store management dashboard for WooCommerce, where store owners and their staff manage products, orders, coupons and customers without wp-admin.

## Language

### Lists

**Saved filter**:
A named set of filter values, search text and sorting for one list, which a user can apply again in one step. It does not hold which columns are shown.
_Avoid_: Saved view, filter view, custom view, saved search

### Records of what happened

**Activity log**:
The record of who did what in the dashboard, and when. It holds no field values and nothing in it can be undone.
_Avoid_: Audit log, history, edit history

**Movement log**:
The record of a product's stock quantity before and after each stock change, whatever caused the change.
_Avoid_: Stock history, inventory log, activity log

**Edit history**:
The record of the old and new value of each field an action changed, kept so that the action can be undone.
_Avoid_: Activity log, audit trail, change log, revisions
