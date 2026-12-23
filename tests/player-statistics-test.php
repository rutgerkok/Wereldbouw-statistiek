<?php

// First, we define WordPress stubs, to be able to test the plugin code outside of WordPress
define('ABSPATH', __DIR__);
define('ARRAY_A', 'ARRAY_A');

class WP_Error
{
	public $code;
	public function __construct($code, $message)
	{
		$this->code = $code;
	}
}

class Json_Response extends Exception
{
	public $success;
	public $payload;
	public $status;
	public function __construct($success, $payload, $status)
	{
		$this->success = $success;
		$this->payload = $payload;
		$this->status  = $status;
	}
}

class Fake_WPDB
{
	public $last_error = '';
	public $logins = array();
	public $fail = false;
	public $prepared_values;

	public function get_row($sql, $format)
	{
		$this->last_error = $this->fail ? 'simulated failure' : '';
		if ($this->fail) {
			return null;
		}
		$dates = $this->logins;
		sort($dates);
		return array(
			'first_login' => count($dates) ? reset($dates) : null,
			'last_login' => count($dates) ? end($dates) : null,
		);
	}

	public function prepare($sql, ...$values)
	{
		$this->prepared_values = $values;
		return $sql;
	}

	public function get_results($sql, $format)
	{
		$this->last_error = $this->fail ? 'simulated failure' : '';
		if ($this->fail) {
			return null;
		}
		$counts = array();
		foreach ($this->logins as $date) {
			if ($date >= $this->prepared_values[0] && $date < $this->prepared_values[1]) {
				$month = substr($date, 0, 7);
				$counts[$month] = ($counts[$month] ?? 0) + 1;
			}
		}
		$rows = array();
		foreach ($counts as $month => $count) {
			$rows[] = array('login_year' => substr($month, 0, 4), 'login_month' => substr($month, 5, 2), 'player_count' => $count);
		}
		return $rows;
	}
}

function __(string $text, $domain = null)
{
	return $text;
}
function esc_html__(string $text, $domain = null)
{
	return esc_html($text);
}
function esc_html_e(string $text, $domain = null)
{
	echo esc_html($text);
}
function esc_html(string $text)
{
	return htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
}
function esc_attr(string $text)
{
	return esc_html($text);
}
function selected($value, $current)
{
	if ($value === $current) {
		echo ' selected="selected"';
	}
}
function is_wp_error(mixed $value)
{
	return $value instanceof WP_Error;
}
function add_shortcode(string $name, callable $callback)
{
	$GLOBALS['shortcodes'][$name] = $callback;
}
function add_action($name, $callback)
{
	$GLOBALS['actions'][$name] = $callback;
}
function wp_enqueue_style(string $name) {}
function wp_enqueue_script(string $name) {}
function wp_register_style(...$args) {}
function wp_register_script(...$args) {}
function plugins_url($path, $file) { return $path; }
function admin_url($path) { return $path; }
function wp_localize_script($handle, $name, $data)
{
	$GLOBALS['localized_scripts'][$handle] = $data;
}
function wp_unique_id(string $prefix)
{
	static $id = 0;
	return $prefix . ++$id;
}
function wp_unslash($value)
{
	return stripslashes($value);
}
function wp_send_json_error($data, $status)
{
	throw new Json_Response(false, $data, $status);
}
function wp_send_json_success($data)
{
	throw new Json_Response(true, $data, 200);
}

function expect($condition, $message)
{
	if (!$condition) {
		throw new RuntimeException($message);
	}
}

function ajax($start, $end)
{
	$_POST = array('start' => $start, 'end' => $end);
	try {
		onzeserver_stats_new_players_ajax();
	} catch (Json_Response $response) {
		return $response;
	}
	throw new RuntimeException('Endpoint did not return JSON.');
}

$wpdb = new Fake_WPDB();
require __DIR__ . '/../onzeserver-statistiek.php';


// Then, we run the tests, which are mostly sanity checks for the plugin code

expect(isset($GLOBALS['shortcodes']['onzeserver_new_players']), 'Shortcode must be registered.');
expect(isset($GLOBALS['actions']['wp_ajax_nopriv_onzeserver_new_players'], $GLOBALS['actions']['wp_ajax_onzeserver_new_players']), 'Public and authenticated AJAX actions must be registered.');
onzeserver_stats_register_assets();
expect($GLOBALS['localized_scripts']['onzeserver-statistiek']['monthLabel'] === 'Month', 'The month axis label must be localized for the script.');
expect($GLOBALS['localized_scripts']['onzeserver-statistiek']['chartLabel'] === 'New players', 'The player axis label must be localized for the script.');
expect(null === onzeserver_stats_player_month_bounds(), 'An empty table must be detected.');
expect(false !== strpos(onzeserver_stats_new_players_shortcode(), 'No players'), 'Empty data must be visible.');
expect(400 === ajax('2024-01', '2024-02')->status, 'An empty table must not return invented history.');

