<?php

namespace Playbloom\Tests\app;

use org\bovigo\vfs\vfsStream;
use Playbloom\Model\Configuration;
use Playbloom\Tests\Traits\UserTrait;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\Response;

class ApplicationKernelTest extends WebTestCase
{
    use UserTrait;

    public function testUnavailablePageWhenIndexMissing(): void
    {
        vfsStream::setup();
        $client = self::createClient();
        $client->loginUser(self::createUser('reader'));
        $outputDir = $client->getContainer()->getParameter('kernel.project_dir') . '/' . Configuration::OUTPUT_DIR;
        $filesystem = new Filesystem();
        if ($filesystem->exists($outputDir . '/index.html')) {
            $filesystem->rename($outputDir . '/index.html', $renamed = $outputDir . '/_index.html');
        }

        try {
            $client->request('GET', '/');
            $response = $client->getResponse();
            $this->assertEquals(Response::HTTP_OK, $response->getStatusCode());
            self::assertPageTitleSame('Composer Repository currently not available');
        } finally {
            if (isset($renamed)) {
                $filesystem->rename($renamed, $outputDir . '/index.html');
            }
        }
    }
}
