# Wereldbouw-Statistiek

Powers the statistics page on wereldbouw.net.

The shortcodes and its AJAX endpoint are public: do not use them if these aggregate counts should be private.

Chart.js is loaded from jsDelivr on pages containing the shortcode. Visitors' browsers contact that CDN; if it is unavailable, the chart cannot be displayed. The plugin does not change the Minecraft database. For large tables, assess the query performance before deciding whether an index on `player_first_login` is appropriate.

Run the PHP unit tests with `composer install` followed by `composer test`, and run the JavaScript checks with `node tests/statistics-test.js`. The PHP tests use test doubles rather than requiring a live WordPress installation or Minecraft database. PHPUnit is a development-only dependency; normal plugin installation does not require Composer.

The code was mostly generated with the help of Github Copilot, with me making manual changes to the code.

## Available shortcodes

* `[onzeserver_new_players]`: the plugin reads aggregate counts from `onzeserver_players.player_first_login`.
* `[onzeserver_unique_players]`: the number of distinct players with positive playtime in each month, from `onzeserver_playtimes`.
* `[onzeserver_playtime_hours]`: total monthly playtime from `onzeserver_playtimes`, summed in seconds and rounded to whole hours.
* `[onzeserver_shop_trades]`: monthly points traded in non-admin shops from `onzeserver_shop_receipts`, including purchases and sales. Monthly totals are rounded to whole points.
* `[onzeserver_votes]`: total votes cast per month from `onzeserver_votes.vote_timestamp`, including all players and websites.
