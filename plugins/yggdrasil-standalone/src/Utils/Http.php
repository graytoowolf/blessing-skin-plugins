<?php

namespace LittleSkin\YggdrasilStandalone\Utils;

class Http
{
    public static function parseRequest()
    {
        $putdata = fopen('php://input', 'r');

        $raw_data = '';

        while ($chunk = fread($putdata, 1024)) {
            $raw_data .= $chunk;
        }

        fclose($putdata);

        $boundary = substr($raw_data, 0, strpos($raw_data, "\r\n"));

        if (empty($boundary)) {
            parse_str($raw_data, $data);

            return $data;
        }

        $parts = array_slice(explode($boundary, $raw_data), 1);
        $data = [];

        foreach ($parts as $part) {
            if ($part == "--\r\n") {
                break;
            }

            $part = ltrim($part, "\r\n");
            [$raw_headers, $body] = explode("\r\n\r\n", $part, 2);

            $raw_headers = explode("\r\n", $raw_headers);
            $headers = [];
            foreach ($raw_headers as $header) {
                [$name, $value] = explode(':', $header);
                $headers[strtolower($name)] = ltrim($value, ' ');
            }

            if (isset($headers['content-disposition'])) {
                $filename = null;
                $tmp_name = null;
                preg_match(
                    '/^(.+); *name="([^"]+)"(; *filename="([^"]+)")?/',
                    $headers['content-disposition'],
                    $matches
                );
                [, $type, $name] = $matches;

                if (isset($matches[4])) {
                    if (isset($data[$matches[2]])) {
                        continue;
                    }

                    $filename = $matches[4];
                    $filename_parts = pathinfo($filename);
                    $tmp_name = tempnam(ini_get('upload_tmp_dir'), $filename_parts['filename']);

                    $data[$matches[2]] = [
                        'error' => 0,
                        'name' => $filename,
                        'tmp_name' => $tmp_name,
                        'size' => strlen($body),
                        'type' => $value,
                    ];

                    file_put_contents($tmp_name, $body);
                } else {
                    $data[$name] = substr($body, 0, strlen($body) - 2);
                }
            }
        }

        return $data;
    }
}
