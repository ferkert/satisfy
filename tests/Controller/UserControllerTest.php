<?php

namespace Ferkert\Tests\Controller;

use Ferkert\Security\User;
use Ferkert\Security\UserStore;
use Ferkert\Tests\Traits\UserTrait;
use org\bovigo\vfs\vfsStream;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

class UserControllerTest extends WebTestCase
{
    use UserTrait;

    protected function setUp(): void
    {
        parent::setUp();
        vfsStream::setup();
    }

    public function testListShowsAllUsersAlphabeticallyWithRoleAndOwnAccount(): void
    {
        $client = self::createClient();
        // created like satisfy:user:add does, through the UserStore
        self::createUser('carol');
        self::createUser('Bob', true);
        self::loginAdmin($client);

        $crawler = $client->request(Request::METHOD_GET, '/admin/users');

        $this->assertResponseIsSuccessful();
        $rows = $crawler->filter('.repo-list .list-group-item');
        $this->assertSame(
            ['admin', 'Bob', 'carol'],
            $rows->filter('.repo-url')->each(static fn ($node) => $node->text())
        );
        $this->assertSame(
            ['Admin', 'Admin', 'User'],
            $rows->filter('.badge')->each(static fn ($node) => $node->text())
        );
        $this->assertSame('you', $rows->eq(0)->filter('.repo-source')->text());
        $this->assertCount(1, $crawler->filter('.repo-list .repo-source'));
        $this->assertSelectorTextContains('.app-nav .nav-link.active', 'Users');
    }

    #[DataProvider('adminRoles')]
    public function testAddUser(bool $admin): void
    {
        $client = self::createClient();
        $client->disableReboot();
        self::loginAdmin($client);

        $crawler = $client->request(Request::METHOD_GET, '/admin/users/new');
        $this->assertResponseIsSuccessful();
        $client->submit($crawler->filter('form')->form(), [
            'user[username]' => 'dave',
            'user[plainPassword][first]' => 'dave-password',
            'user[plainPassword][second]' => 'dave-password',
            'user[admin]' => $admin,
        ]);

        $this->assertResponseRedirects('/admin/users');
        $client->followRedirect();
        $this->assertSelectorTextContains('.alert', 'User "dave" added.');

        $user = $this->findUser('dave');
        $this->assertNotNull($user);
        $this->assertSame($admin, $user->isAdmin());
        $this->assertTrue($this->isPasswordValid($user, 'dave-password'));

        // Composer can sign in at once
        $client->request(Request::METHOD_GET, '/packages.json', [], [], [
            'PHP_AUTH_USER' => 'dave',
            'PHP_AUTH_PW' => 'dave-password',
        ]);
        $this->assertNotSame(Response::HTTP_UNAUTHORIZED, $client->getResponse()->getStatusCode());
    }

    /**
     * @return array<string, array{bool}>
     */
    public static function adminRoles(): array
    {
        return [
            'admin' => [true],
            'user' => [false],
        ];
    }

    public function testAddUserWithExistingNameFails(): void
    {
        $client = self::createClient();
        $client->disableReboot();
        $existing = self::createUser('dave', false, 'old-password');
        self::loginAdmin($client);

        $crawler = $client->request(Request::METHOD_GET, '/admin/users/new');
        $client->submit($crawler->filter('form')->form(), [
            'user[username]' => 'dave',
            'user[plainPassword][first]' => 'new-password',
            'user[plainPassword][second]' => 'new-password',
            'user[admin]' => true,
        ]);

        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->assertSelectorTextContains('#user_username_error1', 'A user with this name already exists.');
        $this->assertEquals($existing, $this->findUser('dave'));
    }

    /**
     * @param array<string, string> $values
     */
    #[DataProvider('invalidUsers')]
    public function testAddUserWithInvalidInputFails(array $values, string $field, string $error): void
    {
        $client = self::createClient();
        $client->disableReboot();
        self::loginAdmin($client);

        $crawler = $client->request(Request::METHOD_GET, '/admin/users/new');
        $client->submit($crawler->filter('form')->form(), $values + [
            'user[username]' => 'dave',
            'user[plainPassword][first]' => 'dave-password',
            'user[plainPassword][second]' => 'dave-password',
        ]);

        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->assertSelectorTextContains(sprintf('#%s_error1', $field), $error);
        $this->assertSame(['admin'], array_keys(self::getContainer()->get(UserStore::class)->all()));
    }

