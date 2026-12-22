<?php
/**
 * Read-only queries for Minecraft player statistics.
 */

function onzeserver_stats_valid_month_range( $start, $end ) {
	foreach ( array( $start, $end ) as $month ) {
		if ( ! is_string( $month ) || ! preg_match( '/\A[0-9]{4}-(0[1-9]|1[0-2])\z/', $month ) || (int) substr( $month, 0, 4 ) < 1000 || (int) substr( $month, 0, 4 ) > 9998 ) {
			return false;
		}
	}
	return $start <= $end;
}

function onzeserver_stats_database_error() {
	global $wpdb;
	error_log( 'OnzeServer statistics database error: ' . $wpdb->last_error );
	return new WP_Error( 'onzeserver_stats_database_error', __( 'Statistics are currently unavailable.', 'onzeserver-statistiek' ) );
}

function onzeserver_stats_player_month_bounds() {
	global $wpdb;
	$row = $wpdb->get_row( 'SELECT MIN(player_first_login) AS first_login, MAX(player_first_login) AS last_login FROM `onzeserver_players`', ARRAY_A );
	if ( '' !== $wpdb->last_error || null === $row ) {
		return onzeserver_stats_database_error();
	}
	if ( null === $row['first_login'] && null === $row['last_login'] ) {
		return null;
	}

	$first = substr( (string) $row['first_login'], 0, 7 );
	$last  = substr( (string) $row['last_login'], 0, 7 );
	if ( ! onzeserver_stats_valid_month_range( $first, $last ) ) {
		error_log( 'OnzeServer statistics: invalid first-login dates in database.' );
		return new WP_Error( 'onzeserver_stats_invalid_dates', __( 'Statistics are currently unavailable.', 'onzeserver-statistiek' ) );
	}

	$now   = new DateTimeImmutable( 'first day of this month', new DateTimeZone( 'Europe/Amsterdam' ) );
	$end   = $now->format( 'Y-m' );
	$start = $now->modify( '-11 months' )->format( 'Y-m' );

	return array(
		'min'           => min( $first, $start ),
		'max'           => max( $last, $end ),
		'default_start' => $start,
		'default_end'   => $end,
	);
}

function onzeserver_stats_new_player_months( $start, $end ) {
	global $wpdb;
	if ( ! onzeserver_stats_valid_month_range( $start, $end ) ) {
		return new WP_Error( 'onzeserver_stats_invalid_range', __( 'Choose a valid start month and end month.', 'onzeserver-statistiek' ) );
	}

	$first = new DateTimeImmutable( $start . '-01', new DateTimeZone( 'Europe/Amsterdam' ) );
	$after = ( new DateTimeImmutable( $end . '-01', new DateTimeZone( 'Europe/Amsterdam' ) ) )->modify( '+1 month' );
	$sql   = $wpdb->prepare(
		'SELECT YEAR(player_first_login) AS login_year, MONTH(player_first_login) AS login_month, COUNT(*) AS player_count
		FROM `onzeserver_players`
		WHERE player_first_login >= %s AND player_first_login < %s
		GROUP BY YEAR(player_first_login), MONTH(player_first_login)
		ORDER BY login_year, login_month',
		$first->format( 'Y-m-d H:i:s' ),
		$after->format( 'Y-m-d H:i:s' )
	);
	$rows = $wpdb->get_results( $sql, ARRAY_A );
	if ( '' !== $wpdb->last_error || null === $rows ) {
		return onzeserver_stats_database_error();
	}

	$counts = array();
	foreach ( $rows as $row ) {
		$key            = sprintf( '%04d-%02d', $row['login_year'], $row['login_month'] );
		$counts[ $key ] = (int) $row['player_count'];
	}
	$months = array();
	for ( $month = $first; $month < $after; $month = $month->modify( '+1 month' ) ) {
		$key      = $month->format( 'Y-m' );
		$months[] = array(
			'month' => $key,
			'count' => isset( $counts[ $key ] ) ? $counts[ $key ] : 0,
		);
	}
	return $months;
}
