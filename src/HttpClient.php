<?php

final class HttpClient
{
    public static function postJson(string $url, array $data, int $timeout = 15): array
    {
        return self::request($url, json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 'application/json', $timeout);
    }

    public static function postForm(string $url, array $data, int $timeout = 15): array
    {
        return self::request($url, http_build_query($data, '', '&', PHP_QUERY_RFC1738), 'application/x-www-form-urlencoded', $timeout);
    }

    private static function request(string $url, string $body, string $contentType, int $timeout): array
    {
        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_POST => true,
                CURLOPT_POSTFIELDS => $body,
                CURLOPT_HTTPHEADER => ['Content-Type: ' . $contentType, 'Accept: application/json'],
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT => $timeout,
                CURLOPT_CONNECTTIMEOUT => 5,
                CURLOPT_SSL_VERIFYPEER => true,
                CURLOPT_SSL_VERIFYHOST => 2,
            ]);
            $response = curl_exec($ch);
            $error = curl_error($ch);
            $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
            curl_close($ch);
            if ($response === false) {
                throw new RuntimeException('ارتباط با سرویس خارجی برقرار نشد: ' . $error);
            }
        } else {
            $context = stream_context_create(['http' => [
                'method' => 'POST',
                'header' => "Content-Type: $contentType\r\nAccept: application/json\r\nContent-Length: " . strlen($body),
                'content' => $body,
                'timeout' => $timeout,
                'ignore_errors' => true,
            ]]);
            $response = @file_get_contents($url, false, $context);
            if ($response === false) {
                throw new RuntimeException('ارتباط با سرویس خارجی برقرار نشد.');
            }
            $status = 200;
            foreach ($http_response_header ?? [] as $header) {
                if (preg_match('#^HTTP/\S+\s+(\d+)#', $header, $m)) {
                    $status = (int) $m[1];
                }
            }
        }
        $decoded = json_decode((string) $response, true);
        if (!is_array($decoded)) {
            throw new RuntimeException('پاسخ سرویس خارجی معتبر نیست (HTTP ' . $status . ').');
        }
        $decoded['_http_status'] = $status;
        return $decoded;
    }
}