    /**
     * @return array<string, array{array<string, string>, string, string}>
     */
    public static function invalidUsers(): array
    {
        return [
            'username with a space' => [
                ['user[username]' => 'dave smith'],
                'user_username',
                'The username may only contain letters, digits, ".", "_" and "-".',
            ],
            'dot-only username' => [
                ['user[username]' => '..'],
                'user_username',
                'The username may only contain letters, digits, ".", "_" and "-".',
            ],
            'empty username' => [
                ['user[username]' => ''],
                'user_username',
                'This value should not be blank.',
            ],
            'short password' => [
                ['user[plainPassword][first]' => 'short', 'user[plainPassword][second]' => 'short'],
                'user_plainPassword_first',
                'The password must have at least 8 characters.',
            ],
            'empty password' => [
                ['user[plainPassword][first]' => '', 'user[plainPassword][second]' => ''],
                'user_plainPassword_first',
                'This value should not be blank.',
            ],
            'repeated password differs' => [
                ['user[plainPassword][second]' => 'other-password'],
                'user_plainPassword_first',
                'The passwords do not match.',
            ],
        ];
    }

    public function testEditRoleWithoutPasswordKeepsHash(): void
    {
        $client = self::createClient();
        $client->disableReboot();
        $user = self::createUser('dave');
        self::loginAdmin($client);

        $crawler = $client->request(Request::METHOD_GET, '/admin/users/dave/edit');
        $this->assertResponseIsSuccessful();
        $this->assertStringNotContainsString($user->getPassword(), (string) $client->getResponse()->getContent());
        $this->assertSelectorExists('a[href="/admin/users/dave/delete"]');
        $client->submit($crawler->filter('form')->form(), ['user[admin]' => true]);

        $this->assertResponseRedirects('/admin/users');
        $updated = $this->findUser('dave');
        $this->assertNotNull($updated);
        $this->assertTrue($updated->isAdmin());
        $this->assertSame($user->getPassword(), $updated->getPassword());
    }

    public function testEditRemovesAdminRoleOfAnotherAdmin(): void
    {
        $client = self::createClient();
        $client->disableReboot();
        self::createUser('dave', true);
        self::loginAdmin($client);

        $crawler = $client->request(Request::METHOD_GET, '/admin/users/dave/edit');
        $this->assertSelectorExists('input[type="checkbox"][name="user[admin]"][checked]:not([disabled])');
        $client->submit($crawler->filter('form')->form(), ['user[admin]' => false]);

        $this->assertResponseRedirects('/admin/users');
        $updated = $this->findUser('dave');
        $this->assertNotNull($updated);
        $this->assertFalse($updated->isAdmin());
    }

