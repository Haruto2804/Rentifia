<?php

namespace App\Model;

final class Building
{
    private ?int $id = null;
    private ?string $name = null;
    private ?string $address = null;
    private ?int $manager_id = null;
    private ?string $bank_id = null;
    private ?string $bank_account_no = null;
    private ?string $bank_account_name = null;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function setId(?int $id): self
    {
        $this->id = $id;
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

    public function getAddress(): ?string
    {
        return $this->address;
    }

    public function setAddress(?string $address): self
    {
        $this->address = $address;
        return $this;
    }

    public function getManagerId(): ?int
    {
        return $this->manager_id;
    }

    public function setManagerId(?int $manager_id): self
    {
        $this->manager_id = $manager_id;
        return $this;
    }

    public function getBankId(): ?string
    {
        return $this->bank_id;
    }

    public function setBankId(?string $bank_id): self
    {
        $this->bank_id = $bank_id;
        return $this;
    }

    public function getBankAccountNo(): ?string
    {
        return $this->bank_account_no;
    }

    public function setBankAccountNo(?string $bank_account_no): self
    {
        $this->bank_account_no = $bank_account_no;
        return $this;
    }

    public function getBankAccountName(): ?string
    {
        return $this->bank_account_name;
    }

    public function setBankAccountName(?string $bank_account_name): self
    {
        $this->bank_account_name = $bank_account_name;
        return $this;
    }
}
