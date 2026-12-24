<?php

/**
 * Read-only queries for Minecraft player statistics.
 */

enum OnzeServer_Stats_Playtime_Metric
{
	case Players;
	case Hours;
}

/**
 * Check if a month range is valid.
 *
 * @param string $start The start month.
 * @param string $end The end month.
 * @return bool True if both start and end are in the format YYYY-MM, the years are between
 * 1000 and 9998, and start is less than or equal to end, false otherwise.
 */
function onzeserver_stats_valid_month_range(string $start, string $end): bool
{
	foreach ([$start, $end] as $month) {
		if (! is_string($month) || ! preg_match('/\A[0-9]{4}-(0[1-9]|1[0-2])\z/', $month) || (int) substr($month, 0, 4) < 1000 || (int) substr($month, 0, 4) > 9998) {
			return false;
		}
	}
	return $start <= $end;
}

/**
 * Log and return a WP_Error for database errors.
 *
 * @return WP_Error The error object.
 */
function onzeserver_stats_database_error(): WP_Error
{
	global $wpdb;
	error_log('OnzeServer statistics database error: ' . $wpdb->last_error);
	return new WP_Error('onzeserver_stats_database_error', __('Statistics are currently unavailable.', 'onzeserver-statistiek'));
}

function onzeserver_stats_player_login_month_bounds(): array | WP_Error | null
{
	global $wpdb;
	$row = $wpdb->get_row('SELECT MIN(player_first_login) AS first_login, MAX(player_first_login) AS last_login FROM `onzeserver_players`', ARRAY_A);
	if ('' !== $wpdb->last_error || null === $row) {
		return onzeserver_stats_database_error();
	}
	if (null === $row['first_login'] && null === $row['last_login']) {
		return null;
	}

	return onzeserver_stats_month_bounds($row['first_login'], $row['last_login']);
}

function onzeserver_stats_playtime_month_bounds(): array | WP_Error | null
{
	global $wpdb;
	$row = $wpdb->get_row('SELECT MIN(playtime_date) AS first_date, MAX(playtime_date) AS last_date FROM `onzeserver_playtimes` WHERE `playtime_date` > \'1970-01-01\'', ARRAY_A);
	if ('' !== $wpdb->last_error || null === $row) {
		return onzeserver_stats_database_error();
	}
	if (null === $row['first_date'] && null === $row['last_date']) {
		return null;
	}

	return onzeserver_stats_month_bounds($row['first_date'], $row['last_date']);
}

/**
 * Get the available month bounds for non-admin shop receipts.
 *
 * @return array|WP_Error|null The bounds, an error, or null if no receipts exist.
 */
function onzeserver_stats_shop_month_bounds(): array | WP_Error | null
{
	global $wpdb;
	$row = $wpdb->get_row('SELECT MIN(receipt_datestamp) AS first_date, MAX(receipt_datestamp) AS last_date FROM `onzeserver_shop_receipts` WHERE receipt_admin_shop = 0', ARRAY_A);
	if ('' !== $wpdb->last_error || null === $row) {
		return onzeserver_stats_database_error();
	}
	if (null === $row['first_date'] && null === $row['last_date']) {
		return null;
	}

	return onzeserver_stats_month_bounds($row['first_date'], $row['last_date']);
}

/**
 * Get the available month bounds for votes.
 *
 * @return array|WP_Error|null The bounds, an error, or null if no votes exist.
 */
function onzeserver_stats_vote_month_bounds(): array | WP_Error | null
{
	global $wpdb;
	$row = $wpdb->get_row('SELECT MIN(vote_timestamp) AS first_date, MAX(vote_timestamp) AS last_date FROM `onzeserver_votes`', ARRAY_A);
	if ('' !== $wpdb->last_error || null === $row) {
		return onzeserver_stats_database_error();
	}
	if (null === $row['first_date'] && null === $row['last_date']) {
		return null;
	}

	return onzeserver_stats_month_bounds($row['first_date'], $row['last_date']);
}

/**
 * Get the bounds of a date range in months.
 *
 * @param string $first_date The first date. Format: YYYY-MM(rest of date is ignored).
 * @param string $last_date The last date. Format: YYYY-MM(rest of date is ignored).
 * @return array|WP_Error The bounds of the date range, or a WP_Error if the dates are invalid.
 */
