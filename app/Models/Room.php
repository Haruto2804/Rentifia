<?php

namespace App\Model;

final class Room
{
    private ?int $id = null;
    private ?int $floor_id = null;
    private ?int $building_id = null;
    private ?string $room_code = null;
    private ?string $room_code_key = null;
    private ?string $base_price = null;
    private ?int $max_occupants = null;
    private ?string $status = null;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function setId(?int $id): self
    {
        $this->id = $id;
        return $this;
    }

    public function getFloorId(): ?int
    {
        return $this->floor_id;
    }

    public function setFloorId(?int $floor_id): self
    {
        $this->floor_id = $floor_id;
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

    public function getRoomCode(): ?string
    {
        return $this->room_code;
    }

    public function setRoomCode(?string $room_code): self
    {
        $this->room_code = $room_code;
        return $this;
    }

    public function getRoomCodeKey(): ?string
    {
        return $this->room_code_key;
    }

    public function setRoomCodeKey(?string $room_code_key): self
    {
        $this->room_code_key = $room_code_key;
        return $this;
    }

    public function getBasePrice(): ?string
    {
        return $this->base_price;
    }

    public function setBasePrice(?string $base_price): self
    {
        $this->base_price = $base_price;
        return $this;
    }

    public function getMaxOccupants(): ?int
    {
        return $this->max_occupants;
    }

    public function setMaxOccupants(?int $max_occupants): self
    {
        $this->max_occupants = $max_occupants;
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
}
