<?php

/**
 * Minimal WordPress and database test doubles for the statistics unit tests.
 */
class WP_Error
{
	public string $code;

	/**
	 * Create a WordPress-style error stub.
	 *
	 * @param string $code The error code.
	 * @param string $message The error message.
	 */
	public function __construct(string $code, string $message)
	{
		$this->code = $code;
	}
}

/**
 * Exception used to capture WordPress JSON endpoint responses.
 */
class Json_Response extends Exception
{
	public bool $success;
	public mixed $payload;
	public int $status;

	/**
	 * Create a captured JSON response.
	 *
	 * @param bool $success Whether the response is successful.
	 * @param mixed $payload The response payload.
	 * @param int $status The HTTP status code.
	 */
	public function __construct(bool $success, mixed $payload, int $status)
	{
		parent::__construct();
		$this->success = $success;
		$this->payload = $payload;
		$this->status  = $status;
	}
}

/**
 * A small in-memory wpdb double that returns aggregates for the plugin queries.
 */
class Fake_WPDB
{
	public string $last_error = '';

	/** @var list<string> */
	public array $logins = array();

	/** @var list<array{player: string, date: string, seconds: int}> */
	public array $playtimes = array();

	/** @var list<array{date: string, price: float, admin: bool}> */
	public array $receipts = array();

	/** @var list<string> */
	public array $votes = array();

	public bool $fail = false;

	/** @var list<mixed> */
	public array $prepared_values = array();

	public string $prepared_sql = '';

	/**
	 * Return the first and last recorded dates for the requested statistics table.
	 *
	 * @param string $sql The SQL query.
	 * @param mixed $format The requested result format.
	 * @return array<string, string|null>|null The date bounds, or null on simulated failure.
	 */
	public function get_row(string $sql, mixed $format): ?array
	{
		$this->last_error = $this->fail ? 'simulated failure' : '';
		if ($this->fail) {
			return null;
		}
		if (str_contains($sql, '`onzeserver_shop_receipts`')) {
			$dates = array();
			foreach ($this->receipts as $receipt) {
				if (str_contains($sql, 'receipt_admin_shop = 0') && $receipt['admin']) {
					continue;
				}
				$dates[] = $receipt['date'];
			}
			sort($dates);
			return array(
				'first_date' => count($dates) ? reset($dates) : null,
				'last_date'  => count($dates) ? end($dates) : null,
			);
		}
		if (str_contains($sql, '`onzeserver_votes`')) {
			$dates = $this->votes;
			sort($dates);
			return array(
				'first_date' => count($dates) ? reset($dates) : null,
				'last_date'  => count($dates) ? end($dates) : null,
			);
		}
		$is_playtime = str_contains($sql, '`onzeserver_playtimes`');
		$dates = $is_playtime ? array_column($this->playtimes, 'date') : $this->logins;
		sort($dates);
		if ($is_playtime) {
			return array(
				'first_date' => count($dates) ? reset($dates) : null,
				'last_date'  => count($dates) ? end($dates) : null,
			);
		}
		return array(
			'first_login' => count($dates) ? reset($dates) : null,
			'last_login'  => count($dates) ? end($dates) : null,
		);
	}

	/**
	 * Record a prepared query and its values.
	 *
	 * @param string $sql The SQL query.
	 * @param mixed ...$values Values passed to the query placeholders.
	 * @return string The SQL query.
	 */
	public function prepare(string $sql, mixed ...$values): string
	{
		$this->prepared_values = $values;
		$this->prepared_sql    = $sql;
		return $sql;
	}

	/**
	 * Return grouped monthly aggregates for the requested statistics table.
	 *
	 * @param string $sql The SQL query.
	 * @param mixed $format The requested result format.
	 * @return list<array<string, int|float|string>>|null The aggregate rows, or null on simulated failure.
	 */
	public function get_results(string $sql, mixed $format): ?array
	{
		$this->last_error = $this->fail ? 'simulated failure' : '';
		if ($this->fail) {
			return null;
		}
		if (str_contains($sql, '`onzeserver_votes`')) {
			$counts = array();
			foreach ($this->votes as $date) {
				if ($date >= $this->prepared_values[0] && $date < $this->prepared_values[1]) {
					$month = substr($date, 0, 7);
					$counts[$month] = ($counts[$month] ?? 0) + 1;
				}
			}
			$rows = array();
			foreach ($counts as $month => $count) {
				$rows[] = array(
					'vote_year'  => substr($month, 0, 4),
					'vote_month' => substr($month, 5, 2),
					'vote_count' => $count,
				);
			}
			return $rows;
		}
		if (str_contains($sql, '`onzeserver_shop_receipts`')) {
			$totals = array();
			foreach ($this->receipts as $receipt) {
				if ((str_contains($sql, 'receipt_admin_shop = 0') && $receipt['admin']) ||
					$receipt['date'] < $this->prepared_values[0] || $receipt['date'] >= $this->prepared_values[1]) {
					continue;
				}
				$month = substr($receipt['date'], 0, 7);
				$totals[$month] = ($totals[$month] ?? 0.0) + $receipt['price'];
			}
			$rows = array();
			foreach ($totals as $month => $total) {
				$rows[] = array(
					'receipt_year'  => substr($month, 0, 4),
					'receipt_month' => substr($month, 5, 2),
					'total_points'  => $total,
				);
			}
			return $rows;
		}
		if (str_contains($sql, '`onzeserver_playtimes`')) {
			$months = array();
			foreach ($this->playtimes as $entry) {
				if ($entry['date'] < $this->prepared_values[0] || $entry['date'] >= $this->prepared_values[1]) {
					continue;
				}
				$month = substr($entry['date'], 0, 7);
				if (! isset($months[$month])) {
					$months[$month] = array('players' => array(), 'seconds' => 0);
				}
				if ($entry['seconds'] > 0) {
					$months[$month]['players'][$entry['player']] = true;
				}
				$months[$month]['seconds'] += $entry['seconds'];
			}
			$rows = array();
			foreach ($months as $month => $data) {
				$rows[] = array(
					'play_year'     => substr($month, 0, 4),
					'play_month'    => substr($month, 5, 2),
					'player_count'  => count($data['players']),
					'total_seconds' => $data['seconds'],
				);
			}
			return $rows;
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
			$rows[] = array(
				'login_year'  => substr($month, 0, 4),
				'login_month' => substr($month, 5, 2),
				'player_count' => $count,
			);
		}
		return $rows;
	}
}

