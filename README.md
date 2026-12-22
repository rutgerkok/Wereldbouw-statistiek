# OnzeServer Statistiek

Activate the plugin in WordPress and add `[onzeserver_new_players]` to a public page or post. The chart initially shows monthly new-player counts for the current year. Visitors can select a start and end year, including months with no new players. The first and last selected years are limited to the available month bounds, which include at least the current month and preceding 11 months. A visually hidden data table remains available to screen readers. JavaScript is required to display the chart.

The plugin reads aggregate counts from `onzeserver_players.player_first_login` using WordPress's database connection; the database user needs `SELECT` permission on that table. The column is assumed to contain Amsterdam local wall-clock times. Calendar months are grouped directly, independently of the WordPress timezone setting. No player names or IDs are returned. The shortcode and its AJAX endpoint are public: do not use them if these aggregate counts should be private.

Chart.js is loaded from jsDelivr on pages containing the shortcode. Visitors' browsers contact that CDN; if it is unavailable, the chart cannot be displayed. The plugin does not change the Minecraft database. For large tables, assess the query performance before deciding whether an index on `player_first_login` is appropriate.

Run the standalone checks with `php tests/player-statistics-test.php` and `node tests/statistics-test.js`. They use test doubles rather than the live WordPress installation or Minecraft database.
