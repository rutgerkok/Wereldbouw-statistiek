<?php

/**
 * Tests for monthly shop trade statistics.
 */
final class ShopTradeStatisticsTest extends StatisticsTestCase
{
	/**
	 * Test monthly sums, rounding, date boundaries, and missing months.
	 */
	public function testAggregatesNonAdminReceiptsAcrossYears(): void
	{
		$this->wpdb->receipts = array(
			array('date' => '2023-11-30 23:59:59', 'price' => 100.0, 'admin' => false),
			array('date' => '2023-12-01 00:00:00', 'price' => 0.4, 'admin' => false),
			array('date' => '2023-12-31 23:59:59', 'price' => 0.4, 'admin' => false),
			array('date' => '2023-12-20 00:00:00', 'price' => 100.0, 'admin' => true),
			array('date' => '2024-01-15 00:00:00', 'price' => 100.0, 'admin' => true),
			array('date' => '2024-02-29 23:59:59', 'price' => 2.6, 'admin' => false),
			array('date' => '2024-03-01 00:00:00', 'price' => 100.0, 'admin' => false),
		);
		$months = onzeserver_stats_shop_trade_months('2023-12', '2024-02');

		self::assertSame(array('2023-12-01 00:00:00', '2024-03-01 00:00:00'), $this->wpdb->prepared_values);
		self::assertStringContainsString('SUM(receipt_total_price)', $this->wpdb->prepared_sql);
		self::assertSame(
			array(
				array('month' => '2023-12', 'count' => 1),
				array('month' => '2024-02', 'count' => 3),
			),
			$months
		);
	}

	/**
	 * Test that a month with transactions is retained even when its total rounds to zero.
	 */
	public function testRetainsMonthsWithZeroTotal(): void
	{
		$this->wpdb->receipts = array(
			array('date' => '2024-01-01 00:00:00', 'price' => 0.4, 'admin' => false),
		);
		self::assertSame(
			array(array('month' => '2024-01', 'count' => 0)),
			onzeserver_stats_shop_trade_months('2024-01', '2024-02')
		);
	}

	/**
	 * Test that admin-only receipts do not create bounds or a graph.
	 */
	public function testIgnoresAdminReceiptsInBounds(): void
	{
		$this->wpdb->receipts = array(
			array('date' => '1001-01-01 00:00:00', 'price' => 10.0, 'admin' => true),
			array('date' => '2023-12-01 00:00:00', 'price' => 1.0, 'admin' => false),
			array('date' => '9998-12-01 00:00:00', 'price' => 10.0, 'admin' => true),
		);
		$bounds = onzeserver_stats_shop_month_bounds();
		self::assertSame('2023-12', $bounds['min']);
		self::assertNotSame('9998-12', $bounds['max']);

		$this->wpdb->receipts = array($this->wpdb->receipts[0]);
		self::assertNull(onzeserver_stats_shop_month_bounds());
		self::assertStringContainsString('No shop trade', onzeserver_stats_shop_trade_shortcode());
		self::assertSame(400, $this->ajax('2024-01', '2024-02', 'onzeserver_stats_shop_trade_ajax')->status);
	}

	/**
	 * Test registration, markup, and AJAX responses.
	 */
	public function testRendersChartAndReturnsAjaxData(): void
	{
		$this->wpdb->receipts = array(
			array('date' => '2023-12-01 00:00:00', 'price' => 3.2, 'admin' => false),
			array('date' => '2024-02-01 00:00:00', 'price' => 8.0, 'admin' => false),
		);
		self::assertArrayHasKey('onzeserver_shop_trades', $GLOBALS['shortcodes']);
		self::assertArrayHasKey('wp_ajax_onzeserver_shop_trades', $GLOBALS['actions']);
		self::assertArrayHasKey('wp_ajax_nopriv_onzeserver_shop_trades', $GLOBALS['actions']);

		$html = onzeserver_stats_shop_trade_shortcode();
		self::assertStringContainsString('data-action="onzeserver_shop_trades"', $html);
		self::assertStringContainsString('data-chart-label="Shop trade (points)"', $html);
		self::assertStringContainsString('Shop transaction sums per month', $html);
		self::assertStringContainsString('<table class="onzeserver-stats__accessible-data">', $html);
		self::assertSame(2, substr_count($html, '<select '));

		$response = $this->ajax('2023-12', '2024-02', 'onzeserver_stats_shop_trade_ajax');
		self::assertTrue($response->success);
		self::assertSame(
			array(
				array('month' => '2023-12', 'count' => 3),
				array('month' => '2024-02', 'count' => 8),
			),
			$response->payload['months']
		);
		self::assertSame(400, $this->ajax('2024-02', '2023-12', 'onzeserver_stats_shop_trade_ajax')->status);
		self::assertSame(400, $this->ajax('2023-01', '2024-01', 'onzeserver_stats_shop_trade_ajax')->status);
	}

	/**
	 * Test invalid ranges and database failures.
	 */
	public function testSurfacesInvalidRangesAndDatabaseFailures(): void
	{
		self::assertInstanceOf(WP_Error::class, onzeserver_stats_shop_trade_months('2024-13', '2024-13'));
		self::assertInstanceOf(WP_Error::class, onzeserver_stats_shop_trade_months('2024-02', '2024-01'));
		$this->wpdb->fail = true;
		self::assertInstanceOf(WP_Error::class, onzeserver_stats_shop_month_bounds());
		self::assertInstanceOf(WP_Error::class, onzeserver_stats_shop_trade_months('2024-01', '2024-02'));
		self::assertSame(500, $this->ajax('2024-01', '2024-02', 'onzeserver_stats_shop_trade_ajax')->status);
		self::assertStringContainsString('unavailable', onzeserver_stats_shop_trade_shortcode());
	}
}
