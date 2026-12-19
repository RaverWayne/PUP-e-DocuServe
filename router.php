<?php
/**
 * Router for PHP's built in server (used on Railway).
 * The built in server ignores .htaccess, so the blocking rules live here.
 */
$path = urldecode(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?? '/');

// Block dotfiles and dot folders (.git, .env, .htaccess ...), traversal, and null bytes
$blockedPath  = (bool) preg_match('#(^|/)\.#', $path) || str_contains($path, '..') || str_contains($path, "\0");

// Allow only the two AJAX URL-signer endpoints inside /includes/
$isAllowedInclude = (bool) preg_match('#^/includes/(get_profile_url|get_slip_url)\.php$#i', $path);

// Block internal folders that should never be opened from a browser
$blockedPath  = $blockedPath || (!$isAllowedInclude && (bool) preg_match('#^/(database|tests|vendor|config|includes|Edocuserve files|md files|survey_statistical_data)(/|$)#i', $path));

// Block files that are not meant to be downloaded
$blockedFile  = (bool) preg_match('#\.(sql|md|log|lock|json|ini|jsonl|example|bak|dist|yml|yaml|toml|xlsx|docx|sh|ps1|py)$#i', $path)
             || (bool) preg_match('#(^|/)(Dockerfile(\s*\(1\))?|router\.php|composer\.phar)$#i', $path);

// robots.txt and sitemap.xml stay public; composer/package files are caught above
if ($blockedPath || $blockedFile) {
    http_response_code(404);
    require __DIR__ . '/404.php';
    exit;
}

// Let the built in server handle everything else (static files and PHP)
return false;
