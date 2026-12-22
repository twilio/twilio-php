<?php

namespace Twilio\Metadata;

/**
 * Response headers from transports such as cURL (strings) and Guzzle (lists of strings).
 *
 * @internal
 */
trait ResponseHeaders
{
    /** @var array<string, string|string[]> */
    private $headers;

    /**
     * Return the headers exactly as provided by the transport.
     *
     * @return array<string, string|string[]>
     */
    public function getHeaders(): array
    {
        return $this->headers;
    }

    /**
     * Look up a header by name, ignoring case. Return its first value or null if absent.
     * Use getHeaders() for all values of repeated headers such as Set-Cookie.
     */
    public function getHeader(string $headerName): ?string
    {
        $value = $this->headers[$headerName] ?? null;
        if ($value === null) {
            foreach ($this->headers as $name => $candidate) {
                if (strcasecmp($name, $headerName) === 0) {
                    $value = $candidate;
                    break;
                }
            }
        }

        if (is_array($value)) {
            return $value === [] ? null : reset($value);
        }

        return $value;
    }
}