$wpdb->logins = array(
	'2023-12-31 23:59:59',
	'2024-01-01 00:00:00',
	'2024-01-31 23:59:59',
	'2024-03-01 00:00:00',
	'2024-04-01 00:00:00',
);

$months = onzeserver_stats_new_player_months('2024-01', '2024-03');
expect($wpdb->prepared_values === array('2024-01-01 00:00:00', '2024-04-01 00:00:00'), 'Query must use inclusive and exclusive month boundaries.');
expect(
	$months === array(
		array('month' => '2024-01', 'count' => 2),
		array('month' => '2024-02', 'count' => 0),
		array('month' => '2024-03', 'count' => 1),
	),
	'Monthly counts must include zero months and exclude outside dates.'
);

$months = onzeserver_stats_new_player_months('2023-12', '2024-01');
expect(array_column($months, 'count') === array(1, 2), 'Ranges must cross years correctly.');
foreach (array(array('2024-00', '2024-01'), array('2024-02', '2024-01'), array('2024-1', '2024-02'), array('9999-12', '9999-12'), array("2024-01' OR 1=1", '2024-02')) as $range) {
	expect(is_wp_error(onzeserver_stats_new_player_months($range[0], $range[1])), 'Invalid range must be rejected.');
}

$bounds = onzeserver_stats_player_month_bounds();
expect('2023-12' === $bounds['min'] && $bounds['max'] >= '2024-04', 'Bounds must cover available history.');
expect(12 === count(onzeserver_stats_new_player_months($bounds['default_start'], $bounds['default_end'])), 'Default range must contain 12 months.');

$html1 = onzeserver_stats_new_players_shortcode();
$html2 = onzeserver_stats_new_players_shortcode();
expect(false !== strpos($html1, '<table class="onzeserver-stats__accessible-data">') && 2 === substr_count($html1, '<select '), 'Shortcode must retain accessible data and provide two year selectors.');
expect(false !== strpos($html1, 'data-min-month="' . $bounds['min'] . '"') && false !== strpos($html1, 'data-max-month="' . $bounds['max'] . '"'), 'Selectors must expose the available month bounds.');
expect(2 === substr_count($html1, 'value="' . substr($bounds['min'], 0, 4) . '"') && 2 === substr_count($html1, 'value="' . substr($bounds['max'], 0, 4) . '"'), 'Both selectors must include the first and last available years.');
expect(2 === substr_count($html1, 'value="' . substr($bounds['default_end'], 0, 4) . '" selected="selected"'), 'Both selectors must initially select the current year.');
expect($wpdb->prepared_values === array(max($bounds['min'], substr($bounds['default_end'], 0, 4) . '-01') . '-01 00:00:00', (new DateTimeImmutable(min($bounds['max'], substr($bounds['default_end'], 0, 4) . '-12') . '-01'))->modify('+1 month')->format('Y-m-d H:i:s')), 'Initial chart must match the selected year and available bounds.');
expect(false !== strpos($html1, '<noscript>'), 'A message must be shown when JavaScript is unavailable.');
expect(false !== strpos($html1, 'onzeserver-stats-1-start') && false !== strpos($html2, 'onzeserver-stats-2-start'), 'Multiple shortcodes need independent IDs.');

$response = ajax('2024-01', '2024-03');
expect($response->success && count($response->payload['months']) === 3 && $response->payload['months'][1]['count'] === 0, 'Endpoint must return monthly aggregates.');
expect(400 === ajax('2024-03', '2024-01')->status, 'Reversed AJAX ranges must fail.');
expect(400 === ajax('2023-01', '2024-01')->status, 'AJAX ranges outside available bounds must fail.');
expect(400 === ajax(array('2024-01'), '2024-02')->status, 'Non-string AJAX inputs must fail.');

$wpdb->fail = true;
expect(is_wp_error(onzeserver_stats_new_player_months('2024-01', '2024-01')), 'Query failures must be reported.');
expect(500 === ajax('2024-01', '2024-01')->status, 'Database failures must produce an error response.');
expect(false !== strpos(onzeserver_stats_new_players_shortcode(), 'unavailable'), 'Database failures must be visible on the page.');

echo "PHP player statistics tests passed.\n";
