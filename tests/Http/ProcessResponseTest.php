<?php

declare(strict_types=1);

namespace Ferkert\Tests\Http;

use Ferkert\Http\ProcessResponse;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Response;

class ProcessResponseTest extends TestCase
{
    public function testStreamsEachLineAsServerSentEventAndEndsWithDone(): void
    {
        $response = ProcessResponse::createFromOutput(new \ArrayIterator(['bin/satis build', 'Scanning packages']));

        $this->assertSame(Response::HTTP_OK, $response->getStatusCode());
        $this->assertSame('text/event-stream', $response->headers->get('Content-Type'));

        ob_start();
        $response->sendContent();
        $content = ob_get_clean();

        $this->assertSame(
            "data: bin/satis build\n\ndata: Scanning packages\n\ndata: __done__\n\n",
            $content,
        );
    }
}
