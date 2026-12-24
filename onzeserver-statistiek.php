<?php

/**
 * Plugin Name: OnzeServer Statistiek
 * Description: Publishes aggregate statistics from the Minecraft server.
 * Version: 1.0.0
 * Requires PHP: 8.1
 * Text Domain: onzeserver-statistiek
 */

if (! defined('ABSPATH')) {
	exit;
}

require_once __DIR__ . '/includes/player-statistics.php';

add_shortcode('onzeserver_new_players', 'onzeserver_stats_new_players_shortcode');
add_shortcode('onzeserver_unique_players', 'onzeserver_stats_active_players_shortcode');
add_shortcode('onzeserver_playtime_hours', 'onzeserver_stats_playtime_hours_shortcode');
add_shortcode('onzeserver_shop_trades', 'onzeserver_stats_shop_trade_shortcode');
add_shortcode('onzeserver_votes', 'onzeserver_stats_votes_shortcode');
add_action('init', 'onzeserver_stats_init');
add_action('wp_ajax_onzeserver_new_players', 'onzeserver_stats_new_players_ajax');
add_action('wp_ajax_nopriv_onzeserver_new_players', 'onzeserver_stats_new_players_ajax');
add_action('wp_ajax_onzeserver_unique_players', 'onzeserver_stats_active_players_ajax');
add_action('wp_ajax_nopriv_onzeserver_unique_players', 'onzeserver_stats_active_players_ajax');
add_action('wp_ajax_onzeserver_playtime_hours', 'onzeserver_stats_playtime_hours_ajax');
add_action('wp_ajax_nopriv_onzeserver_playtime_hours', 'onzeserver_stats_playtime_hours_ajax');
add_action('wp_ajax_onzeserver_shop_trades', 'onzeserver_stats_shop_trade_ajax');
add_action('wp_ajax_nopriv_onzeserver_shop_trades', 'onzeserver_stats_shop_trade_ajax');
add_action('wp_ajax_onzeserver_votes', 'onzeserver_stats_votes_ajax');
add_action('wp_ajax_nopriv_onzeserver_votes', 'onzeserver_stats_votes_ajax');

function onzeserver_stats_init()
{
	load_plugin_textdomain('onzeserver-statistiek', false, dirname(plugin_basename(__FILE__)) . '/languages');
}

function onzeserver_stats_register_assets()
{
	wp_register_style('onzeserver-statistiek', plugins_url('assets/statistics.css', __FILE__), array(), '1.0.1');
	wp_register_script('onzeserver-chartjs', 'https://cdn.jsdelivr.net/npm/chart.js@4.4.8/dist/chart.umd.min.js', array(), '4.4.8', true);
	wp_register_script('onzeserver-statistiek', plugins_url('assets/statistics.js', __FILE__), array('onzeserver-chartjs'), '1.0.6', true);
	wp_localize_script(
		'onzeserver-statistiek',
		'onzeserverStats',
		array(
			'ajaxUrl'          => admin_url('admin-ajax.php'),
			'loading'          => __('Loading statistics…', 'onzeserver-statistiek'),
			'requestError'     => __('Statistics could not be loaded. Please try again.', 'onzeserver-statistiek'),
			'invalidRange'     => __('Choose a valid start year and end year.', 'onzeserver-statistiek'),
			'chartUnavailable' => __('The chart could not be loaded.', 'onzeserver-statistiek'),
			'chartLabel'       => __('New players', 'onzeserver-statistiek'),
			'monthLabel'       => __('Month', 'onzeserver-statistiek'),
		)
	);
}
add_action('wp_enqueue_scripts', 'onzeserver_stats_register_assets');

function onzeserver_stats_new_players_shortcode()
{
	return onzeserver_stats_render_chart(
		'onzeserver_stats_player_login_month_bounds',
		'onzeserver_stats_new_player_months',
		'onzeserver_new_players',
		__('New players', 'onzeserver-statistiek'),
		__('New players per month', 'onzeserver-statistiek'),
		__('No players have been recorded yet.', 'onzeserver-statistiek')
	);
}

/**
 * Get monthly active player counts.
 *
 * @param string $start The start month.
 * @param string $end The end month.
 * @return array|WP_Error The monthly counts or an error.
 */
