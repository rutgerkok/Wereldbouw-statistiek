<?php

/**
 * Load the WordPress test doubles and plugin code for the isolated test suite.
 */
define('ABSPATH', __DIR__);
define('ARRAY_A', 'ARRAY_A');

require_once __DIR__ . '/Support/WordPressStubs.php';
require_once __DIR__ . '/../onzeserver-statistiek.php';
require_once __DIR__ . '/Support/StatisticsTestCase.php';
