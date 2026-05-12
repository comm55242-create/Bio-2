<?php
/**
 * configApp.php — Lightweight config for Web UI tools ONLY.
 * 
 * This file is completely separate from the pipeline's config.php.
 * It provides only what the web apps need (timezone, error settings).
 * It does NOT touch Oracle, SQL Server, or any pipeline paths.
 */

date_default_timezone_set("Africa/Accra");

error_reporting(E_ALL);
ini_set('display_errors', 1);
ini_set('memory_limit', '2G');
ini_set('post_max_size', '200M');
ini_set('upload_max_filesize', '200M');
ini_set('max_execution_time', '300');

// Unified Python environment (Test Server)
if (!defined('PYTHON_EXECUTABLE')) {
    define('PYTHON_EXECUTABLE', 'C:\\Program Files\\Python311\\python.exe');
}
