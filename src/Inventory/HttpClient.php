<?php

declare(strict_types=1);

namespace ColorChecker\Inventory;

use ColorChecker\InputException;

/**
 * Minimal HTTP GET. Uses curl when it is installed and falls back to a stream context otherwise.
 */
class HttpClient
{
    private const int MAX_BYTES = 33554432;

    public function get(string $url, int $timeoutSeconds): string
    {
        return function_exists('curl_init') ? $this->getWithCurl($url, $timeoutSeconds) : $this->getWithStream($url, $timeoutSeconds);
    }

    private function getWithCurl(string $url, int $timeoutSeconds): string
    {
        $curl = curl_init($url);
        if ($curl === false) {
            throw new InputException('Could not start the request to Spoolman.');
        }
        $body = '';
        curl_setopt_array($curl, [
            CURLOPT_HTTPHEADER => ['Accept: application/json'],
            CURLOPT_CONNECTTIMEOUT => $timeoutSeconds,
            CURLOPT_TIMEOUT => $timeoutSeconds,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_WRITEFUNCTION => static function ($handle, string $chunk) use (&$body): int {
                $body .= $chunk;

                return strlen($body) > self::MAX_BYTES ? 0 : strlen($chunk);
            },
        ]);
        $ok = curl_exec($curl);
        $status = curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        $error = curl_error($curl);
        if ($ok === false) {
            throw new InputException('Could not reach Spoolman: ' . ($error === '' ? 'unknown error' : $error) . '.');
        }

        return self::checkStatus($status, $body);
    }

    private function getWithStream(string $url, int $timeoutSeconds): string
    {
        $context = stream_context_create(['http' => [
            'method' => 'GET',
            'timeout' => $timeoutSeconds,
            'ignore_errors' => true,
            'follow_location' => 0,
            'header' => "Accept: application/json\r\n",
        ]]);
        $body = @file_get_contents($url, false, $context, 0, self::MAX_BYTES);
        if ($body === false) {
            throw new InputException('Could not reach Spoolman.');
        }
        $headers = function_exists('http_get_last_response_headers') ? http_get_last_response_headers() : null;
        $status = is_array($headers) && isset($headers[0]) && preg_match('#^HTTP/\S+\s+(\d{3})#', $headers[0], $match) === 1 ? (int) $match[1] : 200;

        return self::checkStatus($status, $body);
    }

    private static function checkStatus(int $status, string $body): string
    {
        if ($status < 200 || $status > 299) {
            throw new InputException('Spoolman answered with HTTP status ' . $status . '.');
        }

        return $body;
    }
}
