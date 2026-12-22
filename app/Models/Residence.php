<?php

namespace App\Model;

final class Residence
{
    private int $contract_id = 0;
    private string $contract_code = '';
    private int $room_id = 0;
    private string $room_code = '';
    private int $floor_id = 0;
    private string $floor_name = '';
    private int $tenant_id = 0;
    private bool $is_representative = false;
    private string $joined_at = '';
    private string $full_name = '';
    private string $cccd = '';
    private string $phone = '';
    private ?string $hometown = null;
    private ?string $vehicle_summary = null;

    public function getContractId(): int
    {
        return $this->contract_id;
    }

    public function setContractId(int $contract_id): self
    {
        $this->contract_id = $contract_id;
        return $this;
    }

    public function getContractCode(): string
    {
        return $this->contract_code;
    }

    public function setContractCode(string $contract_code): self
    {
        $this->contract_code = $contract_code;
        return $this;
    }

    public function getRoomId(): int
    {
        return $this->room_id;
    }

    public function setRoomId(int $room_id): self
    {
        $this->room_id = $room_id;
        return $this;
    }

    public function getRoomCode(): string
    {
        return $this->room_code;
    }

    public function setRoomCode(string $room_code): self
    {
        $this->room_code = $room_code;
        return $this;
    }

    public function getFloorId(): int
    {
        return $this->floor_id;
    }

    public function setFloorId(int $floor_id): self
    {
        $this->floor_id = $floor_id;
        return $this;
    }

    public function getFloorName(): string
    {
        return $this->floor_name;
    }

    public function setFloorName(string $floor_name): self
    {
        $this->floor_name = $floor_name;
        return $this;
    }

    public function getTenantId(): int
    {
        return $this->tenant_id;
    }

    public function setTenantId(int $tenant_id): self
    {
        $this->tenant_id = $tenant_id;
        return $this;
    }

    public function getIsRepresentative(): bool
    {
        return $this->is_representative;
    }

    public function setIsRepresentative(bool $is_representative): self
    {
        $this->is_representative = $is_representative;
        return $this;
    }

    public function getJoinedAt(): string
    {
        return $this->joined_at;
    }

    public function setJoinedAt(string $joined_at): self
    {
        $this->joined_at = $joined_at;
        return $this;
    }

    public function getFullName(): string
    {
        return $this->full_name;
    }

    public function setFullName(string $full_name): self
    {
        $this->full_name = $full_name;
        return $this;
    }

    public function getCccd(): string
    {
        return $this->cccd;
    }

    public function setCccd(string $cccd): self
    {
        $this->cccd = $cccd;
        return $this;
    }

    public function getPhone(): string
    {
        return $this->phone;
    }

    public function setPhone(string $phone): self
    {
        $this->phone = $phone;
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

    public function getVehicleSummary(): ?string
    {
        return $this->vehicle_summary;
    }

    public function setVehicleSummary(?string $vehicle_summary): self
    {
        $this->vehicle_summary = $vehicle_summary;
        return $this;
    }
}
