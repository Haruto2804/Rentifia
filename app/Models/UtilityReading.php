<?php

namespace App\Model;

final class UtilityReading
{
    private ?int $id = null;
    private ?int $room_id = null;
    private ?int $contract_id = null;
    private ?int $billing_month = null;
    private ?int $billing_year = null;
    private ?int $electric_old = null;
    private ?int $electric_new = null;
    private ?string $electric_image_url = null;
    private ?int $water_old = null;
    private ?int $water_new = null;
    private ?string $water_image_url = null;
    private ?int $recorded_by = null;
    private ?string $recorded_at = null;
    private ?int $adjusted_by = null;
    private ?string $adjusted_at = null;
    private ?string $adjustment_reason = null;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function setId(?int $id): self
    {
        $this->id = $id;
        return $this;
    }

    public function getRoomId(): ?int
    {
        return $this->room_id;
    }

    public function setRoomId(?int $room_id): self
    {
        $this->room_id = $room_id;
        return $this;
    }

    public function getContractId(): ?int
    {
        return $this->contract_id;
    }

    public function setContractId(?int $contract_id): self
    {
        $this->contract_id = $contract_id;
        return $this;
    }

    public function getBillingMonth(): ?int
    {
        return $this->billing_month;
    }

    public function setBillingMonth(?int $billing_month): self
    {
        $this->billing_month = $billing_month;
        return $this;
    }

    public function getBillingYear(): ?int
    {
        return $this->billing_year;
    }

    public function setBillingYear(?int $billing_year): self
    {
        $this->billing_year = $billing_year;
        return $this;
    }

    public function getElectricOld(): ?int
    {
        return $this->electric_old;
    }

    public function setElectricOld(?int $electric_old): self
    {
        $this->electric_old = $electric_old;
        return $this;
    }

    public function getElectricNew(): ?int
    {
        return $this->electric_new;
    }

    public function setElectricNew(?int $electric_new): self
    {
        $this->electric_new = $electric_new;
        return $this;
    }

    public function getElectricImageUrl(): ?string
    {
        return $this->electric_image_url;
    }

    public function setElectricImageUrl(?string $electric_image_url): self
    {
        $this->electric_image_url = $electric_image_url;
        return $this;
    }

    public function getWaterOld(): ?int
    {
        return $this->water_old;
    }

    public function setWaterOld(?int $water_old): self
    {
        $this->water_old = $water_old;
        return $this;
    }

    public function getWaterNew(): ?int
    {
        return $this->water_new;
    }

    public function setWaterNew(?int $water_new): self
    {
        $this->water_new = $water_new;
        return $this;
    }

    public function getWaterImageUrl(): ?string
    {
        return $this->water_image_url;
    }

    public function setWaterImageUrl(?string $water_image_url): self
    {
        $this->water_image_url = $water_image_url;
        return $this;
    }

    public function getRecordedBy(): ?int
    {
        return $this->recorded_by;
    }

    public function setRecordedBy(?int $recorded_by): self
    {
        $this->recorded_by = $recorded_by;
        return $this;
    }

    public function getRecordedAt(): ?string
    {
        return $this->recorded_at;
    }

    public function setRecordedAt(?string $recorded_at): self
    {
        $this->recorded_at = $recorded_at;
        return $this;
    }

    public function getAdjustedBy(): ?int
    {
        return $this->adjusted_by;
    }

    public function setAdjustedBy(?int $adjusted_by): self
    {
        $this->adjusted_by = $adjusted_by;
        return $this;
    }

    public function getAdjustedAt(): ?string
    {
        return $this->adjusted_at;
    }

    public function setAdjustedAt(?string $adjusted_at): self
    {
        $this->adjusted_at = $adjusted_at;
        return $this;
    }

    public function getAdjustmentReason(): ?string
    {
        return $this->adjustment_reason;
    }

    public function setAdjustmentReason(?string $adjustment_reason): self
    {
        $this->adjustment_reason = $adjustment_reason;
        return $this;
    }
}
