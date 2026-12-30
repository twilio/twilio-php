<?php


namespace Twilio\Http;


use GuzzleHttp\Promise\PromiseInterface;
use Twilio\AuthStrategy\AuthStrategy;

/**
 * An HTTP client that can also send requests without waiting for the response.
 *
 * The promises come from guzzlehttp/promises, which is installed with
 * guzzlehttp/guzzle. It is only needed when asynchronous requests are used.
 */
interface AsyncClient extends Client {
    /**
     * @return PromiseInterface Resolves to a \Twilio\Http\Response for every HTTP
     *                          status, rejects with a \Twilio\Exceptions\HttpException
     *                          when no response was received
     */
    public function requestAsync(string $method, string $url,
                                 array $params = [], array $data = [], array $headers = [],
                                 ?string $user = null, ?string $password = null,
                                 ?int $timeout = null, ?AuthStrategy $authStrategy = null): PromiseInterface;
}
