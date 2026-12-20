<?php
/**
 * Edit history tests: entries older than the retention setting are removed
 * with their changes.
 *
 * @package StoreSuite
 */

namespace PluginizeLab\StoreSuite\Tests\EditHistory;

use PluginizeLab\StoreSuite\Modules\EditHistory\EntryRepository;
use PluginizeLab\StoreSuite\Modules\EditHistory\Installer;
use PluginizeLab\StoreSuite\Modules\EditHistory\Retention;
use PluginizeLab\StoreSuite\Modules\EditHistory\Settings;
use PluginizeLab\StoreSuite\Test\EditHistoryPage;
use PluginizeLab\StoreSuite\Test\StoreSuiteTestCase;

/**
 * Runs the daily job and looks at what is left.
 */
class RetentionTest extends StoreSuiteTestCase {

	use EditHistoryPage;

	/**
	 * Create the module tables outside any test transaction.
	 */
	public static function wpSetUpBeforeClass() {
		Installer::install();
	}

	/**
	 * Switch the module on, and sign in as a store owner.
	 */
	public function set_up() {
		parent::set_up();
		$this->create_dashboard_page();
		$this->switch_module_on();
		wp_set_current_user( $this->shop_manager_id );
	}

	/**
	 * Store an entry with two changes that was recorded some time ago.
	 *
	 * @param string $summary Entry summary.
	 * @param int    $age     Age in seconds.
	 * @param int    $undo_of The entry it takes back, 0 for none.
	 * @return int Entry ID.
	 */
	private function entry( $summary, $age, $undo_of = 0 ) {
		global $wpdb;

		$change   = array(
			'object_id' => 1,
			'field'     => 'status',
			'old_value' => 'publish',
			'new_value' => 'draft',
		);
		$entry_id = EntryRepository::record( $undo_of ? 'undo' : 'inline_edit', 'product', $summary, array( $change, array( 'field' => 'sku' ) + $change ), $undo_of );
		$wpdb->update( Installer::entries_table(), array( 'created_at' => gmdate( 'Y-m-d H:i:s', time() - $age ) ), array( 'id' => $entry_id ) );

		return $entry_id;
	}

	/**
	 * Run the daily job.
	 */
	private function run_daily_job() {
		do_action( Retention::HOOK );
	}

	/**
	 * Summaries on the History page, newest first.
	 *
	 * @return string[]
	 */
	private function listed() {
		return wp_list_pluck( $this->history_entries(), 'summary' );
	}

	public function test_entries_older_than_the_retention_are_removed_with_their_changes() {
		$old    = $this->entry( 'Past the limit', 90 * DAY_IN_SECONDS + MINUTE_IN_SECONDS );
		$recent = $this->entry( 'Within the limit', 90 * DAY_IN_SECONDS - MINUTE_IN_SECONDS );

		$this->run_daily_job();

		$this->assertSame( array( 'Within the limit' ), $this->listed() );
		$changes = EntryRepository::changes_of( array( $old, $recent ) );
		$this->assertSame( array( $recent ), array_keys( $changes ) );
		$this->assertCount( 2, $changes[ $recent ] );
	}

	public function test_the_job_goes_by_the_setting() {
		$this->entry( 'A week old', WEEK_IN_SECONDS );
		$this->entry( 'A day old', DAY_IN_SECONDS - MINUTE_IN_SECONDS );

		Settings::update( array( 'retention_days' => 8 ) );
		$this->run_daily_job();
		$this->assertSame( array( 'A day old', 'A week old' ), $this->listed() );

		Settings::update( array( 'retention_days' => 1 ) );
		$this->run_daily_job();
		$this->assertSame( array( 'A day old' ), $this->listed() );
	}

	public function test_an_unusable_stored_retention_counts_as_the_default() {
		$this->entry( 'A month old', MONTH_IN_SECONDS );
		update_option( Settings::OPTION_KEY, array( 'retention_days' => '' ) );

		$this->run_daily_job();

		$this->assertSame( array( 'A month old' ), $this->listed() );
	}

