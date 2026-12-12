<?php

declare(strict_types=1);

namespace CaravelPay\Http;

use CaravelPay\Exception\NetworkException;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * WordPress HTTP API transport: wp_remote_request(), TLS verified, no redirects, response size capped.
 */
final class WpHttpTransport implements TransportInterface
{
    public const DEFAULT_MAX_BYTES = 1048576;

    /** @var string|null */
    private $caBundle;
    /** @var int */
    private $maxBytes;

    /**
     * @param array{ca_bundle?: string|null, max_bytes?: int} $options
     *        ca_bundle: path to a CA bundle, for hosts whose system bundle is outdated.
     *        max_bytes: largest response body accepted (default 1 MiB).
     */
    public function __construct(array $options = [])
    {
        $this->caBundle = isset($options['ca_bundle']) && '' !== (string) $options['ca_bundle'] ? (string) $options['ca_bundle'] : null;
        $this->maxBytes = isset($options['max_bytes']) ? max(1024, (int) $options['max_bytes']) : self::DEFAULT_MAX_BYTES;
    }

    public function send(string $method, string $url, array $headers, string $body, int $timeout, int $connectTimeout): Response
    {
        $effectiveTimeout = max(1, $timeout);
        if ($connectTimeout > 0 && $connectTimeout > $effectiveTimeout) {
            $effectiveTimeout = $connectTimeout;
        }
        $args = [
            'method' => strtoupper($method),
            'headers' => $headers,
            'body' => '' === $body ? null : $body,
            'timeout' => $effectiveTimeout,
            'redirection' => 0,
            'sslverify' => true,
            'limit_response_size' => $this->maxBytes + 1,
        ];
        if (null !== $this->caBundle) {
            $args['sslcertificates'] = $this->caBundle;
        }
        $response = wp_remote_request($url, $args);
        if (is_wp_error($response)) {
            throw new NetworkException('Caravel Pay could not be reached (' . esc_html($response->get_error_message()) . ').');
        }
        $status = (int) wp_remote_retrieve_response_code($response);
        if ($status < 100) {
            throw new NetworkException('Caravel Pay sent no HTTP status.');
        }
        $rawBody = (string) wp_remote_retrieve_body($response);
        if (strlen($rawBody) > $this->maxBytes) {
            throw new NetworkException('The Caravel Pay response was larger than ' . absint($this->maxBytes) . ' bytes.');
        }
        $rawHeaders = wp_remote_retrieve_headers($response);
        $responseHeaders = [];
        if (is_array($rawHeaders) || $rawHeaders instanceof \Traversable) {
            foreach ($rawHeaders as $name => $value) {
                $responseHeaders[strtolower((string) $name)] = is_array($value) ? (string) reset($value) : (string) $value;
            }
        }
        return new Response($status, $responseHeaders, $rawBody);
    }
}
