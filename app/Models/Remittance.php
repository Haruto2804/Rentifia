<?php

namespace App\Model;

final class Remittance
{
    private ?int $id = null;
    private int $building_id = 0;
    private int $manager_id = 0;
    private string $amount = '';
    private string $transaction_ref = '';
    private string $transfer_date = '';
    private string $owner_bank_id = '';
    private string $owner_bank_account_no = '';
    private ?string $owner_bank_account_name = null;
    private string $status = '';
    private ?string $manager_note = null;
    private ?string $review_note = null;
    private string $created_at = '';
    private ?string $reviewed_at = null;
    private ?int $reviewed_by = null;
    private ?string $reserved_transaction_ref = null;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function setId(?int $id): self
    {
        $this->id = $id;
        return $this;
    }

    public function getBuildingId(): int
    {
        return $this->building_id;
    }

    public function setBuildingId(int $building_id): self
    {
        $this->building_id = $building_id;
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

    public function getAmount(): string
    {
        return $this->amount;
    }

    public function setAmount(string $amount): self
    {
        $this->amount = $amount;
        return $this;
    }

    public function getTransactionRef(): string
    {
        return $this->transaction_ref;
    }

    public function setTransactionRef(string $transaction_ref): self
    {
        $this->transaction_ref = $transaction_ref;
        return $this;
    }

    public function getTransferDate(): string
    {
        return $this->transfer_date;
    }

    public function setTransferDate(string $transfer_date): self
    {
        $this->transfer_date = $transfer_date;
        return $this;
    }

    public function getOwnerBankId(): string
    {
        return $this->owner_bank_id;
    }

    public function setOwnerBankId(string $owner_bank_id): self
    {
        $this->owner_bank_id = $owner_bank_id;
        return $this;
    }

    public function getOwnerBankAccountNo(): string
    {
        return $this->owner_bank_account_no;
    }

    public function setOwnerBankAccountNo(string $owner_bank_account_no): self
    {
        $this->owner_bank_account_no = $owner_bank_account_no;
        return $this;
    }

    public function getOwnerBankAccountName(): ?string
    {
        return $this->owner_bank_account_name;
    }

    public function setOwnerBankAccountName(?string $owner_bank_account_name): self
    {
        $this->owner_bank_account_name = $owner_bank_account_name;
        return $this;
    }

    public function getStatus(): string
    {
        return $this->status;
    }

    public function setStatus(string $status): self
    {
        $this->status = $status;
        return $this;
    }

    public function getManagerNote(): ?string
    {
        return $this->manager_note;
    }

    public function setManagerNote(?string $manager_note): self
    {
        $this->manager_note = $manager_note;
        return $this;
    }

    public function getReviewNote(): ?string
    {
        return $this->review_note;
    }

    public function setReviewNote(?string $review_note): self
    {
        $this->review_note = $review_note;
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

    public function getReviewedAt(): ?string
    {
        return $this->reviewed_at;
    }

    public function setReviewedAt(?string $reviewed_at): self
    {
        $this->reviewed_at = $reviewed_at;
        return $this;
    }

    public function getReviewedBy(): ?int
    {
        return $this->reviewed_by;
    }

    public function setReviewedBy(?int $reviewed_by): self
    {
        $this->reviewed_by = $reviewed_by;
        return $this;
    }

    public function getReservedTransactionRef(): ?string
    {
        return $this->reserved_transaction_ref;
    }

    public function setReservedTransactionRef(?string $reserved_transaction_ref): self
    {
        $this->reserved_transaction_ref = $reserved_transaction_ref;
        return $this;
    }
}
