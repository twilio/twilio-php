<?php


namespace Twilio\Tests\Unit;


use GuzzleHttp\Client as Guzzle;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Promise\Utils;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use Twilio\Domain;
use Twilio\Exceptions\ConfigurationException;
use Twilio\Exceptions\HttpException;
use Twilio\Exceptions\RestException;
use Twilio\Http\Client as HttpClient;
use Twilio\Http\CurlClient;
use Twilio\Http\GuzzleClient;
use Twilio\Rest\Client;
use Twilio\Version;

class AsyncRequestTest extends UnitTest {
    public function testFailingRequestsRejectOnlyTheirOwnPromise(): void {
        $version = $this->version(new GuzzleClient(new Guzzle(['handler' => HandlerStack::create(new MockHandler([
            new Response(201, [], '{"sid": "CA1"}'),
            new Response(400, [], '{"code": 21211, "message": "Invalid number", "more_info": "https://example.com", "status": 400}'),
            new ConnectException('Connection refused', new Request('POST', 'https://api.twilio.com')),
            new Response(201, [], '{"sid": "CA2"}'),
        ]))])));

        $promises = [];
        for ($i = 0; $i < 4; $i++) {
            $promises[] = $version->handleRequestAsync('POST', '/Calls.json', [], ['To' => '+1'], [], 'create');
        }
        $results = Utils::settle($promises)->wait();

        $this->assertSame('CA1', $results[0]['value']->getContent()['sid']);
        $this->assertSame('CA2', $results[3]['value']->getContent()['sid']);
        $this->assertInstanceOf(RestException::class, $results[1]['reason']);
        $this->assertSame('[HTTP 400] Unable to create record: Invalid number', $results[1]['reason']->getMessage());
        $this->assertSame(21211, $results[1]['reason']->getCode());
        $this->assertInstanceOf(HttpException::class, $results[2]['reason']);
    }

    public function testAsyncRequestSendsTheSameRequestAsTheSynchronousOne(): void {
        $mock = new MockHandler([new Response(), new Response()]);
        $version = $this->version(new GuzzleClient(new Guzzle(['handler' => HandlerStack::create($mock)])));
        $arguments = ['POST', '/Calls.json', ['Page' => '1'], ['To' => '+1'], ['X-Custom' => 'value'], 'create'];

        $version->handleRequest(...$arguments);
        $request = $mock->getLastRequest();
        $version->handleRequestAsync(...$arguments)->wait();
        $asyncRequest = $mock->getLastRequest();

        $this->assertNotSame($request, $asyncRequest);
        $this->assertSame((string)$request->getUri(), (string)$asyncRequest->getUri());
        $this->assertSame((string)$request->getBody(), (string)$asyncRequest->getBody());
        $this->assertSame($request->getHeaders(), $asyncRequest->getHeaders());
    }

    public function testClientWithoutAsyncSupportFails(): void {
        $this->expectException(ConfigurationException::class);
        $this->expectExceptionMessage(CurlClient::class . ' does not');
        $this->version(new CurlClient())->handleRequestAsync('GET', '/Calls.json');
    }

    private function version(HttpClient $httpClient): Version {
        $client = new Client('username', 'password', null, null, $httpClient);
        $domain = new class($client) extends Domain {
            public function absoluteUrl(string $uri): string {
                return 'https://api.twilio.com/' . $uri;
            }
        };

        return new class($domain) extends Version {
        };
    }
}
