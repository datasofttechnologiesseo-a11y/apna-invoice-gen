<?php

namespace App\Support;

/**
 * Is the site being run on a developer's own machine or network, going by its
 * address (APP_URL)? Error details and signing in without a password are for
 * there only, whatever else the .env of a real server says.
 */
final class ThisComputer
{
    public static function serves(?string $url): bool
    {
        $host = trim(strtolower((string) parse_url((string) $url, PHP_URL_HOST)), '[]');
        if ($host === '') {
            return false;
        }
        if ($host === 'localhost' || str_ends_with($host, '.localhost') || str_ends_with($host, '.test')) {
            return true;
        }

        // 127.0.0.1, ::1, 192.168.x.x and the like: not reachable from the internet.
        return filter_var($host, FILTER_VALIDATE_IP) !== false
            && filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false;
    }
}
