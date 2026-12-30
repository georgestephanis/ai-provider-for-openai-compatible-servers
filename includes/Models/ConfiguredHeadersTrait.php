<?php

/**
 * Custom request headers, shared by the model classes.
 *
 * @since 1.1.0
 *
 * @package WordPress\OpenAiCompatibleServersProvider
 */

declare(strict_types=1);

namespace WordPress\OpenAiCompatibleServersProvider\Models;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Adds the custom HTTP headers from the settings screen to a request.
 *
 * @since 1.1.0
 */
trait ConfiguredHeadersTrait
{
    /**
     * Adds the configured headers, then runs the request headers filter.
     *
     * @since 1.1.0
     *
     * @param array<string, string|list<string>> $headers The request's own headers.
     * @param string                             $path    The request path.
     * @param string                             $method  The HTTP method.
     * @return array<string, string|list<string>> The headers to send.
     */
    private function withConfiguredHeaders(array $headers, string $path, string $method): array
    {
        // Inject custom headers configured in settings, skipping anything that isn't a
        // syntactically valid HTTP header (guards against CR/LF and other injection attempts).
        $custom_headers_str = get_option('connectors_ai_openai_compatible_servers_headers', '[]');
        $custom_headers = json_decode($custom_headers_str, true);
        if (is_array($custom_headers)) {
            foreach ($custom_headers as $header) {
                if (!isset($header['key'], $header['value'])) {
                    continue;
                }
                $key = trim((string) $header['key']);
                $value = (string) $header['value'];
                if ('' === $key || !preg_match('/^[!#$%&\'*+\-.^_`|~0-9A-Za-z]+$/', $key)) {
                    continue;
                }
                if (false !== strpos($value, "\r") || false !== strpos($value, "\n")) {
                    continue;
                }
                $headers[$key] = $value;
            }
        }

        /**
         * Filters the HTTP headers for requests to the OpenAI-compatible server.
         *
         * @since 1.0.0
         *
         * @param array  $headers The HTTP headers array.
         * @param string $path    The request path (e.g., 'chat/completions').
         * @param string $method  The HTTP method (e.g. 'POST').
         */
        $filtered_headers = apply_filters(
            'connectors_ai_openai_compatible_servers_request_headers',
            $headers,
            $path,
            $method
        );
        if (is_array($filtered_headers)) { // Ignore callbacks that forget to return.
            $headers = $filtered_headers;
        }

        return $headers;
    }
}