function onzeserver_stats_active_player_months(string $start, string $end): array | WP_Error
{
	return onzeserver_stats_playtime_months($start, $end, OnzeServer_Stats_Playtime_Metric::Players);
}

/**
 * Get monthly playtime in hours.
 *
 * @param string $start The start month.
 * @param string $end The end month.
 * @return array|WP_Error The monthly hours or an error.
 */
function onzeserver_stats_playtime_hour_months(string $start, string $end): array | WP_Error
{
	return onzeserver_stats_playtime_months($start, $end, OnzeServer_Stats_Playtime_Metric::Hours);
}

function onzeserver_stats_active_players_shortcode()
{
	return onzeserver_stats_render_chart(
		'onzeserver_stats_playtime_month_bounds',
		'onzeserver_stats_active_player_months',
		'onzeserver_unique_players',
		__('Unique players', 'onzeserver-statistiek'),
		__('Unique players per month', 'onzeserver-statistiek'),
		__('No playtime has been recorded yet.', 'onzeserver-statistiek')
	);
}

function onzeserver_stats_playtime_hours_shortcode()
{
	return onzeserver_stats_render_chart(
		'onzeserver_stats_playtime_month_bounds',
		'onzeserver_stats_playtime_hour_months',
		'onzeserver_playtime_hours',
		__('Playtime (hours)', 'onzeserver-statistiek'),
		__('Playtime hours per month', 'onzeserver-statistiek'),
		__('No playtime has been recorded yet.', 'onzeserver-statistiek')
	);
}

/**
 * Render the monthly shop trade chart.
 *
 * @return string The chart markup or an error message.
 */
function onzeserver_stats_shop_trade_shortcode(): string
{
	return onzeserver_stats_render_chart(
		'onzeserver_stats_shop_month_bounds',
		'onzeserver_stats_shop_trade_months',
		'onzeserver_shop_trades',
		__('Shop trade (points)', 'onzeserver-statistiek'),
		__('Shop transaction sums per month', 'onzeserver-statistiek'),
		__('No shop trade has been recorded yet.', 'onzeserver-statistiek')
	);
}

/**
 * Render the monthly votes chart.
 *
 * @return string The chart markup or an error message.
 */
function onzeserver_stats_votes_shortcode(): string
{
	return onzeserver_stats_render_chart(
		'onzeserver_stats_vote_month_bounds',
		'onzeserver_stats_vote_months',
		'onzeserver_votes',
		__('Votes', 'onzeserver-statistiek'),
		__('Votes per month', 'onzeserver-statistiek'),
		__('No votes have been recorded yet.', 'onzeserver-statistiek')
	);
}

