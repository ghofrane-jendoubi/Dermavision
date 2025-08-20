<?php
// src/Entity/OnlineVisit.php

namespace App\Entity;

use App\Repository\OnlineVisitRepository;
use Doctrine\ORM\Mapping as ORM;
use App\Entity\User;
use Symfony\Component\Form\Extension\Core\Type\DateTimeType;
#[ORM\Entity(repositoryClass: OnlineVisitRepository::class)]
class OnlineVisit
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column(type: 'integer')]
    private ?int $id = null;

    #[ORM\Column(type: 'datetime')]
    private \DateTimeInterface $scheduledAt;

    #[ORM\Column(type: 'string', length: 255)]
    private string $subject;

    #[ORM\Column(type: 'text', nullable: true)]
    private ?string $note = null;

    #[ORM\Column(type: 'string', length: 255)]
    private string $meetingLink;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(nullable: false)]
    private User $doctor;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(nullable: false)]
    private User $patient;

    #[ORM\Column(type: 'boolean')]
    private bool $isPaid = false;

    // --- Getters & Setters ---
    public function getId(): ?int
    {
        return $this->id;
    }

    public function getScheduledAt(): \DateTimeInterface
    {
        return $this->scheduledAt;
    }

    public function setScheduledAt(\DateTimeInterface $scheduledAt): self
    {
        $this->scheduledAt = $scheduledAt;
        return $this;
    }

    public function getSubject(): string
    {
        return $this->subject;
    }

    public function setSubject(string $subject): self
    {
        $this->subject = $subject;
        return $this;
    }

    public function getNote(): ?string
    {
        return $this->note;
    }

    public function setNote(?string $note): self
    {
        $this->note = $note;
        return $this;
    }

    public function getMeetingLink(): string
    {
        return $this->meetingLink;
    }

    public function setMeetingLink(string $meetingLink): self
    {
        $this->meetingLink = $meetingLink;
        return $this;
    }

    public function getDoctor(): User
    {
        return $this->doctor;
    }

    public function setDoctor(User $doctor): self
    {
        $this->doctor = $doctor;
        return $this;
    }

    public function getPatient(): User
    {
        return $this->patient;
    }

    public function setPatient(User $patient): self
    {
        $this->patient = $patient;
        return $this;
    }
    public function isPaid(): bool
{
    return $this->isPaid;
}

public function setIsPaid(bool $isPaid): self
{
    $this->isPaid = $isPaid;
    return $this;
}
}
