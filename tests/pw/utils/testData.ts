/**
 * Test users and the seed data created by bin/e2e-provision.sh.
 */
export const users = {
	admin: {
		username: process.env.ADMIN_USER || 'admin',
		password: process.env.ADMIN_PASSWORD || 'password',
	},
	manager: {
		username: process.env.MANAGER_USER || 'manager',
		password: process.env.MANAGER_PASSWORD || 'password',
	},
	customer: {
		username: process.env.CUSTOMER_USER || 'customer',
		password: process.env.CUSTOMER_PASSWORD || 'password',
	},
};

/**
 * One Employee Manager account per ready-made staff role, created by the
 * provisioning script. They sign in with their email address.
 */
export const staff = {
	shopManager: { role: 'Shop Manager', username: 'e2e-shop-manager@example.com', password: 'password' },
	productEditor: { role: 'Product Editor', username: 'e2e-product-editor@example.com', password: 'password' },
	orderFulfiller: { role: 'Order Fulfiller', username: 'e2e-order-fulfiller@example.com', password: 'password' },
	analyticsOnly: { role: 'Analytics Only', username: 'e2e-analytics-only@example.com', password: 'password' },
	readOnly: { role: 'Read Only', username: 'e2e-read-only@example.com', password: 'password' },
};

/**
 * Products seeded by the provisioning script. The store-wide low stock
 * threshold is 3, so "Red Cap" (2) and "Sticker Pack" (1) are low stock.
 */
export const seed = {
	products: {
		hoodie: { name: 'Blue Hoodie', sku: 'HOOD-1', stock: 20 },
		cap: { name: 'Red Cap', sku: 'CAP-1', stock: 2 },
		scarf: { name: 'Green Scarf', sku: 'SCARF-1', stock: null },
		mug: { name: 'Black Mug', sku: 'MUG-1', stock: 8 },
		stickers: { name: 'Sticker Pack', sku: 'STICK-1', stock: 1 },
	},
	coupon: 'welcome10',
	/** Billing name on the seeded processing order (Bob's is completed, Carol's on hold). */
	orderCustomer: 'Alice Tester',
	lowStockThreshold: 3,
	/**
	 * Reviews of Green Scarf: two approved (5 and 4 stars) and one pending
	 * (2 stars), so approving the pending one moves the average from 4.5
	 * to 3.7.
	 */
	reviews: {
		product: 'Green Scarf',
		approved: [
			{ author: 'Nadia Reviewer', email: 'e2e-nadia@example.com', rating: 5 },
			{ author: 'Omar Reviewer', email: 'e2e-omar@example.com', rating: 4 },
		],
		pending: {
			author: 'Petra Reviewer',
			email: 'e2e-petra@example.com',
			rating: 2,
			content: 'The colour faded after one wash.',
		},
	},
	/**
	 * The inventory run's products, all matching `search`. `stock: null`
	 * means no stock management, marked "Out of stock" by hand; the others
	 * are stock-managed, out of stock at 0. None has a low-stock amount of
	 * its own and all refuse backorders. The provisioning script and the run
	 * both put them back to this state.
	 */
	inventory: {
		search: 'Stock Check',
		products: {
			beanie: { name: 'Stock Check Beanie', sku: 'STOCK-BEANIE', stock: null },
			candle: { name: 'Stock Check Candle', sku: 'STOCK-CANDLE', stock: 0 },
			kettle: { name: 'Stock Check Kettle', sku: 'STOCK-KETTLE', stock: null },
			lantern: { name: 'Stock Check Lantern', sku: 'STOCK-LANTERN', stock: 0 },
			mitten: { name: 'Stock Check Mitten', sku: 'STOCK-MITTEN', stock: 10 },
		},
	},
};

export const dashboardPath = '/storesuite-dashboard';