	/**
	 * @dataProvider timezones
	 *
	 * @param string $timezone Site timezone.
	 */
	public function test_the_limit_does_not_move_with_the_site_timezone( $timezone ) {
		update_option( 'timezone_string', $timezone );
		$this->entry( 'Past the limit', 90 * DAY_IN_SECONDS + MINUTE_IN_SECONDS );
		$this->entry( 'Within the limit', 90 * DAY_IN_SECONDS - MINUTE_IN_SECONDS );

		$this->run_daily_job();

		$this->assertSame( array( 'Within the limit' ), $this->listed() );
	}

	/**
	 * @return array[]
	 */
	public function timezones() {
		return array(
			'ahead of UTC' => array( 'Asia/Dhaka' ),
			'behind UTC'   => array( 'America/Los_Angeles' ),
		);
	}

	public function test_an_undo_outlives_the_entry_it_took_back() {
		$original = $this->entry( 'The edit', 91 * DAY_IN_SECONDS );
		$this->entry( 'The undo', 89 * DAY_IN_SECONDS, $original );

		$this->run_daily_job();

		$entries = $this->history_entries();
		$this->assertSame( array( 'The undo' ), wp_list_pluck( $entries, 'summary' ) );
		$this->assertCount( 2, $entries[0]['changes'] );
	}

	public function test_an_entry_stays_when_its_changes_cannot_be_removed() {
		$old    = $this->entry( 'Past the limit', 91 * DAY_IN_SECONDS );
		$refuse = static function ( $query ) {
			return 0 === strpos( $query, 'DELETE' ) && false !== strpos( $query, Installer::changes_table() ) ? '' : $query;
		};

		add_filter( 'query', $refuse );
		$this->run_daily_job();
		remove_filter( 'query', $refuse );

		$this->assertSame( array( 'Past the limit' ), $this->listed() );
		$this->assertCount( 2, EntryRepository::changes_of( array( $old ) )[ $old ] );
	}

	/**
	 * Run the job against a database that stops answering its deletes after
	 * some of them.
	 *
	 * @param int $answered How many deletes get through.
	 */
	private function run_daily_job_interrupted_after( $answered ) {
		$interrupt = static function ( $query ) use ( &$answered ) {
			if ( 0 === strpos( $query, 'DELETE' ) && false !== strpos( $query, 'storesuite_edit_history_' ) ) {
				return $answered-- > 0 ? $query : '';
			}
			return $query;
		};

		add_filter( 'query', $interrupt );
		$this->run_daily_job();
		remove_filter( 'query', $interrupt );
	}

	/**
	 * Entry IDs left in the two tables.
	 *
	 * @return array { entries: int[], with_changes: int[] }
	 */
	private function stored_entry_ids() {
		global $wpdb;

		return array(
			'entries'      => array_map( 'intval', $wpdb->get_col( 'SELECT id FROM ' . Installer::entries_table() . ' ORDER BY id' ) ),
			'with_changes' => array_map( 'intval', $wpdb->get_col( 'SELECT DISTINCT entry_id FROM ' . Installer::changes_table() . ' ORDER BY entry_id' ) ),
		);
	}

	public function test_a_job_stopped_halfway_leaves_no_changes_without_their_entry_and_the_next_one_finishes() {
		$ids = array();
		for ( $i = 0; $i < 250; $i++ ) {
			$ids[] = $this->entry( "Old {$i}", 100 * DAY_IN_SECONDS - $i );
		}
		$kept = $this->entry( 'Recent', DAY_IN_SECONDS );

		// Nothing gets through, then one delete, and so on: whatever the point
		// it stops at, every change still has its entry.
		for ( $answered = 0; $answered < 4; $answered++ ) {
			$before = $this->stored_entry_ids();
			$this->run_daily_job_interrupted_after( $answered );
			$after = $this->stored_entry_ids();

			$this->assertSame( array(), array_diff( $after['with_changes'], $after['entries'] ), "Stopped after {$answered} deletes." );
			if ( ! $answered ) {
				$this->assertSame( $before, $after );
			}
			$this->assertContains( $kept, $after['with_changes'] );
			$this->assertNotEmpty( $this->listed(), 'The History page still opens.' );
		}
		$this->assertLessThan( 251, count( $after['entries'] ), 'What was done before the stop stays done.' );
		$this->assertGreaterThan( 1, count( $after['entries'] ), 'The work is done in batches.' );

		$this->run_daily_job();

		$this->assertSame(
			array(
				'entries'      => array( $kept ),
				'with_changes' => array( $kept ),
			),
			$this->stored_entry_ids()
		);
	}
}
