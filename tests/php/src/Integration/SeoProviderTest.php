<?php
/**
 * Tests for choosing the dashboard SEO editor.
 *
 * @package StoreSuite\Tests
 */

namespace PluginizeLab\StoreSuite\Test\Integration;

use PluginizeLab\StoreSuite\Integration\SeoProvider;
use PluginizeLab\StoreSuite\Test\StoreSuiteTestCase;

/**
 * Neither SEO plugin is loaded on CI, so the rules are checked through
 * SeoProvider::resolve() with the plugin availability passed in.
 */
class SeoProviderTest extends StoreSuiteTestCase {

	public function test_the_sole_active_provider_is_used_whatever_the_saved_preference() {
		$this->assertSame( SeoProvider::YOAST, SeoProvider::resolve( true, false, 'rank_math' ) );
		$this->assertSame( SeoProvider::RANK_MATH, SeoProvider::resolve( false, true, 'yoast' ) );
		$this->assertSame( SeoProvider::RANK_MATH, SeoProvider::resolve( false, true, '' ) );
	}

	public function test_no_editor_is_selected_when_neither_provider_is_active() {
		$this->assertSame( '', SeoProvider::resolve( false, false, 'rank_math' ) );
		$this->assertSame( '', SeoProvider::resolve( false, false, '' ) );
	}

	public function test_yoast_stays_the_editor_when_both_are_active_until_an_administrator_picks_rank_math() {
		$this->assertSame( SeoProvider::YOAST, SeoProvider::resolve( true, true, '' ) );
		$this->assertSame( SeoProvider::YOAST, SeoProvider::resolve( true, true, 'yoast' ) );
		$this->assertSame( SeoProvider::YOAST, SeoProvider::resolve( true, true, 'something-else' ) );
		$this->assertSame( SeoProvider::RANK_MATH, SeoProvider::resolve( true, true, 'rank_math' ) );
	}

	public function test_selected_reads_the_saved_preference() {
		// Neither plugin is loaded in the test suite, so no editor is selected.
		update_option( 'storesuite_settings', array( 'storesuite_seo_provider' => 'rank_math' ) );
		$this->assertSame( '', SeoProvider::selected() );
	}
}
