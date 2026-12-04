import { defineConfig, devices } from '@playwright/test';
import path from 'node:path';

const checkout = path.resolve( __dirname, '../..' );
const baseURL = 'http://127.0.0.1:8777';

export default defineConfig( {
	testDir: './tests/component-reference',
	outputDir: './test-results/component-reference',
	webServer: {
		command:
			'php -S 127.0.0.1:8777 -t docs/component-reference docs/component-reference/router.php',
		cwd: checkout,
		port: 8777,
	},
	use: {
		...devices[ 'Desktop Chrome' ],
		baseURL,
		launchOptions: { executablePath: process.env.PW_CHROMIUM_PATH },
	},
} );