    public function testEditPasswordOfAnotherUser(): void
    {
        $client = self::createClient();
        $client->disableReboot();
        self::createUser('dave', false, 'old-password');
        self::loginAdmin($client);

        $crawler = $client->request(Request::METHOD_GET, '/admin/users/dave/edit');
        $client->submit($crawler->filter('form')->form(), [
            'user[plainPassword][first]' => 'new-password',
            'user[plainPassword][second]' => 'new-password',
        ]);

        $this->assertResponseRedirects('/admin/users');
        $updated = $this->findUser('dave');
        $this->assertNotNull($updated);
        $this->assertTrue($this->isPasswordValid($updated, 'new-password'));

        // the admin is still signed in as themselves, not as dave
        $crawler = $client->followRedirect();
        $this->assertResponseIsSuccessful();
        $this->assertSame(
            'admin',
            $crawler->filter('.repo-list .repo-source')->closest('.repo-link')?->filter('.repo-url')->text()
        );

        // Composer is turned away with the old password
        $client->request(Request::METHOD_GET, '/packages.json', [], [], [
            'PHP_AUTH_USER' => 'dave',
            'PHP_AUTH_PW' => 'old-password',
        ]);
        $this->assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED);
    }

    public function testEditWithShortPasswordFails(): void
    {
        $client = self::createClient();
        $client->disableReboot();
        $user = self::createUser('dave');
        self::loginAdmin($client);

        $crawler = $client->request(Request::METHOD_GET, '/admin/users/dave/edit');
        $client->submit($crawler->filter('form')->form(), [
            'user[plainPassword][first]' => 'short',
            'user[plainPassword][second]' => 'short',
        ]);

        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->assertSelectorTextContains(
            '#user_plainPassword_first_error1',
            'The password must have at least 8 characters.'
        );
        $this->assertSame($user->getPassword(), $this->findUser('dave')?->getPassword());
    }

    public function testEditOwnPasswordKeepsSession(): void
    {
        $client = self::createClient();
        $client->disableReboot();
        self::loginAdmin($client);

        $crawler = $client->request(Request::METHOD_GET, '/admin/users/admin/edit');
        $this->assertResponseIsSuccessful();
        $this->assertSelectorExists('input[type="checkbox"][name="user[admin]"][disabled]');
        $this->assertSelectorNotExists('a[href="/admin/users/admin/delete"]');
        $client->submit($crawler->filter('form')->form(), [
            'user[plainPassword][first]' => 'changed-password',
            'user[plainPassword][second]' => 'changed-password',
        ]);

        $this->assertResponseRedirects('/admin/users');
        $user = $this->findUser('admin');
        $this->assertNotNull($user);
        $this->assertTrue($user->isAdmin());
        $this->assertTrue($this->isPasswordValid($user, 'changed-password'));

        // still signed in with the new password hash
        $client->followRedirect();
        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('.alert', 'User "admin" updated.');
    }

    public function testRemovingOwnAdminRoleFails(): void
    {
        $client = self::createClient();
        $client->disableReboot();
        $admin = self::loginAdmin($client);

        $crawler = $client->request(Request::METHOD_GET, '/admin/users/admin/edit');
        $form = $crawler->filter('form')->form([
            'user[plainPassword][first]' => 'changed-password',
            'user[plainPassword][second]' => 'changed-password',
        ]);
        // what an unchecked, enabled checkbox would send
        $values = $form->getPhpValues();
        unset($values['user']['admin']);
        $client->request($form->getMethod(), $form->getUri(), $values);

        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->assertSelectorTextContains('#user_admin_error1', 'You cannot remove your own admin role.');
        $this->assertEquals($admin, $this->findUser('admin'));
    }

    public function testOwnAccountCannotBeDeleted(): void
    {
        $client = self::createClient();
        $client->disableReboot();
        $admin = self::loginAdmin($client);

        $client->request(Request::METHOD_GET, '/admin/users/admin/delete');
        $this->assertResponseRedirects('/admin/users');

        $client->request(Request::METHOD_DELETE, '/admin/users/admin/delete', [
            'delete_form' => ['_token' => $this->getDeleteToken($client)],
        ]);
        $this->assertResponseRedirects('/admin/users');
        $client->followRedirect();
        $this->assertSelectorTextContains('.alert', 'You cannot delete your own account.');
        $this->assertEquals($admin, $this->findUser('admin'));
    }

    public function testDeleteUser(): void
    {
        $client = self::createClient();
        $client->disableReboot();
        self::createUser('dave', false, 'dave-password');
        self::loginAdmin($client);

        $crawler = $client->request(Request::METHOD_GET, '/admin/users/dave/delete');
        $this->assertResponseIsSuccessful();
        $client->submit($crawler->filter('form')->form());

        $this->assertResponseRedirects('/admin/users');
        $client->followRedirect();
        $this->assertSelectorTextContains('.alert', 'User "dave" deleted.');
        $this->assertNull($this->findUser('dave'));

        // Composer is turned away
        $client->request(Request::METHOD_GET, '/packages.json', [], [], [
            'PHP_AUTH_USER' => 'dave',
            'PHP_AUTH_PW' => 'dave-password',
        ]);
        $this->assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED);
    }

    /**
     * @param array<string, mixed> $parameters
     */
    #[DataProvider('invalidDeleteRequests')]
    public function testDeleteWithoutValidCsrfTokenFails(array $parameters): void
    {
        $client = self::createClient();
        $client->disableReboot();
        $user = self::createUser('dave');
        self::loginAdmin($client);

        $client->request(Request::METHOD_DELETE, '/admin/users/dave/delete', $parameters);

        $this->assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        $this->assertSelectorTextContains('form .alert', 'The CSRF token is invalid.');
        $this->assertEquals($user, $this->findUser('dave'));
    }

    /**
     * @return array<string, array{array<string, mixed>}>
     */
    public static function invalidDeleteRequests(): array
    {
        return [
            'without token' => [[]],
            'with wrong token' => [['delete_form' => ['_token' => 'wrong']]],
        ];
    }

    #[DataProvider('unknownUserPaths')]
    public function testUnknownUserIsNotFound(string $method, string $path): void
    {
        $client = self::createClient();
        self::loginAdmin($client);
        // rethrown instead of rendered, so the expected 404 is not logged as an error
        $client->catchExceptions(false);

        $this->expectException(NotFoundHttpException::class);
        $client->request($method, $path);
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function unknownUserPaths(): array
    {
        return [
            'edit' => [Request::METHOD_GET, '/admin/users/unknown/edit'],
            'delete page' => [Request::METHOD_GET, '/admin/users/unknown/delete'],
            'delete' => [Request::METHOD_DELETE, '/admin/users/unknown/delete'],
        ];
    }

    public function testUserWithoutAdminRoleIsForbidden(): void
    {
        $client = self::createClient();
        $client->loginUser(self::createUser('reader'));

        $client->request(Request::METHOD_GET, '/admin/users');

        $this->assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
    }

    private function findUser(string $username): ?User
    {
        return self::getContainer()->get(UserStore::class)->find($username);
    }

    private function isPasswordValid(User $user, string $password): bool
    {
        return self::getContainer()->get(UserPasswordHasherInterface::class)->isPasswordValid($user, $password);
    }

    /**
     * A valid token of the delete form from the confirmation page of another user.
     */
    private function getDeleteToken(KernelBrowser $client): string
    {
        self::createUser('other');
        $crawler = $client->request(Request::METHOD_GET, '/admin/users/other/delete');

        return (string) $crawler->filter('input[name="delete_form[_token]"]')->attr('value');
    }
}
