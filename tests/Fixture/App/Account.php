<?php

declare(strict_types=1);

namespace MulerTech\PasskeyBundle\Tests\Fixture\App;

use Doctrine\ORM\Mapping as ORM;
use MulerTech\PasskeyBundle\Security\PasskeyUserInterface;
use MulerTech\PasskeyBundle\Security\WebauthnUserHandleTrait;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;

#[ORM\MappedSuperclass]
abstract class Account implements PasskeyUserInterface, PasswordAuthenticatedUserInterface
{
    use WebauthnUserHandleTrait;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    /**
     * @param non-empty-string $email
     * @param list<string>     $roles
     */
    public function __construct(
        #[ORM\Column(unique: true)]
        public string $email,
        #[ORM\Column]
        public string $password = 'secret',
        #[ORM\Column]
        public array $roles = ['ROLE_USER'],
    ) {
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getPasskeyDisplayName(): string
    {
        return $this->email;
    }

    public function getUserIdentifier(): string
    {
        return $this->email;
    }

    public function getPassword(): ?string
    {
        return $this->password;
    }

    public function getRoles(): array
    {
        return $this->roles;
    }

    public function eraseCredentials(): void
    {
    }
}
