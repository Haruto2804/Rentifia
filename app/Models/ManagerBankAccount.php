<?php

namespace App\Model;

final class ManagerBankAccount
{
    private ?int $id = null;
    private int $manager_id = 0;
    private string $bank_id = '';
    private string $bank_account_no = '';
    private string $bank_account_name = '';
    private string $created_at = '';

    public function getId(): ?int
    {
        return $this->id;
    }

    public function setId(?int $id): self
    {
        $this->id = $id;
        return $this;
    }

    public function getManagerId(): int
    {
        return $this->manager_id;
    }

    public function setManagerId(int $manager_id): self
    {
        $this->manager_id = $manager_id;
        return $this;
    }

    public function getBankId(): string
    {
        return $this->bank_id;
    }

    public function setBankId(string $bank_id): self
    {
        $this->bank_id = $bank_id;
        return $this;
    }

    public function getBankAccountNo(): string
    {
        return $this->bank_account_no;
    }

    public function setBankAccountNo(string $bank_account_no): self
    {
        $this->bank_account_no = $bank_account_no;
        return $this;
    }

    public function getBankAccountName(): string
    {
        return $this->bank_account_name;
    }

    public function setBankAccountName(string $bank_account_name): self
    {
        $this->bank_account_name = $bank_account_name;
        return $this;
    }

    public function getCreatedAt(): string
    {
        return $this->created_at;
    }

    public function setCreatedAt(string $created_at): self
    {
        $this->created_at = $created_at;
        return $this;
    }
}
