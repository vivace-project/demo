<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace App\Entity;

use App\Repository\UserRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * A member of the staff who works in the admin. The roles decide which admins they see (Vivace's role security
 * handler, config/packages/security.yaml); "pilot" puts them into the group that tries beta features.
 */
#[ORM\Entity(repositoryClass: UserRepository::class)]
#[ORM\Table(name: 'app_user')]
#[UniqueEntity('username')]
class User implements UserInterface, PasswordAuthenticatedUserInterface
{
    public const ROLES = [
        'Administrator' => 'ROLE_SUPER_ADMIN',
        'Sales'         => 'ROLE_SALES',
        'Accounting'    => 'ROLE_ACCOUNTING',
        'Catalog'       => 'ROLE_CATALOG',
    ];

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 50, unique: true)]
    #[Assert\NotBlank]
    #[Assert\Regex('/^[a-z][a-z0-9._-]*$/', message: 'Use lowercase letters, digits, dots, dashes and underscores.')]
    private string $username = '';

    #[ORM\Column(length: 100)]
    #[Assert\NotBlank]
    private string $fullName = '';

    #[ORM\Column(length: 180)]
    #[Assert\NotBlank]
    #[Assert\Email]
    private string $email = '';

    /** @var list<string> */
    #[ORM\Column(type: Types::JSON)]
    private array $roles = [];

    #[ORM\Column]
    private string $password = '';

    /** Set in the admin form, hashed by UserAdmin before it is saved; never stored. */
    #[Assert\Length(min: 4)]
    private ?string $plainPassword = null;

    #[ORM\Column]
    private bool $enabled = true;

    #[ORM\Column]
    private bool $pilot = false;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $lastLoginAt = null;

    public function __toString(): string
    {
        return '' !== $this->fullName ? $this->fullName : $this->username;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getUsername(): string
    {
        return $this->username;
    }

    public function setUsername(string $username): void
    {
        $this->username = $username;
    }

    public function getUserIdentifier(): string
    {
        \assert('' !== $this->username);

        return $this->username;
    }

    public function getFullName(): string
    {
        return $this->fullName;
    }

    public function setFullName(string $fullName): void
    {
        $this->fullName = $fullName;
    }

    /**
     * The letters of the avatar in the header: "Anna Meier" gives "AM".
     */
    public function getInitials(): string
    {
        $words    = preg_split('/\s+/', trim((string) $this)) ?: [];
        $initials = '';
        foreach (\array_slice($words, 0, 2) as $word) {
            $initials .= mb_strtoupper(mb_substr($word, 0, 1));
        }

        return $initials;
    }

    public function getEmail(): string
    {
        return $this->email;
    }

    public function setEmail(string $email): void
    {
        $this->email = $email;
    }

    /**
     * @return list<string>
     */
    public function getRoles(): array
    {
        return array_values(array_unique([...$this->roles, 'ROLE_USER']));
    }

    /**
     * The roles as stored, without the ROLE_USER every user has; for the admin form.
     *
     * @return list<string>
     */
    public function getAssignedRoles(): array
    {
        return $this->roles;
    }

    /**
     * @param list<string> $roles
     */
    public function setAssignedRoles(array $roles): void
    {
        $this->roles = array_values(array_diff($roles, ['ROLE_USER']));
    }

    /**
     * The labels of the assigned roles, for lists and the user menu.
     *
     * @return list<string>
     */
    public function getRoleLabels(): array
    {
        return array_map(
            static fn (string $role): string => array_search($role, self::ROLES, true) ?: $role,
            $this->roles,
        );
    }

    public function getPassword(): string
    {
        return $this->password;
    }

    public function setPassword(string $password): void
    {
        $this->password = $password;
    }

    public function getPlainPassword(): ?string
    {
        return $this->plainPassword;
    }

    public function setPlainPassword(?string $plainPassword): void
    {
        $this->plainPassword = $plainPassword;
    }

    public function isEnabled(): bool
    {
        return $this->enabled;
    }

    public function setEnabled(bool $enabled): void
    {
        $this->enabled = $enabled;
    }

    public function isPilot(): bool
    {
        return $this->pilot;
    }

    public function setPilot(bool $pilot): void
    {
        $this->pilot = $pilot;
    }

    public function getLastLoginAt(): ?\DateTimeImmutable
    {
        return $this->lastLoginAt;
    }

    public function setLastLoginAt(?\DateTimeImmutable $lastLoginAt): void
    {
        $this->lastLoginAt = $lastLoginAt;
    }

    /**
     * Symfony keeps the user in the session; the password hash stays out of it, a hash of it is enough to notice a
     * changed password.
     *
     * @return array<string, mixed>
     */
    public function __serialize(): array
    {
        $data                                    = (array) $this;
        $data["\0" . self::class . "\0password"] = hash('crc32c', $this->password);
        unset($data["\0" . self::class . "\0plainPassword"]);

        return $data;
    }
}