function onzeserver_stats_month_bounds(string $first_date, string $last_date): array | WP_Error
{
	$first = substr((string) $first_date, 0, 7);
	$last  = substr((string) $last_date, 0, 7);
	if (!onzeserver_stats_valid_month_range($first, $last)) {
		error_log('OnzeServer statistics: invalid dates in database.');
		return new WP_Error('onzeserver_stats_invalid_dates', __('Statistics are currently unavailable.', 'onzeserver-statistiek'));
	}

	$now   = new DateTimeImmutable('first day of this month', new DateTimeZone('Europe/Amsterdam'));
	$end   = $now->format('Y-m');
	$start = $now->modify('-23 months')->format('Y-m');

	return array(
		'min'           => min($first, $start),
		'max'           => max($last, $end),
		'default_start' => $start,
		'default_end'   => $end,
	);
}

function onzeserver_stats_new_player_months(string $start, string $end): array | WP_Error
{
	global $wpdb;
	if (! onzeserver_stats_valid_month_range($start, $end)) {
		return new WP_Error('onzeserver_stats_invalid_range', __('Choose a valid start month and end month.', 'onzeserver-statistiek'));
	}

	$first = new DateTimeImmutable($start . '-01', new DateTimeZone('Europe/Amsterdam'));
	$after = (new DateTimeImmutable($end . '-01', new DateTimeZone('Europe/Amsterdam')))->modify('+1 month');
	$sql   = $wpdb->prepare(
		'SELECT YEAR(player_first_login) AS login_year, MONTH(player_first_login) AS login_month, COUNT(*) AS player_count
		FROM `onzeserver_players`
		WHERE player_first_login >= %s AND player_first_login < %s AND player_name IS NOT NULL
		GROUP BY YEAR(player_first_login), MONTH(player_first_login)
		ORDER BY login_year, login_month',
		$first->format('Y-m-d H:i:s'),
		$after->format('Y-m-d H:i:s')
	);
	$rows = $wpdb->get_results($sql, ARRAY_A);
	if ('' !== $wpdb->last_error || null === $rows) {
		return onzeserver_stats_database_error();
	}

	$counts = array();
	foreach ($rows as $row) {
		$key            = sprintf('%04d-%02d', $row['login_year'], $row['login_month']);
		$counts[$key] = (int) $row['player_count'];
	}
	$months = array();
	for ($month = $first; $month < $after; $month = $month->modify('+1 month')) {
		$key      = $month->format('Y-m');
		$months[] = array(
			'month' => $key,
			'count' => isset($counts[$key]) ? $counts[$key] : 0,
		);
	}
	return $months;
}

/**
 * Get the total votes cast in each month of a range.
 *
 * @param string $start The start month, in YYYY-MM format.
 * @param string $end The end month, in YYYY-MM format.
 * @return array|WP_Error Monthly counts including zero months, or an error.
 */
function onzeserver_stats_vote_months(string $start, string $end): array | WP_Error
{
	global $wpdb;
	if (! onzeserver_stats_valid_month_range($start, $end)) {
		return new WP_Error('onzeserver_stats_invalid_range', __('Choose a valid start month and end month.', 'onzeserver-statistiek'));
	}

	$first = new DateTimeImmutable($start . '-01', new DateTimeZone('Europe/Amsterdam'));
	$after = (new DateTimeImmutable($end . '-01', new DateTimeZone('Europe/Amsterdam')))->modify('+1 month');
	$sql = $wpdb->prepare(
		'SELECT YEAR(vote_timestamp) AS vote_year, MONTH(vote_timestamp) AS vote_month, COUNT(*) AS vote_count
		FROM `onzeserver_votes`
		WHERE vote_timestamp >= %s AND vote_timestamp < %s
		GROUP BY YEAR(vote_timestamp), MONTH(vote_timestamp)
		ORDER BY vote_year, vote_month',
		$first->format('Y-m-d H:i:s'),
		$after->format('Y-m-d H:i:s')
	);
	$rows = $wpdb->get_results($sql, ARRAY_A);
	if ('' !== $wpdb->last_error || null === $rows) {
		return onzeserver_stats_database_error();
	}

	$counts = array();
	foreach ($rows as $row) {
		$key = sprintf('%04d-%02d', $row['vote_year'], $row['vote_month']);
		$counts[$key] = (int) $row['vote_count'];
	}
	$months = array();
	for ($month = $first; $month < $after; $month = $month->modify('+1 month')) {
		$key = $month->format('Y-m');
		if (!isset($counts[$key])) {
			continue;
		}
		$months[] = array(
			'month' => $key,
			'count' => $counts[$key] ?? 0,
		);
	}
	return $months;
}

