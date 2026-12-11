<?php

namespace Playbloom\Tests\Controller;

use org\bovigo\vfs\vfsStream;
use Playbloom\Tests\Traits\UserTrait;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

class SecurityControllerTest extends WebTestCase
{
    use UserTrait;

    protected function setUp(): void
    {
        parent::setUp();
        vfsStream::setup();
    }

    public function testAdminLogin(): void
    {
        $client = self::createClient();
        $client->disableReboot();
        self::createUser('test', true, 'test-password');

        // must redirect to login form
        $client->request(Request::METHOD_GET, '/admin');
        $response = $client->getResponse();
        $this->assertEquals(Response::HTTP_FOUND, $response->getStatusCode());
        $this->assertStringEndsWith('/login', $response->headers->get('location'));

        $crawler = $client->request(Request::METHOD_GET, '/login');
        $response = $client->getResponse();
        $this->assertTrue($response->isSuccessful());

        // submit a wrong password
        $form = $crawler->filterXPath('//form')->form();
        $client->submit(
            $form,
            [
                '_username' => 'test',
                '_password' => 'wrong-password',
            ]
        );
        $response = $client->getResponse();
        $this->assertInstanceOf(RedirectResponse::class, $response);
        $this->assertTrue($response->isRedirection());
        $this->assertStringEndsWith('/login', $response->getTargetUrl());

        $client->submit($form, ['_username' => 'test', '_password' => 'test-password']);
        $response = $client->getResponse();
        $this->assertInstanceOf(RedirectResponse::class, $response);
        $this->assertTrue($response->isRedirection());
        $this->assertStringEndsWith('/admin', $response->getTargetUrl());

        // authenticated and able to see admin section
        $client->request(Request::METHOD_GET, '/admin');
        $response = $client->getResponse();
        $this->assertTrue($response->isSuccessful());
    }

    public function testPackagePageNeedsLogin(): void
    {
        $client = self::createClient();
        $client->disableReboot();
        self::createUser('reader', false, 'reader-password');

        $client->request(Request::METHOD_GET, '/');
        $this->assertResponseRedirects('/login');

        // after signing in, the user is back on the package page
        $crawler = $client->followRedirect();
        $client->submit($crawler->filterXPath('//form')->form(), [
            '_username' => 'reader',
            '_password' => 'reader-password',
        ]);
        $this->assertResponseRedirects('/');
    }

    public function testWebhookNeedsNoLogin(): void
    {
        $client = self::createClient();
        // rethrown instead of rendered, so the expected 400 is not logged as an error
        $client->catchExceptions(false);

        // reaches the webhook, which rejects the empty payload, instead of a login redirect or a 401
        $this->expectException(BadRequestHttpException::class);
        $client->request(Request::METHOD_POST, '/webhook/github');
    }

    public function testUserWithoutAdminRoleIsForbiddenInAdmin(): void
    {
        $client = self::createClient();
        $client->loginUser(self::createUser('reader'));

        $client->request(Request::METHOD_GET, '/admin');

        $this->assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
        self::assertPageTitleSame('Access denied');
        $this->assertSelectorNotExists('.app-nav');
    }
}
