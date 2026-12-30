<?php


namespace Twilio\Http;


use GuzzleHttp\ClientInterface;
use GuzzleHttp\Exception\BadResponseException;
use GuzzleHttp\Promise\PromiseInterface;
use GuzzleHttp\Promise\RejectedPromise;
use GuzzleHttp\Psr7\Query;
use GuzzleHttp\Psr7\Request;
use Psr\Http\Message\ResponseInterface;
use Twilio\Exceptions\HttpException;
use Twilio\AuthStrategy\AuthStrategy;

final class GuzzleClient implements AsyncClient {
    /**
     * @var ClientInterface
     */
    private $client;

    public function __construct(ClientInterface $client) {
        $this->client = $client;
    }

    public function request(string $method, string $url,
                            array $params = [], array $data = [], array $headers = [],
                            ?string $user = null, ?string $password = null,
                            ?int $timeout = null, ?AuthStrategy $authStrategy = null): Response {
        try {
            $response = $this->client->send(
                ...$this->buildRequest($method, $url, $params, $data, $headers, $user, $password, $timeout, $authStrategy)
            );
        } catch (BadResponseException $exception) {
            $response = $exception->getResponse();
        } catch (\Exception $exception) {
            throw $this->httpException($exception);
        }

        return $this->buildResponse($response);
    }

    public function requestAsync(string $method, string $url,
                                 array $params = [], array $data = [], array $headers = [],
                                 ?string $user = null, ?string $password = null,
                                 ?int $timeout = null, ?AuthStrategy $authStrategy = null): PromiseInterface {
        try {
            $promise = $this->client->sendAsync(
                ...$this->buildRequest($method, $url, $params, $data, $headers, $user, $password, $timeout, $authStrategy)
            );
        } catch (\Exception $exception) {
            $promise = new RejectedPromise($exception);
        }

        return $promise->then(
            function (ResponseInterface $response): Response {
                return $this->buildResponse($response);
            },
            function ($reason): Response {
                if ($reason instanceof BadResponseException) {
                    return $this->buildResponse($reason->getResponse());
                }

                throw $this->httpException($reason instanceof \Throwable ? $reason : null);
            }
        );
    }

    /**
     * @return array Arguments for ClientInterface::send() and ClientInterface::sendAsync()
     */
    private function buildRequest(string $method, string $url,
                                  array $params, array $data, array $headers,
                                  ?string $user, ?string $password,
                                  ?int $timeout, ?AuthStrategy $authStrategy): array {
        $options = [
            'timeout' => $timeout,
            'allow_redirects' => false,
        ];

        if($user && $password) {
            $headers['Authorization'] = 'Basic ' . base64_encode($user . ':' . $password);
        }
        elseif ($authStrategy) {
            $headers['Authorization'] = $authStrategy->getAuthString();
        }

        if ($params) {
            $options['query'] = Query::build($params, PHP_QUERY_RFC1738);
        }

        if ($method === 'POST' || $method === 'PUT' || $method === 'PATCH') {
            if ($this->hasFile($data)) {
                $options['multipart'] = $this->buildMultipartParam($data);
            } elseif (($headers['Content-Type'] ?? null) === 'application/json') {
                $options['body'] = \json_encode($data);
            } else {
                $options['body'] = Query::build($data, PHP_QUERY_RFC1738);
                $headers['Content-Type'] = 'application/x-www-form-urlencoded';
            }
        }

        return [new Request($method, $url, $headers), $options];
    }

    private function buildResponse(ResponseInterface $response): Response {
        // Casting the body (stream) to a string performs a rewind, ensuring we return the entire response.
        // See https://stackoverflow.com/a/30549372/86696
        return new Response($response->getStatusCode(), (string)$response->getBody(), $response->getHeaders());
    }

    private function httpException(?\Throwable $previous): HttpException {
        return new HttpException('Unable to complete the HTTP request', 0, $previous);
    }

    private function hasFile(array $data): bool {
        foreach ($data as $value) {
            if ($value instanceof File) {
                return true;
            }
        }

        return false;
    }

    private function buildMultipartParam(array $data): array {
        $multipart = [];
        foreach ($data as $key => $value) {
            if ($value instanceof File) {
                $contents = $value->getContents();
                if ($contents === null) {
                    $contents = fopen($value->getFileName(), 'rb');
                }

                $chunk = [
                    'name' => $key,
                    'contents' => $contents,
                    'filename' => $value->getFileName(),
                ];

                if ($value->getContentType() !== null) {
                    $chunk['headers']['Content-Type'] = $value->getContentType();
                }
            } else {
                $chunk = [
                    'name' => $key,
                    'contents' => $value,
                ];
            }

            $multipart[] = $chunk;
        }

        return $multipart;
    }
}
