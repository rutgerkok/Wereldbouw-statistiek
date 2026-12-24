<?php

use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Tests for active-player and playtime statistics.
 */
final class PlaytimeStatisticsTest extends StatisticsTestCase
{
	/**
	 * Test registration of both playtime shortcodes and public AJAX hooks.
	 */
	public function testRegistersBothPlaytimeShortcodesAndAjaxHooks(): void
	{
		foreach (array('onzeserver_active_players', 'onzeserver_playtime_hours') as $action) {
			self::assertArrayHasKey($action, $GLOBALS['shortcodes']);
			self::assertArrayHasKey('wp_ajax_' . $action, $GLOBALS['actions']);
			self::assertArrayHasKey('wp_ajax_nopriv_' . $action, $GLOBALS['actions']);
		}
	}

	/**
	 * Test empty playtime tables do not invent history.
	 */
	public function testHandlesAnEmptyPlaytimeTable(): void
	{
		self::assertNull(onzeserver_stats_playtime_month_bounds());
		self::assertStringContainsString('No playtime', onzeserver_stats_active_players_shortcode());
		self::assertSame(400, $this->ajax('2024-01', '2024-02', 'onzeserver_stats_active_players_ajax')->status);
	}

	/**
	 * Test distinct positive-player counts and rounded hours.
	 */
	public function testCalculatesDistinctPlayersAndRoundedHours(): void
	{
		$this->wpdb->playtimes = $this->playtimeFixture();

		self::assertSame(
			array(array('month' => '2024-01', 'count' => 2)),
			onzeserver_stats_playtime_months('2024-01', '2024-01', OnzeServer_Stats_Playtime_Metric::Players)
		);
		self::assertSame(
			array(array('month' => '2024-01', 'count' => 1)),
			onzeserver_stats_playtime_months('2024-01', '2024-01', OnzeServer_Stats_Playtime_Metric::Hours)
		);
	}

	/**
	 * Test that values outside a range are excluded and month boundaries are correct.
	 */
	public function testUsesInclusiveAndExclusivePlaytimeDateBoundaries(): void
	{
		$this->wpdb->playtimes = $this->playtimeFixture();
		onzeserver_stats_active_player_months('2024-01', '2024-04');

		self::assertSame(array('2024-01-01', '2024-05-01'), $this->wpdb->prepared_values);
		self::assertStringContainsString('COUNT(DISTINCT CASE WHEN playtime_seconds > 0 THEN player_id END)', $this->wpdb->prepared_sql);
	}

	/**
	 * Test ranges that cross years and months without playtime.
	 */
	public function testReturnsPlaytimeAcrossYearsAndOmitsEmptyMonths(): void
	{
		$this->wpdb->playtimes = $this->playtimeFixture();
		$hours = onzeserver_stats_playtime_hour_months('2023-12', '2024-03');

		self::assertSame(array(2, 1, 1), array_column($hours, 'count'));
		self::assertSame(
			array('2023-12', '2024-01', '2024-03'),
			array_column($hours, 'month')
		);
	}

	/**
	 * Test invalid playtime ranges.
	 *
	 * @param string $start The requested start month.
	 * @param string $end The requested end month.
	 */
	#[DataProvider('invalidMonthRanges')]
	public function testRejectsInvalidMonthRanges(string $start, string $end): void
	{
		self::assertInstanceOf(WP_Error::class, onzeserver_stats_active_player_months($start, $end));
	}

	/**
	 * Provide invalid month ranges for playtime validation tests.
	 *
	 * @return iterable<string, array{string, string}> Invalid month ranges.
	 */
	public static function invalidMonthRanges(): iterable
	{
		yield 'reversed range' => array('2024-03', '2024-01');
		yield 'invalid month' => array('2024-13', '2024-13');
	}

	/**
	 * Test that an invalid metric is rejected by the enum-typed API.
	 */
	public function testRejectsInvalidMetricTypes(): void
	{
		$this->expectException(TypeError::class);
		onzeserver_stats_playtime_months('2024-01', '2024-01', 'invalid');
	}

	/**
	 * Test history bounds, initial selected years, and the initial query range.
	 */
	public function testProvidesBoundsAndInitialWidgetData(): void
	{
		$this->wpdb->playtimes = $this->playtimeFixture();
		$bounds = onzeserver_stats_playtime_month_bounds();
		self::assertSame('2023-12', $bounds['min']);
		self::assertGreaterThanOrEqual('2024-04', $bounds['max']);

		$html = onzeserver_stats_active_players_shortcode();
		self::assertMatchesRegularExpression('/value="' . substr($bounds['default_start'], 0, 4) . '"\s+selected="selected"/', $html);
		self::assertMatchesRegularExpression('/value="' . substr($bounds['default_end'], 0, 4) . '"\s+selected="selected"/', $html);
		self::assertSame(
			array(
				max($bounds['min'], substr($bounds['default_start'], 0, 4) . '-01') . '-01',
				(new DateTimeImmutable(min($bounds['max'], substr($bounds['default_end'], 0, 4) . '-12') . '-01'))
					->modify('+1 month')
					->format('Y-m-d'),
			),
			$this->wpdb->prepared_values
		);
	}

	/**
	 * Test the labels and accessible markup of both playtime widgets.
	 */
	public function testRendersMetricSpecificWidgetLabelsAndAccessibleData(): void
	{
		$this->wpdb->playtimes = $this->playtimeFixture();
		$active_html = onzeserver_stats_active_players_shortcode();
		$hours_html = onzeserver_stats_playtime_hours_shortcode();

		self::assertStringContainsString('data-action="onzeserver_active_players"', $active_html);
		self::assertStringContainsString('data-chart-label="Active players"', $active_html);
		self::assertStringContainsString('Active players per month', $active_html);
		self::assertStringContainsString('data-action="onzeserver_playtime_hours"', $hours_html);
		self::assertStringContainsString('data-chart-label="Playtime (hours)"', $hours_html);
		self::assertStringContainsString('Playtime hours per month', $hours_html);
		self::assertSame(2, substr_count($hours_html, '<select '));
		self::assertStringContainsString('<table class="onzeserver-stats__accessible-data">', $hours_html);
	}

	/**
	 * Provide recorded playtime entries used by the metric tests.
	 *
	 * @return list<array{player: string, date: string, seconds: int}> The playtime fixture.
	 */
	private function playtimeFixture(): array
	{
		return array(
			array('player' => 'outside', 'date' => '2023-12-31', 'seconds' => 7200),
			array('player' => 'a', 'date' => '2024-01-01', 'seconds' => 600),
			array('player' => 'a', 'date' => '2024-01-31', 'seconds' => 1100),
			array('player' => 'b', 'date' => '2024-01-10', 'seconds' => 0),
			array('player' => 'c', 'date' => '2024-01-11', 'seconds' => 100),
			array('player' => 'a', 'date' => '2024-03-01', 'seconds' => 0),
			array('player' => 'b', 'date' => '2024-03-31', 'seconds' => 3599),
			array('player' => 'a', 'date' => '2024-04-01', 'seconds' => 0),
		);
	}
}
