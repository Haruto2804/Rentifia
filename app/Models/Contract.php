<?php

namespace App\Model;

final class Contract
{
    private ?int $id = null;
    private ?string $contract_code = null;
    private ?int $room_id = null;
    private ?int $representative_id = null;
    private ?string $start_date = null;
    private ?string $end_date = null;
    private ?string $agreed_rent_price = null;
    private ?string $deposit_amount = null;
    private ?int $initial_electric_index = null;
    private ?int $initial_water_index = null;
    private ?string $status = null;
    private ?string $terminated_at = null;
    private ?string $termination_note = null;
    private ?string $deposit_refund_amount = null;
    private ?string $deposit_deduction_amount = null;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function setId(?int $id): self
    {
        $this->id = $id;
        return $this;
    }

    public function getContractCode(): ?string
    {
        return $this->contract_code;
    }

    public function setContractCode(?string $contract_code): self
    {
        $this->contract_code = $contract_code;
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

    public function getRepresentativeId(): ?int
    {
        return $this->representative_id;
    }

    public function setRepresentativeId(?int $representative_id): self
    {
        $this->representative_id = $representative_id;
        return $this;
    }

    public function getStartDate(): ?string
    {
        return $this->start_date;
    }

    public function setStartDate(?string $start_date): self
    {
        $this->start_date = $start_date;
        return $this;
    }

    public function getEndDate(): ?string
    {
        return $this->end_date;
    }

    public function setEndDate(?string $end_date): self
    {
        $this->end_date = $end_date;
        return $this;
    }

    public function getAgreedRentPrice(): ?string
    {
        return $this->agreed_rent_price;
    }

    public function setAgreedRentPrice(?string $agreed_rent_price): self
    {
        $this->agreed_rent_price = $agreed_rent_price;
        return $this;
    }

    public function getDepositAmount(): ?string
    {
        return $this->deposit_amount;
    }

    public function setDepositAmount(?string $deposit_amount): self
    {
        $this->deposit_amount = $deposit_amount;
        return $this;
    }

    public function getInitialElectricIndex(): ?int
    {
        return $this->initial_electric_index;
    }

    public function setInitialElectricIndex(?int $initial_electric_index): self
    {
        $this->initial_electric_index = $initial_electric_index;
        return $this;
    }

    public function getInitialWaterIndex(): ?int
    {
        return $this->initial_water_index;
    }

    public function setInitialWaterIndex(?int $initial_water_index): self
    {
        $this->initial_water_index = $initial_water_index;
        return $this;
    }

    public function getStatus(): ?string
    {
        return $this->status;
    }

    public function setStatus(?string $status): self
    {
        $this->status = $status;
        return $this;
    }

    public function getTerminatedAt(): ?string
    {
        return $this->terminated_at;
    }

    public function setTerminatedAt(?string $terminated_at): self
    {
        $this->terminated_at = $terminated_at;
        return $this;
    }

    public function getTerminationNote(): ?string
    {
        return $this->termination_note;
    }

    public function setTerminationNote(?string $termination_note): self
    {
        $this->termination_note = $termination_note;
        return $this;
    }

    public function getDepositRefundAmount(): ?string
    {
        return $this->deposit_refund_amount;
    }

    public function setDepositRefundAmount(?string $deposit_refund_amount): self
    {
        $this->deposit_refund_amount = $deposit_refund_amount;
        return $this;
    }

    public function getDepositDeductionAmount(): ?string
    {
        return $this->deposit_deduction_amount;
    }

    public function setDepositDeductionAmount(?string $deposit_deduction_amount): self
    {
        $this->deposit_deduction_amount = $deposit_deduction_amount;
        return $this;
    }
}
