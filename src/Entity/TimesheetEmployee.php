<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\TimesheetEmployeeRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: TimesheetEmployeeRepository::class)]
#[UniqueEntity(fields: ['email'], message: 'An employee with this email already exists.')]
class TimesheetEmployee
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 100)]
    #[Assert\NotBlank(message: 'The first name is required.')]
    #[Assert\Length(max: 100)]
    private string $firstName = '';

    #[ORM\Column(length: 100)]
    #[Assert\NotBlank(message: 'The last name is required.')]
    #[Assert\Length(max: 100)]
    private string $lastName = '';

    #[ORM\Column(length: 180, unique: true)]
    #[Assert\NotBlank(message: 'The email is required.')]
    #[Assert\Email(message: 'The email is not valid.')]
    #[Assert\Length(max: 180)]
    private string $email = '';

    #[ORM\Column(length: 120, nullable: true)]
    #[Assert\Length(max: 120)]
    private ?string $position = null;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    /** @var Collection<int, TimesheetRequest> */
    #[ORM\OneToMany(mappedBy: 'employee', targetEntity: TimesheetRequest::class, cascade: ['remove'])]
    #[ORM\OrderBy(['sentAt' => 'DESC'])]
    private Collection $requests;

    public function __construct()
    {
        $this->createdAt = new \DateTimeImmutable();
        $this->requests = new ArrayCollection();
    }

    public function getId(): ?int { return $this->id; }
    public function getFirstName(): string { return $this->firstName; }
    public function setFirstName(string $firstName): self { $this->firstName = trim($firstName); return $this; }
    public function getLastName(): string { return $this->lastName; }
    public function setLastName(string $lastName): self { $this->lastName = trim($lastName); return $this; }
    public function getFullName(): string { return trim($this->firstName . ' ' . $this->lastName); }
    public function getEmail(): string { return $this->email; }
    public function setEmail(string $email): self { $this->email = mb_strtolower(trim($email)); return $this; }
    public function getPosition(): ?string { return $this->position; }
    public function setPosition(?string $position): self { $this->position = ($position !== null && trim($position) !== '') ? trim($position) : null; return $this; }
    public function getCreatedAt(): \DateTimeImmutable { return $this->createdAt; }

    /** @return Collection<int, TimesheetRequest> */
    public function getRequests(): Collection { return $this->requests; }

    public function getInitials(): string
    {
        return mb_strtoupper(mb_substr($this->firstName, 0, 1) . mb_substr($this->lastName, 0, 1));
    }
}
