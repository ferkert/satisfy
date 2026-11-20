<?php

namespace Playbloom\Controller;

use Playbloom\Service\Manager;
use Playbloom\Validator\EnvValidator;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;

abstract class AbstractProtectedController extends AbstractController
{
    /**
     * Check admin access. access_control already requires ROLE_ADMIN for /admin; this keeps
     * the controllers safe if that rule changes.
     */
    protected function checkAccess(): void
    {
        $this->denyAccessUnlessGranted('ROLE_ADMIN');
    }

    protected function checkEnvironment(): void
    {
        $validator = $this->container->get(EnvValidator::class);
        try {
            $validator->validate();
        } catch (\RuntimeException $exception) {
            $this->addFlash('warning', $exception->getMessage());
        }
    }

    public static function getSubscribedServices(): array
    {
        $services = parent::getSubscribedServices();
        $services[] = EnvValidator::class;
        $services[] = Manager::class;

        return $services;
    }
}
