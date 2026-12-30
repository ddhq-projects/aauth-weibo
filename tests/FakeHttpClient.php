<?php

declare(strict_types=1);

namespace AAuthWeibo\Tests;

use AAuth\Social\Http\HttpClientInterface;
use AAuth\Social\Http\HttpRequest;
use AAuth\Social\Http\HttpResponse;

final class FakeHttpClient implements HttpClientInterface
{
    /** @var list<HttpRequest> */
    public array $requests = [];

    /** @param list<HttpResponse|\Throwable> $responses */
    public function __construct(private array $responses)
    {
    }

    public function send(HttpRequest $request): HttpResponse
    {
        $this->requests[] = $request;
        $response = array_shift($this->responses);

        if ($response instanceof \Throwable) {
            throw $response;
        }

        if (! $response instanceof HttpResponse) {
            throw new \RuntimeException('No fake HTTP response queued.');
        }

        return $response;
    }
}
