<?php

namespace App\Entity;

use App\Repository\RevenueRecordRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: RevenueRecordRepository::class)]
class RevenueRecord
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer')]
    private ?int $id = null;

    #[ORM\Column(type: 'datetime')]
    #[Assert\NotBlank]
    private \DateTimeInterface $date;

    #[ORM\Column(type: 'string', length: 50)]
    #[Assert\Choice(choices: ['marketplace', 'consultation', 'delivery'], message: 'Type de revenu invalide.')]
    private string $revenueType;

    #[ORM\Column(type: 'float')]
    #[Assert\GreaterThanOrEqual(0)]
    private float $amount;

    #[ORM\Column(type: 'boolean')]
    private bool $isOnlinePayment = false;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?User $addedBy = null;

    // --- Getters and Setters ---

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getDate(): \DateTimeInterface
    {
        return $this->date;
    }

    public function setDate(\DateTimeInterface $date): self
    {
        $this->date = $date;
        return $this;
    }

    public function getRevenueType(): string
    {
        return $this->revenueType;
    }

    public function setRevenueType(string $revenueType): self
    {
        $this->revenueType = $revenueType;
        return $this;
    }

    public function getAmount(): float
    {
        return $this->amount;
    }

    public function setAmount(float $amount): self
    {
        $this->amount = $amount;
        return $this;
    }

    public function isOnlinePayment(): bool
    {
        return $this->isOnlinePayment;
    }

    public function setIsOnlinePayment(bool $isOnlinePayment): self
    {
        $this->isOnlinePayment = $isOnlinePayment;
        return $this;
    }

    public function getAddedBy(): ?User
    {
        return $this->addedBy;
    }

    public function setAddedBy(?User $addedBy): self
    {
        $this->addedBy = $addedBy;
        return $this;
    }
}
