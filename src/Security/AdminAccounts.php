<?php

declare(strict_types=1);

namespace App\Security;

use App\Entity\AdminUser;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

final class AdminAccounts
{
    public function __construct(
        private readonly EntityManagerInterface $entities,
        private readonly UserPasswordHasherInterface $hasher,
    ) {
    }

    public function create(
        string $name,
        string $email,
        #[\SensitiveParameter] string $password,
        bool $superAdmin = false,
        bool $temporary = false,
        ?AdminUser $actor = null,
    ): ?AdminUser {
        $user = new AdminUser($name, $email, $superAdmin);
        $user->replacePassword($this->hasher->hashPassword($user, $password), $this->expiry($temporary));
        $user->setActive(true);

        $save = function () use ($user): void {
            $this->entities->persist($user);
            $this->entities->flush();
        };

        if (null === $actor) {
            $save();
        } elseif (!$this->saveIfCurrent([$actor], $save)) {
            return null;
        }

        return $user;
    }

    public function changePassword(
        AdminUser $actor,
        AdminUser $user,
        #[\SensitiveParameter] string $password,
        bool $temporary = false,
    ): bool {
        // Hash outside the account lock.
        $hash = $this->hasher->hashPassword($user, $password);
        $expiresAt = $this->expiry($temporary);

        return $this->update($actor, $user, static fn () => $user->replacePassword($hash, $expiresAt));
    }

    public function update(AdminUser $actor, AdminUser $user, \Closure $apply): bool
    {
        return $this->saveIfCurrent([$actor, $user], function () use ($apply): void {
            $apply();
            $this->entities->flush();
        });
    }

    private function expiry(bool $temporary): ?\DateTimeImmutable
    {
        return $temporary ? new \DateTimeImmutable('+24 hours') : null;
    }

    /** @param list<AdminUser> $users */
    private function saveIfCurrent(array $users, \Closure $save): bool
    {
        $versions = [];
        foreach ($users as $user) {
            $versions[$user->id ?? throw new \LogicException('Expected a saved administrator.')] = $user->getSessionVersion();
        }
        ksort($versions);
        $connection = $this->entities->getConnection();

        return $connection->transactional(static function () use ($connection, $versions, $save): bool {
            $current = $connection->fetchAllKeyValue(
                'SELECT id, session_version FROM admin_user WHERE id IN (?) ORDER BY id FOR UPDATE',
                [array_keys($versions)],
                [ArrayParameterType::INTEGER],
            );

            if ($current !== $versions) {
                return false;
            }

            $save();

            return true;
        });
    }
}
