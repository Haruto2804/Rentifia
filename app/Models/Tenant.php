<?php

namespace App\Model;

final class Tenant
{
    private ?int $id = null;
    private ?int $user_id = null;
    private ?string $full_name = null;
    private ?string $cccd = null;
    private ?string $phone = null;
    private ?string $email = null;
    private ?string $hometown = null;
    private ?int $intake_building_id = null;
    private ?string $cccd_front_key = null;
    private ?string $cccd_back_key = null;
    private bool $is_archived = false;
    private ?string $archived_at = null;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function setId(?int $id): self
    {
        $this->id = $id;
        return $this;
    }

    public function getUserId(): ?int
    {
        return $this->user_id;
    }

    public function setUserId(?int $user_id): self
    {
        $this->user_id = $user_id;
        return $this;
    }

    public function getFullName(): ?string
    {
        return $this->full_name;
    }

    public function setFullName(?string $full_name): self
    {
        $this->full_name = $full_name;
        return $this;
    }

    public function getCccd(): ?string
    {
        return $this->cccd;
    }

    public function setCccd(?string $cccd): self
    {
        $this->cccd = $cccd;
        return $this;
    }

    public function getPhone(): ?string
    {
        return $this->phone;
    }

    public function setPhone(?string $phone): self
    {
        $this->phone = $phone;
        return $this;
    }

    public function getEmail(): ?string
    {
        return $this->email;
    }

    public function setEmail(?string $email): self
    {
        $this->email = $email;
        return $this;
    }

    public function getHometown(): ?string
    {
        return $this->hometown;
    }

    public function setHometown(?string $hometown): self
    {
        $this->hometown = $hometown;
        return $this;
    }

    public function getIntakeBuildingId(): ?int
    {
        return $this->intake_building_id;
    }

    public function setIntakeBuildingId(?int $intake_building_id): self
    {
        $this->intake_building_id = $intake_building_id;
        return $this;
    }

    public function getCccdFrontKey(): ?string
    {
        return $this->cccd_front_key;
    }

    public function setCccdFrontKey(?string $cccd_front_key): self
    {
        $this->cccd_front_key = $cccd_front_key;
        return $this;
    }

    public function getCccdBackKey(): ?string
    {
        return $this->cccd_back_key;
    }

    public function setCccdBackKey(?string $cccd_back_key): self
    {
        $this->cccd_back_key = $cccd_back_key;
        return $this;
    }

    public function getIsArchived(): bool
    {
        return $this->is_archived;
    }

    public function setIsArchived(bool $is_archived): self
    {
        $this->is_archived = $is_archived;
        return $this;
    }

    public function getArchivedAt(): ?string
    {
        return $this->archived_at;
    }

    public function setArchivedAt(?string $archived_at): self
    {
        $this->archived_at = $archived_at;
        return $this;
    }
}
