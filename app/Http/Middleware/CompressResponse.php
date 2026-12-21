<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Gzips text responses (HTML, JSON, XML) when the browser accepts it and the web server has not done it already
 * (owner 2026-12-21: the cPanel server sent 290 KB pages uncompressed). Outermost global middleware, so it sees the
 * final body. Streams, files, small bodies and anything already encoded pass through untouched.
 */
class CompressResponse
{
    private const MIN_BYTES = 1024;

    private const TYPES = ['text/html', 'application/json', 'application/xml', 'text/xml', 'text/plain', 'application/rss+xml'];

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if (! function_exists('gzencode')
            || $response instanceof StreamedResponse || $response instanceof BinaryFileResponse
            || $request->isMethod('HEAD')
            || $response->headers->has('Content-Encoding')
            || ! preg_match('/\bgzip\b/i', (string) $request->headers->get('Accept-Encoding'))
            || filter_var(ini_get('zlib.output_compression'), FILTER_VALIDATE_BOOLEAN)) {
            return $response;
        }

        $type = strtolower(strtok((string) $response->headers->get('Content-Type', ''), ';'));
        $body = $response->getContent();
        if (! in_array(trim($type), self::TYPES, true) || $body === false || strlen($body) < self::MIN_BYTES) {
            return $response;
        }

        $gz = gzencode($body, 6);
        if ($gz === false) {
            return $response;
        }
        $response->setContent($gz);
        $response->headers->set('Content-Encoding', 'gzip');
        $response->headers->set('Content-Length', (string) strlen($gz));
        $response->setVary(array_unique([...$response->getVary(), 'Accept-Encoding']));

        return $response;
    }
}
