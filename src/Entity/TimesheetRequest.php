<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\TimesheetRequestRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: TimesheetRequestRepository::class)]
#[ORM\Index(name: 'IDX_TIMESHEET_REQUEST_SENT', columns: ['sent_at'])]
class TimesheetRequest
{
    public const STATUS_PENDING = 'pending';
    public const STATUS_SUBMITTED = 'submitted';
    public const STATUS_EXPIRED = 'expired';

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: TimesheetEmployee::class, inversedBy: 'requests')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private TimesheetEmployee $employee;

    /** SHA-256 of the token sent by email; the raw token is never stored. */
    #[ORM\Column(length: 64, unique: true)]
    private string $tokenHash;

    #[ORM\Column(type: Types::DATE_IMMUTABLE)]
    private \DateTimeImmutable $periodStart;

    #[ORM\Column(type: Types::DATE_IMMUTABLE)]
    private \DateTimeImmutable $periodEnd;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $message = null;

    #[ORM\Column]
    private \DateTimeImmutable $sentAt;

    #[ORM\Column]
    private \DateTimeImmutable $expiresAt;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $submittedAt = null;

    /** @var list<array{date: string, hours: float, activity: string, days?: float}> */
    #[ORM\Column(type: Types::JSON)]
    private array $entries = [];

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $comment = null;

    public function __construct(
        TimesheetEmployee $employee,
        string $tokenHash,
        \DateTimeImmutable $periodStart,
        \DateTimeImmutable $periodEnd,
        \DateTimeImmutable $expiresAt,
        ?string $message = null,
    ) {
        $this->employee = $employee;
        $this->tokenHash = $tokenHash;
        $this->periodStart = $periodStart;
        $this->periodEnd = $periodEnd;
        $this->expiresAt = $expiresAt;
        $this->message = $message;
        $this->sentAt = new \DateTimeImmutable();
    }

    public function getId(): ?int { return $this->id; }
    public function getEmployee(): TimesheetEmployee { return $this->employee; }
    public function getPeriodStart(): \DateTimeImmutable { return $this->periodStart; }
    public function getPeriodEnd(): \DateTimeImmutable { return $this->periodEnd; }
    public function getMessage(): ?string { return $this->message; }
    public function getSentAt(): \DateTimeImmutable { return $this->sentAt; }
    public function getExpiresAt(): \DateTimeImmutable { return $this->expiresAt; }
    public function getSubmittedAt(): ?\DateTimeImmutable { return $this->submittedAt; }
    public function getComment(): ?string { return $this->comment; }

    /** @return list<array{date: string, hours: float, activity: string, days?: float}> */
    public function getEntries(): array { return $this->entries; }

    public function isSubmitted(): bool { return $this->submittedAt !== null; }

    public function isExpired(): bool
    {
        return !$this->isSubmitted() && $this->expiresAt < new \DateTimeImmutable();
    }

    public function getStatus(): string
    {
        return match (true) {
            $this->isSubmitted() => self::STATUS_SUBMITTED,
            $this->isExpired() => self::STATUS_EXPIRED,
            default => self::STATUS_PENDING,
        };
    }

    public function getTotalHours(): float
    {
        return array_sum(array_column($this->entries, 'hours'));
    }

    /**
     * @return list<\DateTimeImmutable>
     */
    public function getDays(): array
    {
        $days = [];
        for ($day = $this->periodStart; $day <= $this->periodEnd; $day = $day->modify('+1 day')) {
            $days[] = $day;
        }

        return $days;
    }

    /**
     * @param list<array{date: string, hours: float, activity: string, days?: float}> $entries
     */
    public function submit(array $entries, ?string $comment): void
    {
        $this->entries = $entries;
        $this->comment = $comment;
        $this->submittedAt = new \DateTimeImmutable();
    }
}
