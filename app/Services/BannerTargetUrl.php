<?php

declare(strict_types=1);

namespace App\Services;

final class BannerTargetUrl
{
    public static function allowed(string $url): ?string
    {
        if ($url === '' || strlen($url) > 2048 || preg_match('~[^\x21-\x7e]|\\\\~', $url)) {
            return null;
        }

        $parts = parse_url($url);
        if ($parts === false || isset($parts['user']) || isset($parts['pass'])) {
            return null;
        }

        $path = $parts['path'] ?? '';
        $navigation = (require BASE_PATH . '/config/public-website.php')['navigation'];
        $publicFiles = array_column($navigation, 'file');

        if (!isset($parts['scheme'])) {
            return !isset($parts['host']) && in_array($path, $publicFiles, true)
                && is_file(BASE_PATH . '/public/' . $path) ? $url : null;
        }

        if (strtolower($parts['scheme']) !== 'https' || !isset($parts['host'])
            || filter_var($url, FILTER_VALIDATE_URL) === false) {
            return null;
        }

        // Require relative links for this site. Reject project and restricted endpoint
        // paths on absolute URLs as well, including host aliases and encoded paths.
        $host = strtolower(rtrim($parts['host'], '.'));
        $requestHost = parse_url('http://' . ($_SERVER['HTTP_HOST'] ?? 'localhost'), PHP_URL_HOST);
        $localHost = strtolower(rtrim(is_string($requestHost) ? $requestHost : '', '.'));
        $decodedPath = strtolower(rawurldecode($path));
        if ($host === $localHost || $host === 'localhost'
            || filter_var(trim($host, '[]'), FILTER_VALIDATE_IP) !== false
            || preg_match('~[\x00-\x20\x7f%\\\\]~', $decodedPath)
            || preg_match('~(?:^|/)sport[_-]?v3(?:/|$)~', $decodedPath)) {
            return null;
        }

        foreach (explode('/', $decodedPath) as $segment) {
            $file = explode(';', $segment, 2)[0];
            if (preg_match('~\A[a-z0-9_-]+\.php\z~', $file)
                && !in_array($file, $publicFiles, true)
                && is_file(BASE_PATH . '/public/' . $file)) {
                return null;
            }
        }

        return $url;
    }
}