/**
 * Get rounded monthly points traded in non-admin shops.
 *
 * @param string $start The start month, in YYYY-MM format.
 * @param string $end The end month, in YYYY-MM format.
 * @return array|WP_Error Monthly totals for months with non-admin receipts, or an error.
 */
function onzeserver_stats_shop_trade_months(string $start, string $end): array | WP_Error
{
	global $wpdb;
	if (! onzeserver_stats_valid_month_range($start, $end)) {
		return new WP_Error('onzeserver_stats_invalid_range', __('Choose a valid start month and end month.', 'onzeserver-statistiek'));
	}

	$first = new DateTimeImmutable($start . '-01', new DateTimeZone('Europe/Amsterdam'));
	$after = (new DateTimeImmutable($end . '-01', new DateTimeZone('Europe/Amsterdam')))->modify('+1 month');
	$sql = $wpdb->prepare(
		'SELECT YEAR(receipt_datestamp) AS receipt_year, MONTH(receipt_datestamp) AS receipt_month,
			SUM(receipt_total_price) AS total_points
		FROM `onzeserver_shop_receipts`
		WHERE receipt_admin_shop = 0 AND receipt_datestamp >= %s AND receipt_datestamp < %s
		GROUP BY YEAR(receipt_datestamp), MONTH(receipt_datestamp)
		ORDER BY receipt_year, receipt_month',
		$first->format('Y-m-d H:i:s'),
		$after->format('Y-m-d H:i:s')
	);
	$rows = $wpdb->get_results($sql, ARRAY_A);
	if ('' !== $wpdb->last_error || null === $rows) {
		return onzeserver_stats_database_error();
	}

	$counts = array();
	foreach ($rows as $row) {
		$key = sprintf('%04d-%02d', $row['receipt_year'], $row['receipt_month']);
		$counts[$key] = (int) round((float) $row['total_points']);
	}
	$months = array();
	for ($month = $first; $month < $after; $month = $month->modify('+1 month')) {
		$key = $month->format('Y-m');
		if (!isset($counts[$key])) {
			continue;
		}
		$months[] = array(
			'month' => $key,
			'count' => $counts[$key] ?? 0,
		);
	}
	return $months;
}

/**
 * Get the monthly playtime for a given date range.
 *
 * @param string $start The start month.
 * @param string $end The end month.
 * @param OnzeServer_Stats_Playtime_Metric $metric The metric to use.
 * @return array|WP_Error The monthly playtime data or a WP_Error object. The array contains
 * an array of months, each with a 'month' key (YYYY-MM) and a 'count' key (number of players
 * or hours).
 */
function onzeserver_stats_playtime_months(string $start, string $end, OnzeServer_Stats_Playtime_Metric $metric): array | WP_Error
{
	global $wpdb;
	if (! onzeserver_stats_valid_month_range($start, $end)) {
		return new WP_Error('onzeserver_stats_invalid_range', __('Choose a valid start month and end month.', 'onzeserver-statistiek'));
	}

	$first = new DateTimeImmutable($start . '-01', new DateTimeZone('Europe/Amsterdam'));
	$after = (new DateTimeImmutable($end . '-01', new DateTimeZone('Europe/Amsterdam')))->modify('+1 month');
	$sql = $wpdb->prepare(
		'SELECT YEAR(playtime_date) AS play_year, MONTH(playtime_date) AS play_month,
			COUNT(DISTINCT CASE WHEN playtime_seconds > 0 THEN player_id END) AS player_count,
			SUM(playtime_seconds) AS total_seconds
		FROM `onzeserver_playtimes`
		WHERE playtime_date >= %s AND playtime_date < %s
		GROUP BY YEAR(playtime_date), MONTH(playtime_date)
		ORDER BY play_year, play_month',
		$first->format('Y-m-d'),
		$after->format('Y-m-d')
	);
	$rows = $wpdb->get_results($sql, ARRAY_A);
	if ('' !== $wpdb->last_error || null === $rows) {
		return onzeserver_stats_database_error();
	}

	$counts = array();
	foreach ($rows as $row) {
		$key = sprintf('%04d-%02d', $row['play_year'], $row['play_month']);
		$counts[$key] = OnzeServer_Stats_Playtime_Metric::Players === $metric ? (int) $row['player_count'] : (int) round((float) $row['total_seconds'] / 3600);
	}
	$months = array();
	for ($month = $first; $month < $after; $month = $month->modify('+1 month')) {
		$key = $month->format('Y-m');
		if (!isset($counts[$key])) {
			continue;
		}
		$months[] = array(
			'month' => $key,
			'count' => $counts[$key],
		);
	}
	return $months;
}
