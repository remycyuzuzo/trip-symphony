<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\AdminUserRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Security\Core\User\EquatableInterface;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\UserInterface;

#[ORM\Entity(repositoryClass: AdminUserRepository::class)]
#[ORM\Table(name: 'admin_user')]
class AdminUser implements UserInterface, PasswordAuthenticatedUserInterface, EquatableInterface
{
    use ImportedIdentity;

    #[ORM\Column(length: 100)]
    public string $fullName;

    #[ORM\Column(length: 180, unique: true, nullable: true)]
    private ?string $email = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $passwordHash = null;

    #[ORM\Column]
    private bool $active = false;

    #[ORM\Column(options: ['default' => false])]
    private bool $superAdmin = false;

    #[ORM\Column(length: 32, nullable: true)]
    private ?string $sessionVersion = null;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $temporaryPasswordExpiresAt = null;

    #[ORM\Column(options: ['default' => false])]
    private bool $temporaryPasswordUsed = false;

    public function __construct(string $fullName, string $email, bool $superAdmin = false)
    {
        $this->fullName = $fullName;
        $this->email = mb_strtolower(trim($email));
        $this->superAdmin = $superAdmin;
    }

    public function getUserIdentifier(): string
    {
        return $this->email ?? 'legacy-author:'.$this->id;
    }

    /** @return list<string> */
    public function getRoles(): array
    {
        if (!$this->active || !$this->hasLogin()) {
            return [];
        }

        if ($this->requiresPasswordChange()) {
            return ['ROLE_SET_PASSWORD'];
        }

        return [$this->superAdmin ? 'ROLE_SUPER_ADMIN' : 'ROLE_ADMIN'];
    }

    public function getPassword(): ?string
    {
        return $this->passwordHash;
    }

    public function replacePassword(string $hash, ?\DateTimeImmutable $expiresAt = null): void
    {
        $this->passwordHash = $hash;
        $this->temporaryPasswordExpiresAt = $expiresAt;
        $this->temporaryPasswordUsed = false;
        $this->revokeSessions();
    }

    public function setActive(bool $active): void
    {
        $this->active = $active;
        $this->revokeSessions();
    }

    public function setSuperAdmin(bool $superAdmin): void
    {
        $this->superAdmin = $superAdmin;
        $this->revokeSessions();
    }

    public function isSuperAdmin(): bool
    {
        return $this->superAdmin;
    }

    public function getSessionVersion(): ?string
    {
        return $this->sessionVersion;
    }

    public function revokeSessions(): void
    {
        $this->sessionVersion = bin2hex(random_bytes(16));
    }

    public function hasLogin(): bool
    {
        return null !== $this->email;
    }

    public function isActive(): bool
    {
        return $this->active;
    }

    public function requiresPasswordChange(): bool
    {
        return null !== $this->temporaryPasswordExpiresAt;
    }

    public function markTemporaryPasswordUsed(string $sessionVersion): void
    {
        $this->temporaryPasswordUsed = true;
        $this->sessionVersion = $sessionVersion;
    }

    public function canSignIn(): bool
    {
        return $this->canUseSession() && !$this->temporaryPasswordUsed;
    }

    private function canUseSession(): bool
    {
        return $this->active && $this->hasLogin() && null !== $this->passwordHash
            && (null === $this->temporaryPasswordExpiresAt || $this->temporaryPasswordExpiresAt > new \DateTimeImmutable());
    }

    public function isEqualTo(UserInterface $user): bool
    {
        return $user instanceof self && $this->id === $user->id
            && $this->getUserIdentifier() === $user->getUserIdentifier()
            && $this->sessionVersion === $user->sessionVersion
            && $this->getRoles() === $user->getRoles()
            && $user->canUseSession()
            && (!$user->requiresPasswordChange() || $user->temporaryPasswordUsed);
    }

    public function eraseCredentials(): void
    {
    }

    /** @return array<string, mixed> */
    public function __serialize(): array
    {
        $data = (array) $this;
        // Session equality uses the revision and the freshly loaded account.
        $data["\0".self::class."\0passwordHash"] = null;

        return $data;
    }
}
