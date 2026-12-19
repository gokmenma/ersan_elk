<?php

namespace App\Helper;

class ResponseCompression
{
    public static function enable(): bool
    {
        if (PHP_SAPI === 'cli' || headers_sent() || !extension_loaded('zlib')) {
            return false;
        }

        if (filter_var(ini_get('zlib.output_compression'), FILTER_VALIDATE_BOOLEAN)) {
            return true;
        }

        foreach (ob_list_handlers() as $handler) {
            if (stripos($handler, 'gzhandler') !== false || stripos($handler, 'zlib') !== false) {
                return true;
            }
        }

        $acceptEncoding = (string) ($_SERVER['HTTP_ACCEPT_ENCODING'] ?? '');
        if (stripos($acceptEncoding, 'gzip') === false) {
            return false;
        }

        ini_set('zlib.output_compression_level', '5');

        return ini_set('zlib.output_compression', '1') !== false;
    }
}