/**
 * Return the input unchanged as the translation stub.
 *
 * @param string $text The text to translate.
 * @param string|null $domain The text domain.
 * @return string The untranslated input.
 */
function __(string $text, ?string $domain = null): string
{
	return $text;
}

/**
 * Return the escaped input as the translated text stub.
 *
 * @param string $text The text to translate.
 * @param string|null $domain The text domain.
 * @return string The escaped input.
 */
function esc_html__(string $text, ?string $domain = null): string
{
	return esc_html($text);
}

/**
 * Echo the escaped translated input.
 *
 * @param string $text The text to translate.
 * @param string|null $domain The text domain.
 */
function esc_html_e(string $text, ?string $domain = null): void
{
	echo esc_html($text);
}

/**
 * Escape text for HTML output.
 *
 * @param string $text The text to escape.
 * @return string The escaped text.
 */
function esc_html(string $text): string
{
	return htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
}

/**
 * Escape text for an HTML attribute.
 *
 * @param string $text The text to escape.
 * @return string The escaped attribute value.
 */
function esc_attr(string $text): string
{
	return esc_html($text);
}

/**
 * Echo the selected-attribute markup when two values match.
 *
 * @param mixed $value The option value.
 * @param mixed $current The currently selected value.
 */
function selected(mixed $value, mixed $current): void
{
	if ($value === $current) {
		echo ' selected="selected"';
	}
}

/**
 * Check whether a value is a WordPress error stub.
 *
 * @param mixed $value The value to check.
 * @return bool Whether the value is a WP_Error.
 */
function is_wp_error(mixed $value): bool
{
	return $value instanceof WP_Error;
}

/**
 * Record a shortcode callback.
 *
 * @param string $name The shortcode name.
 * @param callable $callback The shortcode callback.
 */
function add_shortcode(string $name, callable $callback): void
{
	$GLOBALS['shortcodes'][$name] = $callback;
}

/**
 * Record an action callback.
 *
 * @param string $name The action name.
 * @param callable $callback The action callback.
 */
function add_action(string $name, callable $callback): void
{
	$GLOBALS['actions'][$name] = $callback;
}

/**
 * Stub enqueuing a stylesheet.
 *
 * @param string $name The stylesheet handle.
 */
function wp_enqueue_style(string $name): void
{
}

/**
 * Stub enqueuing a script.
 *
 * @param string $name The script handle.
 */
function wp_enqueue_script(string $name): void
{
}

/**
 * Stub registering a stylesheet.
 *
 * @param mixed ...$args Registration arguments.
 */
function wp_register_style(mixed ...$args): void
{
}

/**
 * Stub registering a script.
 *
 * @param mixed ...$args Registration arguments.
 */
function wp_register_script(mixed ...$args): void
{
}

/**
 * Return the relative plugin asset path.
 *
 * @param string $path The asset path.
 * @param string|null $file The plugin file path.
 * @return string The unchanged asset path.
 */
function plugins_url(string $path, ?string $file = null): string
{
	return $path;
}

/**
 * Return the relative admin URL path.
 *
 * @param string $path The admin path.
 * @return string The unchanged path.
 */
function admin_url(string $path): string
{
	return $path;
}

/**
 * Record localized script data.
 *
 * @param string $handle The script handle.
 * @param string $name The JavaScript object name.
 * @param array<string, mixed> $data The localized values.
 */
function wp_localize_script(string $handle, string $name, array $data): void
{
	$GLOBALS['localized_scripts'][$handle] = $data;
}

/**
 * Return a unique ID using an incrementing test counter.
 *
 * @param string $prefix The ID prefix.
 * @return string The unique ID.
 */
function wp_unique_id(string $prefix): string
{
	static $id = 0;
	return $prefix . ++$id;
}

/**
 * Unslash a request value.
 *
 * @param mixed $value The value to unslash.
 * @return mixed The unslashed value.
 */
function wp_unslash(mixed $value): mixed
{
	return is_string($value) ? stripslashes($value) : $value;
}

/**
 * Capture a WordPress JSON error response as an exception.
 *
 * @param mixed $data The response payload.
 * @param int $status The HTTP status code.
 */
function wp_send_json_error(mixed $data, int $status): never
{
	throw new Json_Response(false, $data, $status);
}

/**
 * Capture a WordPress JSON success response as an exception.
 *
 * @param mixed $data The response payload.
 */
function wp_send_json_success(mixed $data): never
{
	throw new Json_Response(true, $data, 200);
}
