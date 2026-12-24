<?php

/**
 * Tests for monthly vote statistics.
 */
final class VoteStatisticsTest extends StatisticsTestCase
{
	/**
	 * Test vote counts, zero months, and inclusive and exclusive date boundaries.
	 */
	public function testCountsVotesAcrossYears(): void
	{
		$this->wpdb->votes = array(
			'2023-11-30 23:59:59',
			'2023-12-01 00:00:00',
			'2023-12-01 00:00:00',
			'2024-02-29 23:59:59',
			'2024-03-01 00:00:00',
		);
		$months = onzeserver_stats_vote_months('2023-12', '2024-02');

		self::assertSame(array('2023-12-01 00:00:00', '2024-03-01 00:00:00'), $this->wpdb->prepared_values);
		self::assertStringContainsString('COUNT(*) AS vote_count', $this->wpdb->prepared_sql);
		self::assertSame(
			array(
				array('month' => '2023-12', 'count' => 2),
				array('month' => '2024-01', 'count' => 0),
				array('month' => '2024-02', 'count' => 1),
			),
			$months
		);
	}

	/**
	 * Test empty data, chart registration, markup, and AJAX responses.
	 */
	public function testChartAndAjax(): void
	{
		self::assertNull(onzeserver_stats_vote_month_bounds());
		self::assertStringContainsString('No votes have been recorded yet.', onzeserver_stats_votes_shortcode());
		self::assertSame(400, $this->ajax('2024-01', '2024-02', 'onzeserver_stats_votes_ajax')->status);

		$this->wpdb->votes = array('2023-12-01 00:00:00', '2024-02-01 00:00:00');
		self::assertSame('2023-12', onzeserver_stats_vote_month_bounds()['min']);
		self::assertSame('onzeserver_stats_votes_shortcode', $GLOBALS['shortcodes']['onzeserver_votes']);
		self::assertSame('onzeserver_stats_votes_ajax', $GLOBALS['actions']['wp_ajax_onzeserver_votes']);
		self::assertSame('onzeserver_stats_votes_ajax', $GLOBALS['actions']['wp_ajax_nopriv_onzeserver_votes']);
		$html = onzeserver_stats_votes_shortcode();
		self::assertStringContainsString('data-action="onzeserver_votes"', $html);
		self::assertStringContainsString('data-chart-label="Votes"', $html);
		self::assertStringContainsString('Votes per month', $html);
		self::assertStringContainsString('<table class="onzeserver-stats__accessible-data">', $html);

		$response = $this->ajax('2023-12', '2024-02', 'onzeserver_stats_votes_ajax');
		self::assertTrue($response->success);
		self::assertSame(array(1, 0, 1), array_column($response->payload['months'], 'count'));
		self::assertSame(400, $this->ajax('2024-02', '2023-12', 'onzeserver_stats_votes_ajax')->status);
		self::assertSame(400, $this->ajax('2023-01', '2024-01', 'onzeserver_stats_votes_ajax')->status);
	}

	/**
	 * Test invalid ranges and database failures.
	 */
	public function testInvalidRangesAndDatabaseFailures(): void
	{
		self::assertInstanceOf(WP_Error::class, onzeserver_stats_vote_months('2024-13', '2024-13'));
		self::assertInstanceOf(WP_Error::class, onzeserver_stats_vote_months('2024-02', '2024-01'));
		$this->wpdb->fail = true;
		self::assertInstanceOf(WP_Error::class, onzeserver_stats_vote_month_bounds());
		self::assertInstanceOf(WP_Error::class, onzeserver_stats_vote_months('2024-01', '2024-02'));
		self::assertSame(500, $this->ajax('2024-01', '2024-02', 'onzeserver_stats_votes_ajax')->status);
		self::assertStringContainsString('unavailable', onzeserver_stats_votes_shortcode());
	}
}
