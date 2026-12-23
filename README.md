# Wereldbouw-Statistiek

Powers the statistics page on wereldbouw.net.

The shortcodes and its AJAX endpoint are public: do not use them if these aggregate counts should be private.

Chart.js is loaded from jsDelivr on pages containing the shortcode. Visitors' browsers contact that CDN; if it is unavailable, the chart cannot be displayed. The plugin does not change the Minecraft database. For large tables, assess the query performance before deciding whether an index on `player_first_login` is appropriate.

Run the standalone checks with `php tests/player-statistics-test.php` and `node tests/statistics-test.js`. They use test doubles rather than the live WordPress installation or Minecraft database.

The code was mostly generated with the help of Github Copilot, with me making manual changes to the code.

## Available shortcodes

* `[onzeserver_new_players]`: the plugin reads aggregate counts from `onzeserver_players.player_first_login`.
