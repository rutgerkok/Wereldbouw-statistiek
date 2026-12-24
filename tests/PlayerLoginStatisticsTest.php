<?php

use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Tests for player-login statistics and their WordPress integration.
 */
final class PlayerLoginStatisticsTest extends StatisticsTestCase
{
	/**
	 * Test registration and localized chart labels.
	 */
	public function testRegistersShortcodeAjaxHooksAndChartLabels(): void
	{
		self::assertArrayHasKey('onzeserver_new_players', $GLOBALS['shortcodes']);
		self::assertArrayHasKey('wp_ajax_nopriv_onzeserver_new_players', $GLOBALS['actions']);
		self::assertArrayHasKey('wp_ajax_onzeserver_new_players', $GLOBALS['actions']);

		onzeserver_stats_register_assets();
		self::assertSame('Month', $GLOBALS['localized_scripts']['onzeserver-statistiek']['monthLabel']);
		self::assertSame('New players', $GLOBALS['localized_scripts']['onzeserver-statistiek']['chartLabel']);
	}

	/**
	 * Test handling empty tables without inventing player history.
	 */
	public function testHandlesAnEmptyPlayerTable(): void
	{
		self::assertNull(onzeserver_stats_player_login_month_bounds());
		self::assertStringContainsString('No players', onzeserver_stats_new_players_shortcode());
		self::assertSame(400, $this->ajax('2024-01', '2024-02')->status);
	}

	/**
	 * Test inclusive-start, exclusive-end boundaries and zero-filled months.
	 */
	public function testCountsMonthsWithinInclusiveAndExclusiveBoundaries(): void
	{
		$this->wpdb->logins = array(
			'2023-12-31 23:59:59',
			'2024-01-01 00:00:00',
			'2024-01-31 23:59:59',
			'2024-03-01 00:00:00',
			'2024-04-01 00:00:00',
		);

		$months = onzeserver_stats_new_player_months('2024-01', '2024-03');
		self::assertSame(array('2024-01-01 00:00:00', '2024-04-01 00:00:00'), $this->wpdb->prepared_values);
		self::assertSame(
			array(
				array('month' => '2024-01', 'count' => 2),
				array('month' => '2024-02', 'count' => 0),
				array('month' => '2024-03', 'count' => 1),
			),
			$months
		);
	}

	/**
	 * Test that month ranges can cross year boundaries.
	 */
	public function testCountsRangesAcrossYears(): void
	{
		$this->wpdb->logins = array('2023-12-31 23:59:59', '2024-01-01 00:00:00');
		$months = onzeserver_stats_new_player_months('2023-12', '2024-01');
		self::assertSame(array(1, 1), array_column($months, 'count'));
	}

	/**
	 * Test malformed and reversed month ranges.
	 *
	 * @param string $start The requested start month.
	 * @param string $end The requested end month.
	 */
	#[DataProvider('invalidMonthRanges')]
	public function testRejectsInvalidMonthRanges(string $start, string $end): void
	{
		self::assertInstanceOf(WP_Error::class, onzeserver_stats_new_player_months($start, $end));
	}

	/**
	 * Provide invalid month ranges for validation tests.
	 *
	 * @return iterable<string, array{string, string}> Invalid month ranges.
	 */
	public static function invalidMonthRanges(): iterable
	{
		yield 'month zero' => array('2024-00', '2024-01');
		yield 'reversed range' => array('2024-02', '2024-01');
		yield 'non-padded month' => array('2024-1', '2024-02');
		yield 'unsupported year' => array('9999-12', '9999-12');
		yield 'injected input' => array("2024-01' OR 1=1", '2024-02');
	}

	/**
	 * Test bounds and the two-year default range.
	 */
	public function testProvidesHistoryBoundsAndTwentyFourMonthDefault(): void
	{
		$this->wpdb->logins = array('2023-12-31 23:59:59', '2024-04-01 00:00:00');
		$bounds = onzeserver_stats_player_login_month_bounds();

		self::assertSame('2023-12', $bounds['min']);
		self::assertGreaterThanOrEqual('2024-04', $bounds['max']);
		self::assertCount(24, onzeserver_stats_new_player_months($bounds['default_start'], $bounds['default_end']));
	}

	/**
	 * Test accessible shortcode data, selectors, and unique instance IDs.
	 */
	public function testRendersAccessibleChartDataAndIndependentSelectors(): void
	{
		$this->wpdb->logins = array('2023-12-31 23:59:59', '2024-04-01 00:00:00');
		$bounds = onzeserver_stats_player_login_month_bounds();
		$html1 = onzeserver_stats_new_players_shortcode();
		$html2 = onzeserver_stats_new_players_shortcode();

		self::assertStringContainsString('<table class="onzeserver-stats__accessible-data">', $html1);
		self::assertSame(2, substr_count($html1, '<select '));
		self::assertStringContainsString('data-min-month="' . $bounds['min'] . '"', $html1);
		self::assertStringContainsString('data-max-month="' . $bounds['max'] . '"', $html1);
		self::assertSame(2, substr_count($html1, 'value="' . substr($bounds['min'], 0, 4) . '"'));
		self::assertSame(2, substr_count($html1, 'value="' . substr($bounds['max'], 0, 4) . '"'));
		self::assertStringContainsString('<noscript>', $html1);
		preg_match('/id="([^"]+-start)"/', $html1, $first_id);
		preg_match('/id="([^"]+-start)"/', $html2, $second_id);
		self::assertNotSame('', $first_id[1] ?? '');
		self::assertNotSame('', $second_id[1] ?? '');
		self::assertNotSame($first_id[1], $second_id[1]);
	}

	/**
	 * Test successful and invalid AJAX responses.
	 */
	public function testReturnsMonthlyAjaxDataAndRejectsInvalidRequests(): void
	{
		$this->wpdb->logins = array('2024-01-01 00:00:00', '2024-03-01 00:00:00');
		$response = $this->ajax('2024-01', '2024-03');
		self::assertTrue($response->success);
		self::assertCount(3, $response->payload['months']);
		self::assertSame(0, $response->payload['months'][1]['count']);

		self::assertSame(400, $this->ajax('2024-03', '2024-01')->status);
		self::assertSame(400, $this->ajax('2023-01', '2024-01')->status);
		self::assertSame(400, $this->ajax(array('2024-01'), '2024-02')->status);
	}

	/**
	 * Test that database errors are surfaced in queries, endpoints, and page output.
	 */
	public function testSurfacesDatabaseFailures(): void
	{
		$this->wpdb->fail = true;

		self::assertInstanceOf(WP_Error::class, onzeserver_stats_new_player_months('2024-01', '2024-01'));
		self::assertSame(500, $this->ajax('2024-01', '2024-01')->status);
		self::assertStringContainsString('unavailable', onzeserver_stats_new_players_shortcode());
	}
}
