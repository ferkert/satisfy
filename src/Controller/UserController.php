<?php

namespace Playbloom\Controller;

use Playbloom\Form\Type\DeleteFormType;
use Playbloom\Form\Type\UserType;
use Playbloom\Security\User;
use Playbloom\Security\UserStore;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Manages the accounts in users.json, like the satisfy:user:add|remove commands.
 *
 * An admin can neither delete their own account nor remove their own admin role. Only admins
 * reach this page, so there is always at least one admin left.
 */
class UserController extends AbstractProtectedController
{
    public function __construct(
        private readonly UserStore $store,
        private readonly UserPasswordHasherInterface $passwordHasher,
        private readonly Security $security,
    ) {
    }

    #[Route('/admin/users', name: 'user', methods: ['GET'])]
    public function indexAction(): Response
    {
        $this->checkAccess();

        $users = $this->store->all();
        ksort($users, SORT_NATURAL | SORT_FLAG_CASE);

        return $this->render('views/users.html.twig', ['users' => array_values($users)]);
    }

    #[Route('/admin/users/new', name: 'user_new', methods: ['GET', 'POST'])]
    public function newAction(Request $request): Response
    {
        $this->checkAccess();

        $form = $this->createForm(UserType::class, ['admin' => false], ['is_new' => true]);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            /** @var array{username: string, plainPassword: string, admin: bool} $data */
            $data = $form->getData();
            $username = $data['username'];

            $exists = $this->store->find($username) instanceof User;
            if (!$exists) {
                $this->store->save($this->createUser($username, $data['plainPassword'], $data['admin']));
                $this->addFlash('success', sprintf('User "%s" added.', $username));

                return $this->redirectToRoute('user');
            }
            $form->get('username')->addError(new FormError('A user with this name already exists.'));
        }

        return $this->render('views/user_form.html.twig', ['form' => $form, 'user' => null]);
    }

    #[Route('/admin/users/{username}/edit', name: 'user_edit', methods: ['GET', 'POST'])]
    public function editAction(Request $request, string $username): Response
    {
        $this->checkAccess();
        $user = $this->findUser($username);
        $isSelf = $this->isCurrentUser($user);

        $form = $this->createForm(UserType::class, ['admin' => $user->isAdmin()]);
        $form->handleRequest($request);
        if ($form->isSubmitted() && $form->isValid()) {
            /** @var array{plainPassword: ?string, admin: bool} $data */
            $data = $form->getData();
            $password = $data['plainPassword'];

            $removesOwnAdminRole = $isSelf && !$data['admin'];
            if (!$removesOwnAdminRole) {
                $updated = null === $password
                    ? new User($user->getUserIdentifier(), $user->getPassword(), $data['admin'])
                    : $this->createUser($user->getUserIdentifier(), $password, $data['admin']);
                $this->store->save($updated);

                // a new password ends the sessions of the user (see User::__serialize()), so
                // sign in again with it to keep the current session
                if ($isSelf && null !== $password) {
                    $this->security->login($updated, 'form_login', 'main');
                }

                $this->addFlash('success', sprintf('User "%s" updated.', $user->getUserIdentifier()));

                return $this->redirectToRoute('user');
            }
            $form->get('admin')->addError(new FormError('You cannot remove your own admin role.'));
        }

        return $this->render('views/user_form.html.twig', ['form' => $form, 'user' => $user, 'is_self' => $isSelf]);
    }

    #[Route('/admin/users/{username}/delete', name: 'user_delete', methods: ['GET', 'DELETE'])]
    public function deleteAction(Request $request, string $username): Response
    {
        $this->checkAccess();
        $user = $this->findUser($username);

        if ($this->isCurrentUser($user)) {
            $this->addFlash('error', 'You cannot delete your own account.');

            return $this->redirectToRoute('user');
        }

        $form = $this->createForm(DeleteFormType::class);
        $form->handleRequest($request);
        // handleRequest() ignores a DELETE without the form's fields; submit it anyway, so a
        // missing CSRF token is an error like a wrong one
        if ($request->isMethod(Request::METHOD_DELETE) && !$form->isSubmitted()) {
            $form->submit([]);
        }

        if ($form->isSubmitted() && $form->isValid()) {
            $this->store->remove($user->getUserIdentifier());
            $this->addFlash('success', sprintf('User "%s" deleted.', $user->getUserIdentifier()));

            return $this->redirectToRoute('user');
        }

        return $this->render('views/user_delete.html.twig', ['form' => $form, 'user' => $user]);
    }

    private function findUser(string $username): User
    {
        return $this->store->find($username)
            ?? throw new NotFoundHttpException(sprintf('There is no user "%s".', $username));
    }

    private function isCurrentUser(User $user): bool
    {
        return $this->getUser()?->getUserIdentifier() === $user->getUserIdentifier();
    }

    private function createUser(string $username, string $password, bool $admin): User
    {
        $hash = $this->passwordHasher->hashPassword(new User($username, '', $admin), $password);

        return new User($username, $hash, $admin);
    }
}
