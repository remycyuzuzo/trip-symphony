<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\AdminUser;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\Security\Core\Exception\UnsupportedUserException;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\PasswordUpgraderInterface;

/** @extends ServiceEntityRepository<AdminUser> */
final class AdminUserRepository extends ServiceEntityRepository implements PasswordUpgraderInterface
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, AdminUser::class);
    }

    public function upgradePassword(PasswordAuthenticatedUserInterface $user, string $newHashedPassword): void
    {
        if (!$user instanceof AdminUser) {
            throw new UnsupportedUserException();
        }

        $this->getEntityManager()->getConnection()->executeStatement(
            'UPDATE admin_user SET password_hash = ? WHERE id = ? AND session_version <=> ? AND password_hash = ?',
            [$newHashedPassword, $user->id, $user->getSessionVersion(), $user->getPassword()],
        );
    }

    public function consumeTemporaryPassword(AdminUser $user): bool
    {
        // Claim the credential after password and CSRF verification, before opening the session.
        $sessionVersion = bin2hex(random_bytes(16));
        $changed = $this->getEntityManager()->getConnection()->executeStatement(
            'UPDATE admin_user SET temporary_password_used = 1, session_version = ?
            WHERE id = ? AND session_version <=> ? AND active = 1 AND temporary_password_used = 0 AND temporary_password_expires_at > ?',
            [$sessionVersion, $user->id, $user->getSessionVersion(), new \DateTimeImmutable()],
            [Types::STRING, Types::INTEGER, Types::STRING, Types::DATETIME_IMMUTABLE],
        );

        if (1 === $changed) {
            $user->markTemporaryPasswordUsed($sessionVersion);

            return true;
        }

        return false;
    }
}