function onzeserver_stats_render_chart(callable $get_bounds, callable $get_months, string $action, string $label, string $caption, string $empty_message)
{
	$bounds = $get_bounds();
	if (is_wp_error($bounds)) {
		return '<p>' . esc_html__('Statistics are currently unavailable.', 'onzeserver-statistiek') . '</p>';
	}
	if (null === $bounds) {
		return '<p>' . esc_html($empty_message) . '</p>';
	}

	$displayed_end_year = substr($bounds['default_end'], 0, 4);
	$displayed_start_year = substr($bounds['default_start'], 0, 4);
	$months = $get_months(max($bounds['min'], $displayed_start_year . '-01'), min($bounds['max'], $displayed_end_year . '-12'));
	if (is_wp_error($months)) {
		return '<p>' . esc_html__('Statistics are currently unavailable.', 'onzeserver-statistiek') . '</p>';
	}

	wp_enqueue_style('onzeserver-statistiek');
	wp_enqueue_script('onzeserver-statistiek');
	$id = wp_unique_id('onzeserver-stats-');

	ob_start();
?>
	<section class="onzeserver-stats" data-action="<?php echo esc_attr($action); ?>" data-chart-label="<?php echo esc_attr($label); ?>">
		<form class="onzeserver-stats__form" data-min-month="<?php echo esc_attr($bounds['min']); ?>" data-max-month="<?php echo esc_attr($bounds['max']); ?>" hidden>
			<label for="<?php echo esc_attr($id . '-start'); ?>"><?php esc_html_e('From year', 'onzeserver-statistiek'); ?></label>
			<select id="<?php echo esc_attr($id . '-start'); ?>" name="start" required>
				<?php for ($year = (int) substr($bounds['min'], 0, 4); $year <= (int) substr($bounds['max'], 0, 4); $year++) : ?>
					<option value="<?php echo esc_attr((string) $year); ?>" <?php selected((string) $year, $displayed_start_year); ?>><?php echo esc_html((string) $year); ?></option>
				<?php endfor; ?>
			</select>
			<label for="<?php echo esc_attr($id . '-end'); ?>"><?php esc_html_e('To year', 'onzeserver-statistiek'); ?></label>
			<select id="<?php echo esc_attr($id . '-end'); ?>" name="end" required>
				<?php for ($year = (int) substr($bounds['min'], 0, 4); $year <= (int) substr($bounds['max'], 0, 4); $year++) : ?>
					<option value="<?php echo esc_attr((string) $year); ?>" <?php selected((string) $year, $displayed_end_year); ?>><?php echo esc_html((string) $year); ?></option>
				<?php endfor; ?>
			</select>
			<button type="submit"><?php esc_html_e('Show statistics', 'onzeserver-statistiek'); ?></button>
		</form>
		<p class="onzeserver-stats__status" role="status" aria-live="polite"></p>
		<p class="onzeserver-stats__chart-error" hidden></p>
		<noscript>
			<p><?php esc_html_e('JavaScript is required to display the chart.', 'onzeserver-statistiek'); ?></p>
		</noscript>
		<div class="onzeserver-stats__chart" hidden><canvas aria-hidden="true"></canvas></div>
		<table class="onzeserver-stats__accessible-data">
			<caption><?php echo esc_html($caption); ?></caption>
			<thead>
				<tr>
					<th scope="col"><?php esc_html_e('Month', 'onzeserver-statistiek'); ?></th>
					<th scope="col"><?php echo esc_html($label); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ($months as $month) : ?>
					<tr>
						<td><?php echo esc_html($month['month']); ?></td>
						<td><?php echo esc_html((string) $month['count']); ?></td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
	</section>
<?php
	return ob_get_clean();
}

function onzeserver_stats_new_players_ajax()
{
	onzeserver_stats_chart_ajax('onzeserver_stats_player_login_month_bounds', 'onzeserver_stats_new_player_months');
}

function onzeserver_stats_active_players_ajax()
{
	onzeserver_stats_chart_ajax('onzeserver_stats_playtime_month_bounds', 'onzeserver_stats_active_player_months');
}

function onzeserver_stats_playtime_hours_ajax()
{
	onzeserver_stats_chart_ajax('onzeserver_stats_playtime_month_bounds', 'onzeserver_stats_playtime_hour_months');
}

/**
 * Send monthly shop trade data as JSON.
 *
 * @return void
 */
function onzeserver_stats_shop_trade_ajax(): void
{
	onzeserver_stats_chart_ajax('onzeserver_stats_shop_month_bounds', 'onzeserver_stats_shop_trade_months');
}

/**
 * Send monthly vote counts as JSON.
 *
 * @return void
 */
function onzeserver_stats_votes_ajax(): void
{
	onzeserver_stats_chart_ajax('onzeserver_stats_vote_month_bounds', 'onzeserver_stats_vote_months');
}

function onzeserver_stats_chart_ajax(callable $get_bounds, callable $get_months)
{
	$start = isset($_POST['start']) && is_string($_POST['start']) ? wp_unslash($_POST['start']) : '';
	$end   = isset($_POST['end']) && is_string($_POST['end']) ? wp_unslash($_POST['end']) : '';
	if (!onzeserver_stats_valid_month_range($start, $end)) {
		wp_send_json_error(array('message' => __('Choose a valid start month and end month.', 'onzeserver-statistiek')), 400);
	}

	$bounds = $get_bounds();
	if (is_wp_error($bounds)) {
		wp_send_json_error(array('message' => __('Statistics are currently unavailable.', 'onzeserver-statistiek')), 500);
	}
	if (null === $bounds || $start < $bounds['min'] || $end > $bounds['max']) {
		wp_send_json_error(array('message' => __('The selected months are outside the available range.', 'onzeserver-statistiek')), 400);
	}

	$months = $get_months($start, $end);
	if (is_wp_error($months)) {
		wp_send_json_error(array('message' => __('Statistics are currently unavailable.', 'onzeserver-statistiek')), 500);
	}
	wp_send_json_success(array('months' => $months));
}
