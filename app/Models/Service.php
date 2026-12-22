<?php

namespace App\Model;

final class Service
{
    private ?int $id = null;
    private ?int $building_id = null;
    private ?string $name = null;
    private ?string $calc_type = null;
    private ?string $current_price = null;
    private ?string $unit = null;
    private bool $is_active = false;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function setId(?int $id): self
    {
        $this->id = $id;
        return $this;
    }

    public function getBuildingId(): ?int
    {
        return $this->building_id;
    }

    public function setBuildingId(?int $building_id): self
    {
        $this->building_id = $building_id;
        return $this;
    }

    public function getName(): ?string
    {
        return $this->name;
    }

    public function setName(?string $name): self
    {
        $this->name = $name;
        return $this;
    }

    public function getCalcType(): ?string
    {
        return $this->calc_type;
    }

    public function setCalcType(?string $calc_type): self
    {
        $this->calc_type = $calc_type;
        return $this;
    }

    public function getCurrentPrice(): ?string
    {
        return $this->current_price;
    }

    public function setCurrentPrice(?string $current_price): self
    {
        $this->current_price = $current_price;
        return $this;
    }

    public function getUnit(): ?string
    {
        return $this->unit;
    }

    public function setUnit(?string $unit): self
    {
        $this->unit = $unit;
        return $this;
    }

    public function getIsActive(): bool
    {
        return $this->is_active;
    }

    public function setIsActive(bool $is_active): self
    {
        $this->is_active = $is_active;
        return $this;
    }
}
