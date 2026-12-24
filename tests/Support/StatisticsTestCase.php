<?php

use PHPUnit\Framework\TestCase;

/**
 * Shared setup and endpoint helper for statistics tests.
 */
abstract class StatisticsTestCase extends TestCase
{
	protected Fake_WPDB $wpdb;

	/**
	 * Reset shared test doubles before each test.
	 */
	protected function setUp(): void
	{
		parent::setUp();
		$this->wpdb = new Fake_WPDB();
		$GLOBALS['wpdb'] = $this->wpdb;
		$GLOBALS['localized_scripts'] = array();
		$_POST = array();
	}

	/**
	 * Invoke a JSON endpoint and return its captured response.
	 *
	 * @param string|array $start The requested start month.
	 * @param string|array $end The requested end month.
	 * @param string $handler The endpoint callback name.
	 * @return Json_Response The captured endpoint response.
	 */
	protected function ajax(string|array $start, string|array $end, string $handler = 'onzeserver_stats_new_players_ajax'): Json_Response
	{
		$_POST = array('start' => $start, 'end' => $end);
		try {
			$handler();
		} catch (Json_Response $response) {
			return $response;
		}
		throw new RuntimeException('Endpoint did not return JSON.');
	}
}
