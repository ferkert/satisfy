<?php

namespace Playbloom\Tests\Controller;

use org\bovigo\vfs\vfsStream;
use Playbloom\Controller\IndexController;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\DependencyInjection\ServiceLocator;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

class IndexControllerTest extends KernelTestCase
{
    public function testUnavailablePageWithoutBuiltIndex(): void
    {
        $response = $this->createController(vfsStream::setup()->url())->indexAction();

        self::assertSame(200, $response->getStatusCode());
        self::assertStringStartsWith('<!DOCTYPE html>', ltrim((string) $response->getContent()));
        self::assertStringContainsString(
            'Composer Repository currently not available',
            (string) $response->getContent()
        );
    }

    public function testBuiltIndexIsServedWithoutAdminPartsForUsers(): void
    {
        $index = '<html>packages<!-- admin --><a href="admin">Manage</a><!-- /admin --></html>';
        $root = vfsStream::setup('root', null, ['var' => ['repository' => ['index.html' => $index]]]);

        self::assertSame('<html>packages</html>', $this->createController($root->url())->indexAction()->getContent());
        self::assertSame($index, $this->createController($root->url(), true)->indexAction()->getContent());
    }

    private function createController(string $projectDir, bool $admin = false): IndexController
    {
        $container = self::getContainer();
        $authorizationChecker = $this->createStub(AuthorizationCheckerInterface::class);
        $authorizationChecker->method('isGranted')->willReturn($admin);
        $controller = new IndexController($projectDir);
        $controller->setContainer(new ServiceLocator([
            'twig' => static fn (): object => $container->get('twig'),
            'security.authorization_checker' => static fn (): AuthorizationCheckerInterface => $authorizationChecker,
        ]));

        return $controller;
    }
}
