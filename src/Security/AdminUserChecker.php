<?php

declare(strict_types=1);

namespace App\Security;

use App\Entity\AdminUser;
use App\Repository\AdminUserRepository;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAccountStatusException;
use Symfony\Component\Security\Core\User\UserCheckerInterface;
use Symfony\Component\Security\Core\User\UserInterface;

final class AdminUserChecker implements UserCheckerInterface
{
    public function __construct(private readonly AdminUserRepository $users)
    {
    }

    public function checkPreAuth(UserInterface $user): void
    {
        if ($user instanceof AdminUser && !$user->canSignIn()) {
            throw new CustomUserMessageAccountStatusException('Invalid credentials.');
        }
    }

    public function checkPostAuth(UserInterface $user): void
    {
        if ($user instanceof AdminUser && $user->requiresPasswordChange() && !$this->users->consumeTemporaryPassword($user)) {
            throw new CustomUserMessageAccountStatusException('Invalid credentials.');
        }
    }
}
